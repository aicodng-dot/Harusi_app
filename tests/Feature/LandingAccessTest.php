<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\LandingDesigns;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class LandingAccessTest extends TestCase
{
    use RefreshDatabase;

    public function test_public_gallery_can_be_browsed_without_an_account(): void
    {
        $carousel = $this->get(route('landing', ['lang' => 'en']))
            ->assertOk()
            ->assertSee('Create Beautiful')
            ->assertSee('Use This Design')
            ->assertSee('Amina & Juma');
        $grid = $this->get(route('landing', ['all' => 1, 'lang' => 'sw']))
            ->assertOk()
            ->assertSee('Tazama Leila');
        $this->assertCount(27, LandingDesigns::CARDS);
        foreach (LandingDesigns::CARDS as $slug => [, $name, $width, $height]) {
            $carousel->assertSee('data-preview="'.$slug.'"', false);
            $grid->assertSee('data-preview="'.$slug.'"', false);
            [$actualWidth, $actualHeight] = getimagesize(public_path('assets/workflow-01/'.$slug.'.webp'));
            $this->assertSame([$width, $height], [$actualWidth, $actualHeight], $name);
            [$thumbWidth, $thumbHeight] = getimagesize(public_path('assets/workflow-01/'.$slug.'-thumb.webp'));
            $this->assertEqualsWithDelta($height / $width * $thumbWidth, $thumbHeight, 1, $name);
        }
        $this->assertGuest();
    }

    public function test_a_customer_can_choose_a_design_from_the_end_of_the_catalogue(): void
    {
        $customer = User::factory()->create(['role' => User::ROLE_CUSTOMER]);
        $this->actingAs($customer)->post(route('customer.artwork.select'), ['design' => 'pressed-petals'])
            ->assertRedirect(route('customer.home'));
        $this->assertSame('pressed-petals', $customer->fresh()->preferred_invitation_design);
        $this->get(route('customer.home'))->assertOk()->assertSee('Pendo & Jonas');
    }

    public function test_registration_persists_the_chosen_design_and_authenticates_the_customer(): void
    {
        $this->get(route('register', ['design' => 'ivory-botanicals', 'lang' => 'en']))
            ->assertSee('name="design" value="ivory-botanicals"', false);

        $this->post(route('register.store'), [
            'name' => 'Amina Mushi',
            'email' => 'amina@example.test',
            'password' => 'correct-horse-123',
            'terms' => '1',
            'design' => 'ivory-botanicals',
        ])->assertRedirect(route('customer.home'));

        $user = User::query()->sole();
        $this->assertAuthenticatedAs($user);
        $this->assertSame('en', $user->preferred_language);
        $this->assertSame('ivory-botanicals', $user->preferred_invitation_design);
        $this->assertNotNull($user->terms_accepted_at);
        $this->assertNull($user->phone_number);
        $this->get(route('customer.home'))->assertOk()->assertSee('Amina & Juma');
    }

    public function test_registration_rejects_an_unrecognized_design(): void
    {
        $this->from(route('register'))->post(route('register.store'), [
            'name' => 'Amina Mushi',
            'email' => 'amina@example.test',
            'password' => 'correct-horse-123',
            'terms' => '1',
            'design' => '../artwork',
        ])->assertSessionHasErrors('design');

        $this->assertDatabaseCount('users', 0);
    }

    public function test_guest_upload_destination_is_preserved_and_artwork_is_private(): void
    {
        $disk = Storage::fake('invitations');
        $this->get(route('customer.artwork'))->assertRedirect(route('login'));

        $this->post(route('register.store'), [
            'name' => 'Amina Mushi',
            'email' => 'amina@example.test',
            'password' => 'correct-horse-123',
            'terms' => '1',
            'design' => 'own',
        ])->assertRedirect(route('customer.artwork'));

        $this->post(route('customer.artwork.store'), [
            'artwork' => UploadedFile::fake()->image('invitation.png'),
        ])->assertRedirect(route('customer.artwork'))->assertSessionHas('artwork_saved');

        $user = User::query()->sole();
        $first = $user->invitation_artwork_path;
        $disk->assertExists($first);
        $this->get('/storage/'.$first)->assertForbidden();

        $this->from(route('customer.artwork'))->post(route('customer.artwork.store'), [
            'artwork' => UploadedFile::fake()->createWithContent('invalid.php', '<?php echo 1;'),
        ])->assertSessionHasErrors('artwork');
        $disk->assertExists($first);

        $this->post(route('customer.artwork.store'), [
            'artwork' => UploadedFile::fake()->image('new-card.png'),
        ])->assertRedirect(route('customer.artwork'));
        $disk->assertMissing($first);
        $disk->assertExists($user->fresh()->invitation_artwork_path);

        $this->post(route('logout'))->assertRedirect(route('login'));
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $this->actingAs($admin)->get(route('customer.artwork'))->assertForbidden();
    }
}
