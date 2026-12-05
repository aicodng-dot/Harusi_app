<?php

namespace App\Http\Controllers;

use App\Services\Customers\CustomerRegistration;
use App\Services\WebAccountSession;
use App\Support\LandingDesigns;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class RegistrationController extends Controller
{
    public function create(Request $request): View|RedirectResponse
    {
        if ($request->user() !== null) {
            return redirect()->route('login');
        }

        $design = $request->old('design', $request->query('design'));

        return view('landing.register', [
            'language' => SplashScreenController::language($request),
            'design' => is_string($design) && in_array($design, [...array_keys(LandingDesigns::CARDS), 'own'], true) ? $design : null,
        ]);
    }

    public function store(Request $request, CustomerRegistration $registration, WebAccountSession $session): RedirectResponse
    {
        if ($request->user() !== null) {
            return redirect()->route('login');
        }

        // Validation, normalization and account creation are shared with the Android app API.
        ['user' => $user, 'design' => $design, 'language' => $preferredLanguage] = $registration->register(
            $request,
            SplashScreenController::language($request),
        );

        Auth::login($user);
        $request->session()->put('login_language', $preferredLanguage);
        if ($design === 'own') {
            $request->session()->put('url.intended', route('customer.artwork'));
        }

        return $session->complete($request);
    }
}
