<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\Guest;
use App\Models\QrCode;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * P4-048: manual admission (search by code or phone, then Confirm Admission) follows the same Event lifecycle and
 * scanner-authority rules as QR admission: the Event and the scanner are locked and rechecked inside the
 * admission transaction, and a missing or malformed Event never falls back to the default Event.
 */
class ScannerManualAdmitAuthorizationTest extends TestCase
{
    use RefreshDatabase;

    private const CODE = '4821';

    private const PHONE = '0712345678';

    public function test_active_assigned_event_still_admits_by_manual_search(): void
    {
        [$event, $scanner, $guest] = $this->fixture();

        $this->actingAs($scanner)->post(route('scanner.manual-admit'), $this->payload($guest))
            ->assertRedirect(route('scanner.manual-search', ['q' => self::CODE]))->assertSessionHas('success');

        $this->assertSame(1, $guest->fresh()->used_entries);
        $this->assertDatabaseHas('admissions', ['event_id' => $event->id, 'guest_id' => $guest->id, 'quantity' => 1]);
        $this->assertDatabaseCount('checkins', 1);
    }

    #[DataProvider('inactiveStatuses')]
    public function test_inactive_event_refuses_manual_admission_without_history(string $status): void
    {
        [$event, $scanner, $guest] = $this->fixture();
        $this->actingAs($scanner)->post(route('scanner.manual-admit'), $this->payload($guest))->assertRedirect();
        $event->update(['status' => $status]);
        $before = $this->snapshot();

        $this->post(route('scanner.manual-admit'), $this->payload($guest))->assertForbidden();

        $this->assertSame($before, $this->snapshot());
        $this->assertSame(1, $guest->fresh()->used_entries);
    }

    public static function inactiveStatuses(): array
    {
        return ['archived' => [Event::STATUS_ARCHIVED], 'cancelled' => [Event::STATUS_CANCELLED]];
    }

    #[DataProvider('inactiveStatuses')]
    public function test_lifecycle_is_rechecked_inside_the_admission_transaction(string $status): void
    {
        [$event, $scanner, $guest] = $this->fixture();
        $this->actingAs($scanner);
        $before = $this->snapshot();
        $changed = false;
        DB::connection()->beforeStartingTransaction(function () use ($event, $status, &$changed): void {
            if (! $changed) {
                $changed = true;
                DB::table('events')->where('id', $event->id)->update(['status' => $status]);
            }
        });

        $this->post(route('scanner.manual-admit'), $this->payload($guest))->assertForbidden();

        $this->assertTrue($changed);
        $this->assertSame($before, $this->snapshot());
    }

    public function test_event_removed_at_the_transaction_boundary_is_refused_without_admission(): void
    {
        [$event, $scanner, $guest] = $this->fixture();
        $this->actingAs($scanner);
        $changed = false;
        DB::connection()->beforeStartingTransaction(function () use ($event, &$changed): void {
            if (! $changed) {
                $changed = true;
                DB::table('events')->where('id', $event->id)->delete();
            }
        });

        $this->post(route('scanner.manual-admit'), $this->payload($guest))->assertForbidden();

        $this->assertTrue($changed);
        $this->assertDatabaseCount('admissions', 0);
        $this->assertDatabaseCount('checkins', 0);
        $this->assertDatabaseCount('scan_logs', 0);
    }

    #[DataProvider('explicitEventPointers')]
    public function test_missing_explicit_event_does_not_admit_a_default_event_guest(bool $assigned): void
    {
        [$event, $scanner, $guest] = $this->fixture();
        $missingEvent = Event::factory()->create();
        $missingId = $missingEvent->id;
        $missingEvent->delete();
        $scanner->update(['event_id' => $assigned ? $missingId : null]);
        $before = $this->snapshot();

        $this->actingAs($scanner)->withSession(['selected_event_id' => $assigned ? $event->id : $missingId])
            ->post(route('scanner.manual-admit'), $this->payload($guest) + ['event_id' => $event->id])
            ->assertForbidden();

        $this->assertSame($before, $this->snapshot());
        $this->assertSame(0, $guest->fresh()->used_entries);
    }

    public static function explicitEventPointers(): array
    {
        return ['assigned missing Event' => [true], 'selected missing Event' => [false]];
    }

    #[DataProvider('malformedSelections')]
    public function test_malformed_selected_event_is_refused_without_default_event_fallback(mixed $selection): void
    {
        [, $scanner, $guest] = $this->fixture();
        $scanner->update(['event_id' => null]);
        $before = $this->snapshot();

        $this->actingAs($scanner)->withSession(['selected_event_id' => $selection])
            ->post(route('scanner.manual-admit'), $this->payload($guest))->assertForbidden();

        $this->assertSame($before, $this->snapshot());
    }

    #[DataProvider('malformedSelections')]
    public function test_malformed_selected_event_is_refused_by_qr_admission_through_the_shared_middleware(mixed $selection): void
    {
        [, $scanner, $guest] = $this->fixture();
        $scanner->update(['event_id' => null]);
        $before = $this->snapshot();

        $this->actingAs($scanner)->withSession(['selected_event_id' => $selection])
            ->postJson(route('scanner.admit'), ['token' => $guest->qrCode->qr_token, 'entries_to_admit' => 1])
            ->assertForbidden()->assertJsonMissingPath('guest');

        $this->assertSame($before, $this->snapshot());
    }

    public static function malformedSelections(): array
    {
        return ['array' => [[1]], 'boolean' => [true], 'zero' => [0], 'non-numeric string' => ['abc']];
    }

    #[DataProvider('revocations')]
    public function test_current_scanner_authority_is_rechecked_in_the_transaction(string $change): void
    {
        [, $scanner, $guest] = $this->fixture();
        $otherEvent = Event::factory()->create();
        $this->actingAs($scanner);
        $before = $this->snapshot();
        $changed = false;
        DB::connection()->beforeStartingTransaction(function () use ($scanner, $otherEvent, $change, &$changed): void {
            if (! $changed) {
                $changed = true;
                DB::table('users')->where('id', $scanner->id)->update(match ($change) {
                    'reassigned' => ['event_id' => $otherEvent->id],
                    'unassigned' => ['event_id' => null],
                    'inactive' => ['is_active' => false],
                    'admin' => ['role' => User::ROLE_ADMIN],
                    'customer' => ['role' => User::ROLE_CUSTOMER],
                });
            }
        });

        $this->post(route('scanner.manual-admit'), $this->payload($guest))->assertForbidden();

        $this->assertTrue($changed);
        $this->assertSame($before, $this->snapshot());
    }

    public static function revocations(): array
    {
        return [
            'reassigned' => ['reassigned'], 'assignment removed' => ['unassigned'],
            'deactivated' => ['inactive'], 'role changed to admin' => ['admin'],
            'role changed to customer' => ['customer'],
        ];
    }

    public function test_reassignment_before_the_request_never_admits_the_old_events_guest(): void
    {
        [$event, $scanner, $oldGuest] = $this->fixture();
        $this->actingAs($scanner)->get(route('scanner.manual-search', ['q' => self::CODE]))
            ->assertOk()->assertSee($oldGuest->name);
        $currentEvent = Event::factory()->create();
        $currentGuest = $this->guest($currentEvent, 'Current Event Guest');
        DB::table('users')->where('id', $scanner->id)->update(['event_id' => $currentEvent->id]);
        $before = $this->snapshot();

        $response = $this->withSession(['selected_event_id' => $event->id])
            ->post(route('scanner.manual-admit'), $this->payload($oldGuest) + ['event_id' => $event->id]);

        $this->assertContains($response->status(), [302, 403]);
        if ($response->status() === 302) {
            $response->assertSessionHasErrors('entries_to_admit');
        }
        $this->assertSame($before, $this->snapshot());
        $this->assertSame(0, $oldGuest->fresh()->used_entries);
        $this->assertSame(0, $currentGuest->fresh()->used_entries);
    }

    #[DataProvider('unassignedContexts')]
    public function test_genuine_unassigned_fallback_admits_for_active_events_and_refuses_inactive_ones(bool $selected, string $status, bool $stringId = false): void
    {
        [$event, $scanner, $guest] = $this->fixture();
        if ($selected) {
            $event = Event::factory()->create();
            $guest = $this->guest($event, 'Selected Event Guest');
        }
        $scanner->update(['event_id' => null]);
        $event->update(['status' => $status]);
        $before = $this->snapshot();
        $this->actingAs($scanner);
        if ($selected) {
            $this->withSession(['selected_event_id' => $stringId ? (string) $event->id : $event->id]);
        }

        $response = $this->post(route('scanner.manual-admit'), $this->payload($guest));

        if ($status === Event::STATUS_ACTIVE) {
            $response->assertRedirect()->assertSessionHas('success');
            $this->assertSame(1, $guest->fresh()->used_entries);
            $this->assertDatabaseHas('admissions', ['event_id' => $event->id, 'guest_id' => $guest->id]);
        } else {
            $response->assertForbidden();
            $this->assertSame($before, $this->snapshot());
        }
    }

    public static function unassignedContexts(): array
    {
        return [
            'selected active numeric string' => [true, Event::STATUS_ACTIVE, true],
            'default active' => [false, Event::STATUS_ACTIVE],
            'selected archived' => [true, Event::STATUS_ARCHIVED],
            'default cancelled' => [false, Event::STATUS_CANCELLED],
        ];
    }

    private function payload(Guest $guest): array
    {
        return ['guest_id' => $guest->id, 'entries_to_admit' => 1, 'search' => self::CODE];
    }

    private function snapshot(): array
    {
        $snapshot = [];
        foreach (['guests', 'qr_codes', 'admissions', 'checkins', 'scan_logs'] as $table) {
            $snapshot[$table] = DB::table($table)->orderBy('id')->get()->map(fn ($row) => (array) $row)->all();
        }

        return $snapshot;
    }

    private function guest(Event $event, string $name): Guest
    {
        $guest = Guest::query()->create([
            'event_id' => $event->id, 'name' => $name, 'phone_number' => self::PHONE,
            'manual_code' => self::CODE, 'pass_type' => Guest::PASS_DOUBLE,
            'allowed_entries' => 2, 'used_entries' => 0,
        ]);
        QrCode::query()->create([
            'guest_id' => $guest->id, 'qr_token' => Guest::makeSecureToken(),
            'is_active' => true, 'generated_at' => now(),
        ]);

        return $guest->fresh('qrCode');
    }

    private function fixture(): array
    {
        $event = Event::defaultEvent();
        $scanner = User::factory()->create(['event_id' => $event->id, 'role' => User::ROLE_SCANNER]);

        return [$event, $scanner, $this->guest($event, 'Manual Authority Guest')];
    }
}
