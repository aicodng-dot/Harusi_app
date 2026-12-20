<?php

namespace Tests\Feature;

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
 * Workflow 03 guest entry: one simple Add Guest form, and Import Guests from an Excel/CSV
 * file or a pasted list through the same preview. Every path ends in CustomerGuests::create(),
 * so the guests and credentials are identical.
 */
class CustomerGuestEntryTest extends TestCase
{
    use FakesGuestQrDisk;
    use InvitationFixtures;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->fakeGuestQrDisk();
    }

    private function eventGuests(int $event = 101): array
    {
        return Guest::query()->where('event_id', $event)->orderBy('id')->get(['name', 'phone_number', 'pass_type', 'allowed_entries'])->map(fn ($g) => $g->only(['name', 'phone_number', 'pass_type', 'allowed_entries']))->all();
    }

    public function test_add_page_is_one_simple_form_only_for_the_event_owner(): void
    {
        $f = $this->invitationFixture();
        $this->get(route('customer.events.guests.create', ['event' => 101]))->assertRedirect(route('login'));
        $this->actingAs($f['admin'])->get(route('customer.events.guests.create', ['event' => 101]))->assertForbidden();
        $this->actingAs($f['foreign'])->get(route('customer.events.guests.create', ['event' => 101]))->assertNotFound();
        $this->actingAs($f['owner'])->get(route('customer.events.guests.create', ['event' => 101, 'lang' => 'en']))->assertOk()
            ->assertSee('name="name"', false)->assertSee('name="phone_number"', false)->assertSee('name="pass_type"', false)
            ->assertSee('Save Guest')->assertSee('Save and add another')
            // No mandatory invitation steps around adding a guest.
            ->assertDontSee('class="cs-tabs"', false)->assertDontSee('invitation_steps', false);
        $this->actingAs($f['owner'])->get(route('customer.events.guests.import', ['event' => 101, 'lang' => 'en']))->assertOk()
            ->assertSee('Select File')->assertSee('Paste a list')->assertSee(route('customer.events.guests.import.sample', ['event' => 101]), false);
    }

    public function test_a_hundred_pasted_names_are_previewed_then_saved_with_credentials(): void
    {
        $f = $this->invitationFixture();
        $names = array_map(fn (int $i) => 'Mgeni Namba '.$this->word($i), range(1, 100));
        $preview = $this->actingAs($f['owner'])->post(route('customer.events.guests.import.preview', ['event' => 101]), ['mode' => 'paste', 'text' => implode("\n", $names)]);
        $preview->assertOk();
        $this->assertSame(100, $preview->viewData('preview')['counts']['ready']);
        $this->assertSame(3, Guest::query()->where('event_id', 101)->count(), 'nothing is saved by the preview');

        $this->actingAs($f['owner'])->post(route('customer.events.guests.import.confirm', ['event' => 101]), ['token' => $preview->viewData('preview')['token']])
            ->assertRedirect(route('customer.events.guests', ['event' => 101]))->assertSessionHas('guest_notice');

        $created = Guest::query()->where('event_id', 101)->whereIn('name', $names)->get();
        $this->assertCount(100, $created);
        $this->assertTrue($created->every(fn (Guest $g) => $g->phone_number === '' && $g->pass_type === Guest::PASS_SINGLE && (int) $g->allowed_entries === 1 && $g->manual_code !== null));
        $this->assertSame(100, QrCode::query()->whereIn('guest_id', $created->pluck('id'))->where('is_active', true)->count(), 'every guest gets an admission credential');
        $details = json_decode((string) DB::table('invitation_activity')->where('action', 'guests_imported')->value('details'), true);
        $this->assertSame([100, 'paste'], [$details['guests'], $details['source']]);
    }

    public function test_structured_paste_and_excel_produce_the_same_guests(): void
    {
        $f = $this->invitationFixture();
        $preview = $this->actingAs($f['owner'])->post(route('customer.events.guests.import.preview', ['event' => 101]), [
            'mode' => 'paste', 'text' => "John Michael, 0712345678, VIP, 2\nMary Joseph | 0755555555 | Regular | 1\nPeter James\t0788888888\tFamily\t4",
        ])->assertOk()->viewData('preview');
        $this->assertSame(['double', 'single', 'special'], array_column($preview['rows'], 'pass_type'));
        $this->actingAs($f['owner'])->post(route('customer.events.guests.import.confirm', ['event' => 101]), ['token' => $preview['token']])->assertRedirect();
        $pasted = array_slice($this->eventGuests(), 3);

        // The same guests in a spreadsheet with everyday column names go to a fresh event.
        DB::table('events')->insert(['id' => 102, 'event_name' => 'Second Event', 'venue_name' => 'Hall', 'event_date' => '2026-12-20', 'event_time' => '18:00:00', 'event_type' => 'wedding', 'status' => 'active', 'workspace_id' => 10]);
        $sheet = new Spreadsheet;
        $sheet->getActiveSheet()->fromArray([['Full Name', 'Mobile', 'Type', 'People'], ['John Michael', 255712345678, 'double', 2], ['Mary Joseph', '0755555555', 'single', 1], ['Peter James', '0788888888', 'special', 4]]);
        $path = tempnam(sys_get_temp_dir(), 'gx').'.xlsx';
        (new Xlsx($sheet))->save($path);
        $file = $this->actingAs($f['owner'])->post(route('customer.events.guests.import.preview', ['event' => 102]), ['mode' => 'file', 'file' => new UploadedFile($path, 'guests.xlsx', null, null, true)]);
        $file->assertOk();
        $this->actingAs($f['owner'])->post(route('customer.events.guests.import.confirm', ['event' => 102]), ['token' => $file->viewData('preview')['token']])->assertRedirect();
        @unlink($path);

        $this->assertSame($pasted, $this->eventGuests(102));
        $this->assertSame([['John Michael', '+255712345678', 'double', 2], ['Mary Joseph', '+255755555555', 'single', 1], ['Peter James', '+255788888888', 'special', 4]],
            array_map(fn ($g) => array_values($g), $pasted));
    }

    public function test_csv_with_only_a_name_column_imports_and_defaults_the_pass(): void
    {
        $f = $this->invitationFixture();
        $csv = UploadedFile::fake()->createWithContent('list.csv', "Jina\nAmina Salum\nBaraka Mushi\n");
        $preview = $this->actingAs($f['owner'])->post(route('customer.events.guests.import.preview', ['event' => 101]), ['mode' => 'file', 'file' => $csv])->assertOk()
            ->assertSee(trans_choice('guest_book.import_page.confirm', 2, ['count' => 2], 'sw'));
        $this->actingAs($f['owner'])->post(route('customer.events.guests.import.confirm', ['event' => 101]), ['token' => $preview->viewData('preview')['token']])->assertRedirect();
        $this->assertSame([['Amina Salum', '', 'single', 1], ['Baraka Mushi', '', 'single', 1]], array_map('array_values', array_slice($this->eventGuests(), 3)));
    }

    public function test_invalid_rows_never_block_the_valid_ones_and_are_explained(): void
    {
        $f = $this->invitationFixture();
        $csv = UploadedFile::fake()->createWithContent('list.csv', "name,phone_number,pass_type,allowed_entries
Good Guest,,single,1
Bad Phone,12345,single,1
Big Family,,special,500
");
        $preview = $this->actingAs($f['owner'])->post(route('customer.events.guests.import.preview', ['event' => 101, 'lang' => 'en']), ['mode' => 'file', 'file' => $csv])
            ->assertOk()->assertSee('Rows to correct')->assertSee('Invalid phone number')->assertSee('Entries do not match the pass')->assertSee('Row 3');
        $this->assertSame(['ready', 'invalid', 'invalid'], array_column($preview->viewData('preview')['rows'], 'status'));
        $this->actingAs($f['owner'])->post(route('customer.events.guests.import.confirm', ['event' => 101]), ['token' => $preview->viewData('preview')['token']])
            ->assertRedirect()->assertSessionHas('guest_notice', fn ($n) => str_contains($n, '1') && str_contains($n, '2'));
        $this->assertSame([['Good Guest', '', 'single', 1]], array_map('array_values', array_slice($this->eventGuests(), 3)));
    }

    public function test_duplicates_in_the_event_and_in_the_list_are_not_imported_by_default(): void
    {
        $f = $this->invitationFixture();
        $text = implode("\n", [
            'asha  MREMA',              // name already in the event: possible duplicate
            'New Person, 0755000251',   // phone already in the event: possible duplicate (families share phones)
            'Neema',
            'neema',                    // the same guest repeated in the list
            'Zawadi',                   // two guests without phone are not duplicates
        ]);
        $preview = $this->actingAs($f['owner'])->post(route('customer.events.guests.import.preview', ['event' => 101, 'lang' => 'sw']), ['mode' => 'paste', 'text' => $text])
            ->assertOk()->assertSee(__('guest_book.import_page.reasons.name', [], 'sw'))->assertSee(__('guest_book.import_page.reasons.phone', [], 'sw'))
            ->assertSee(__('guest_book.import_page.reasons.repeat', [], 'sw'))->viewData('preview');
        $this->assertSame(['possible', 'possible', 'ready', 'repeat', 'ready'], array_column($preview['rows'], 'status'));
        $this->actingAs($f['owner'])->post(route('customer.events.guests.import.confirm', ['event' => 101]), ['token' => $preview['token']])
            ->assertRedirect()->assertSessionHas('guest_notice', fn ($n) => str_contains($n, '3'));
        $this->assertSame(['Neema', 'Zawadi'], array_column(array_slice($this->eventGuests(), 3), 'name'));
    }

    public function test_another_customer_cannot_preview_import_or_add_guests_to_the_event(): void
    {
        $f = $this->invitationFixture();
        $this->actingAs($f['foreign'])->post(route('customer.events.guests.import.preview', ['event' => 101]), ['mode' => 'paste', 'text' => 'Intruder'])->assertNotFound();
        $this->actingAs($f['foreign'])->post(route('customer.events.guests.store', ['event' => 101]), ['name' => 'Intruder', 'pass_type' => 'single'])->assertNotFound();
        $this->actingAs($f['owner'])->post(route('customer.events.guests.store', ['event' => 201]), ['name' => 'Intruder', 'pass_type' => 'single'])->assertNotFound();
        // A preview token belongs to the customer and event that made it.
        $token = $this->actingAs($f['owner'])->post(route('customer.events.guests.import.preview', ['event' => 101]), ['mode' => 'paste', 'text' => 'Intruder'])->viewData('preview')['token'];
        $this->actingAs($f['foreign'])->post(route('customer.events.guests.import.confirm', ['event' => 201]), ['token' => $token])->assertStatus(409);
        $this->assertSame(0, Guest::query()->where('name', 'Intruder')->count());
    }

    public function test_csv_template_and_help_page_and_overview(): void
    {
        $f = $this->invitationFixture();
        $csv = $this->actingAs($f['owner'])->get(route('customer.events.guests.import.sample_csv', ['event' => 101]))->assertOk();
        $this->assertStringContainsString('name,phone_number,pass_type,allowed_entries', $csv->getContent());
        $this->actingAs($f['foreign'])->get(route('customer.events.guests.import.sample_csv', ['event' => 101]))->assertNotFound();

        $this->actingAs($f['owner'])->get(route('customer.help', ['lang' => 'en']))->assertOk()->assertSee('Help &amp; Support', false);
        $this->actingAs($f['admin'])->get(route('customer.help'))->assertForbidden();

        // Workflow 02: My Events cards open the dashboard, whose stats count only this event's guests:
        // 3 guests (1 + 2 + 5 people); the foreign event is not counted.
        $this->actingAs($f['owner'])->get(route('customer.home', ['lang' => 'en']))->assertOk()
            ->assertSee(route('customer.events.dashboard', ['event' => 101]), false);
        $this->actingAs($f['owner'])->get(route('customer.events.dashboard', ['event' => 101, 'lang' => 'en']))->assertOk()
            ->assertViewHas('summary', fn ($summary) => $summary['stats']['guests'] === 3 && $summary['stats']['expected_entries'] === 8);
    }

    private function word(int $i): string
    {
        // Distinct names without digits: digits would be read as a count or a phone.
        $letters = range('a', 'z');

        return ucfirst($letters[intdiv($i, 26) % 26].$letters[$i % 26].'ra');
    }
}
