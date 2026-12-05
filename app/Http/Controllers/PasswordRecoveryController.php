<?php

namespace App\Http\Controllers;

use App\Jobs\SendPasswordResetLink;
use App\Services\LoginIdentifier;
use App\Services\PasswordResetService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cookie;

use function Illuminate\Support\defer;

class PasswordRecoveryController extends Controller
{
    public const REQUEST_STATUS = 'If a matching account can be recovered, a password reset link will be sent to its registered email.';

    public const INVALID_RESET = PasswordResetService::INVALID_RESET;

    public function request(Request $request): Response
    {
        return $this->form('reference_ui.11_forgot_password', [
            'language' => SplashScreenController::language($request),
        ]);
    }

    public function email(Request $request, LoginIdentifier $identifiers): RedirectResponse|JsonResponse
    {
        $identifier = $request->input('identifier', $request->input('email'));
        $identifier = is_string($identifier) && strlen($identifier) <= 255 ? $identifier : null;

        // Browser form only: format feedback (never account existence). JSON clients
        // keep the uniform response for every input, malformed ones included.
        if (! $request->expectsJson() && ($identifier === null || $identifiers->resolve($identifier) === null)) {
            $language = SplashScreenController::language($request);
            $key = $identifier === null || trim($identifier) === '' ? 'identifier_required' : 'identifier_invalid';

            return redirect()->route('password.request')
                ->withInput(['identifier' => (string) $identifier])
                ->withErrors(['identifier' => __('password_recovery.'.$key, [], $language)]);
        }

        // Every identifier follows this one-use, after-response path. No worker
        // is required; delivery is best effort if the PHP process is interrupted.
        defer(fn () => (new SendPasswordResetLink($identifier))->handle());

        return $request->expectsJson()
            ? response()->json(['message' => self::REQUEST_STATUS])
            : redirect()->route('password.request')
                ->withInput(['identifier' => $identifier])
                ->with('status', self::REQUEST_STATUS);
    }

    /**
     * Throttled browser request: keep the 429 status but show the recovery form
     * with localized retry guidance instead of the bare error page.
     */
    public function throttled(Request $request, ?string $retryAfter): Response
    {
        $language = SplashScreenController::language($request);
        $seconds = is_numeric($retryAfter) ? max(1, (int) $retryAfter) : null;
        $identifier = $request->input('identifier', $request->input('email'));

        return $this->form('reference_ui.11_forgot_password', [
            'language' => $language,
            'throttleMessage' => $seconds === null
                ? __('password_recovery.throttled_generic', [], $language)
                : __('password_recovery.throttled', ['seconds' => $seconds], $language),
            'retainedIdentifier' => is_string($identifier) && strlen($identifier) <= 255 ? $identifier : '',
        ])->setStatusCode(429);
    }

    public function reset(Request $request, string $token): Response
    {
        $email = $request->query('email');
        $email = is_string($email) && strlen($email) <= 255 ? $email : '';

        return $this->resetForm($request, $token, $email);
    }

    /**
     * The reset screen. Link validity is read through the broker against an
     * eligible account only; a bad link renders one generic invalid state.
     */
    public function resetForm(Request $request, string $token, string $email, array $data = []): Response
    {
        $resets = app(PasswordResetService::class);

        return $this->form('reference_ui.reset_password', $data + [
            'token' => $token,
            'email' => $email,
            'language' => SplashScreenController::language($request),
            'linkValid' => $resets->linkValid($token, $email),
            'expireMinutes' => $resets->expireMinutes(),
        ]);
    }

    /**
     * Throttled browser reset: keep the 429 status but show the reset screen
     * with localized retry guidance.
     */
    public function resetThrottled(Request $request, ?string $retryAfter): Response
    {
        $language = SplashScreenController::language($request);
        $seconds = is_numeric($retryAfter) ? max(1, (int) $retryAfter) : null;
        $token = $request->input('token');
        $email = $request->input('email');

        return $this->resetForm(
            $request,
            is_string($token) ? $token : '',
            is_string($email) && strlen($email) <= 255 ? $email : '',
            ['throttleMessage' => $seconds === null
                ? __('password_reset.throttled_generic', [], $language)
                : __('password_reset.throttled', ['seconds' => $seconds], $language)],
        )->setStatusCode(429);
    }

    public function update(Request $request, PasswordResetService $resets): RedirectResponse
    {
        $language = SplashScreenController::language($request);
        // Validation and the locked reset transaction are shared with the Android app API.
        $resets->reset($request->all(), $language);

        // Password reset never authenticates the browser. Existing sessions on
        // other devices are rejected by their password marker on next access.
        Auth::guard('web')->logoutCurrentDevice();
        Cookie::queue(Cookie::forget(Auth::guard('web')->getRecallerName()));
        $request->session()->invalidate();
        $request->session()->regenerateToken();
        // Keep only the visitor's language choice across the fresh session.
        $request->session()->put('login_language', $language);

        return redirect()->route('login')->with('status', __('password_reset.success', [], $language));
    }

    private function form(string $view, array $data = []): Response
    {
        return response()->view($view, $data)->withHeaders([
            'Cache-Control' => 'no-store, private',
            'Referrer-Policy' => 'no-referrer',
        ]);
    }
}
