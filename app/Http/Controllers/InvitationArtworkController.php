<?php

namespace App\Http\Controllers;

use App\Services\Customers\AccountArtwork;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class InvitationArtworkController extends Controller
{
    public function create(Request $request): Response
    {
        return response()->view('landing.artwork', [
            'language' => CustomerHomeController::language($request, $request->user()),
            'hasArtwork' => $request->user()->invitation_artwork_path !== null,
        ])->header('Cache-Control', 'private, no-store');
    }

    public function select(Request $request, AccountArtwork $artwork): RedirectResponse
    {
        $artwork->selectDesign($request->user(), $artwork->validateDesign($request->all()));

        return redirect()->route('customer.home');
    }

    public function store(Request $request, AccountArtwork $artwork): RedirectResponse
    {
        $language = CustomerHomeController::language($request, $request->user());
        $validated = $request->validate(AccountArtwork::uploadRules(), ['artwork.*' => __('landing.artwork_error', [], $language)]);
        $artwork->replace($request->user(), $validated['artwork']);

        return redirect()->route('customer.artwork')->with('artwork_saved', true);
    }
}
