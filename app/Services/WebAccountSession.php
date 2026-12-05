<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cookie;

class WebAccountSession
{
    public function complete(Request $request, int|string|null $previousUserId = null, bool $remember = false): RedirectResponse
    {
        $request->session()->regenerate();
        $request->session()->put('password_hash_web', Auth::guard('web')->hashPasswordForCookie(
            $request->user()->getAuthPassword(),
        ));

        if ($previousUserId !== $request->user()->getAuthIdentifier()) {
            $request->session()->forget(['selected_event_id', 'selected_workspace_id', 'guest_import']);

            if ($previousUserId !== null) {
                $request->session()->forget('url.intended');
            }
        }

        if (! $remember) {
            // A previous account's persistent cookie must not outlive this login.
            Cookie::queue(Cookie::forget(Auth::guard()->getRecallerName()));
        }

        return redirect($this->authorizedIntendedPath($request));
    }

    public function redirectPathFor(User $user): string
    {
        return match ($user->role) {
            User::ROLE_ADMIN => route('admin.dashboard'),
            User::ROLE_SCANNER => route('scanner.dashboard'),
            User::ROLE_CUSTOMER => route('customer.home'),
            default => route('login'),
        };
    }

    private function authorizedIntendedPath(Request $request): string
    {
        $fallback = $this->redirectPathFor($request->user());
        $intended = $request->session()->pull('url.intended');

        if (! is_string($intended) || $intended === '' || strlen($intended) > 4096
            || preg_match('/[\x00-\x20\\\\]/', $intended)
            || preg_match('/%(?:0[0-9a-f]|1[0-9a-f]|7f)/i', $intended)
            || str_starts_with($intended, '//')) {
            return $fallback;
        }

        $parts = parse_url($intended);

        if ($parts === false || isset($parts['user']) || isset($parts['pass'])) {
            return $fallback;
        }

        if (isset($parts['scheme']) || isset($parts['host'])) {
            $origin = parse_url($request->getSchemeAndHttpHost());
            $scheme = strtolower($parts['scheme'] ?? '');
            $port = $parts['port'] ?? ($scheme === 'https' ? 443 : 80);
            $originPort = $origin['port'] ?? ($origin['scheme'] === 'https' ? 443 : 80);

            if (! in_array($scheme, ['http', 'https'], true)
                || $scheme !== $origin['scheme']
                || strtolower($parts['host'] ?? '') !== strtolower($origin['host'])
                || $port !== $originPort) {
                return $fallback;
            }
        } elseif (! str_starts_with($intended, '/')) {
            return $fallback;
        }

        $path = $parts['path'] ?? '/';
        $prefix = match ($request->user()->role) {
            User::ROLE_ADMIN => '/admin',
            User::ROLE_SCANNER => '/scanner',
            User::ROLE_CUSTOMER => '/customer',
            default => null,
        };

        // Existing protected route segments are plain text IDs/tokens. Reject
        // encoded or traversing paths rather than relying on browser normalization.
        if ($prefix === null || ($path !== $prefix && ! str_starts_with($path, $prefix.'/'))
            || str_contains($path, '%')
            || str_contains($path, '//')
            || preg_match('#(?:^|/)\.{1,2}(?:/|$)#', $path)) {
            return $fallback;
        }

        return $intended;
    }
}
