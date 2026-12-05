<?php

namespace Tests\Feature\ReferenceUi;

use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class Screen03RegistrationScreenTest extends TestCase
{
    use RefreshDatabase;

    public function test_registration_renders_the_essential_fields_in_swahili_by_default(): void
    {
        $this->get(route('register'))
            ->assertOk()
            ->assertViewIs('landing.register')
            ->assertViewHas('language', 'sw')
            ->assertSee('<html lang="sw">', false)
            ->assertSeeInOrder(['Jisajili Akaunti Mpya', 'Jina Kamili', 'Barua Pepe', 'Nenosiri', 'Nakubaliana na', 'Sheria na Masharti'])
            ->assertSee('name="_token"', false)
            ->assertSee('autocomplete="new-password"', false)
            ->assertSee('data-panel-password', false)
            ->assertDontSee('name="phone_number"', false)
            ->assertDontSee('name="password_confirmation"', false)
            ->assertDontSee('name="preferred_language"', false)
            ->assertDontSee('name="role"', false);
    }

    public function test_english_selection_translates_the_form_and_preserves_the_design(): void
    {
        $this->get(route('register', ['lang' => 'en', 'design' => 'ivory-botanicals']))
            ->assertOk()
            ->assertSessionHas('login_language', 'en')
            ->assertSee('<html lang="en">', false)
            ->assertSeeInOrder(['Create a New Account', 'Amina & Juma', 'Full Name', 'Email Address', 'Password', 'At least 8 characters.'])
            ->assertSee('name="design" value="ivory-botanicals"', false)
            ->assertSee('lang=sw&amp;design=ivory-botanicals', false)
            ->assertSee('href="'.e(route('login', ['design' => 'ivory-botanicals', 'lang' => 'en'])).'"', false);
        $this->get(route('register'))->assertViewHas('language', 'en');
        $this->from(route('register'))->post(route('register.store'), [])
            ->assertSessionHasErrors(['name' => __('register.name_error', [], 'en')]);
    }

    public function test_valid_registration_creates_exactly_one_customer_and_follows_the_approved_redirect(): void
    {
        $workspaces = DB::table('workspaces')->count();

        $this->post(route('register.store'), $this->profile() + [
            'role' => User::ROLE_ADMIN,
            'is_platform_admin' => '1',
            'workspace_id' => 7,
            'event_id' => 9,
        ])
            ->assertRedirect(route('customer.home'));

        $user = User::query()->sole();
        $this->assertSame('Neema Kweka', $user->name);
        $this->assertSame('neema@example.invalid', $user->email);
        $this->assertSame('+255788000001', $user->phone_number);
        $this->assertNotSame('correct-horse-123', $user->password);
        $this->assertTrue(Hash::check('correct-horse-123', $user->password));
        $this->assertSame(User::ROLE_CUSTOMER, $user->role);
        $this->assertFalse((bool) $user->is_platform_admin);
        $this->assertNull($user->event_id);
        $this->assertTrue((bool) $user->is_active);
        // Approved contract: registration provisions no workspace; the customer creates one later.
        $this->assertSame($workspaces, DB::table('workspaces')->count());
        $this->assertDatabaseCount('workspace_users', 0);
        $this->assertAuthenticatedAs($user);
        $this->get(route('customer.home'))->assertOk();
        $this->get(route('admin.dashboard'))->assertForbidden();
    }

    #[DataProvider('equivalentPhones')]
    public function test_equivalent_tanzanian_phone_formats_resolve_to_one_canonical_identity(string $first, string $second): void
    {
        $this->post(route('register.store'), $this->profile(['phone_number' => $first]))->assertRedirect(route('customer.home'));
        $this->post(route('logout'))->assertRedirect(route('login'));
        $this->assertSame('+255788000001', User::query()->sole()->phone_number);

        $this->from(route('register'))
            ->post(route('register.store'), $this->profile(['phone_number' => $second, 'email' => 'other@example.invalid']))
            ->assertRedirect(route('register'))
            ->assertSessionHasErrors(['phone_number' => __('register.identity_exists', [], 'sw')]);
        $this->assertDatabaseCount('users', 1);
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function equivalentPhones(): array
    {
        return [
            'local then international' => ['0788000001', '+255788000001'],
            'country code then local' => ['255788000001', '0788 000 001'],
            'international then country code' => ['+255788000001', '255788000001'],
        ];
    }

    public function test_duplicate_email_is_refused_with_the_safe_generic_message(): void
    {
        User::factory()->create(['email' => 'NEEMA@example.invalid']);

        $this->from(route('register'))->post(route('register.store'), $this->profile())
            ->assertRedirect(route('register'))
            ->assertSessionHasErrors(['email' => __('register.identity_exists', [], 'sw')]);
        $this->assertDatabaseCount('users', 1);
    }

    public function test_legacy_password_mismatch_is_refused_and_shown_beside_the_password(): void
    {
        $response = $this->followingRedirects()
            ->from(route('register'))
            ->post(route('register.store'), $this->profile(['password_confirmation' => 'different-horse-123']))
            ->assertOk()
            ->assertDontSee('correct-horse-123')
            ->assertSee('value="Neema Kweka"', false);

        $response->assertSee(__('register.password_mismatch', [], 'sw'))->assertSee('id="register-password-error"', false);

        $this->assertDatabaseCount('users', 0);
    }

    public function test_missing_required_fields_and_terms_are_refused_with_field_level_errors(): void
    {
        $this->from(route('register'))->post(route('register.store'), [])
            ->assertRedirect(route('register'))
            ->assertSessionHasErrors(['name', 'email', 'password', 'terms']);

        $this->from(route('register'))->post(route('register.store'), $this->profile(['terms' => null]))
            ->assertSessionHasErrors(['terms' => __('register.terms_required', [], 'sw')]);

        $this->followingRedirects()->from(route('register'))->post(route('register.store'), $this->profile(['terms' => null]))
            ->assertSee('id="register-terms-error" role="alert"', false)
            ->assertSee(e(__('register.terms_required', [], 'sw')), false)
            ->assertSee('aria-invalid="true" aria-describedby="register-terms-error"', false);

        $this->assertDatabaseCount('users', 0);
    }

    public function test_preferred_language_is_saved_from_the_form(): void
    {
        $this->post(route('register.store'), $this->profile(['preferred_language' => 'en']))->assertRedirect(route('customer.home'));

        $this->assertSame('en', User::query()->sole()->preferred_language);
    }

    public function test_repeated_submission_creates_only_one_account(): void
    {
        $this->post(route('register.store'), $this->profile())->assertRedirect(route('customer.home'));
        $this->from(route('register'))->post(route('register.store'), $this->profile())
            ->assertRedirect(route('login'));

        $this->assertDatabaseCount('users', 1);
    }

    public function test_unexpected_storage_failure_is_reported_safely_and_can_be_retried(): void
    {
        User::creating(function (): void {
            throw new QueryException('sqlite', 'insert into "users" ("secret_column") values (?)', ['x'], new \RuntimeException('disk I/O error'));
        });

        $this->followingRedirects()
            ->from(route('register'))
            ->post(route('register.store'), $this->profile())
            ->assertOk()
            ->assertSee(e(__('register.unexpected_error', [], 'sw')), false)
            ->assertDontSee('secret_column')
            ->assertDontSee('disk I/O error')
            ->assertSee('value="neema@example.invalid"', false);

        $this->assertDatabaseCount('users', 0);
        User::flushEventListeners();

        $this->post(route('register.store'), $this->profile())->assertRedirect(route('customer.home'));
        $this->assertDatabaseCount('users', 1);
    }

    #[DataProvider('authenticatedRoles')]
    public function test_authenticated_users_are_redirected_away_from_registration(string $role, string $destination): void
    {
        $user = User::factory()->create(['role' => $role]);

        $this->actingAs($user)->get(route('register'))->assertRedirect(route('login'));
        $this->get(route('login'))->assertRedirect(route($destination));
        $this->post(route('register.store'), $this->profile())->assertRedirect(route('login'));
        $this->assertDatabaseCount('users', 1);
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function authenticatedRoles(): array
    {
        return [
            'customer' => [User::ROLE_CUSTOMER, 'customer.home'],
            'administrator' => [User::ROLE_ADMIN, 'admin.dashboard'],
            'scanner' => [User::ROLE_SCANNER, 'scanner.dashboard'],
        ];
    }

    private function profile(array $changes = []): array
    {
        return array_replace([
            'name' => 'Neema Kweka',
            'phone_number' => '0788000001',
            'email' => 'neema@example.invalid',
            'password' => 'correct-horse-123',
            'password_confirmation' => 'correct-horse-123',
            'preferred_language' => 'sw',
            'terms' => '1',
        ], $changes);
    }
}
