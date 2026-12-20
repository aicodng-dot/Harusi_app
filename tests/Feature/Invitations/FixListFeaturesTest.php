<?php

namespace Tests\Feature\Invitations;

use App\Http\Controllers\PublicInvitationController;
use App\Models\Guest;
use App\Services\Events\EventPassSummary;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Fix list 2026-11-27: pass summary, event support contact, and "upload my own design". */
class FixListFeaturesTest extends TestCase
{
    use InvitationFixtures;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('invitations');
    }

    public function test_pass_summary_counts_invites_admissions_types_and_usage(): void
    {
        $f = $this->invitationFixture();
        // single 1/1 used (full), double 1/2 used (partial), special 0/5 (unused), plus one cancelled guest.
        DB::table('guests')->where('id', $f['guests']['single']->id)->update(['used_entries' => 1]);
        DB::table('guests')->where('id', $f['guests']['double']->id)->update(['used_entries' => 1]);
        $cancelled = Guest::query()->create(['event_id' => 101, 'name' => 'Cancelled', 'phone_number' => '', 'pass_type' => 'single', 'allowed_entries' => 1]);
        DB::table('guests')->where('id', $cancelled->id)->update(['status' => 'cancelled']);

        $s = app(EventPassSummary::class)->forEvent(DB::connection(), 101);

        $this->assertSame(['invites' => 3, 'expected' => 8, 'checked_in' => 2, 'remaining' => 6, 'percent' => 25,
            'single' => 1, 'double' => 1, 'special' => 1, 'special_people' => 5,
            'unused' => 1, 'partial' => 1, 'full' => 1, 'cancelled' => 1, 'all' => 4], $s);
        $this->assertSame(EventPassSummary::EMPTY, app(EventPassSummary::class)->forEvents(DB::connection(), [999])[999]);

        $this->actingAs($f['owner'])->get(route('customer.events.dashboard', ['event' => 101, 'lang' => 'en']))->assertOk()
            // Workflow 02 dashboard: Guests and Expected entries agree with the pass summary (cancelled excluded).
            ->assertViewHas('summary', fn ($summary) => $summary['stats']['guests'] === $s['invites'] && $summary['stats']['expected_entries'] === $s['expected']);
    }

    public function test_support_contact_falls_back_to_the_owner_and_is_shown_to_guests(): void
    {
        $f = $this->invitationFixture();
        $event = fn () => DB::table('events')->find(101);

        $this->assertSame($f['owner']->phone_number, PublicInvitationController::supportPhone($event()));
        DB::table('events')->where('id', 101)->update(['support_phone' => '+255700999001']);
        $this->assertSame('+255700999001', PublicInvitationController::supportPhone($event()));
    }

    public function test_preview_and_download_bring_an_out_of_date_card_up_to_date_and_keep_the_qr(): void
    {
        $f = $this->invitationFixture();
        $guest = $f['guests']['single'];
        $save = fn (array $doc, int $version) => $this->actingAs($f['owner'])->postJson(route('customer.events.invitation.save', ['event' => 101]),
            ['document' => ['template' => 'floral_classic'] + $doc, 'version' => $version])->assertOk()->json('version');
        $version = $save([], 0);
        // No card yet: opening the guest's card makes it (no separate "create cards" step).
        $this->actingAs($f['owner'])->get(route('customer.events.invitation.card', ['event' => 101, 'guest' => $guest->id, 'format' => 'png']))->assertOk();
        $first = DB::table('invitation_cards')->where('guest_id', $guest->id)->first();
        $qr = DB::table('qr_codes')->where('guest_id', $guest->id)->get()->all();
        $this->assertNotNull($first);

        // Design changes -> the next preview / download re-renders it with the same QR credential.
        $version = $save(['colors' => ['bg' => '#fff0f0']], $version);
        $this->actingAs($f['owner'])->get(route('customer.events.invitation.guest', ['event' => 101, 'guest' => $guest->id]))->assertOk();
        $second = DB::table('invitation_cards')->where('guest_id', $guest->id)->first();
        $this->assertNotSame($first->design_fingerprint, $second->design_fingerprint);
        $this->assertSame($first->token_fingerprint, $second->token_fingerprint);
        $this->assertEquals($qr, DB::table('qr_codes')->where('guest_id', $guest->id)->get()->all(), 'the QR credential is never replaced');

        // Archived event: stored card is served, nothing is re-rendered.
        $save(['colors' => ['bg' => '#f0fff0']], $version);
        DB::table('events')->where('id', 101)->update(['status' => 'archived']);
        $this->actingAs($f['owner'])->get(route('customer.events.invitation.card', ['event' => 101, 'guest' => $guest->id, 'format' => 'pdf']))->assertOk();
        $this->assertSame($second->design_fingerprint, DB::table('invitation_cards')->where('guest_id', $guest->id)->value('design_fingerprint'));
        $this->actingAs($f['foreign'])->get(route('customer.events.invitation.card', ['event' => 101, 'guest' => $guest->id, 'format' => 'png']))->assertNotFound();
    }

    public function test_own_design_upload_page_preview_and_save(): void
    {
        $f = $this->invitationFixture();
        $page = $this->actingAs($f['owner'])->get(route('customer.events.invitation.upload', ['event' => 101]))->assertOk();
        $page->assertSee('data-up-file', false)->assertSee('accept="image/*,application/pdf', false);
        $this->actingAs($f['foreign'])->get(route('customer.events.invitation.upload', ['event' => 101]))->assertNotFound();

        // A finished landscape design of any size (stored as JPEG by the browser).
        $image = imagecreatetruecolor(2000, 1100);
        imagefilledrectangle($image, 0, 0, 1999, 1099, imagecolorallocate($image, 30, 90, 160));
        ob_start();
        imagejpeg($image, null, 90);
        $id = $this->actingAs($f['owner'])->post(route('customer.events.invitation.photo.store', ['event' => 101]),
            ['photo' => UploadedFile::fake()->createWithContent('card-design.jpg', (string) ob_get_clean())], ['Accept' => 'application/json'])->json('id');
        $this->assertMatchesRegularExpression('/\A[0-9a-f]{32}\z/', (string) $id);

        foreach (['below', 'over'] as $mode) {
            $response = $this->actingAs($f['owner'])->postJson(route('customer.events.invitation.preview', ['event' => 101]),
                ['document' => ['artwork' => ['id' => $id, 'mode' => $mode]], 'size' => 'large'])->assertOk();
            $layout = json_decode(base64_decode((string) $response->headers->get('X-Invitation-Layout')), true);
            $this->assertArrayHasKey('artwork', $layout, $mode);
            [$x, $y, $w, $h] = $layout['artwork'];
            $png = imagecreatefromstring($response->getContent());
            $scale = imagesx($png) / 1200;
            $rgb = imagecolorat($png, (int) (($x + $w / 2) * $scale), (int) (($y + $h / 2) * $scale));
            $this->assertSame([30, 160], [$rgb >> 16 & 255, $rgb & 255], 'the uploaded design is drawn on the card ('.$mode.')');
        }

        $save = fn (array $artwork, int $version) => $this->actingAs($f['owner'])->postJson(route('customer.events.invitation.save', ['event' => 101]),
            ['document' => ['artwork' => $artwork], 'version' => $version]);
        $save(['id' => str_repeat('a', 32), 'mode' => 'below'], 0)->assertStatus(422);
        $save(['id' => 'not-an-id', 'mode' => 'below'], 0)->assertStatus(422);
        $save(['id' => $id, 'mode' => 'sideways'], 0)->assertStatus(422);
        $saved = $save(['id' => $id, 'mode' => 'below'], 0)->assertOk();
        $this->actingAs($f['owner'])->get(route('customer.events.invitation.upload', ['event' => 101]))->assertOk()
            ->assertViewHas('current', $id)->assertSee('data-up-remove', false);
        // Removing it returns to the chosen template design.
        $save(['id' => null, 'mode' => 'below'], (int) $saved->json('version'))->assertOk();
        $this->actingAs($f['owner'])->get(route('customer.events.invitation.upload', ['event' => 101]))->assertViewHas('current', null);
    }
}
