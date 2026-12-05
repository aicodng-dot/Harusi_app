<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\LoginIdentifier;
use App\Services\WebAccountSession;
use App\Support\LandingDesigns;
use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class AuthController extends Controller
{
    public function showLogin(Request $request, WebAccountSession $session): View|RedirectResponse
    {
        if (Auth::check()) {
            return redirect($session->redirectPathFor(Auth::user()));
        }

        [$title, $description] = match ($request->route()?->getName()) {
            'admin.login' => ['Platform Administration', 'Sign in with your Kadify administrator account.'],
            'scanner.login' => ['Scan Guests', 'Sign in with your Kadify scanner account.'],
            default => [null, ''],
        };

        return view('reference_ui.03_login', [
            'loginTitle' => $title,
            'loginDescription' => $description,
            'language' => SplashScreenController::language($request),
            'landingDesign' => $request->query('design'),
        ]);
    }

    /**
     * Throttled browser sign-in: keep the 429 status but show the login form with
     * localized retry guidance instead of the bare error page.
     */
    public function throttled(Request $request, ?string $retryAfter): Response
    {
        $language = SplashScreenController::language($request);
        $seconds = is_numeric($retryAfter) ? max(1, (int) $retryAfter) : null;
        $identifier = $request->input('identifier', $request->input('email'));

        return response()->view('reference_ui.03_login', [
            'loginTitle' => null,
            'loginDescription' => '',
            'language' => $language,
            'landingDesign' => $request->input('design'),
            'throttleMessage' => $seconds === null
                ? __('login.throttled_generic', [], $language)
                : __('login.throttled', ['seconds' => $seconds], $language),
            'retainedIdentifier' => is_string($identifier) && strlen($identifier) <= 255 ? $identifier : '',
        ], 429);
    }

    public function login(Request $request, LoginIdentifier $identifiers, WebAccountSession $session): RedirectResponse
    {
        $identifierField = $request->exists('identifier') ? 'identifier' : 'email';
        $validated = $request->validate([
            $identifierField => ['required', 'string', 'max:255'],
            'password' => ['required', 'string'],
        ]);

        $identity = $identifiers->resolve($validated[$identifierField]);

        $previousUserId = Auth::id();
        $remember = $request->boolean('remember');

        try {
            $authenticated = $identity !== null && Auth::attemptWhen(
                $identity + ['password' => $validated['password']],
                fn (User $user): bool => $user->canAuthenticate(),
                $remember,
            );
        } catch (QueryException $exception) {
            // Storage failure: log it, never echo SQL or credentials, and let the visitor retry.
            report($exception);
            $language = SplashScreenController::language($request);

            throw ValidationException::withMessages([
                'form' => __('login.unexpected_error', [], $language),
            ]);
        }

        if (! $authenticated) {
            throw ValidationException::withMessages([
                $identifierField => 'The provided credentials do not match our records.',
            ]);
        }

        $response = $session->complete($request, $previousUserId, $remember);
        $design = $request->input('design');
        if ($request->user()->isCustomer() && is_string($design)) {
            if ($design === 'own') {
                return redirect()->route('customer.artwork');
            }
            if (isset(LandingDesigns::CARDS[$design])) {
                $request->user()->forceFill(['preferred_invitation_design' => $design])->save();
            }
        }

        return $response;
    }

    public function logout(Request $request): RedirectResponse
    {
        // The visitor's chosen language, else the account preference, else the SW default.
        $language = $request->session()->get('login_language', $request->user()?->preferred_language);
        $language = in_array($language, User::SUPPORTED_LANGUAGES, true) ? $language : 'sw';

        Auth::logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();
        // As after a password reset, only the language choice carries into the fresh session.
        $request->session()->put('login_language', $language);

        return redirect()->route('login');
    }

}
