<?php

namespace Tests\Feature\Workflow03;

use App\Models\Guest;
use App\Models\QrCode;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\FakesGuestQrDisk;
use Tests\Feature\Invitations\InvitationFixtures;
use Tests\TestCase;

/** Workflow 03 Android API: the same guests, rules and authorization as the website. */
class GuestManagementApiTest extends TestCase
{
    use FakesGuestQrDisk;
    use InvitationFixtures;
    use RefreshDatabase;

    private const API = 'https://localhost/api/v1/customer/';

    protected function setUp(): void
    {
        parent::setUp();
        $this->fakeGuestQrDisk();
    }

    public function test_guests_need_a_customer_token_and_the_event_membership(): void
    {
        $f = $this->invitationFixture();
        $this->getJson(self::API.'events/101/guests')->assertUnauthorized();
        $foreign = $this->token('foreign@example.invalid');
        $this->bearer('GET', 'events/101/guests', $foreign)->assertNotFound();
        $this->bearer('POST', 'events/101/guests', $foreign, ['name' => 'Intruder', 'pass_type' => 'single'])->assertNotFound();
        $this->bearer('GET', 'events/101/guests/'.$f['guests']['single']->id, $foreign)->assertNotFound();
        $this->bearer('POST', 'events/101/guests/import/preview', $foreign, ['mode' => 'paste', 'text' => 'Intruder'])->assertNotFound();
        $owner = $this->token('owner@example.invalid');
        $this->bearer('GET', 'events/101/guests/'.$f['foreignGuest']->id, $owner)->assertNotFound();
        $this->assertSame(0, Guest::query()->where('name', 'Intruder')->count());
    }

    public function test_list_search_filters_and_totals_match_the_website(): void
    {
        $this->invitationFixture();
        $token = $this->token('owner@example.invalid');
        $list = $this->bearer('GET', 'events/101/guests', $token, ['language' => 'en'])->assertOk()
            ->assertJsonPath('data.totals.guests', 3)->assertJsonPath('data.totals.expected', 8)->assertJsonPath('data.totals.special', 1)
            ->assertJsonPath('data.can_edit', true)->assertJsonPath('data.next.action', 'create_invitation')
            ->assertJsonPath('data.guests.1.name', 'Familia ya Mzee Nuru')->assertJsonPath('data.guests.1.initials', 'FN')
            ->assertJsonPath('data.guests.1.entries_label', '5 entries')->assertJsonPath('data.guests.2.phone_masked', '+255 755 *** 251');
        $this->assertSame(['Asha Mrema', 'Familia ya Mzee Nuru', 'John Komba'], array_column($list->json('data.guests'), 'name'));
        $this->assertSame(['John Komba'], array_column($this->bearer('GET', 'events/101/guests?q=0755000251', $token)->json('data.guests'), 'name'));
        $this->assertSame(['Asha Mrema'], array_column($this->bearer('GET', 'events/101/guests?pass=single', $token)->json('data.guests'), 'name'));
        $this->bearer('GET', 'events/101/guests?q=zzz', $token)->assertOk()->assertJsonPath('data.total', 0);
    }

    public function test_adding_from_the_app_is_safe_to_retry_and_appears_on_the_website(): void
    {
        $f = $this->invitationFixture();
        $token = $this->token('owner@example.invalid');
        $key = '7c1e1f9e-2b55-4a40-8d0b-6c3f2f4b9a11';
        $created = $this->bearer('POST', 'events/101/guests', $token, ['name' => 'Fatma Mussa', 'phone_number' => '0787 000 362', 'pass_type' => 'single', 'request_key' => $key, 'language' => 'en'])
            ->assertCreated()->assertJsonPath('message', 'Fatma Mussa was added.')->assertJsonPath('data.guest.phone', '+255787000362')
            ->assertJsonPath('data.totals.guests', 4)->assertJsonPath('data.totals.expected', 9);
        $id = $created->json('data.guest.id');
        $this->assertSame(1, QrCode::query()->where('guest_id', $id)->count());
        // The answer was lost and the app retries: same guest, nothing doubled.
        $this->bearer('POST', 'events/101/guests', $token, ['name' => 'Fatma Mussa', 'phone_number' => '0787000362', 'pass_type' => 'single', 'request_key' => $key])
            ->assertOk()->assertJsonPath('data.guest.id', $id)->assertJsonPath('data.replayed', true);
        $this->assertSame(1, Guest::query()->where('name', 'Fatma Mussa')->count());

        $this->freshGuards();
        $this->actingAs($f['owner'])->get(route('customer.events.guests', ['event' => 101]))->assertOk()->assertSee('Fatma Mussa');
        $this->assertSame(4, $this->actingAs($f['owner'])->get(route('customer.events.dashboard', ['event' => 101]))->viewData('summary')['stats']['guests']);
    }

    public function test_validation_duplicates_and_special_entries(): void
    {
        $this->invitationFixture();
        $token = $this->token('owner@example.invalid');
        $this->bearer('POST', 'events/101/guests', $token, ['name' => '', 'phone_number' => '123', 'pass_type' => 'special', 'allowed_entries' => 1, 'language' => 'en'])
            ->assertStatus(422)->assertJsonValidationErrors(['name', 'phone_number', 'allowed_entries']);
        $this->bearer('POST', 'events/101/guests', $token, ['name' => 'Mary Komba', 'phone_number' => '+255755000251', 'pass_type' => 'single'])
            ->assertStatus(409)->assertJsonPath('errors.duplicate.0', 'phone');
        $this->bearer('POST', 'events/101/guests', $token, ['name' => 'Mary Komba', 'phone_number' => '+255755000251', 'pass_type' => 'single', 'allow_duplicate' => true])->assertCreated();
        $this->bearer('POST', 'events/101/guests', $token, ['name' => 'Kikundi', 'pass_type' => 'special', 'allowed_entries' => 12])->assertCreated()
            ->assertJsonPath('data.guest.allowed_entries', 12)->assertJsonPath('data.guest.phone', null);
    }

    public function test_details_edit_and_remove_keep_the_admission_rules(): void
    {
        $f = $this->invitationFixture();
        $token = $this->token('owner@example.invalid');
        $guest = $f['guests']['double'];
        $qr = $this->giveToken($guest);
        $code = Guest::query()->find($guest->id)->manual_code;

        $this->bearer('GET', 'events/101/guests/'.$guest->id, $token, ['language' => 'en'])->assertOk()
            ->assertJsonPath('data.guest.manual_code', $code)->assertJsonPath('data.guest.qr_active', true)
            ->assertJsonPath('data.guest.phone_display', '+255 755 000 251')->assertJsonPath('data.guest.admission.used', 0)
            ->assertJsonPath('data.guest.removable', true)->assertJsonPath('data.guest.rsvp', null)->assertJsonPath('data.can_edit', true);

        $this->bearer('PUT', 'events/101/guests/'.$guest->id, $token, ['name' => 'John & Mary Komba', 'phone_number' => '0755000251', 'pass_type' => 'special', 'allowed_entries' => 4])
            ->assertOk()->assertJsonPath('data.guest.name', 'John & Mary Komba')->assertJsonPath('data.totals.expected', 10);
        $this->assertSame([$qr], QrCode::query()->where('guest_id', $guest->id)->pluck('qr_token')->all());
        $this->assertSame($code, Guest::query()->find($guest->id)->manual_code);

        Guest::query()->whereKey($guest->id)->update(['used_entries' => 3]);
        $this->bearer('PUT', 'events/101/guests/'.$guest->id, $token, ['name' => 'John & Mary Komba', 'pass_type' => 'double'])->assertStatus(422)->assertJsonValidationErrors(['allowed_entries']);
        $this->bearer('DELETE', 'events/101/guests/'.$guest->id, $token, ['confirm' => true])->assertStatus(409);
        $this->assertNotNull(Guest::query()->find($guest->id));

        $single = $f['guests']['single'];
        $this->bearer('DELETE', 'events/101/guests/'.$single->id, $token)->assertStatus(422);
        $this->bearer('DELETE', 'events/101/guests/'.$single->id, $token, ['confirm' => true, 'language' => 'en'])->assertOk()->assertJsonPath('message', 'Asha Mrema was removed.');
        $this->assertNull(Guest::query()->find($single->id));
    }

    public function test_an_accepted_shared_phone_is_not_asked_again_and_history_has_labels(): void
    {
        $f = $this->invitationFixture();
        $token = $this->token('owner@example.invalid');
        // A family member sharing John Komba's phone, saved with "Save anyway".
        $mary = $this->bearer('POST', 'events/101/guests', $token, ['name' => 'Mary Komba', 'phone_number' => '0755000251', 'pass_type' => 'single', 'allow_duplicate' => true])
            ->assertCreated()->json('data.guest.id');
        // Changing only the pass keeps the same name and phone: no new warning.
        $this->bearer('PUT', 'events/101/guests/'.$mary, $token, ['name' => 'Mary Komba', 'phone_number' => '+255755000251', 'pass_type' => 'double'])
            ->assertOk()->assertJsonPath('data.guest.pass_type', 'double');
        // A new name with the shared phone is a new possible duplicate.
        $this->bearer('PUT', 'events/101/guests/'.$mary, $token, ['name' => 'Mariam Komba', 'phone_number' => '0755000251', 'pass_type' => 'double'])
            ->assertStatus(409)->assertJsonPath('errors.duplicate.0', 'phone');

        $guest = $f['guests']['double'];
        DB::table('admissions')->insert(['guest_id' => $guest->id, 'quantity' => 2, 'admitted_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
        $this->bearer('GET', 'events/101/guests/'.$guest->id, $token, ['language' => 'sw'])->assertOk()
            ->assertJsonPath('data.guest.admission.history.0.entries', 2)
            ->assertJsonPath('data.guest.admission.history.0.entries_label', trans_choice('guest_book.details.history_entries', 2, ['count' => 2], 'sw'))
            ->assertJsonPath('data.guest.removable', false);
    }

    public function test_import_from_the_app_previews_and_imports_once(): void
    {
        $f = $this->invitationFixture();
        $token = $this->token('owner@example.invalid');
        $csv = "name,phone_number,pass_type,allowed_entries\nNeema Paul,0712111222,single,1\nMary Komba,0755000251,single,1\nBad Phone,123,single,1\n";
        $this->freshGuards();
        $preview = $this->call('POST', self::API.'events/101/guests/import/preview', ['language' => 'en'], [], ['file' => UploadedFile::fake()->createWithContent('guests.csv', $csv)],
            ['HTTP_AUTHORIZATION' => 'Bearer '.$token, 'HTTP_ACCEPT' => 'application/json'])->assertOk()
            ->assertJsonPath('data.counts.rows', 3)->assertJsonPath('data.counts.ready', 1)->assertJsonPath('data.counts.review', 2)
            ->assertJsonPath('data.labels.confirm', 'Import 1 Valid Guest')->assertJsonPath('data.labels.confirm_with_possible', 'Import 2 Valid Guests')
            ->assertJsonPath('data.rows.0.title', 'Row 3 · Possible duplicate')->assertJsonPath('data.rows.1.status', 'invalid');
        $tokenValue = $preview->json('data.token');
        $this->bearer('POST', 'events/101/guests/import/confirm', $token, ['token' => $tokenValue, 'language' => 'en'])->assertOk()
            ->assertJsonPath('data.created', 1)->assertJsonPath('data.totals.guests', 4);
        $this->bearer('POST', 'events/101/guests/import/confirm', $token, ['token' => $tokenValue])->assertStatus(409);
        $this->assertSame(4, Guest::query()->where('event_id', 101)->count());

        // A pasted list from the app.
        $paste = $this->bearer('POST', 'events/101/guests/import/preview', $token, ['mode' => 'paste', 'text' => "Grace Amani\nNeema Paul, 0712111222", 'language' => 'en'])->assertOk()
            ->assertJsonPath('data.counts.ready', 1)->assertJsonPath('data.rows.0.title', 'Line 2 · Already added');
        $this->bearer('POST', 'events/101/guests/import/confirm', $token, ['token' => $paste->json('data.token')])->assertOk();
        $this->bearer('POST', 'events/101/guests/import/preview', $token, ['mode' => 'paste', 'text' => ''])->assertStatus(422);

        // Another customer's token for the same preview is refused.
        $other = $this->bearer('POST', 'events/101/guests/import/preview', $token, ['mode' => 'paste', 'text' => 'Late Guest'])->json('data.token');
        $foreign = $this->token('foreign@example.invalid');
        $this->bearer('POST', 'events/101/guests/import/confirm', $foreign, ['token' => $other])->assertNotFound();

        $this->bearer('GET', 'events/101/guests/import/sample', $token)->assertOk()->assertJsonPath('data.filename', 'guest-import-template.csv');
        $this->assertStringContainsString('name,phone_number,pass_type,allowed_entries', $this->bearer('GET', 'events/101/guests/import/sample', $token)->json('data.content'));
        $this->assertSame(0, Guest::query()->where('name', 'Late Guest')->count());
    }

    public function test_website_changes_reach_the_app(): void
    {
        $f = $this->invitationFixture();
        $this->actingAs($f['owner'])->post(route('customer.events.guests.store', ['event' => 101]), ['name' => 'Web Guest', 'pass_type' => 'double']);
        $this->freshGuards();
        $token = $this->token('owner@example.invalid');
        $list = $this->bearer('GET', 'events/101/guests', $token)->assertOk()->assertJsonPath('data.totals.guests', 4)->assertJsonPath('data.totals.expected', 10);
        $this->assertContains('Web Guest', array_column($list->json('data.guests'), 'name'));
        $this->bearer('GET', 'events/101', $token)->assertOk()->assertJsonPath('data.event.stats.guests', 4)
            ->assertJsonPath('data.event.links.guests', route('customer.events.guests', ['event' => 101]));
    }

    private function token(string $email): string
    {
        $this->freshGuards();

        return $this->postJson(self::API.'login', ['identifier' => $email, 'password' => 'synthetic-pass-123', 'device_name' => 'Pixel'])->assertCreated()->json('data.access_token');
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
