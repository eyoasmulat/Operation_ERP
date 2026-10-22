<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class MyEmployeeProfileController extends Controller
{
    public function __invoke(Request $request): RedirectResponse
    {
        $profile = $request->user()->employeeProfile;

        abort_if($profile === null, 404);

        return redirect()->route('employees.show', $profile);
    }
}
