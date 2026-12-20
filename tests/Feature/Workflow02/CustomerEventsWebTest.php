<?php

namespace Tests\Feature\Workflow02;

use App\Models\Event;
use App\Models\User;
use App\Services\Events\CustomerEventCreation;
use App\Services\Invitations\InvitationDesign;
use App\Support\EventTypes;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** Workflow 02 website: My Events, New Event, Event Dashboard and Edit Event. */
class CustomerEventsWebTest extends TestCase
{
    use RefreshDatabase;
    use UsesCommitConnection;

    private const VALID = ['event_type' => 'wedding', 'event_name' => 'Amina & Juma', 'event_date' => '2026-12-19', 'event_time' => '17:00', 'venue_name' => 'Dar es Salaam'];

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-11-20 09:00:00');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        $this->restoreConnection();
        parent::tearDown();
    }

    public function test_guests_are_sent_to_login_and_staff_are_refused(): void
    {
        $users = $this->fixture();
        foreach ([route('customer.home'), route('customer.events.create')] as $url) {
            $this->get($url)->assertRedirect(route('login'));
        }
        foreach ([route('customer.home'), route('customer.events.create')] as $url) {
            $this->actingAs($users['admin'])->get($url)->assertForbidden();
        }
        $this->actingAs($users['admin'])->post(route('customer.events.store'), self::VALID + ['request_key' => (string) Str::uuid()])->assertForbidden();
        $this->assertSame(0, Event::query()->where('event_name', 'Amina & Juma')->count());
    }

    public function test_new_customer_sees_one_create_action_and_creates_the_first_event_in_one_form(): void
    {
        $users = $this->fixture();
        $this->useCommitConnection();
        $this->actingAs($users['new'])->get(route('customer.home', ['lang' => 'en']))->assertOk()
            ->assertSee('data-cx-state="empty"', false)->assertSee('Create Your First Event')
            ->assertSee(route('customer.events.create'), false);
        // Opening the form never provisions anything.
        $form = $this->actingAs($users['new'])->get(route('customer.events.create', ['lang' => 'en']))->assertOk()
            ->assertSee('name="request_key"', false)->assertSee('Create Event');
        foreach (EventTypes::CREATABLE as $type) {
            $form->assertSee('value="'.$type.'"', false);
        }
        $form->assertDontSee('value="other"', false)->assertDontSee('Birthday');
        $this->assertDatabaseCount('workspaces', 3);

        $key = (string) Str::uuid();
        $response = $this->actingAs($users['new'])->post(route('customer.events.store'), self::VALID + ['request_key' => $key]);
        $event = Event::query()->where('event_name', 'Amina & Juma')->sole();
        $response->assertRedirect(route('customer.events.dashboard', ['event' => $event->id]));
        $this->assertSame(['wedding', '2026-12-19', '17:00:00', 'Dar es Salaam', Event::STATUS_ACTIVE],
            [$event->event_type, $event->event_date->toDateString(), (string) $event->event_time, $event->venue_name, $event->status]);
        // A personal workspace owned by the customer was created with the event.
        $this->assertDatabaseHas('workspace_users', ['workspace_id' => $event->workspace_id, 'user_id' => $users['new']->id, 'role' => 'owner', 'is_active' => 1]);
        $this->assertSame('New Synthetic', DB::table('workspaces')->where('id', $event->workspace_id)->value('name'));

        // The repeated tap (same key) opens the same event; nothing is duplicated.
        $this->actingAs($users['new'])->post(route('customer.events.store'), self::VALID + ['request_key' => $key])
            ->assertRedirect(route('customer.events.dashboard', ['event' => $event->id]));
        $this->assertSame(1, Event::query()->where('event_name', 'Amina & Juma')->count());
        $this->assertDatabaseCount('workspaces', 4);

        $this->actingAs($users['new'])->get(route('customer.events.dashboard', ['event' => $event->id, 'lang' => 'en']))->assertOk()
            ->assertSee('Choose Invitation Design')->assertSee(route('customer.events.template', ['event' => $event->id]), false);
    }

    public function test_the_same_key_never_creates_twice_even_across_a_lost_session(): void
    {
        $users = $this->fixture();
        $key = (string) Str::uuid();
        $this->actingAs($users['single'])->post(route('customer.events.store'), self::VALID + ['request_key' => $key])->assertRedirect();
        $this->flushSession();
        $this->actingAs($users['single'])->post(route('customer.events.store'), self::VALID + ['request_key' => $key])->assertRedirect();
        $this->assertSame(1, Event::query()->where('event_name', 'Amina & Juma')->count());
        // The existing workspace was used: no personal workspace for a customer who already has one.
        $this->assertSame(10, (int) Event::query()->where('event_name', 'Amina & Juma')->value('workspace_id'));
    }

    #[DataProvider('invalidInput')]
    public function test_invalid_details_are_rejected_with_the_entered_values_kept(array $override, string $field, string $message): void
    {
        $users = $this->fixture();
        $key = (string) Str::uuid();
        $response = $this->actingAs($users['single'])->post(route('customer.events.store', ['lang' => 'en']), array_replace(self::VALID, $override) + ['request_key' => $key])
            ->assertStatus(422)->assertSee($message)->assertSee('value="'.$key.'"', false);
        foreach (array_diff_key(self::VALID, [$field => 1, 'event_type' => 1]) as $value) {
            $response->assertSee($value);
        }
        $this->assertSame(0, Event::query()->where('workspace_id', 10)->where('event_name', '!=', 'Legacy Gala')->count());
    }

    public static function invalidInput(): array
    {
        return [
            'unsupported type' => [['event_type' => 'birthday'], 'event_type', 'Choose the event type.'],
            'legacy other type' => [['event_type' => 'other'], 'event_type', 'Choose the event type.'],
            'missing name' => [['event_name' => '  '], 'event_name', 'Enter the event name.'],
            'long name' => [['event_name' => str_repeat('a', 161)], 'event_name', 'Use 1 to 160 characters'],
            'past date' => [['event_date' => '2026-11-19'], 'event_date', 'The event date cannot be in the past.'],
            'impossible date' => [['event_date' => '2026-02-30'], 'event_date', 'The date is not valid.'],
            'far date' => [['event_date' => '2037-01-01'], 'event_date', 'Choose a date within the next 10 years.'],
            'missing time' => [['event_time' => ''], 'event_time', 'Choose the start time.'],
            'bad time' => [['event_time' => '24:00'], 'event_time', 'The time is not valid.'],
            'missing location' => [['venue_name' => ''], 'venue_name', 'Enter the event location.'],
        ];
    }

    public function test_new_types_are_accepted_and_use_the_general_invitation_family(): void
    {
        $users = $this->fixture();
        foreach (['corporate', 'anniversary', 'kitchen_party', 'send_off'] as $type) {
            $this->actingAs($users['single'])->post(route('customer.events.store'), ['event_type' => $type, 'event_name' => ucfirst($type).' Day'] + self::VALID + ['request_key' => (string) Str::uuid()])
                ->assertRedirect();
            $this->assertSame($type, Event::query()->where('event_name', ucfirst($type).' Day')->value('event_type'));
        }
        $this->assertSame('other', EventTypes::invitationFamily('corporate'));
        $this->assertSame('celebration_confetti', InvitationDesign::defaultTemplate('anniversary'));
    }

    public function test_forged_ownership_fields_and_foreign_workspaces_are_ignored(): void
    {
        $users = $this->fixture();
        $this->actingAs($users['single'])->post(route('customer.events.store'), self::VALID + [
            'request_key' => (string) Str::uuid(), 'workspace_id' => '13', 'status' => 'archived', 'creation_key' => 'x', 'id' => 999,
        ])->assertRedirect();
        $event = Event::query()->where('event_name', 'Amina & Juma')->sole();
        $this->assertSame([10, Event::STATUS_ACTIVE], [(int) $event->workspace_id, $event->status]);
        $this->assertNotSame(999, $event->id);
    }

    public function test_multi_workspace_customer_chooses_an_authorized_workspace(): void
    {
        $users = $this->fixture();
        $this->actingAs($users['multi'])->get(route('customer.events.create'))->assertOk()->assertSee('name="workspace_id"', false);
        $this->actingAs($users['multi'])->post(route('customer.events.store'), self::VALID + ['request_key' => (string) Str::uuid(), 'workspace_id' => '12'])->assertRedirect();
        $this->assertSame(12, (int) Event::query()->where('event_name', 'Amina & Juma')->value('workspace_id'));
    }

    public function test_deactivated_account_cannot_create(): void
    {
        $users = $this->fixture();
        $users['single']->forceFill(['is_active' => false])->save();
        $this->actingAs($users['single'])->post(route('customer.events.store'), self::VALID + ['request_key' => (string) Str::uuid()]);
        $this->assertSame(0, Event::query()->where('event_name', 'Amina & Juma')->count());
    }

    public function test_earlier_two_step_addresses_lead_to_the_single_form(): void
    {
        $users = $this->fixture();
        $this->actingAs($users['single'])->post(route('customer.events.type'), ['event_type' => 'send_off'])
            ->assertRedirect(route('customer.events.create', ['type' => 'send_off']));
        $this->actingAs($users['single'])->get(route('customer.events.details'))->assertRedirect(route('customer.events.create'));
        $this->actingAs($users['single'])->get(route('customer.events.create', ['type' => 'send_off']))->assertOk()
            ->assertSee('<option value="send_off" selected', false);
    }

    public function test_my_events_lists_authorized_events_with_search_filters_and_whole_card_links(): void
    {
        $users = $this->fixture();
        $foreign = DB::table('events')->insertGetId(['event_name' => 'Foreign Party', 'venue_name' => 'Mwanza', 'event_date' => '2026-12-01', 'status' => 'active', 'workspace_id' => 13, 'event_type' => 'wedding']);
        $past = DB::table('events')->insertGetId(['event_name' => 'Old Kitchen Party', 'venue_name' => 'Moshi', 'event_date' => '2026-01-10', 'status' => 'active', 'workspace_id' => 10, 'event_type' => 'kitchen_party']);
        $soon = DB::table('events')->insertGetId(['event_name' => 'Board Dinner', 'venue_name' => 'Arusha', 'event_date' => '2026-12-01', 'event_time' => '19:00:00', 'status' => 'active', 'workspace_id' => 10, 'event_type' => 'corporate']);

        $page = $this->actingAs($users['single'])->get(route('customer.home', ['lang' => 'en']))->assertOk()
            ->assertSee('Board Dinner')->assertSee('Corporate Event')->assertSee('Old Kitchen Party')->assertSee('Legacy Gala')
            ->assertDontSee('Foreign Party')
            ->assertSee(route('customer.events.dashboard', ['event' => $soon]), false)
            ->assertSee('Design not started');
        $page->assertHeader('Cache-Control', 'no-store, private');

        $upcoming = $this->actingAs($users['single'])->get(route('customer.home', ['status' => 'upcoming']))->assertOk();
        $upcoming->assertSee('Board Dinner')->assertDontSee('Old Kitchen Party');
        $this->actingAs($users['single'])->get(route('customer.home', ['status' => 'past']))->assertOk()
            ->assertSee('Old Kitchen Party')->assertDontSee('Board Dinner');
        $this->actingAs($users['single'])->get(route('customer.home', ['q' => 'moshi']))->assertOk()
            ->assertSee('Old Kitchen Party')->assertDontSee('Board Dinner');
        $this->actingAs($users['single'])->get(route('customer.home', ['q' => 'foreign']))->assertOk()
            ->assertSee('data-cx-state="no-results"', false);
        $this->actingAs($users['single'])->get(route('customer.events.dashboard', ['event' => $foreign]))->assertNotFound();
    }

    public function test_kiswahili_is_the_default_and_english_can_be_chosen(): void
    {
        $users = $this->fixture();
        $this->actingAs($users['single'])->get(route('customer.home'))->assertOk()->assertSee('Matukio Yangu')->assertSee('Tukio Jipya');
        $this->actingAs($users['single'])->get(route('customer.home', ['lang' => 'en']))->assertOk()->assertSee('My Events')->assertSee('New Event');
        $this->actingAs($users['single'])->get(route('customer.events.create'))->assertOk()->assertSee('New Event');
    }

    public function test_edit_uses_the_same_rules_keeps_a_past_saved_date_and_updates_the_type(): void
    {
        $users = $this->fixture();
        $id = DB::table('events')->insertGetId(['event_name' => 'Kept', 'venue_name' => 'Tanga', 'event_date' => '2026-11-01', 'event_time' => '10:00:00', 'status' => 'active', 'workspace_id' => 10, 'event_type' => 'other']);

        $this->actingAs($users['single'])->get(route('customer.events.edit', ['event' => $id, 'lang' => 'en']))->assertOk()
            ->assertSee('Edit Event')->assertSee('value="2026-11-01"', false)->assertSee('<option value="other" selected', false);
        // The saved past date and the earlier "other" type may stay unchanged.
        $this->actingAs($users['single'])->put(route('customer.events.update', ['event' => $id]), ['event_type' => 'other', 'event_name' => 'Kept Again', 'event_date' => '2026-11-01', 'event_time' => '11:30', 'venue_name' => 'Tanga', 'support_phone' => ''])
            ->assertRedirect(route('customer.events.dashboard', ['event' => $id]));
        $this->assertSame(['Kept Again', '11:30:00'], [(string) DB::table('events')->where('id', $id)->value('event_name'), (string) DB::table('events')->where('id', $id)->value('event_time')]);

        $this->actingAs($users['single'])->put(route('customer.events.update', ['event' => $id]), ['event_type' => 'anniversary', 'event_name' => 'Kept Again', 'event_date' => '2026-11-02', 'event_time' => '11:30', 'venue_name' => 'Tanga', 'support_phone' => ''])
            ->assertStatus(422);
        $this->actingAs($users['single'])->put(route('customer.events.update', ['event' => $id]), ['event_type' => 'anniversary', 'event_name' => 'Kept Again', 'event_date' => '2026-12-02', 'event_time' => '11:30', 'venue_name' => 'Tanga', 'support_phone' => '0712 345 678'])
            ->assertRedirect();
        $this->assertSame(['anniversary', '+255712345678'], [DB::table('events')->where('id', $id)->value('event_type'), DB::table('events')->where('id', $id)->value('support_phone')]);
    }

    public function test_the_derived_workspace_key_is_stable_and_well_formed(): void
    {
        $key = (string) Str::uuid();
        $this->assertSame(CustomerEventCreation::derivedKey('workspace', $key), CustomerEventCreation::derivedKey('workspace', $key));
        $this->assertMatchesRegularExpression(CustomerEventCreation::KEY_PATTERN, CustomerEventCreation::derivedKey('workspace', $key));
        $this->assertNotSame(CustomerEventCreation::derivedKey('workspace', $key), CustomerEventCreation::derivedKey('workspace', (string) Str::uuid()));
    }

    private function fixture(): array
    {
        $users = [];
        foreach (['single' => 'customer', 'multi' => 'customer', 'new' => 'customer', 'foreign' => 'customer', 'admin' => 'admin'] as $key => $role) {
            $users[$key] = User::query()->create([
                'name' => ucfirst($key).' Synthetic', 'email' => $key.'@example.invalid', 'phone_number' => '+25578800003'.count($users),
                'password' => 'synthetic-pass-123', 'role' => $role, 'is_active' => true, 'preferred_language' => 'sw',
            ]);
        }
        foreach ([10 => 'Single Studio', 12 => 'Multi Beta', 13 => 'Foreign Studio'] as $id => $name) {
            DB::table('workspaces')->insert(['id' => $id, 'name' => $name]);
        }
        foreach ([[10, 'single', 'owner'], [10, 'multi', 'manager'], [12, 'multi', 'owner'], [13, 'foreign', 'owner']] as [$workspace, $user, $role]) {
            DB::table('workspace_users')->insert(['workspace_id' => $workspace, 'user_id' => $users[$user]->id, 'role' => $role, 'is_active' => true]);
        }
        DB::table('events')->insert(['event_name' => 'Legacy Gala', 'venue_name' => 'Old Hall', 'event_date' => '2026-12-20', 'status' => 'active', 'workspace_id' => 10]);
        DB::table('events')->where('event_name', 'Default Wedding Event')->delete();

        return $users;
    }
}
