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

    /**
     * Update the profile. Only the name can be changed here: the email address is the login
     * identity and is tied to invitations and the employee record, so an administrator owns it.
     * There is also no "delete my account": accounts are deactivated, never deleted, so that
     * the history that points at them stays intact.
     */
    public function update(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
        ]);

        $request->user()->forceFill(['name' => trim($validated['name'])])->save();

        return back()->with('status', 'Your profile has been updated.');
    }
}
