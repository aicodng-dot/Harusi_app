<?php

namespace Tests\Feature\Workflow02;

use App\Models\Guest;
use App\Models\NotificationLog;
use App\Services\Events\EventNextAction;
use App\Services\Invitations\InvitationStudio;
use App\Services\Sharing\ShareRecords;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Invitations\InvitationFixtures;
use Tests\TestCase;

/** Workflow 02 smart guidance: one recommended action decided only from saved data. */
class EventNextActionTest extends TestCase
{
    use InvitationFixtures;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('invitations');
        Carbon::setTestNow('2026-11-20 09:00:00');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_the_recommended_action_follows_every_saved_state_in_any_order(): void
    {
        $f = $this->invitationFixture();
        // Event 102: a brand-new event of the same customer, no guests yet.
        DB::table('events')->insert(['id' => 102, 'event_name' => 'Fresh Event', 'venue_name' => 'Arusha', 'event_date' => '2027-01-10',
            'event_time' => '15:00:00', 'event_type' => 'corporate', 'status' => 'active', 'workspace_id' => 10]);

        $this->assertSame('choose_design', $this->next(102)['action']);
        // Guests first (flexible order): the design is what is missing.
        $this->assertSame(['create_invitation', 'invitation', 3], [$this->next(101)['action'], $this->next(101)['activity'], $this->next(101)['counts']['guests']]);

        // A design chosen but never saved: continue editing.
        $this->actingAs($f['owner'])->post(route('customer.events.template.store', ['event' => 102]), ['template' => 'floral_classic'])->assertRedirect();
        $this->assertSame('continue_editing', $this->next(102)['action']);

        // Saved card without guests: add guests.
        $this->save($f['owner'], 102);
        $this->assertSame(['add_guests', 'guests'], [$this->next(102)['action'], $this->next(102)['activity']]);

        // Saved card and guests, nothing shared: send invitations.
        $this->save($f['owner'], 101);
        $this->assertSame(['send_invitations', 'share', 0, 3], [$this->next(101)['action'], $this->next(101)['activity'], $this->next(101)['counts']['shared'], $this->next(101)['counts']['remaining']]);

        // Sharing started and stopped half way: continue sending.
        $this->travel(1)->minutes();
        app(ShareRecords::class)->record(101, $f['guests']['single']->id, $f['owner']->id, 'whatsapp', 'confirmed');
        $this->assertSame(['continue_sending', 1, 2], [$this->next(101)['action'], $this->next(101)['counts']['shared'], $this->next(101)['counts']['remaining']]);

        // An opened-but-unconfirmed share is not "shared" (opening WhatsApp never marks sent).
        app(ShareRecords::class)->record(101, $f['guests']['double']->id, $f['owner']->id, 'whatsapp', 'initiated');
        $this->assertSame(1, $this->next(101)['counts']['shared']);

        // Everyone reached (confirmed or delivered through the API): manage.
        $this->travel(1)->minutes();
        app(ShareRecords::class)->record(101, $f['guests']['double']->id, $f['owner']->id, 'whatsapp', 'confirmed');
        NotificationLog::query()->create(['guest_id' => $f['guests']['special']->id, 'event_id' => 101, 'channel' => 'whatsapp', 'message_type' => 'digital_card',
            'recipient_phone' => '+255754000288', 'status' => 'delivered', 'provider' => 'meta']);
        $this->assertSame(['manage_event', 3, 0], [$this->next(101)['action'], $this->next(101)['counts']['shared'], $this->next(101)['counts']['remaining']]);

        // Guests added after everyone was reached: share with the new guests only.
        $this->travel(1)->hours();
        Guest::query()->create(['event_id' => 101, 'name' => 'Late Guest', 'phone_number' => '+255713000555', 'pass_type' => Guest::PASS_SINGLE, 'allowed_entries' => 1]);
        $next = $this->next(101);
        $this->assertSame(['share_new_guests', 'share', 1, 1], [$next['action'], $next['activity'], $next['counts']['new_guests'], $next['counts']['remaining']]);

        // Editing the saved card again never blocks sharing the saved design.
        $this->save($f['owner'], 101, ['colors' => ['bg' => '#fff0f0']]);
        $this->assertSame('share_new_guests', $this->next(101)['action']);

        // Each event keeps its own progress.
        $this->assertSame('add_guests', $this->next(102)['action']);
    }

    public function test_an_earlier_guest_still_waiting_means_continue_sending_not_new_guests(): void
    {
        $f = $this->invitationFixture();
        $this->save($f['owner'], 101);
        $this->travel(1)->minutes();
        app(ShareRecords::class)->record(101, $f['guests']['single']->id, $f['owner']->id, 'sms', 'confirmed');
        $this->travel(1)->hours();
        Guest::query()->create(['event_id' => 101, 'name' => 'Late Guest', 'phone_number' => '+255713000555', 'pass_type' => Guest::PASS_SINGLE, 'allowed_entries' => 1]);

        $next = $this->next(101);
        $this->assertSame(['continue_sending', 3, 1], [$next['action'], $next['counts']['remaining'], $next['counts']['new_guests']]);
    }

    public function test_cancelled_guests_are_not_counted_and_closed_events_only_offer_management(): void
    {
        $f = $this->invitationFixture();
        $f['guests']['special']->forceFill(['status' => Guest::STATUS_CANCELLED])->save();
        $this->assertSame(2, $this->next(101)['counts']['guests']);

        DB::table('events')->where('id', 101)->update(['status' => 'archived']);
        $this->assertSame('manage_event', $this->next(101)['action']);
    }

    public function test_website_dashboard_and_app_api_show_the_same_figures_and_action(): void
    {
        $f = $this->invitationFixture();
        $this->save($f['owner'], 101);
        app(ShareRecords::class)->record(101, $f['guests']['single']->id, $f['owner']->id, 'whatsapp', 'confirmed');

        $web = $this->actingAs($f['owner'])->get(route('customer.events.dashboard', ['event' => 101, 'lang' => 'en']))->assertOk();
        $web->assertSee('data-next-action="continue_sending"', false)->assertSee('Continue Sending')->assertSee('2 invitations remaining');

        Auth()->guard('web')->logout();
        $token = $this->appToken($f['owner']);
        $api = $this->getJson('https://localhost/api/v1/customer/events/101?language=en', ['Authorization' => 'Bearer '.$token])->assertOk();
        $this->assertSame(['guests' => 3, 'expected_entries' => 8, 'shared' => 1], $api->json('data.event.stats'));
        $this->assertSame(['continue_sending', 'Continue Sending', '2 invitations remaining'], [
            $api->json('data.event.next.action'), $api->json('data.event.next.title'), $api->json('data.event.next.body'),
        ]);
        $this->assertSame(route('customer.events.share', ['event' => 101]), $api->json('data.event.next.url'));
        foreach (['8', '3', '1'] as $figure) {
            $web->assertSeeText($figure);
        }
    }

    private function next(int $eventId): array
    {
        return app(EventNextAction::class)->forEvent(DB::table('events')->where('id', $eventId)->first());
    }

    private function save($owner, int $eventId, array $document = []): void
    {
        $this->actingAs($owner)->postJson(route('customer.events.invitation.save', ['event' => $eventId]), ['document' => ['template' => 'floral_classic'] + $document])->assertOk();
        // The studio's own saved-design read agrees.
        $this->assertTrue(app(InvitationStudio::class)->design(app(InvitationStudio::class)->event($eventId), 'sw')['saved']);
    }

    private function appToken($user): string
    {
        return $this->postJson('https://localhost/api/v1/customer/login', ['identifier' => $user->email, 'password' => 'synthetic-pass-123', 'device_name' => 'Pixel'])
            ->assertCreated()->json('data.access_token');
    }
}
