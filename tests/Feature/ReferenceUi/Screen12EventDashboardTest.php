<?php

namespace Tests\Feature\ReferenceUi;

use App\Models\User;
use App\Support\EventPresenter;
use App\Support\EventTypes;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** Working Flow 12 — Event Dashboard, as redesigned in Workflow 02 (workflow/02-My Events, Event Dashboard & Smart Guidance.png). */
class Screen12EventDashboardTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-11-13 09:00:00');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_authorized_customer_sees_the_dashboard_with_real_event_details(): void
    {
        $users = $this->fixture();

        $page = $this->actingAs($users['owner'])->get(route('customer.events.dashboard', ['event' => 101]));

        $page->assertOk()->assertViewIs('customer.event_dashboard')
            ->assertSee('<html lang="sw">', false)->assertSee('<p class="cx-appbar-title">Tukio</p>', false)
            ->assertSee('Neema &amp; Baraka', false)->assertSee('<span class="cx-type">Harusi</span>', false)
            ->assertSee(EventPresenter::date('2026-12-14', 'sw').' · 18:00')->assertSee('Grand Hall, Dar es Salaam')
            ->assertSee(EventTypes::cover('wedding'), false)
            ->assertSee('Wageni')->assertSee('Wanaotarajiwa kuingia')->assertSee('Wametumiwa')
            ->assertSee('Kadi ya Mwaliko')->assertSee('Tuma Mialiko')->assertSee('Mipangilio ya Tukio')
            ->assertSee('href="'.route('customer.home').'"', false)
            ->assertSee('href="'.route('customer.events.setup', ['event' => 101]).'"', false)
            ->assertSee('href="'.route('customer.events.edit', ['event' => 101]).'#delete"', false)
            ->assertHeader('Referrer-Policy', 'no-referrer');
        $this->assertStringContainsString('no-store', (string) $page->headers->get('Cache-Control'));
        $this->assertNull(session('selected_event_id'));
    }

    public function test_statistics_reflect_this_events_records_with_guests_and_entries_distinct(): void
    {
        $users = $this->fixture();
        $this->populate(101, 102);
        DB::table('users')->where('id', $users['scanner']->id)->update(['event_id' => 101]);

        $page = $this->actingAs($users['owner'])->get(route('customer.events.dashboard', ['event' => 101]));
        $summary = $page->viewData('summary');

        // 4 active guests, 7 expected entries (cancelled excluded), 2 guests reached by a delivered card.
        $this->assertSame(['guests' => 4, 'expected_entries' => 7, 'shared' => 2], $summary['stats']);
        $this->assertSame('create_invitation', $summary['next']['action']);
        $page->assertSee('Tengeneza Mwaliko')->assertSee('Una wageni 4 wanaosubiri kadi ya mwaliko.')
            ->assertSee('data-cx-next="create_invitation"', false);

        // The second event's records never leak into the first (and vice versa).
        $other = $this->actingAs($users['owner'])->get(route('customer.events.dashboard', ['event' => 102]))->viewData('summary');
        $this->assertSame(['guests' => 1, 'expected_entries' => 9, 'shared' => 0], $other['stats']);
    }

    public function test_unsupported_metrics_are_never_fabricated(): void
    {
        $users = $this->fixture();
        $this->populate(101, 102);
        // QR tickets are not delivered invitations.
        foreach (DB::table('guests')->where('event_id', 101)->pluck('id') as $guest) {
            DB::table('qr_codes')->insert(['guest_id' => $guest, 'qr_token' => hash('sha256', 'synthetic'.$guest), 'is_active' => true]);
        }

        $page = $this->actingAs($users['owner'])->get(route('customer.events.dashboard', ['event' => 101]));

        $this->assertSame(2, $page->viewData('summary')['stats']['shared']);
        // RSVP replies are not shown as dashboard figures, and a reply never counts as a share.
        $guest = DB::table('guests')->where('event_id', 101)->orderByDesc('id')->value('id');
        DB::table('guest_rsvps')->insert(['event_id' => 101, 'guest_id' => $guest, 'response' => 'attending', 'attending_count' => 1, 'invited_at' => now()]);
        $again = $this->actingAs($users['owner'])->get(route('customer.events.dashboard', ['event' => 101]));
        $this->assertSame($page->viewData('summary')['stats'], $again->viewData('summary')['stats']);
        $this->assertSame(1, substr_count($again->getContent(), 'class="cx-stats"'));
        $this->assertSame(3, substr_count($again->getContent(), 'class="cx-stat"'));
    }

    public function test_new_event_without_guests_renders_zero_states(): void
    {
        $users = $this->fixture();

        $page = $this->actingAs($users['owner'])->get(route('customer.events.dashboard', ['event' => 103, 'lang' => 'en']));

        $page->assertOk()->assertSee('<html lang="en">', false)->assertSee('Kitchen Party ya Neema')->assertSee('<span class="cx-type">Kitchen Party</span>', false)
            ->assertSee('14:30')->assertSee('Choose Invitation Design')->assertSee('Start with a beautiful card for your event.')
            ->assertSee('href="'.route('customer.events.card', ['event' => 103]).'" data-cx-next-action', false);
        $this->assertSame(['guests' => 0, 'expected_entries' => 0, 'shared' => 0], $page->viewData('summary')['stats']);
    }

    public function test_missing_optional_details_use_fallbacks(): void
    {
        $users = $this->fixture();

        $this->actingAs($users['owner'])->get(route('customer.events.dashboard', ['event' => 104]))->assertOk()
            ->assertSee('Tarehe haijawekwa')->assertSee('Mahali hapajawekwa')
            ->assertSee('class="cx-cover-icon', false)->assertDontSee('<span class="cx-type">', false);
    }

    #[DataProvider('historical')]
    public function test_historical_events_remain_viewable_read_only(string $status, string $notice): void
    {
        $users = $this->fixture();
        DB::table('events')->where('id', 101)->update(['status' => $status]);

        // Closed events stay viewable; editing is no longer offered.
        $this->actingAs($users['owner'])->get(route('customer.events.dashboard', ['event' => 101]))->assertOk()->assertSee($notice)
            ->assertSee('data-cx-next="closed"', false)->assertDontSee('cx-settings-link', false)
            ->assertDontSee('href="'.route('customer.events.edit', ['event' => 101]).'"', false);
        $this->assertSame($status, DB::table('events')->where('id', 101)->value('status'));
    }

    public static function historical(): array
    {
        return ['archived' => ['archived', 'Tukio hili limehifadhiwa.'], 'cancelled' => ['cancelled', 'Tukio hili limesitishwa.']];
    }

    #[DataProvider('deniedEvents')]
    public function test_foreign_revoked_unassigned_and_unknown_events_are_refused(string $event): void
    {
        $users = $this->fixture();
        $this->populate(201, 101);

        $response = $this->actingAs($users['owner'])->get('/customer/events/'.$event.'/dashboard');

        $response->assertNotFound()->assertDontSee('Foreign private event')->assertDontSee('Revoked event');
    }

    public static function deniedEvents(): array
    {
        return ['foreign workspace' => ['201'], 'revoked membership' => ['202'], 'noncanonical membership' => ['203'],
            'unassigned legacy' => ['204'], 'missing' => ['999999'], 'zero' => ['0'], 'leading zero' => ['0101'], 'text' => ['abc']];
    }

    public function test_revoked_membership_loses_access_and_other_roles_are_refused(): void
    {
        $users = $this->fixture();
        $this->actingAs($users['manager'])->get(route('customer.events.dashboard', ['event' => 105]))->assertOk();
        $this->actingAs($users['manager'])->get(route('customer.events.dashboard', ['event' => 101]))->assertNotFound();

        DB::table('workspace_users')->where('user_id', $users['owner']->id)->where('workspace_id', 10)->update(['is_active' => false]);
        $this->actingAs($users['owner'])->get(route('customer.events.dashboard', ['event' => 101]))->assertNotFound();

        foreach (['admin', 'scanner'] as $role) {
            $this->actingAs($users[$role])->get(route('customer.events.dashboard', ['event' => 101]))->assertForbidden();
        }
        auth()->logout();
        $this->get(route('customer.events.dashboard', ['event' => 101]))->assertRedirect(route('login'));
    }

    public function test_viewing_the_dashboard_is_read_only_and_query_count_is_constant(): void
    {
        $users = $this->fixture();
        $this->populate(101, 102);
        $count = function () use ($users): array {
            $queries = [];
            $listening = true;
            DB::listen(function (QueryExecuted $event) use (&$queries, &$listening): void {
                if ($listening) {
                    $queries[] = $event->sql;
                }
            });
            $this->actingAs($users['owner'])->get(route('customer.events.dashboard', ['event' => 101]))->assertOk();
            $listening = false;

            return $queries;
        };

        $first = $count();
        foreach ($first as $sql) {
            $this->assertDoesNotMatchRegularExpression('/^\s*(insert|update|delete|replace|create|alter|drop)\b/i', $sql);
        }
        for ($n = 0; $n < 5; $n++) {
            $this->guest(101, 'active', 1, 0);
        }
        $this->assertCount(count($first), $count());
    }

    public function test_my_events_cards_open_their_own_dashboards(): void
    {
        $users = $this->fixture();

        $html = $this->actingAs($users['owner'])->get(route('customer.home'))->assertOk()->getContent();

        foreach ([101 => 'Neema &amp; Baraka', 103 => 'Kitchen Party ya Neema'] as $id => $name) {
            $this->assertMatchesRegularExpression('#<a class="cx-card-link" href="'.preg_quote(route('customer.events.dashboard', ['event' => $id]), '#').'">'.preg_quote($name, '#').'</a>#', $html);
        }
        $this->assertStringNotContainsString('/customer/events/201/dashboard', $html);
        $this->actingAs($users['owner'])->get(route('customer.home', ['q' => 'kitchen']))->assertSee('/customer/events/103/dashboard', false)
            ->assertDontSee('/customer/events/101/dashboard', false);
    }

    public function test_setup_progress_and_dashboard_link_to_each_other(): void
    {
        $users = $this->fixture();

        $this->actingAs($users['owner'])->get(route('customer.events.setup', ['event' => 101]))
            ->assertSee('href="'.route('customer.events.dashboard', ['event' => 101]).'" data-sp-dashboard', false);
        // The checklist is a secondary action in the dashboard menu.
        $this->actingAs($users['owner'])->get(route('customer.events.dashboard', ['event' => 101]))
            ->assertSee('<a role="menuitem" href="'.route('customer.events.setup', ['event' => 101]).'">', false);
    }

    public function test_creation_still_produces_one_event_and_reaches_its_dashboard(): void
    {
        $users = $this->fixture();
        $payload = ['event_type' => 'send_off', 'event_name' => 'Send-Off ya Neema', 'event_date' => '2027-03-01', 'event_time' => '15:00',
            'venue_name' => 'Slipway', 'request_key' => (string) Str::uuid()];

        $this->actingAs($users['owner'])->post(route('customer.events.store'), $payload);
        $this->actingAs($users['owner'])->post(route('customer.events.store'), $payload);

        $id = DB::table('events')->where('event_name', 'Send-Off ya Neema')->value('id');
        $this->assertSame(1, DB::table('events')->where('event_name', 'Send-Off ya Neema')->count());
        $this->actingAs($users['owner'])->get(route('customer.events.dashboard', ['event' => $id]))->assertOk()
            ->assertSee('<span class="cx-type">Send-off</span>', false)->assertSee(' · 15:00');
    }

    public function test_pending_actions_never_link_to_admin_or_fake_pages(): void
    {
        $users = $this->fixture();

        $html = $this->actingAs($users['owner'])->get(route('customer.events.dashboard', ['event' => 101]))->getContent();

        preg_match_all('/href="([^"]+)"/', $html, $links);
        foreach ($links[1] as $href) {
            $path = (string) parse_url(html_entity_decode($href), PHP_URL_PATH);
            $this->assertTrue(in_array($path, ['/customer', '/customer/help', '/customer/profile', '/customer/events/101/dashboard', '/customer/events/101/setup', '/customer/events/101/edit',
                '/customer/events/101/template', '/customer/events/101/invitation', '/customer/events/101/card', '/customer/events/101/guests', '/customer/events/101/share',
                '/customer/events/101/share/history', '/customer/events/101/rsvp', ''], true) || str_starts_with($path, '/build/') || str_starts_with($path, '/assets/'), $href);
        }
        $this->assertStringNotContainsString('/admin/', $html);
        // No "coming soon" placeholders: every action opens a real screen.
        $this->assertStringNotContainsString('data-db-pending', $html);
        $this->assertStringNotContainsString('hivi karibuni', $html);
    }

    public function test_storage_failure_shows_a_safe_retry_state(): void
    {
        $users = $this->fixture();
        Schema::rename('guests', 'guests_unavailable');

        $this->actingAs($users['owner'])->get(route('customer.events.dashboard', ['event' => 101]))->assertStatus(500)
            ->assertSee('Baadhi ya taarifa za tukio hazikupakiwa.')->assertSee('Jaribu tena')
            ->assertDontSee('SQLSTATE')->assertDontSee('guests_unavailable');
    }

    /** Event $event: 4 active guests (allowed 1+2+2+2=7) + 1 cancelled; 2 sent cards; 3 admitted entries by 2 guests. */
    private function populate(int $event, int $other): void
    {
        $ids = [$this->guest($event, 'active', 1, 1), $this->guest($event, 'active', 2, 2), $this->guest($event, 'active', 2, 0), $this->guest($event, 'active', 2, 0)];
        $cancelled = $this->guest($event, 'cancelled', 5, 0);
        foreach ([[$ids[0], 'sent'], [$ids[0], 'sent'], [$ids[1], 'sent'], [$ids[2], 'simulated'], [$ids[3], 'failed'], [$cancelled, 'sent']] as [$guest, $status]) {
            DB::table('notification_logs')->insert(['event_id' => $event, 'guest_id' => $guest, 'channel' => 'whatsapp', 'message_type' => 'digital_card',
                'recipient_phone' => '+255710000000', 'message' => 'synthetic', 'status' => $status, 'provider' => 'synthetic']);
        }
        foreach ([[$ids[0], 1, 'admitted'], [$ids[1], 2, 'admitted'], [$ids[2], 1, 'duplicate']] as [$guest, $entries, $result]) {
            DB::table('checkins')->insert(['event_id' => $event, 'guest_id' => $guest, 'entries_added' => $entries, 'used_entries_after_scan' => $entries, 'scan_result' => $result]);
        }
        // The other event gets its own guest that must never be counted here.
        $this->guest($other, 'active', 9, 0);
    }

    private function guest(int $event, string $status, int $allowed, int $used): int
    {
        static $sequence = 0;
        $sequence++;

        return (int) DB::table('guests')->insertGetId(['event_id' => $event, 'name' => 'Synthetic guest '.$sequence, 'phone_number' => '+2557200'.str_pad((string) $sequence, 5, '0', STR_PAD_LEFT),
            'manual_code' => (string) (7000 + $sequence), 'pass_type' => 'single', 'allowed_entries' => $allowed, 'used_entries' => $used, 'status' => $status]);
    }

    private function fixture(): array
    {
        $users = [];
        foreach (['owner' => 'customer', 'manager' => 'customer', 'foreign' => 'customer', 'admin' => 'admin', 'scanner' => 'scanner'] as $key => $role) {
            $users[$key] = User::query()->create([
                'name' => ucfirst($key).' Synthetic', 'email' => $key.'@example.invalid', 'phone_number' => '+25578800005'.count($users),
                'password' => 'synthetic-pass-123', 'role' => $role, 'is_active' => true, 'preferred_language' => 'sw',
                'gate_name' => $role === 'scanner' ? 'Main Gate' : null,
            ]);
        }
        foreach ([10 => 'Owner Studio', 11 => 'Manager Desk', 13 => 'Foreign Studio', 14 => 'Revoked Studio', 15 => 'Noncanonical Studio'] as $id => $name) {
            DB::table('workspaces')->insert(['id' => $id, 'name' => $name]);
        }
        foreach ([[10, 'owner', 'owner', 1], [11, 'manager', 'manager', 1], [13, 'foreign', 'owner', 1], [14, 'owner', 'owner', 0], [15, 'owner', 'owner', 2]] as [$workspace, $user, $role, $active]) {
            DB::table('workspace_users')->insert(['workspace_id' => $workspace, 'user_id' => $users[$user]->id, 'role' => $role, 'is_active' => $active]);
        }
        foreach ([
            [101, 'Neema & Baraka', 'Grand Hall, Dar es Salaam', '2026-12-14', '18:00:00', 'wedding', 10],
            [102, 'Second Event', 'Hall B', '2026-12-20', null, null, 10],
            [103, 'Kitchen Party ya Neema', 'Masaki', '2027-01-20', '14:30:00', 'kitchen_party', 10],
            [104, 'Planning Without Details', null, null, null, null, 10],
            [105, 'Manager Party', 'Masaki', '2027-02-14', null, 'other', 11],
            [201, 'Foreign private event', 'Hidden', '2026-12-20', null, null, 13],
            [202, 'Revoked event', 'Hidden', '2026-12-20', null, null, 14],
            [203, 'Noncanonical event', 'Hidden', '2026-12-20', null, null, 15],
            [204, 'Unassigned event', 'Hidden', '2026-12-20', null, null, null],
        ] as [$id, $name, $venue, $date, $time, $type, $workspace]) {
            DB::table('events')->insert(['id' => $id, 'event_name' => $name, 'venue_name' => $venue, 'event_date' => $date, 'event_time' => $time,
                'event_type' => $type, 'status' => 'active', 'workspace_id' => $workspace]);
        }

        return $users;
    }
}
