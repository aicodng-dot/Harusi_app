<?php

namespace App\Http\Controllers;

use App\Support\LandingDesigns;
use Illuminate\Http\Request;
use Illuminate\View\View;

class LandingController extends Controller
{
    public function index(Request $request): View
    {
        return view('landing.index', [
            'language' => SplashScreenController::language($request),
            'designs' => LandingDesigns::CARDS,
            'showAll' => $request->boolean('all'),
        ]);
    }

    public function terms(Request $request): View
    {
        return view('auth.terms', ['language' => SplashScreenController::language($request)]);
    }

    public function privacy(Request $request): View
    {
        return view('landing.privacy', ['language' => SplashScreenController::language($request)]);
    }
}