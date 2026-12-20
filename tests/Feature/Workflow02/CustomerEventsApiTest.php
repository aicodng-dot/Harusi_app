<?php

namespace Tests\Feature\Workflow02;

use App\Models\Event;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** Workflow 02 Android API: same events, rules and authorization as the website. */
class CustomerEventsApiTest extends TestCase
{
    use RefreshDatabase;
    use UsesCommitConnection;

    private const API = 'https://localhost/api/v1/customer/';

    private const VALID = ['event_type' => 'send_off', 'event_name' => 'Grace & Daniel', 'event_date' => '2027-01-10', 'event_time' => '15:30', 'venue_name' => 'Arusha'];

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

    public function test_events_need_a_customer_app_token(): void
    {
        $users = $this->fixture();
        $this->getJson(self::API.'events')->assertUnauthorized();
        $admin = User::factory()->create();
        $device = $this->postJson('https://localhost/api/v1/auth/login', ['identifier' => $admin->email, 'password' => 'password', 'device_name' => 'Gate'])->json('data.access_token');
        $this->call('GET', self::API.'events', [], [], [], ['HTTP_AUTHORIZATION' => 'Bearer '.$device, 'HTTP_ACCEPT' => 'application/json'])->assertUnauthorized();
        $this->bearer('GET', 'events', $this->token($users['single']))->assertOk();
    }

    public function test_an_event_created_in_the_app_opens_its_dashboard_and_appears_on_the_website(): void
    {
        $users = $this->fixture();
        $token = $this->token($users['single']);
        $key = (string) Str::uuid();

        $created = $this->bearer('POST', 'events', $token, self::VALID + ['request_key' => $key, 'language' => 'en'])->assertCreated()
            ->assertJsonPath('data.event.name', 'Grace & Daniel')->assertJsonPath('data.event.type_label', 'Send-off')
            ->assertJsonPath('data.event.date', '2027-01-10')->assertJsonPath('data.event.time', '15:30')
            ->assertJsonPath('data.event.next.action', 'choose_design')->assertJsonPath('data.event.stats', ['guests' => 0, 'expected_entries' => 0, 'shared' => 0])
            ->assertJsonPath('data.event.can_edit', true);
        $id = $created->json('data.event.id');
        // Retrying with the same key (lost response) returns the same event.
        $this->bearer('POST', 'events', $token, self::VALID + ['request_key' => $key])->assertOk()->assertJsonPath('data.event.id', $id)->assertJsonPath('data.created', false);
        $this->assertSame(1, Event::query()->where('event_name', 'Grace & Daniel')->count());

        $this->freshGuards();
        $this->actingAs($users['single'])->get(route('customer.home', ['lang' => 'en']))->assertOk()->assertSee('Grace &amp; Daniel', false);
        $this->actingAs($users['single'])->get(route('customer.events.dashboard', ['event' => $id, 'lang' => 'en']))->assertOk()->assertSee('Choose Invitation Design');
    }

    public function test_a_customer_without_a_workspace_creates_the_first_event_from_the_app(): void
    {
        $users = $this->fixture();
        $new = User::query()->create(['name' => 'Fresh Customer', 'email' => 'fresh@example.invalid', 'password' => 'synthetic-pass-123', 'role' => 'customer', 'is_active' => true]);
        $this->useCommitConnection();
        $token = $this->token($new);
        $this->bearer('GET', 'events', $token)->assertOk()->assertJsonPath('data.total', 0);

        $id = $this->bearer('POST', 'events', $token, self::VALID + ['request_key' => (string) Str::uuid()])->assertCreated()->json('data.event.id');
        $workspace = (int) DB::table('events')->where('id', $id)->value('workspace_id');
        $this->assertDatabaseHas('workspace_users', ['workspace_id' => $workspace, 'user_id' => $new->id, 'role' => 'owner', 'is_active' => 1]);
        $this->assertSame(['Grace & Daniel'], array_column($this->bearer('GET', 'events', $token)->json('data.events'), 'name'));
        // Nobody else sees it.
        $this->assertSame(['Legacy Gala'], array_column($this->bearer('GET', 'events', $this->token($users['single']))->json('data.events'), 'name'));
    }

    public function test_a_website_event_and_its_changes_appear_in_the_app(): void
    {
        $users = $this->fixture();
        $this->actingAs($users['single'])->post(route('customer.events.store'), ['event_type' => 'wedding', 'event_name' => 'Web Wedding', 'event_date' => '2026-12-19', 'event_time' => '17:00', 'venue_name' => 'Dar es Salaam', 'request_key' => (string) Str::uuid()]);
        $id = (int) Event::query()->where('event_name', 'Web Wedding')->value('id');
        Auth::guard('web')->logout();
        $token = $this->token($users['single']);

        $list = $this->bearer('GET', 'events?language=sw', $token)->assertOk();
        $this->assertContains('Web Wedding', array_column($list->json('data.events'), 'name'));
        $this->assertSame(['all' => 2, 'upcoming' => 2, 'past' => 0], $list->json('data.counts'));

        $this->bearer('PUT', 'events/'.$id, $token, ['event_type' => 'anniversary', 'event_name' => 'Silver Anniversary', 'event_date' => '2026-12-20', 'event_time' => '18:00', 'venue_name' => 'Zanzibar'])
            ->assertOk()->assertJsonPath('data.event.name', 'Silver Anniversary')->assertJsonPath('data.event.type', 'anniversary');
        $this->freshGuards();
        $this->actingAs($users['single'])->get(route('customer.events.dashboard', ['event' => $id, 'lang' => 'en']))->assertOk()->assertSee('Silver Anniversary')->assertSee('Zanzibar')->assertSee('Anniversary');
    }

    public function test_list_search_filters_and_pagination(): void
    {
        $users = $this->fixture();
        foreach (range(1, 12) as $n) {
            DB::table('events')->insert(['event_name' => "Party {$n}", 'venue_name' => 'Mbeya', 'event_date' => sprintf('2027-02-%02d', $n), 'status' => 'active', 'workspace_id' => 10, 'event_type' => 'kitchen_party']);
        }
        DB::table('events')->insert(['event_name' => 'Old One', 'venue_name' => 'Moshi', 'event_date' => '2026-01-01', 'status' => 'active', 'workspace_id' => 10, 'event_type' => 'wedding']);
        $token = $this->token($users['single']);

        $first = $this->bearer('GET', 'events', $token)->assertOk();
        $this->assertSame([10, 1, 2, 14], [count($first->json('data.events')), $first->json('data.page'), $first->json('data.last_page'), $first->json('data.total')]);
        $this->assertSame('Legacy Gala', $first->json('data.events.0.name'));
        $second = $this->bearer('GET', 'events?page=2', $token)->assertOk();
        $this->assertSame('Old One', $second->json('data.events.3.name'));
        $this->assertTrue($second->json('data.events.3.past'));

        $this->assertSame(['Old One'], array_column($this->bearer('GET', 'events?status=past', $token)->json('data.events'), 'name'));
        $this->assertSame(['Party 11'], array_column($this->bearer('GET', 'events?q=party%2011', $token)->json('data.events'), 'name'));
        $this->assertSame([], $this->bearer('GET', 'events?q=foreign', $token)->json('data.events'));
    }

    public function test_validation_matches_the_website_and_a_request_key_is_required(): void
    {
        $users = $this->fixture();
        $token = $this->token($users['single']);
        $this->bearer('POST', 'events', $token, self::VALID)->assertStatus(422)->assertJsonValidationErrors('request_key');
        $bad = $this->bearer('POST', 'events', $token, ['event_type' => 'birthday', 'event_name' => '', 'event_date' => '2026-11-01', 'event_time' => '7pm', 'venue_name' => '', 'request_key' => (string) Str::uuid(), 'language' => 'sw'])
            ->assertStatus(422);
        $this->assertSame([
            'event_type' => ['Chagua aina ya tukio.'],
            'event_name' => ['Weka jina la tukio.'],
            'event_date' => ['Tarehe ya tukio haiwezi kuwa imepita.'],
            'event_time' => ['Muda si sahihi. Chagua tena.'],
            'venue_name' => ['Weka mahali pa tukio.'],
        ], $bad->json('errors'));
        $this->assertSame(1, Event::query()->where('workspace_id', 10)->count());
    }

    public function test_foreign_unknown_and_closed_events_are_protected(): void
    {
        $users = $this->fixture();
        $token = $this->token($users['single']);
        $foreign = DB::table('events')->insertGetId(['event_name' => 'Foreign', 'venue_name' => 'X', 'event_date' => '2026-12-01', 'status' => 'active', 'workspace_id' => 13, 'event_type' => 'wedding']);
        foreach (['GET', 'PUT', 'DELETE'] as $method) {
            $this->bearer($method, 'events/'.$foreign, $token, self::VALID + ['confirm_name' => 'Foreign'])->assertNotFound();
        }
        $this->bearer('GET', 'events/999999', $token)->assertNotFound();
        $this->assertDatabaseHas('events', ['id' => $foreign, 'event_name' => 'Foreign']);

        $closed = DB::table('events')->insertGetId(['event_name' => 'Closed', 'venue_name' => 'X', 'event_date' => '2026-12-01', 'status' => 'archived', 'workspace_id' => 10, 'event_type' => 'wedding']);
        $this->bearer('GET', 'events/'.$closed.'?language=en', $token)->assertOk()->assertJsonPath('data.event.next.action', 'closed')->assertJsonPath('data.event.can_edit', false);
        $this->bearer('PUT', 'events/'.$closed, $token, self::VALID)->assertStatus(409);
    }

    public function test_delete_requires_the_typed_name_and_owner_permission(): void
    {
        $users = $this->fixture();
        $id = DB::table('events')->insertGetId(['event_name' => 'To Remove', 'venue_name' => 'X', 'event_date' => '2026-12-01', 'status' => 'active', 'workspace_id' => 10, 'event_type' => 'wedding']);
        // A manager may view and edit but not delete.
        $manager = $this->token($users['manager']);
        $this->bearer('GET', 'events/'.$id, $manager)->assertOk()->assertJsonPath('data.event.can_delete', false);
        $this->bearer('DELETE', 'events/'.$id, $manager, ['confirm_name' => 'To Remove'])->assertNotFound();

        $owner = $this->token($users['single']);
        $this->bearer('DELETE', 'events/'.$id, $owner, ['confirm_name' => 'Wrong'])->assertStatus(422)->assertJsonValidationErrors('confirm_name');
        $this->bearer('DELETE', 'events/'.$id, $owner, ['confirm_name' => 'to remove', 'language' => 'en'])->assertOk()->assertJsonPath('message', 'The event "To Remove" has been deleted.');
        $this->assertDatabaseMissing('events', ['id' => $id]);
    }

    private function fixture(): array
    {
        $users = [];
        foreach (['single' => 'customer', 'manager' => 'customer', 'foreign' => 'customer'] as $key => $role) {
            $users[$key] = User::query()->create([
                'name' => ucfirst($key).' Synthetic', 'email' => $key.'@example.invalid', 'phone_number' => '+25578800009'.count($users),
                'password' => 'synthetic-pass-123', 'role' => $role, 'is_active' => true, 'preferred_language' => 'en',
            ]);
        }
        foreach ([10 => 'Single Studio', 13 => 'Foreign Studio'] as $id => $name) {
            DB::table('workspaces')->insert(['id' => $id, 'name' => $name]);
        }
        foreach ([[10, 'single', 'owner'], [10, 'manager', 'manager'], [13, 'foreign', 'owner']] as [$workspace, $user, $role]) {
            DB::table('workspace_users')->insert(['workspace_id' => $workspace, 'user_id' => $users[$user]->id, 'role' => $role, 'is_active' => true]);
        }
        DB::table('events')->insert(['event_name' => 'Legacy Gala', 'venue_name' => 'Old Hall', 'event_date' => '2026-12-20', 'status' => 'active', 'workspace_id' => 10]);

        return $users;
    }

    private function token(User $user): string
    {
        $this->freshGuards();

        return $this->postJson(self::API.'login', ['identifier' => $user->email, 'password' => 'synthetic-pass-123', 'device_name' => 'Pixel'])->assertCreated()->json('data.access_token');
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
