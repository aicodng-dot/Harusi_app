<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class SplashScreenController extends Controller
{
    public const COMPLETION_COOKIE = 'pangaevents_intro';

    public function show(Request $request): View|RedirectResponse|\Illuminate\Http\Response
    {
        if ($request->user() !== null) {
            // Keep the role-to-destination decision in the existing auth flow.
            return redirect()->route('login');
        }

        $language = self::language($request);

        // Seen before -> straight to Sign in; an explicit language switch on the splash still shows it.
        if ($request->cookie(self::COMPLETION_COOKIE) === '1' && ! $request->has('lang')) {
            return redirect()->route('login');
        }

        // Shown once: next launches open Sign in directly.
        return response()->view('reference_ui.01_splash_screen', ['language' => $language])->withCookie(\Illuminate\Support\Facades\Cookie::make(
            self::COMPLETION_COOKIE, '1', 60 * 24 * 365, '/', config('session.domain'),
            $request->isSecure() || app()->environment('production'), true, false, 'lax',
        ));
    }

    /**
     * Shared onboarding language resolver: ?lang= wins and is remembered in the
     * same `login_language` session key used by the login and registration pages.
     */
    public static function language(Request $request): string
    {
        $requested = $request->query('lang');
        if (in_array($requested, User::SUPPORTED_LANGUAGES, true)) {
            $request->session()->put('login_language', $requested);
        }

        $language = $request->session()->get('login_language', 'sw');

        return in_array($language, User::SUPPORTED_LANGUAGES, true) ? $language : 'sw';
    }
}
