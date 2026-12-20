<?php

namespace App\Http\Controllers;

use App\Models\Event;
use App\Models\User;
use App\Services\Events\CustomerEventList;
use App\Services\Events\EventNextAction;
use App\Support\LandingDesigns;
use Illuminate\Database\Connection;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Working Flow 08 — My Events List (customer landing page).
 *
 * Authorization lives in SQL: every read re-checks the current account row and an
 * active owner/manager membership, so nothing depends on frontend filtering.
 */
class CustomerHomeController extends Controller
{
    public const PER_PAGE = CustomerEventList::PER_PAGE;

    /** Workflow 02 list filters. */
    public const FILTERS = CustomerEventList::FILTERS;

    public function index(Request $request, CustomerEventList $list, EventNextAction $next): Response
    {
        $user = $request->user();
        abort_unless($user instanceof User && $user->isCustomer() && $user->canAuthenticate(), 403);

        $language = self::language($request, $user);
        $search = CustomerEventList::search($request->query('q'));
        $filter = CustomerEventList::filter($request->query('status'));
        $today = Carbon::today()->toDateString();

        $data = [
            'language' => $language,
            'accountName' => $user->name,
            'landingDesign' => LandingDesigns::CARDS[$user->preferred_invitation_design] ?? null,
            'hasAccountArtwork' => $user->invitation_artwork_path !== null,
            'search' => $search,
            'filter' => $filter,
            'workspaces' => collect(),
            // Workspaces this customer owns: only owners may delete their events.
            'ownedWorkspaceIds' => [],
            'events' => null,
            'counts' => array_fill_keys(CustomerEventList::FILTERS, 0),
            'nextActions' => [],
            'loadError' => false,
            'today' => $today,
        ];
        $status = 200;

        try {
            $connection = DB::connection();
            $data['workspaces'] = $this->authorizedWorkspaces($connection, $user)->get(['w.id', 'w.name', 'm.role as membership_role']);
            $data['ownedWorkspaceIds'] = $data['workspaces']->where('membership_role', 'owner')->pluck('id')->map(fn ($id) => (int) $id)->all();

            // A new customer without a workspace never triggers an event read.
            if ($data['workspaces']->isNotEmpty()) {
                ['events' => $data['events'], 'counts' => $data['counts']] = $list->page(
                    $connection, $user, $search, $filter, $today, max(1, $request->integer('page', 1)),
                );
                $data['events']->withQueryString();
                $data['nextActions'] = $next->forEvents($data['events']->items(), fn () => self::authorizedEvents($connection, $user)->select('e.id'));
            }
        } catch (QueryException $exception) {
            // Never show SQL, bindings or account details; keep the page usable.
            report($exception);
            $data['loadError'] = true;
            $data['events'] = null;
            $status = 500;
        }

        return response()->view('customer.events', $data, $status)->withHeaders([
            'Cache-Control' => 'no-store, private',
            'Referrer-Policy' => 'no-referrer',
        ]);
    }

    /** Display state for one event row; never a stored status. */
    public static function displayStatus(object $event, string $today): string
    {
        if ($event->status === Event::STATUS_ARCHIVED) {
            return 'archived';
        }
        if ($event->status === Event::STATUS_CANCELLED) {
            return 'cancelled';
        }
        $date = $event->event_date === null ? null : substr((string) $event->event_date, 0, 10);

        return match (true) {
            $date === null || $date > $today => 'upcoming',
            $date === $today => 'ongoing',
            default => 'completed',
        };
    }

    private function authorizedWorkspaces(Connection $connection, User $user): Builder
    {
        // This account, still an active customer, with an active owner or manager
        // membership. Reads use the primary PDO.
        return $connection->table('workspaces as w')->useWritePdo()
            ->join('workspace_users as m', 'm.workspace_id', '=', 'w.id')
            ->join('users as u', 'u.id', '=', 'm.user_id')
            ->where('u.id', $user->getKey())->where('u.role', User::ROLE_CUSTOMER)->where('u.is_active', true)
            ->where('m.user_id', $user->getKey())->where('m.is_active', true)->whereIn('m.role', ['owner', 'manager'])
            ->orderBy('w.name')->orderBy('w.id');
    }

    /** The SQL-authorized events this customer may open (shared with the Android app API). */
    public static function authorizedEvents(Connection $connection, User $user): Builder
    {
        return $connection->table('events as e')->useWritePdo()
            ->whereNotNull('e.workspace_id')
            ->whereExists(fn (Builder $q) => $q->from('workspace_users as m')
                ->join('workspaces as w', 'w.id', '=', 'm.workspace_id')
                ->join('users as u', 'u.id', '=', 'm.user_id')
                ->whereColumn('m.workspace_id', 'e.workspace_id')
                ->where('m.user_id', $user->getKey())->where('m.is_active', true)->whereIn('m.role', ['owner', 'manager'])
                ->where('u.role', User::ROLE_CUSTOMER)->where('u.is_active', true)
                ->selectRaw('1'));
    }

    /**
     * Shared language mechanism: ?lang= is remembered in `login_language`; otherwise
     * the visitor's earlier choice, then the account preference, then Kiswahili.
     */
    public static function language(Request $request, User $user): string
    {
        $requested = $request->query('lang');
        if (in_array($requested, User::SUPPORTED_LANGUAGES, true)) {
            $request->session()->put('login_language', $requested);
        }
        $language = $request->session()->get('login_language', $user->preferred_language);

        return in_array($language, User::SUPPORTED_LANGUAGES, true) ? $language : 'sw';
    }
}
