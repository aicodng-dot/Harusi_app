<?php

namespace Tests\Feature\Invitations;

use App\Models\User;
use App\Services\Invitations\Cards\CardDesigns;
use App\Services\Invitations\Cards\CardDocument;
use App\Services\Invitations\Cards\CardRenderer;
use App\Services\Invitations\Cards\CardTemplates;
use App\Services\Invitations\InvitationStudio;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * Workflow 04 Invitation Card workspace: the 27 designs, draft autosave, Save, conflicts
 * between website and Android, own artwork, QR protection and closed events.
 */
class InvitationCardWorkspaceTest extends TestCase
{
    use InvitationFixtures;
    use RefreshDatabase;

    private const API = 'https://localhost/api/v1/customer/events/101/card';

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('invitations');
    }

    public function test_all_27_designs_open_at_their_original_size_with_one_protected_qr(): void
    {
        $this->invitationFixture();
        $event = app(InvitationStudio::class)->event(101);
        $templates = CardTemplates::all();
        $this->assertCount(27, $templates);
        $payload = route('scanner.verify-token', ['token' => str_repeat('a', 64)]);

        foreach ($templates as $template) {
            $id = $template['id'];
            $source = public_path(CardTemplates::ASSET_DIRECTORY.'/'.$id.'/background.jpg');
            $this->assertFileExists($source, $id);
            [$width, $height] = getimagesize($source);
            $this->assertSame([(int) $template['width'], (int) $template['height']], [$width, $height], $id.' keeps the original pixel size');
            $this->assertFileExists(public_path(CardTemplates::ASSET_DIRECTORY.'/'.$id.'/thumb.webp'), $id);

            $doc = CardDocument::fromTemplate($template, $event);
            [$valid, $errors] = CardDocument::validate($doc);
            $this->assertSame([], $errors, $id);
            $this->assertSame($valid, CardDocument::validate($valid)[0], $id.' validates to a stable document');
            $this->assertSame(count($doc['els']), count($valid['els']), $id.' keeps every element');
            $qrs = array_values(array_filter($doc['els'], fn (array $e) => $e['type'] === 'qr'));
            $this->assertCount(1, $qrs, $id);
            $this->assertGreaterThanOrEqual(CardRenderer::QR_MODULE_MIN, CardRenderer::qrModulePixels($qrs[0], $payload), $id.' QR is readable');
            $this->assertSame('qr', end($doc['els'])['type'], $id.' QR is drawn last');
            $roles = array_column(array_filter($doc['els'], fn (array $e) => $e['type'] === 'text'), 'role');
            $this->assertContains('guest_name', $roles, $id);
            $this->assertSame([], array_diff($roles, CardDocument::ROLES), $id.' uses known roles only');
            // Event details replace the sample wording where the design has a place for them.
            $texts = implode(' ', array_column(array_filter($doc['els'], fn (array $e) => $e['type'] === 'text'), 'text'));
            $this->assertStringNotContainsString('{', str_replace(array_values(CardDocument::GUEST_ROLES), '', $texts), $id);
        }
    }

    public function test_the_qr_cannot_be_removed_duplicated_shrunk_rotated_or_moved_off_the_card(): void
    {
        $this->invitationFixture();
        $template = CardTemplates::get('apricot-vows');
        $doc = CardDocument::fromTemplate($template, app(InvitationStudio::class)->event(101));
        $qrIndex = array_key_last($doc['els']);

        $without = $doc;
        unset($without['els'][$qrIndex]);
        $without['els'] = array_values($without['els']);
        $this->assertContains('qr', CardDocument::validate($without)[1]);

        $twice = $doc;
        $twice['els'][] = ['id' => 'qr2'] + $doc['els'][$qrIndex];
        $this->assertContains('qr', CardDocument::validate($twice)[1]);

        $tampered = $doc;
        $tampered['els'][$qrIndex] = ['x' => 5000, 'y' => -40, 'w' => 12, 'h' => 30, 'rot' => 45] + $doc['els'][$qrIndex];
        [$fixed, $errors] = CardDocument::validate($tampered);
        $qr = end($fixed['els']);
        $min = CardDocument::qrMin($doc['w'], $doc['h']);
        $this->assertSame([], $errors);
        $this->assertSame([(float) $min, (float) $min, 0], [(float) $qr['w'], (float) $qr['h'], $qr['rot']]);
        $this->assertSame([(float) ($doc['w'] - $min), 0.0], [(float) $qr['x'], (float) $qr['y']]);

        $wrongSize = ['w' => 800] + $doc;
        $this->assertContains('size', CardDocument::validate($wrongSize)[1]);
        $this->assertSame([null, ['template']], CardDocument::validate(['template' => 'nope'] + $doc));
        $this->assertSame([null, ['schema']], CardDocument::validate(['schema' => 1] + $doc));
    }

    public function test_event_titles_give_the_honoree_and_couple_names(): void
    {
        $this->assertSame('Rehema', CardDocument::honoree('Send-off ya Rehema'));
        $this->assertSame('', CardDocument::honoree('Kitchen Party'));
        $this->assertSame('Neema', CardDocument::honoree('Siku ya Kuzaliwa ya Neema'));
        $this->assertSame('Zuri', CardDocument::honoree('Sherehe ya Kumuaga Zuri'));
        $this->assertSame(['Neema', 'Baraka'], CardDocument::couple('Neema & Baraka'));
        $this->assertSame(['Amina', 'Juma'], CardDocument::couple('Harusi ya Amina na Juma'));
        $this->assertNull(CardDocument::couple('Send-off ya Rehema'));

        $tokens = CardDocument::tokens((object) ['event_name' => 'Neema & Baraka', 'event_date' => '2026-12-14', 'event_time' => '18:00:00'], 'sw');
        $this->assertSame(['Neema', 'Baraka', 'Neema'], [$tokens['bride'], $tokens['groom'], $tokens['honoree']]);
        $this->assertSame(['14', '2026', '14', '11', '17'], [$tokens['day'], $tokens['year'], $tokens['nd_d'], $tokens['nd_a'], $tokens['nd_g']]);
        $sendOff = CardDocument::tokens((object) ['event_name' => 'Send-off ya Rehema'], 'en');
        $this->assertSame(['', '', 'Rehema'], [$sendOff['bride'], $sendOff['groom'], $sendOff['honoree']]);
    }

    public function test_the_page_opens_the_gallery_then_the_draft_then_the_saved_design(): void
    {
        $f = $this->invitationFixture();
        $page = fn () => $this->actingAs($f['owner'])->get(route('customer.events.card', ['event' => 101, 'lang' => 'en']))->assertOk()
            ->assertHeader('Cache-Control')->viewData('boot');

        $boot = $page();
        $this->assertSame('gallery', $boot['view']);
        $this->assertTrue($boot['canEdit']);
        $this->assertCount(27, $boot['library']['templates']);
        $this->assertSame('Neema & Baraka', $boot['event']['name']);

        $doc = $this->document('apricot-vows');
        $this->actingAs($f['owner'])->putJson(route('customer.events.card.draft', ['event' => 101]), ['document' => $doc, 'base_version' => 0])
            ->assertOk()->assertJsonPath('data.revision', 1);
        $this->assertSame('draft', $page()['view']);

        $this->actingAs($f['owner'])->postJson(route('customer.events.card.save', ['event' => 101]), ['document' => $doc, 'version' => 0])
            ->assertOk()->assertJsonPath('data.version', 1);
        $this->assertSame('saved', $page()['view']);
        $this->assertSame('gallery', $this->actingAs($f['owner'])->get(route('customer.events.card.designs', ['event' => 101]))->viewData('boot')['view']);
    }

    public function test_a_draft_never_replaces_the_saved_card_and_save_clears_it_and_shows_the_next_step(): void
    {
        $f = $this->invitationFixture();
        $owner = $f['owner'];
        $first = $this->document('sage-arch');
        $this->actingAs($owner)->postJson(route('customer.events.card.save', ['event' => 101]), ['document' => $first, 'version' => 0])->assertOk();
        $saved = DB::table('invitation_designs')->where('event_id', 101)->first();

        $edited = $this->document('blush-gala');
        $this->actingAs($owner)->putJson(route('customer.events.card.draft', ['event' => 101]), ['document' => $edited, 'base_version' => 1])->assertOk();
        $this->assertEquals($saved, DB::table('invitation_designs')->where('event_id', 101)->first(), 'the saved design is untouched by a draft');
        $this->assertSame('sage-arch', DB::table('events')->where('id', 101)->value('invitation_template'));

        $state = $this->actingAs($owner)->getJson(route('customer.events.card.state', ['event' => 101]))->assertOk()->json('data.state');
        $this->assertSame(['draft', 'sage-arch', 'blush-gala', false], [$state['open'], $state['saved']['document']['template'], $state['draft']['document']['template'], $state['draft']['stale']]);

        $response = $this->actingAs($owner)->postJson(route('customer.events.card.save', ['event' => 101, 'lang' => 'en']), ['document' => $edited, 'version' => 1])
            ->assertOk()->assertJsonPath('data.version', 2);
        $this->assertSame(['sample_text'], array_values(array_diff($response->json('data.warnings'), ['qr_small'])));
        $this->assertNotContains('qr_small', $response->json('data.warnings'));
        $this->assertSame('send_invitations', $response->json('data.next.action'), 'three guests, none sent yet');
        $this->assertNotSame('', $response->json('data.next.url'));
        $this->assertSame(0, DB::table('invitation_design_drafts')->where('event_id', 101)->count());
        $this->assertSame('blush-gala', DB::table('events')->where('id', 101)->value('invitation_template'));
    }

    public function test_website_and_android_never_overwrite_each_others_changes_silently(): void
    {
        $f = $this->invitationFixture();
        $owner = $f['owner'];
        $token = $this->token($owner);
        $web = $this->document('golden-lilies');
        $phone = $this->document('pressed-petals');

        // Website starts a draft; the phone, which has not seen it, is asked instead of overwriting.
        $this->actingAs($owner)->putJson(route('customer.events.card.draft', ['event' => 101]), ['document' => $web, 'base_version' => 0])->assertOk();
        $this->bearer('PUT', '/draft', $token, ['document' => $phone, 'base_version' => 0])->assertStatus(409)
            ->assertJsonPath('data.draft.document.template', 'golden-lilies')->assertJsonPath('data.draft.revision', 1);
        // The phone keeps its own version on purpose.
        $this->bearer('PUT', '/draft', $token, ['document' => $phone, 'base_version' => 0, 'force' => true])->assertOk()->assertJsonPath('data.revision', 2);
        // The website's next autosave from revision 1 is now the stale one.
        $this->actingAs($owner)->putJson(route('customer.events.card.draft', ['event' => 101]), ['document' => $web, 'base_version' => 0, 'revision' => 1])
            ->assertStatus(409)->assertJsonPath('data.draft.document.template', 'pressed-petals');

        // Save from the phone, then a website save based on version 0 is a conflict, not an overwrite.
        $this->bearer('POST', '', $token, ['document' => $phone, 'version' => 0])->assertOk()->assertJsonPath('data.version', 1)
            ->assertJsonStructure(['data' => ['next' => ['action', 'title', 'button']]]);
        $this->actingAs($owner)->postJson(route('customer.events.card.save', ['event' => 101]), ['document' => $web, 'version' => 0])
            ->assertStatus(409)->assertJsonPath('data.saved.document.template', 'pressed-petals')->assertJsonPath('data.saved.version', 1);
        $this->assertSame('pressed-petals', DB::table('events')->where('id', 101)->value('invitation_template'));

        $show = $this->bearer('GET', '', $token)->assertOk();
        $this->assertSame(['saved', 1, true], [$show->json('data.state.open'), $show->json('data.state.version'), $show->json('data.can_edit')]);
        $this->assertCount(27, $this->bearer('GET', '/templates', $token)->assertOk()->json('data.templates'));
        $this->bearer('DELETE', '/draft', $token)->assertOk();
    }

    public function test_own_artwork_keeps_its_size_gets_the_guest_name_and_qr_and_cannot_be_resized(): void
    {
        $f = $this->invitationFixture();
        $owner = $f['owner'];
        $upload = $this->actingAs($owner)->post(route('customer.events.card.artwork', ['event' => 101]),
            ['artwork' => UploadedFile::fake()->image('card.jpg', 1058, 1600)], ['Accept' => 'application/json'])->assertOk();
        $doc = $upload->json('data.document');
        $this->assertSame([1058, 1600, 1058, 1600], [$upload->json('data.width'), $upload->json('data.height'), $doc['w'], $doc['h']]);
        $this->assertSame(['guest_name', 'pass', 'qr'], array_map(fn (array $e) => $e['role'] ?? $e['type'], $doc['els']));

        $this->actingAs($owner)->postJson(route('customer.events.card.save', ['event' => 101]), ['document' => ['h' => 1500] + $doc, 'version' => 0])
            ->assertStatus(422)->assertJsonPath('data.errors', ['size']);
        $this->actingAs($owner)->postJson(route('customer.events.card.save', ['event' => 101]), ['document' => $doc, 'version' => 0])->assertOk();

        $this->actingAs($owner)->post(route('customer.events.card.artwork', ['event' => 101]),
            ['artwork' => UploadedFile::fake()->image('tiny.png', 200, 900)], ['Accept' => 'application/json'])->assertStatus(422);
        $this->actingAs($owner)->post(route('customer.events.card.artwork', ['event' => 101]),
            ['artwork' => UploadedFile::fake()->createWithContent('card.php', '<?php echo 1;')], ['Accept' => 'application/json'])->assertStatus(422);
    }

    public function test_photos_from_another_event_cannot_be_used(): void
    {
        $f = $this->invitationFixture();
        $foreign = $this->actingAs($f['foreign'])->post(route('customer.events.card.photo', ['event' => 201]),
            ['photo' => UploadedFile::fake()->image('p.jpg', 600, 800)], ['Accept' => 'application/json'])->assertOk()->json('data.id');
        $doc = $this->document('garden-portrait');
        foreach ($doc['els'] as $i => $element) {
            if ($element['type'] === 'photo') {
                $doc['els'][$i]['src'] = ['t' => 'up', 'id' => $foreign];
            }
        }
        $this->actingAs($f['owner'])->postJson(route('customer.events.card.save', ['event' => 101]), ['document' => $doc, 'version' => 0])
            ->assertStatus(422)->assertJsonPath('data.errors', ['upload']);
    }

    public function test_other_customers_cannot_see_or_change_the_card(): void
    {
        $f = $this->invitationFixture();
        $doc = $this->document('apricot-vows');
        $this->actingAs($f['foreign'])->get(route('customer.events.card', ['event' => 101]))->assertNotFound();
        $this->actingAs($f['foreign'])->getJson(route('customer.events.card.state', ['event' => 101]))->assertNotFound();
        $this->actingAs($f['foreign'])->putJson(route('customer.events.card.draft', ['event' => 101]), ['document' => $doc])->assertNotFound();
        $this->actingAs($f['foreign'])->postJson(route('customer.events.card.save', ['event' => 101]), ['document' => $doc])->assertNotFound();
        $this->bearer('GET', '', $this->token($f['foreign']))->assertNotFound();
        $this->assertSame(0, DB::table('invitation_designs')->count() + DB::table('invitation_design_drafts')->count());

        Auth::logout();
        $this->get(route('customer.events.card', ['event' => 101]))->assertRedirect();
    }

    public function test_a_closed_event_opens_read_only_and_refuses_every_change(): void
    {
        $f = $this->invitationFixture();
        $owner = $f['owner'];
        $doc = $this->document('apricot-vows');
        $this->actingAs($owner)->postJson(route('customer.events.card.save', ['event' => 101]), ['document' => $doc, 'version' => 0])->assertOk();
        DB::table('events')->where('id', 101)->update(['status' => 'archived']);

        $boot = $this->actingAs($owner)->get(route('customer.events.card', ['event' => 101]))->assertOk()->viewData('boot');
        $this->assertSame([false, 'saved'], [$boot['canEdit'], $boot['view']]);
        $this->actingAs($owner)->putJson(route('customer.events.card.draft', ['event' => 101]), ['document' => $doc])->assertStatus(409);
        $this->actingAs($owner)->postJson(route('customer.events.card.save', ['event' => 101]), ['document' => $doc, 'version' => 1])->assertStatus(409);
        $this->actingAs($owner)->deleteJson(route('customer.events.card.discard', ['event' => 101]))->assertStatus(409);
        $this->actingAs($owner)->post(route('customer.events.card.photo', ['event' => 101]), ['photo' => UploadedFile::fake()->image('p.jpg')], ['Accept' => 'application/json'])->assertStatus(409);
        $token = $this->token($owner);
        $this->assertFalse($this->bearer('GET', '', $token)->assertOk()->json('data.can_edit'));
        $this->bearer('POST', '', $token, ['document' => $doc, 'version' => 1])->assertStatus(409);
        $this->assertSame(1, (int) DB::table('invitation_designs')->where('event_id', 101)->value('version'));
    }

    public function test_a_saved_card_gives_guest_cards_with_the_same_qr_credential(): void
    {
        $f = $this->invitationFixture();
        $guest = $f['guests']['double'];
        $this->actingAs($f['owner'])->postJson(route('customer.events.card.save', ['event' => 101]), ['document' => $this->document('pampas-roses'), 'version' => 0])->assertOk();
        $png = $this->actingAs($f['owner'])->get(route('customer.events.invitation.card', ['event' => 101, 'guest' => $guest->id, 'format' => 'png']))->assertOk();
        $qr = DB::table('qr_codes')->where('guest_id', $guest->id)->get()->all();
        $this->assertCount(1, $qr);
        [$width, $height] = getimagesizefromstring($png->streamedContent() ?: $png->getContent());
        $this->assertSame([627, 943], [$width, $height], 'guest cards keep the design size');

        $this->actingAs($f['owner'])->postJson(route('customer.events.card.save', ['event' => 101]), ['document' => $this->document('sage-heirloom'), 'version' => 1])->assertOk();
        $this->actingAs($f['owner'])->get(route('customer.events.invitation.card', ['event' => 101, 'guest' => $guest->id, 'format' => 'png']))->assertOk();
        $this->assertEquals($qr, DB::table('qr_codes')->where('guest_id', $guest->id)->get()->all(), 'changing design never replaces the credential');
        $this->assertSame(0, (int) DB::table('guests')->where('id', $guest->id)->value('used_entries'));
    }

    public function test_each_card_action_has_its_own_rate_limit(): void
    {
        $names = [];
        foreach (Route::getRoutes() as $route) {
            $name = (string) $route->getName();
            if (! str_starts_with($name, 'customer.events.card') && ! str_starts_with($name, 'api.v1.customer.events.card.') && ! str_contains($name, 'events.card.')) {
                continue;
            }
            foreach ($route->gatherMiddleware() as $middleware) {
                if (is_string($middleware) && str_starts_with($middleware, 'throttle:')) {
                    $parts = explode(',', substr($middleware, 9));
                    $this->assertCount(3, $parts, $name.' throttle is named so autosaves never use up Save');
                    $names[$name] = $parts[2];
                }
            }
        }
        $this->assertGreaterThanOrEqual(11, count($names));
        foreach (['card-draft', 'card-save', 'card-photo', 'card-artwork', 'card-discard'] as $limit) {
            $this->assertContains($limit, $names);
        }
    }

    private function document(string $template): array
    {
        return CardDocument::fromTemplate(CardTemplates::get($template), app(InvitationStudio::class)->event(101));
    }

    private function token(User $user): string
    {
        $this->freshGuards();

        return $this->postJson('https://localhost/api/v1/customer/login', [
            'identifier' => $user->email, 'password' => 'synthetic-pass-123', 'device_name' => 'Pixel 9',
        ])->assertCreated()->json('data.access_token');
    }

    private function bearer(string $method, string $path, string $token, array $data = []): TestResponse
    {
        $this->freshGuards();

        return $this->json($method, self::API.$path, $data, ['Authorization' => 'Bearer '.$token]);
    }

    private function freshGuards(): void
    {
        Auth::shouldUse('web');
        Auth::forgetGuards();
    }
}
