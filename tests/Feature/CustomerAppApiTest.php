<?php

namespace Tests\Feature;

use App\Models\Event as WeddingEvent;
use App\Models\User;
use App\Services\DeviceTokenService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\PersonalAccessToken;
use Tests\TestCase;

/** Workflow 01 for the native Android app: same accounts, rules and services as the website. */
class CustomerAppApiTest extends TestCase
{
    use RefreshDatabase;

    private const API = 'https://localhost/api/v1/customer/';

    protected function setUp(): void
    {
        parent::setUp();
        config(['mail.default' => 'array', 'mail.driver' => null]);
        Notification::fake();
    }

    public function test_app_registration_uses_website_rules_and_the_account_signs_in_on_the_website(): void
    {
        $invalid = $this->api('POST', 'register', [
            'name' => '', 'email' => 'not-an-email', 'password' => 'short', 'device_name' => 'Pixel', 'language' => 'sw',
        ])->assertStatus(422);
        $this->assertSame(__('register.name_error', [], 'sw'), $invalid->json('errors.name.0'));
        $this->assertSame(__('register.email_error', [], 'sw'), $invalid->json('errors.email.0'));
        $this->assertSame(__('register.password_error', [], 'sw'), $invalid->json('errors.password.0'));
        $this->assertSame(__('register.terms_required', [], 'sw'), $invalid->json('errors.terms.0'));
        $this->assertDatabaseCount('users', 0);

        $created = $this->api('POST', 'register', [
            'name' => 'Amina Mushi', 'email' => ' Amina@Example.TEST ', 'password' => 'correct-horse-123',
            'terms' => true, 'design' => 'ivory-botanicals', 'device_name' => 'Pixel 9', 'language' => 'en',
        ])->assertCreated()
            ->assertJsonPath('data.user.email', 'amina@example.test')
            ->assertJsonPath('data.user.role', User::ROLE_CUSTOMER)
            ->assertJsonPath('data.user.design', 'ivory-botanicals')
            ->assertJsonPath('data.user.design_name', 'Amina & Juma')
            ->assertJsonPath('data.destination', 'events');
        $user = User::query()->sole();
        $this->assertSame('en', $user->preferred_language);
        $this->assertNotNull($user->terms_accepted_at);
        $this->assertSame(DeviceTokenService::CUSTOMER_ABILITIES, PersonalAccessToken::findToken($created->json('data.access_token'))->abilities);
        $this->assertGuest('web');

        $this->api('POST', 'register', [
            'name' => 'Again', 'email' => 'amina@example.test', 'password' => 'correct-horse-123', 'terms' => true,
            'device_name' => 'Pixel 9', 'language' => 'en',
        ])->assertStatus(422)->assertJsonPath('errors.email.0', __('register.identity_exists', [], 'en'));

        $this->freshGuards();
        $this->post(route('login.attempt'), ['identifier' => 'amina@example.test', 'password' => 'correct-horse-123'])
            ->assertRedirect(route('customer.home'));
        $this->assertAuthenticatedAs($user, 'web');
    }

    public function test_own_artwork_registration_sends_the_app_to_the_upload_destination(): void
    {
        $this->api('POST', 'register', [
            'name' => 'Own Design', 'email' => 'own@example.test', 'password' => 'correct-horse-123',
            'terms' => true, 'design' => 'own', 'device_name' => 'Pixel 9',
        ])->assertCreated()->assertJsonPath('data.destination', 'artwork')->assertJsonPath('data.user.design', null);
    }

    public function test_website_account_signs_in_through_the_app_and_keeps_the_design_hand_off(): void
    {
        $this->post(route('register.store'), [
            'name' => 'Web Customer', 'email' => 'web@example.test', 'password' => 'correct-horse-123', 'terms' => '1',
        ])->assertRedirect(route('customer.home'));
        $this->freshGuards();

        $this->api('POST', 'login', [
            'identifier' => 'web@example.test', 'password' => 'correct-horse-123', 'device_name' => 'Pixel 9', 'design' => 'sage-arch',
        ])->assertCreated()->assertJsonPath('data.user.name', 'Web Customer')
            ->assertJsonPath('data.user.design', 'sage-arch')->assertJsonPath('data.destination', 'events');
        $this->assertSame('sage-arch', User::query()->sole()->preferred_invitation_design);
    }

    public function test_bad_unknown_inactive_and_non_customer_credentials_share_one_localized_answer(): void
    {
        $customer = $this->customer();
        $expected = $this->login($customer, ['password' => 'incorrect', 'language' => 'sw'])->assertUnauthorized()->json();
        $this->assertSame(__('login.invalid_credentials', [], 'sw'), $expected['message']);
        $this->login($customer, ['identifier' => 'unknown@example.test', 'language' => 'sw'])->assertUnauthorized()->assertExactJson($expected);
        $admin = User::factory()->create();
        $scanner = User::factory()->create(['role' => User::ROLE_SCANNER, 'event_id' => WeddingEvent::factory()->create()->id]);
        foreach ([$admin, $scanner] as $other) {
            $this->login($other, ['language' => 'sw'])->assertUnauthorized()->assertExactJson($expected);
        }
        $customer->update(['is_active' => false]);
        $this->login($customer, ['language' => 'sw'])->assertUnauthorized()->assertExactJson($expected);
        $this->assertDatabaseCount('personal_access_tokens', 0);

        $missing = $this->api('POST', 'login', ['device_name' => 'Pixel', 'language' => 'en'])->assertStatus(422);
        $this->assertSame(__('login.identifier_required', [], 'en'), $missing->json('errors.identifier.0'));
        $this->assertSame(__('login.password_required', [], 'en'), $missing->json('errors.password.0'));
    }

    public function test_customer_and_device_tokens_cannot_cross_into_each_others_routes(): void
    {
        $customerToken = $this->login($this->customer())->assertCreated()->json('data.access_token');
        $this->freshGuards();
        $this->getJson('https://localhost/api/v1/auth/me', ['Authorization' => 'Bearer '.$customerToken])->assertUnauthorized();

        $admin = User::factory()->create();
        $this->freshGuards();
        $deviceToken = $this->postJson('https://localhost/api/v1/auth/login', [
            'identifier' => $admin->email, 'password' => 'password', 'device_name' => 'Gate',
        ])->assertCreated()->json('data.access_token');
        $this->bearer('GET', 'me', $deviceToken)->assertUnauthorized();
    }

    public function test_me_lists_only_events_the_customer_is_authorized_to_open(): void
    {
        $customer = $this->customer();
        $other = $this->customer(['email' => 'other@example.test']);
        foreach ([[701, $customer, 'Our Wedding'], [702, $other, 'Someone Else']] as [$workspace, $owner, $name]) {
            DB::table('workspaces')->insert(['id' => $workspace, 'name' => $name.' space', 'created_at' => now(), 'updated_at' => now()]);
            DB::table('workspace_users')->insert(['workspace_id' => $workspace, 'user_id' => $owner->id, 'role' => 'owner', 'is_active' => true]);
            WeddingEvent::factory()->create(['event_name' => $name, 'workspace_id' => $workspace, 'event_date' => '2031-02-14', 'status' => 'active']);
        }
        $token = $this->login($customer)->json('data.access_token');

        $me = $this->bearer('GET', 'me', $token)->assertOk()->assertJsonPath('data.user.email', $customer->email);
        $this->assertSame(['Our Wedding'], array_column($me->json('data.events'), 'name'));
        $this->assertSame('upcoming', $me->json('data.events.0.status'));
        $this->assertArrayNotHasKey('password', $me->json('data.user'));
    }

    public function test_deactivated_customer_and_logged_out_token_are_rejected(): void
    {
        $customer = $this->customer();
        $token = $this->login($customer)->json('data.access_token');
        $this->bearer('GET', 'me', $token)->assertOk();
        $customer->update(['is_active' => false]);
        $this->bearer('GET', 'me', $token)->assertUnauthorized();
        $customer->update(['is_active' => true]);
        $this->bearer('POST', 'logout', $token)->assertNoContent();
        $this->bearer('GET', 'me', $token)->assertUnauthorized();
        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    public function test_design_choice_and_private_artwork_upload_match_the_website(): void
    {
        $disk = Storage::fake('invitations');
        $customer = $this->customer();
        $token = $this->login($customer)->json('data.access_token');

        $this->bearer('POST', 'design', $token, ['design' => 'unknown', 'language' => 'sw'])->assertStatus(422)
            ->assertJsonPath('errors.design.0', __('landing.design_error', [], 'sw'));
        $this->bearer('POST', 'design', $token, ['design' => 'pressed-petals'])->assertOk()->assertJsonPath('data.user.design_name', 'Pendo & Jonas');

        $this->bearer('POST', 'artwork', $token, ['artwork' => UploadedFile::fake()->createWithContent('bad.php', '<?php echo 1;'), 'language' => 'en'])
            ->assertStatus(422)->assertJsonPath('errors.artwork.0', __('landing.artwork_error', [], 'en'));
        $this->bearer('POST', 'artwork', $token, ['artwork' => UploadedFile::fake()->image('card.png')])->assertOk()
            ->assertJsonPath('data.user.has_artwork', true)->assertJsonPath('data.user.design', null);
        $path = $customer->fresh()->invitation_artwork_path;
        $disk->assertExists($path);
        $this->assertStringStartsWith('account-artwork/'.$customer->id.'/', $path);
    }

    public function test_recovery_gives_website_format_feedback_then_one_uniform_answer(): void
    {
        $this->api('POST', 'forgot-password', ['identifier' => '', 'language' => 'en'])->assertStatus(422)
            ->assertJsonPath('errors.identifier.0', __('password_recovery.identifier_required', [], 'en'));
        $this->api('POST', 'forgot-password', ['identifier' => 'abc', 'language' => 'sw'])->assertStatus(422)
            ->assertJsonPath('errors.identifier.0', __('password_recovery.identifier_invalid', [], 'sw'));

        $this->customer();
        $known = $this->api('POST', 'forgot-password', ['identifier' => 'customer@example.test', 'language' => 'en'])->assertOk();
        $unknown = $this->api('POST', 'forgot-password', ['identifier' => 'nobody@example.test', 'language' => 'en'])->assertOk();
        $this->assertSame($known->json(), $unknown->json());
        $this->assertSame(__('password_recovery.accepted', [], 'en'), $known->json('message'));
    }

    public function test_app_reset_uses_website_rules_revokes_tokens_and_the_new_password_works_on_the_website(): void
    {
        $customer = $this->customer();
        $appToken = $this->login($customer)->json('data.access_token');
        $reset = Password::broker('users')->createToken($customer);

        $this->api('POST', 'reset-password/status', ['token' => $reset, 'email' => $customer->email])->assertOk()->assertJsonPath('data.valid', true);
        $this->api('POST', 'reset-password/status', ['token' => 'wrong', 'email' => $customer->email])->assertOk()->assertJsonPath('data.valid', false);

        $this->api('POST', 'reset-password', [
            'token' => $reset, 'email' => $customer->email, 'password' => 'new-password-1', 'password_confirmation' => 'different-1', 'language' => 'sw',
        ])->assertStatus(422)->assertJsonPath('errors.password.0', __('password_reset.password_mismatch', [], 'sw'));

        $this->api('POST', 'reset-password', [
            'token' => $reset, 'email' => $customer->email, 'password' => 'new-password-1', 'password_confirmation' => 'new-password-1', 'language' => 'en',
        ])->assertOk()->assertJsonPath('message', __('password_reset.success', [], 'en'));
        $this->assertTrue(Hash::check('new-password-1', $customer->fresh()->password));
        $this->bearer('GET', 'me', $appToken)->assertUnauthorized();

        $this->api('POST', 'reset-password', [
            'token' => $reset, 'email' => $customer->email, 'password' => 'another-pass-1', 'password_confirmation' => 'another-pass-1', 'language' => 'en',
        ])->assertStatus(422)->assertJsonPath('errors.link.0', 'invalid')->assertJsonPath('message', __('password_reset.invalid_heading', [], 'en'));

        $this->freshGuards();
        $this->post(route('login.attempt'), ['identifier' => $customer->email, 'password' => 'new-password-1'])->assertRedirect(route('customer.home'));
    }

    public function test_plain_http_is_refused_unless_a_local_server_opts_in(): void
    {
        $this->postJson('http://localhost/api/v1/customer/login', [])->assertStatus(426);
        config(['app.device_api_allow_local_http' => true]);
        $this->postJson('http://localhost/api/v1/customer/login', [])->assertStatus(426);

        $this->app['env'] = 'local';
        $this->postJson('http://localhost/api/v1/customer/login', [])->assertStatus(422);
        config(['app.device_api_allow_local_http' => false]);
        $this->postJson('http://localhost/api/v1/customer/login', [])->assertStatus(426);
    }

    private function customer(array $attributes = []): User
    {
        return User::factory()->create(array_replace([
            'name' => 'Customer fixture', 'email' => 'customer@example.test',
            'role' => User::ROLE_CUSTOMER, 'event_id' => null, 'is_active' => true,
        ], $attributes));
    }

    private function login(User $user, array $overrides = []): TestResponse
    {
        return $this->api('POST', 'login', array_replace([
            'identifier' => $user->email, 'password' => 'password', 'device_name' => 'Pixel 9',
        ], $overrides));
    }

    private function api(string $method, string $path, array $data = []): TestResponse
    {
        $this->freshGuards();

        return $this->json($method, self::API.$path, $data);
    }

    private function bearer(string $method, string $path, string $token, array $data = []): TestResponse
    {
        $this->freshGuards();

        return $method === 'GET'
            ? $this->getJson(self::API.$path, ['Authorization' => 'Bearer '.$token])
            : $this->post(self::API.$path, $data, ['Authorization' => 'Bearer '.$token, 'Accept' => 'application/json']);
    }

    private function freshGuards(): void
    {
        // One PHPUnit process serves several simulated requests; never reuse a cached guard.
        Auth::shouldUse('web');
        Auth::forgetGuards();
    }
}
