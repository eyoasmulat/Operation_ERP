<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ProfileController extends Controller
{
    /** Show the signed-in user's profile form. */
    public function edit(Request $request): Response
    {
        return Inertia::render('profile/edit', [
            'profile' => [
                'name' => $request->user()->name,
                'email' => $request->user()->email,
            ],
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
        ]);

        $request->user()->forceFill(['name' => trim($validated['name'])])->save();

        return back()->with('status', 'Your profile has been updated.');
    }
}
