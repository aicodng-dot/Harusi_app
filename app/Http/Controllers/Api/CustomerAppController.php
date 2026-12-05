<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Controllers\CustomerHomeController;
use App\Jobs\SendPasswordResetLink;
use App\Models\User;
use App\Services\Customers\AccountArtwork;
use App\Services\Customers\CustomerRegistration;
use App\Services\DeviceTokenService;
use App\Services\LoginIdentifier;
use App\Services\PasswordResetService;
use App\Support\DeviceApiResponse;
use App\Support\LandingDesigns;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Timebox;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\NewAccessToken;
use Symfony\Component\HttpFoundation\Response;

use function Illuminate\Support\defer;

/**
 * Workflow 01 for the native Android app: the website's customer account access
 * (create account, sign in, recovery, reset, sign out, design choice) over the
 * same accounts, rules and services, with bearer tokens instead of sessions.
 */
class CustomerAppController extends Controller
{
    public function register(Request $request, CustomerRegistration $registration, DeviceTokenService $tokens): JsonResponse
    {
        $language = $this->language($request);
        $request->validate(['device_name' => ['required', 'string', 'max:100']]);

        ['user' => $user, 'design' => $design] = $registration->register($request, $language);
        $token = $tokens->issueCustomerFor($user, $request->input('device_name'));
        if ($token === null) {
            return DeviceApiResponse::error(__('register.unexpected_error', [], $language), 500);
        }

        return $this->signedIn($token, $design === 'own' ? 'artwork' : 'events', 201);
    }

    public function login(Request $request, LoginIdentifier $identifiers, DeviceTokenService $tokens, AccountArtwork $artwork): JsonResponse
    {
        $language = $this->language($request);
        $validated = $request->validate([
            'identifier' => ['required', 'string', 'max:255'],
            'password' => ['required', 'string'],
            'device_name' => ['required', 'string', 'max:100'],
            'design' => ['nullable', 'string', 'max:40'],
        ], [
            'identifier.*' => __('login.identifier_required', [], $language),
            'password.*' => __('login.password_required', [], $language),
        ]);

        try {
            $token = (new Timebox)->call(function () use ($identifiers, $tokens, $validated): ?NewAccessToken {
                $identity = $identifiers->resolve($validated['identifier']);

                return $identity === null ? null : $tokens->issueCustomer($identity, $validated['password'], $validated['device_name']);
            }, 200000);
        } catch (QueryException $exception) {
            report($exception);

            return DeviceApiResponse::error(__('login.unexpected_error', [], $language), 503);
        }

        // One generic answer for unknown, wrong, inactive and non-customer accounts.
        if ($token === null) {
            return DeviceApiResponse::error(__('login.invalid_credentials', [], $language), 401);
        }

        // Same design hand-off as the website sign-in form.
        $design = $validated['design'] ?? null;
        $user = $token->accessToken->tokenable;
        if ($design !== null && isset(LandingDesigns::CARDS[$design])) {
            $artwork->selectDesign($user, $design);
        }

        return $this->signedIn($token, $design === 'own' ? 'artwork' : 'events', 201);
    }

    public function me(Request $request): JsonResponse
    {
        $user = $request->user();
        $today = Carbon::today()->toDateString();
        $loadError = false;
        $events = [];

        try {
            $events = CustomerHomeController::authorizedEvents(DB::connection(), $user)
                ->orderByRaw('case when e.event_date is null then 1 else 0 end')
                ->orderBy('e.event_date')->orderBy('e.id')
                ->limit(50)
                ->get(['e.id', 'e.event_name', 'e.venue_name', 'e.event_date', 'e.status'])
                ->map(fn (object $event): array => [
                    'id' => (int) $event->id,
                    'name' => $event->event_name,
                    'venue' => $event->venue_name,
                    'date' => $event->event_date === null ? null : substr((string) $event->event_date, 0, 10),
                    'status' => CustomerHomeController::displayStatus($event, $today),
                ])->all();
        } catch (QueryException $exception) {
            report($exception);
            $loadError = true;
        }

        return DeviceApiResponse::success('Authenticated.', [
            'user' => $this->profile($user),
            'events' => $events,
            'events_unavailable' => $loadError,
        ]);
    }

    public function selectDesign(Request $request, AccountArtwork $artwork): JsonResponse
    {
        $language = $this->language($request);
        try {
            $design = $artwork->validateDesign($request->all());
        } catch (ValidationException) {
            throw ValidationException::withMessages(['design' => __('landing.design_error', [], $language)]);
        }
        $artwork->selectDesign($request->user(), $design);

        return DeviceApiResponse::success('Design saved.', ['user' => $this->profile($request->user()->fresh())]);
    }

    public function uploadArtwork(Request $request, AccountArtwork $artwork): JsonResponse
    {
        $language = $this->language($request);
        $validated = $request->validate(AccountArtwork::uploadRules(), ['artwork.*' => __('landing.artwork_error', [], $language)]);
        $artwork->replace($request->user(), $validated['artwork']);

        return DeviceApiResponse::success(__('landing.artwork_saved', [], $language), ['user' => $this->profile($request->user()->fresh())]);
    }

    public function logout(Request $request): Response
    {
        $request->user()->currentAccessToken()->delete();

        return response()->noContent()->withHeaders(DeviceApiResponse::headers());
    }

    public function forgotPassword(Request $request, LoginIdentifier $identifiers, PasswordResetService $resets): JsonResponse
    {
        $language = $this->language($request);
        $identifier = $request->input('identifier');
        $identifier = is_string($identifier) && strlen($identifier) <= 255 ? $identifier : null;

        // Same format feedback as the website form; never account existence.
        if ($identifier === null || $identifiers->resolve($identifier) === null) {
            $key = $identifier === null || trim($identifier) === '' ? 'identifier_required' : 'identifier_invalid';

            throw ValidationException::withMessages(['identifier' => __('password_recovery.'.$key, [], $language)]);
        }

        // The website's one-use, after-response delivery path.
        defer(fn () => (new SendPasswordResetLink($identifier))->handle());

        return DeviceApiResponse::success(__('password_recovery.accepted', [], $language), [
            'hint' => __('password_recovery.accepted_hint', ['minutes' => $resets->expireMinutes()], $language),
        ]);
    }

    public function resetStatus(Request $request, PasswordResetService $resets): JsonResponse
    {
        $token = $request->input('token');
        $email = $request->input('email');

        return DeviceApiResponse::success('Reset link checked.', [
            'valid' => is_string($token) && is_string($email) && strlen($email) <= 255 && $resets->linkValid($token, $email),
            'expire_minutes' => $resets->expireMinutes(),
        ]);
    }

    public function resetPassword(Request $request, PasswordResetService $resets): JsonResponse
    {
        $language = $this->language($request);
        try {
            $resets->reset($request->all(), $language);
        } catch (ValidationException $exception) {
            $errors = $exception->errors();
            // An invalid or used link is one state, as on the website.
            if (($errors['email'][0] ?? null) === PasswordResetService::INVALID_RESET || isset($errors['token'])) {
                return DeviceApiResponse::error(__('password_reset.invalid_heading', [], $language), 422, ['link' => ['invalid']]);
            }

            throw $exception;
        }

        return DeviceApiResponse::success(__('password_reset.success', [], $language), []);
    }

    private function signedIn(NewAccessToken $token, string $destination, int $status): JsonResponse
    {
        return DeviceApiResponse::success('Signed in.', [
            'user' => $this->profile($token->accessToken->tokenable),
            'access_token' => $token->plainTextToken,
            'token_type' => 'Bearer',
            'expires_at' => $token->accessToken->expires_at->toISOString(),
            'destination' => $destination,
        ], $status);
    }

    private function profile(User $user): array
    {
        $design = $user->preferred_invitation_design;

        return [
            'id' => (int) $user->getKey(),
            'name' => $user->name,
            'email' => $user->email,
            'phone_number' => $user->phone_number,
            'preferred_language' => $user->preferred_language,
            'role' => $user->role,
            'design' => isset(LandingDesigns::CARDS[$design]) ? $design : null,
            'design_name' => LandingDesigns::CARDS[$design][1] ?? null,
            'has_artwork' => $user->invitation_artwork_path !== null,
        ];
    }

    private function language(Request $request): string
    {
        $language = $request->input('language', $request->header('X-App-Language'));

        return in_array($language, User::SUPPORTED_LANGUAGES, true) ? $language : 'sw';
    }
}
