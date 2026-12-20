<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\AuthorizesCustomerEvent;
use App\Services\Events\EventSummary;
use App\Services\Tenancy\WorkspaceAccess;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;

/**
 * Workflow 02 Event Dashboard: the event's central workspace with its figures, the
 * one recommended next action (EventNextAction) and the Invitation Card, Guests and
 * Share Invitations activities. Read-only; authorization through WorkspaceAccess.
 */
class CustomerEventDashboardController extends Controller
{
    use AuthorizesCustomerEvent;

    public function show(Request $request, string $event, WorkspaceAccess $access, EventSummary $summary): Response
    {
        $user = $this->authorizedCustomer($request);
        $connection = DB::connection();
        $row = $this->authorizedEvent($connection, $user, $event, $access);
        $allows = fn (string $permission) => $access->allows($connection, (int) $user->getKey(), (int) $row->workspace_id, $permission, (int) $row->id);

        $data = [
            'language' => CustomerHomeController::language($request, $user),
            'event' => $row,
            'summary' => null,
            // Menus offer only what this membership may do (delete is owner-only).
            'canEdit' => $allows('event.update'),
            'canDelete' => $allows('event.delete'),
        ];
        $status = 200;
        try {
            $data['summary'] = $summary->forEvent($row);
        } catch (QueryException $exception) {
            report($exception);
            $status = 500;
        }

        return response()->view('customer.event_dashboard', $data, $status)->withHeaders($this->privateEventHeaders());
    }
}
