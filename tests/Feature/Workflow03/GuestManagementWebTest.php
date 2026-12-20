<?php

namespace Tests\Feature\Workflow03;

use App\Models\Guest;
use App\Models\QrCode;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\Concerns\FakesGuestQrDisk;
use Tests\Feature\Invitations\InvitationFixtures;
use Tests\TestCase;

/**
 * Workflow 03 Independent Guest Management on the website: list, search and pass filters,
 * Add Guest, details, edit, remove and Import Guests, with no invitation design needed.
 */
class GuestManagementWebTest extends TestCase
{
    use FakesGuestQrDisk;
    use InvitationFixtures;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->fakeGuestQrDisk();
    }

    public function test_the_guest_list_is_private_to_the_event_and_shows_totals_and_rows(): void
    {
        $f = $this->invitationFixture();
        $url = route('customer.events.guests', ['event' => 101, 'lang' => 'en']);
        $this->get($url)->assertRedirect(route('login'));
        $this->actingAs($f['admin'])->get($url)->assertForbidden();
        $this->actingAs($f['foreign'])->get($url)->assertNotFound();
        $this->actingAs($f['owner'])->get(route('customer.events.guests', ['event' => 201]))->assertNotFound();

        $page = $this->actingAs($f['owner'])->get($url)->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertSee('Guests')->assertSee('Add and manage guests anytime.')
            ->assertSeeInOrder(['Asha Mrema', 'Familia ya Mzee Nuru', 'John Komba'])
            ->assertSee('+255 755 *** 251')->assertDontSee('+255755000251')
            ->assertSee(route('customer.events.guests.create', ['event' => 101]), false)
            ->assertSee(route('customer.events.guests.import', ['event' => 101]), false)
            ->assertDontSee('Foreign Guest')
            // No step counter, card status, RSVP badges or sending statistics in the list.
            ->assertDontSee('data-invitation-steps', false)->assertDontSee('cs-steps', false);
        $this->assertSame(['guests' => 3, 'expected' => 8], array_intersect_key($page->viewData('totals'), ['guests' => 0, 'expected' => 0]));
        $this->assertSame(1, $page->viewData('totals')['special']);
        $page->assertSee('data-gb-summary', false);
        // Guests without a design: the shared next action is Create Invitation.
        $this->assertSame('create_invitation', $page->viewData('next')['action']);
    }

    public function test_search_and_pass_filters(): void
    {
        $f = $this->invitationFixture();
        $owner = $this->actingAs($f['owner']);
        $names = fn (array $query) => array_column($owner->get(route('customer.events.guests', ['event' => 101] + $query))->assertOk()->viewData('rows'), 'name');

        $this->assertSame(['John Komba'], $names(['q' => 'komba']));
        $this->assertSame(['John Komba'], $names(['q' => '0755 000 251']));
        $this->assertSame(['John Komba'], $names(['q' => '255755000251']));
        $this->assertSame(['Familia ya Mzee Nuru'], $names(['pass' => 'special']));
        $this->assertSame([], $names(['q' => 'komba', 'pass' => 'single']));
        $this->assertSame(['Asha Mrema', 'Familia ya Mzee Nuru', 'John Komba'], $names(['pass' => 'nonsense']));
        $code = Guest::query()->find($f['guests']['single']->id)->manual_code;
        $this->assertSame(['Asha Mrema'], $names(['q' => $code]));
        $owner->get(route('customer.events.guests', ['event' => 101, 'q' => 'nobody', 'lang' => 'en']))->assertOk()->assertSee('No guests found');
    }

    public function test_an_event_without_guests_or_design_offers_add_and_import(): void
    {
        $f = $this->invitationFixture();
        DB::table('events')->insert(['id' => 102, 'event_name' => 'Fresh Event', 'event_date' => '2027-02-01', 'event_time' => '10:00:00', 'event_type' => 'corporate', 'status' => 'active', 'workspace_id' => 10]);
        $this->actingAs($f['owner'])->get(route('customer.events.guests', ['event' => 102, 'lang' => 'en']))->assertOk()
            ->assertSee('No guests yet')->assertSee('data-cx-state="empty"', false)
            ->assertSee(route('customer.events.guests.create', ['event' => 102]), false);
        $this->actingAs($f['owner'])->get(route('customer.events.guests.create', ['event' => 102, 'lang' => 'en']))->assertOk()
            ->assertSee('Guest details')->assertSee('Save Guest')->assertSee('Save and add another')
            ->assertSee('<option value="single" selected>', false);
    }

    public function test_adding_a_guest_issues_credentials_once_and_returns_to_the_list(): void
    {
        $f = $this->invitationFixture();
        DB::table('events')->insert(['id' => 102, 'event_name' => 'Fresh Event', 'event_date' => '2027-02-01', 'event_time' => '10:00:00', 'event_type' => 'corporate', 'status' => 'active', 'workspace_id' => 10]);
        $key = '0b9f6a42-5a1e-4c7f-9e1b-3c2d4e5f6a7b';
        $store = route('customer.events.guests.store', ['event' => 102]);

        $this->actingAs($f['owner'])->post($store, ['name' => 'Neema Paul', 'phone_number' => '0712 345 678', 'pass_type' => 'double', 'allowed_entries' => '9', 'request_key' => $key])
            ->assertRedirect(route('customer.events.guests', ['event' => 102]))->assertSessionHas('guest_notice');
        $guest = Guest::query()->where('event_id', 102)->sole();
        $this->assertSame(['+255712345678', 'double', 2, 0], [$guest->phone_number, $guest->pass_type, (int) $guest->allowed_entries, (int) $guest->used_entries]);
        $this->assertNotEmpty($guest->manual_code);
        $this->assertSame(1, QrCode::query()->where('guest_id', $guest->id)->count());

        // A double tap / resubmission with the same key does not add the guest twice.
        $this->actingAs($f['owner'])->post($store, ['name' => 'Neema Paul', 'phone_number' => '0712345678', 'pass_type' => 'double', 'request_key' => $key])->assertRedirect();
        $this->assertSame(1, Guest::query()->where('event_id', 102)->count());

        // Phone optional; Special needs 3..100 entries; Save and add another stays on the form.
        $this->actingAs($f['owner'])->post($store, ['name' => 'Familia ya Juma', 'phone_number' => '', 'pass_type' => 'special', 'allowed_entries' => '2'])
            ->assertStatus(422)->assertSee('data-gb-entries', false);
        $this->actingAs($f['owner'])->post($store, ['name' => 'Familia ya Juma', 'phone_number' => '', 'pass_type' => 'special', 'allowed_entries' => '6', 'again' => '1'])
            ->assertRedirect(route('customer.events.guests.create', ['event' => 102]));
        $this->assertSame([6, ''], [(int) Guest::query()->where('name', 'Familia ya Juma')->value('allowed_entries'), Guest::query()->where('name', 'Familia ya Juma')->value('phone_number')]);
        $this->actingAs($f['owner'])->post($store, ['name' => 'Bad Phone', 'phone_number' => '12345', 'pass_type' => 'single'])->assertStatus(422);
        $this->assertSame(2, Guest::query()->where('event_id', 102)->count());
    }

    public function test_a_shared_phone_is_a_warning_the_customer_can_confirm(): void
    {
        $f = $this->invitationFixture();
        $store = route('customer.events.guests.store', ['event' => 101, 'lang' => 'en']);
        $this->actingAs($f['owner'])->post($store, ['name' => 'Mary Komba', 'phone_number' => '+255755000251', 'pass_type' => 'single'])
            ->assertStatus(422)->assertSee('data-gb-duplicate="phone"', false)->assertSee('Save anyway');
        $this->assertSame(0, Guest::query()->where('name', 'Mary Komba')->count());
        $this->actingAs($f['owner'])->post($store, ['name' => 'Mary Komba', 'phone_number' => '+255755000251', 'pass_type' => 'single', 'allow_duplicate' => '1'])->assertRedirect();
        $this->assertSame(1, Guest::query()->where('name', 'Mary Komba')->count());
    }

    public function test_details_and_editing_keep_qr_identity_code_and_admissions(): void
    {
        $f = $this->invitationFixture();
        $guest = $f['guests']['special'];
        $token = $this->giveToken($guest);
        $guest->forceFill(['used_entries' => 3])->save();
        DB::table('admissions')->insert(['guest_id' => $guest->id, 'quantity' => 3, 'admitted_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
        DB::table('guest_rsvps')->insert(['event_id' => 101, 'guest_id' => $guest->id, 'response' => 'attending', 'attending_count' => 4, 'invited_at' => now(), 'responded_at' => now(), 'revision' => 1, 'created_at' => now(), 'updated_at' => now()]);
        $code = Guest::query()->find($guest->id)->manual_code;

        $this->actingAs($f['owner'])->get(route('customer.events.guests.show', ['event' => 101, 'guest' => $guest->id, 'lang' => 'en']))->assertOk()
            ->assertSee('+255 754 000 288')->assertSee($code)->assertSee('Entries used')->assertSee('Attending')
            ->assertSee('already been checked in', false)->assertDontSee('name="confirm"', false);
        $this->actingAs($f['owner'])->get(route('customer.events.guests.show', ['event' => 201, 'guest' => $f['foreignGuest']->id]))->assertNotFound();
        $this->actingAs($f['owner'])->get(route('customer.events.guests.show', ['event' => 101, 'guest' => $f['foreignGuest']->id]))->assertNotFound();

        $update = route('customer.events.guests.update', ['event' => 101, 'guest' => $guest->id]);
        $this->actingAs($f['owner'])->put($update, ['name' => 'Familia ya Mzee Nuru', 'phone_number' => '0754000288', 'pass_type' => 'double'])->assertStatus(422);
        $this->actingAs($f['owner'])->put($update, ['name' => 'Familia ya Bi Nuru', 'phone_number' => '0754000288', 'pass_type' => 'special', 'allowed_entries' => '7', 'q' => 'nuru', 'page' => '2'])
            ->assertRedirect(route('customer.events.guests', ['event' => 101, 'q' => 'nuru', 'page' => 2]));
        $fresh = Guest::query()->find($guest->id);
        $this->assertSame(['Familia ya Bi Nuru', 7, 3, $code], [$fresh->name, (int) $fresh->allowed_entries, (int) $fresh->used_entries, $fresh->manual_code]);
        $this->assertSame([$token], QrCode::query()->where('guest_id', $guest->id)->pluck('qr_token')->all());
        $this->assertSame(1, DB::table('admissions')->where('guest_id', $guest->id)->count());
    }

    public function test_removing_needs_confirmation_and_never_removes_an_admitted_guest(): void
    {
        $f = $this->invitationFixture();
        $single = $f['guests']['single'];
        $destroy = fn (Guest $guest) => route('customer.events.guests.destroy', ['event' => 101, 'guest' => $guest->id]);
        $this->actingAs($f['owner'])->delete($destroy($single))->assertStatus(422);
        $this->actingAs($f['foreign'])->delete($destroy($single), ['confirm' => 1])->assertNotFound();
        $this->assertNotNull(Guest::query()->find($single->id));
        $this->actingAs($f['owner'])->delete($destroy($single), ['confirm' => 1])->assertRedirect(route('customer.events.guests', ['event' => 101]))->assertSessionHas('guest_notice');
        $this->assertNull(Guest::query()->find($single->id));

        $double = $f['guests']['double'];
        $double->forceFill(['used_entries' => 1])->save();
        $this->actingAs($f['owner'])->delete($destroy($double), ['confirm' => 1])->assertStatus(409)->assertSee(__('guest_book.remove_dialog.admitted', [], 'sw'));
        $this->assertNotNull(Guest::query()->find($double->id));
    }

    public function test_csv_import_previews_imports_valid_rows_once_and_explains_the_rest(): void
    {
        $f = $this->invitationFixture();
        $csv = "name,phone_number,pass_type,allowed_entries\n"
            ."Neema Paul,0712 111 222,single,1\n"          // ready
            ."Baraka Paul,,double,2\n"                     // ready (no phone)
            ."Mary Komba,0755000251,single,1\n"            // possible: shares John Komba's phone
            ."John Komba,+255755000251,double,2\n"         // exists: same name and phone
            ."Bad Phone,12345,single,1\n"                  // invalid phone
            ."Neema Paul,0712111222,single,1\n"            // repeat of row 2
            ."Familia Kubwa,,special,7\n";                 // ready
        $preview = $this->actingAs($f['owner'])->post(route('customer.events.guests.import.preview', ['event' => 101, 'lang' => 'en']), [
            'mode' => 'file', 'file' => UploadedFile::fake()->createWithContent('guest-list.csv', $csv),
        ])->assertOk()->assertSee('Review your list')->assertSee('guest-list.csv')->assertSee('Possible duplicate')->assertSee('Row 6')
            ->assertSee('Import 3 Valid Guests')->assertSee('Also import possible duplicates');
        $data = $preview->viewData('preview');
        $this->assertSame(['rows' => 7, 'ready' => 3, 'possible' => 1, 'skipped' => 2, 'invalid' => 1], $data['counts']);
        $this->assertSame(['ready', 'ready', 'possible', 'exists', 'invalid', 'repeat', 'ready'], array_column($data['rows'], 'status'));

        $confirm = route('customer.events.guests.import.confirm', ['event' => 101]);
        $this->actingAs($f['owner'])->post($confirm, ['token' => $data['token']])->assertRedirect(route('customer.events.guests', ['event' => 101]))->assertSessionHas('guest_notice');
        $this->assertSame(6, Guest::query()->where('event_id', 101)->count());
        $this->assertSame(0, Guest::query()->where('name', 'Mary Komba')->count());
        foreach (Guest::query()->where('event_id', 101)->whereIn('name', ['Neema Paul', 'Baraka Paul', 'Familia Kubwa'])->get() as $guest) {
            $this->assertSame(1, QrCode::query()->where('guest_id', $guest->id)->count());
        }
        // The same confirmation cannot import twice.
        $this->actingAs($f['owner'])->post($confirm, ['token' => $data['token']])->assertStatus(409);
        $this->assertSame(6, Guest::query()->where('event_id', 101)->count());

        // Importing the same file again finds everyone already added; the shared phone can be chosen.
        $again = $this->actingAs($f['owner'])->post(route('customer.events.guests.import.preview', ['event' => 101]), [
            'mode' => 'file', 'file' => UploadedFile::fake()->createWithContent('guest-list.csv', $csv),
        ])->assertOk()->viewData('preview');
        $this->assertSame(0, $again['counts']['ready']);
        $this->assertSame(1, $again['counts']['possible']);
        $this->actingAs($f['owner'])->post($confirm, ['token' => $again['token'], 'include_possible' => '1'])->assertRedirect();
        $this->assertSame(1, Guest::query()->where('name', 'Mary Komba')->count());
        $this->assertSame(7, Guest::query()->where('event_id', 101)->count());
    }

    public function test_excel_and_pasted_lists_import_the_same_way(): void
    {
        $f = $this->invitationFixture();
        $sheet = new Spreadsheet;
        $sheet->getActiveSheet()->fromArray([['Name', 'Phone Number', 'Pass Type', 'Allowed Entries'], ['Rehema Nuru', 255754111288, 'Single', 1], ['Salim Kombo', '0716 000 198', 'special', 4]]);
        $path = tempnam(sys_get_temp_dir(), 'w03').'.xlsx';
        (new Xlsx($sheet))->save($path);
        $preview = $this->actingAs($f['owner'])->post(route('customer.events.guests.import.preview', ['event' => 101]), [
            'mode' => 'file', 'file' => new UploadedFile($path, 'guest-list.xlsx', null, null, true),
        ])->assertOk()->viewData('preview');
        @unlink($path);
        $this->assertSame(2, $preview['counts']['ready']);
        $this->actingAs($f['owner'])->post(route('customer.events.guests.import.confirm', ['event' => 101]), ['token' => $preview['token']])->assertRedirect();
        $this->assertSame('+255754111288', Guest::query()->where('name', 'Rehema Nuru')->value('phone_number'));

        $pasted = $this->actingAs($f['owner'])->post(route('customer.events.guests.import.preview', ['event' => 101, 'lang' => 'en']), [
            'mode' => 'paste', 'text' => "Grace Amani\nFatma Mussa, 0787 000 362, double\nRehema Nuru, 0754111288",
        ])->assertOk()->assertSee('Pasted list')->assertSee('Line 3')->viewData('preview');
        $this->assertSame(['ready', 'ready', 'exists'], array_column($pasted['rows'], 'status'));
        $this->actingAs($f['owner'])->post(route('customer.events.guests.import.confirm', ['event' => 101]), ['token' => $pasted['token']])->assertRedirect();
        $this->assertSame(['', 'single'], [Guest::query()->where('name', 'Grace Amani')->value('phone_number'), Guest::query()->where('name', 'Grace Amani')->value('pass_type')]);

        $this->actingAs($f['owner'])->post(route('customer.events.guests.import.preview', ['event' => 101, 'lang' => 'en']), ['mode' => 'file'])
            ->assertStatus(422)->assertSee('Choose a file to upload.');
        $this->actingAs($f['owner'])->post(route('customer.events.guests.import.preview', ['event' => 101]), [
            'mode' => 'file', 'file' => UploadedFile::fake()->createWithContent('guests.txt', 'name'),
        ])->assertStatus(422);
        $this->actingAs($f['owner'])->get(route('customer.events.guests.import.sample_csv', ['event' => 101]))->assertOk()
            ->assertHeader('Content-Type', 'text/csv; charset=UTF-8');
    }

    public function test_guests_change_the_dashboard_and_the_next_action(): void
    {
        $f = $this->invitationFixture();
        DB::table('events')->insert(['id' => 102, 'event_name' => 'Fresh Event', 'event_date' => '2027-02-01', 'event_time' => '10:00:00', 'event_type' => 'corporate', 'status' => 'active', 'workspace_id' => 10]);
        $dashboard = fn () => $this->actingAs($f['owner'])->get(route('customer.events.dashboard', ['event' => 102]))->assertOk();
        $this->assertSame('choose_design', $dashboard()->viewData('summary')['next']['action']);
        $dashboard()->assertSee(route('customer.events.guests', ['event' => 102]), false);

        $this->actingAs($f['owner'])->post(route('customer.events.guests.store', ['event' => 102]), ['name' => 'First Guest', 'pass_type' => 'double']);
        $summary = $dashboard()->viewData('summary');
        $this->assertSame(['guests' => 1, 'expected_entries' => 2, 'shared' => 0], $summary['stats']);
        $this->assertSame('create_invitation', $summary['next']['action']);
        $this->actingAs($f['owner'])->get(route('customer.events.guests', ['event' => 102]))->assertSee('data-cx-next-action="create_invitation"', false);
    }

    public function test_a_closed_event_is_read_only(): void
    {
        $f = $this->invitationFixture();
        DB::table('events')->where('id', 101)->update(['status' => 'archived']);
        $this->actingAs($f['owner'])->get(route('customer.events.guests', ['event' => 101, 'lang' => 'en']))->assertOk()
            ->assertDontSee('data-gb-add', false)->assertSee('This event is closed');
        $this->actingAs($f['owner'])->post(route('customer.events.guests.store', ['event' => 101]), ['name' => 'Late Guest', 'pass_type' => 'single'])->assertStatus(409);
        $this->actingAs($f['owner'])->post(route('customer.events.guests.import.preview', ['event' => 101]), ['mode' => 'paste', 'text' => 'Late Guest'])->assertStatus(409);
        $this->assertSame(0, Guest::query()->where('name', 'Late Guest')->count());
    }
}
