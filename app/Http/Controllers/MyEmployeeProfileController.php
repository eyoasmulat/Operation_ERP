<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * "My profile": every signed-in person can open their own employee record, with no
 * role needed (the baseline right in config/authorization.php). The record page is
 * still authorized by EmployeeProfilePolicy like any other.
 */
class MyEmployeeProfileController extends Controller
{
    public function __invoke(Request $request): RedirectResponse
    {
        $profile = $request->user()->employeeProfile;

        abort_if($profile === null, 404);

        return redirect()->route('employees.show', $profile);
    }
}
