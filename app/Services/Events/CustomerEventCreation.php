<?php

namespace App\Services\Events;

use App\Models\User;
use App\Services\Tenancy\CustomerEventCreationException;
use App\Services\Tenancy\CustomerEventCreator;
use App\Services\Tenancy\WorkspaceAccess;
use App\Services\Tenancy\WorkspaceProvisioner;
use App\Services\Tenancy\WorkspaceProvisioningException;
use Illuminate\Database\Connection;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Workflow 02 "Create Event", shared by the website and the Android app.
 *
 * A customer without a workspace gets a personal one with their first event, so
 * creating an event is one short form. Both steps reuse the existing idempotent
 * services: a repeated or concurrent submission with the same request key resolves
 * to the same workspace and the same event.
 */
class CustomerEventCreation
{
    public const KEY_PATTERN = '/\A[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}\z/';

    public function __construct(
        private readonly WorkspaceAccess $access,
        private readonly WorkspaceProvisioner $provisioner,
        private readonly CustomerEventCreator $creator,
    ) {}

    /** Workspaces where this customer may create events (active owner/manager). */
    public function eligibleWorkspaces(Connection $connection, User $user): Collection
    {
        $rows = $connection->table('workspaces as w')->useWritePdo()
            ->join('workspace_users as m', 'm.workspace_id', '=', 'w.id')
            ->join('users as u', 'u.id', '=', 'm.user_id')
            ->where('u.id', $user->getKey())->where('u.role', User::ROLE_CUSTOMER)->where('u.is_active', true)
            ->where('m.user_id', $user->getKey())->where('m.is_active', true)->whereIn('m.role', ['owner', 'manager'])
            ->orderBy('w.name')->orderBy('w.id')
            ->limit(50)
            ->get(['w.id', 'w.name']);

        return $rows->map(fn (object $row) => (object) ['id' => (int) $row->id, 'name' => (string) $row->name])
            ->filter(fn (object $row) => $this->access->allows($connection, (int) $user->getKey(), $row->id, 'event.create'))
            ->values();
    }

    /**
     * @param  array{event_type: string, event_name: string, event_date: string, event_time: string, venue_name: string}  $details  validated by CustomerEventForm
     * @return array{event_id: int, created: bool}
     *
     * @throws CustomerEventCreationException reasons: creator_unavailable, workspace_unavailable, database_unavailable, invalid_input
     */
    public function create(User $user, string $requestKey, array $details, ?int $workspaceId = null): array
    {
        if (preg_match(self::KEY_PATTERN, $requestKey) !== 1) {
            throw CustomerEventCreationException::because('invalid_input');
        }
        $connection = DB::connection();
        $workspaces = $this->eligibleWorkspaces($connection, $user);

        if ($workspaces->isEmpty()) {
            $workspaceId = $this->personalWorkspace($connection, $user, $requestKey);
        } elseif ($workspaceId === null || ! $workspaces->contains('id', $workspaceId)) {
            $workspaceId = $workspaces->first()->id;
        }

        return $this->creator->create($connection, (int) $user->getKey(), $workspaceId, $requestKey, [
            'event_type' => $details['event_type'],
            'event_name' => $details['event_name'],
            'event_date' => $details['event_date'],
            'event_time' => $details['event_time'],
            'venue_name' => $details['venue_name'],
        ]);
    }

    private function personalWorkspace(Connection $connection, User $user, string $requestKey): int
    {
        $name = trim((string) $user->name);
        try {
            return $this->provisioner->provisionCustomer(
                $connection,
                (int) $user->getKey(),
                $name === '' ? 'PangaEvents' : mb_substr($name, 0, 120),
                self::derivedKey('workspace', $requestKey),
            )->workspaceId();
        } catch (WorkspaceProvisioningException $exception) {
            throw CustomerEventCreationException::because($exception->reason() === 'creator_unavailable' ? 'creator_unavailable' : 'database_unavailable');
        }
    }

    /** A stable version-4-shaped UUID derived from the event request key. */
    public static function derivedKey(string $purpose, string $requestKey): string
    {
        $hex = hash('sha256', "harusi.customer-event.{$purpose}.v1\0".$requestKey);
        $variant = dechex(8 + (hexdec($hex[16]) % 4));

        return substr($hex, 0, 8).'-'.substr($hex, 8, 4).'-4'.substr($hex, 13, 3).'-'.$variant.substr($hex, 17, 3).'-'.substr($hex, 20, 12);
    }
}
