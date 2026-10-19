<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Access\AccessController;
use App\Models\EmployeeProfile;
use App\Models\OrganizationalUnit;
use App\Models\ResourceShare;
use App\Models\User;
use App\Services\Access\AccessGrantService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Throwable;

/**
 * Share ONE employee record with one person or one unit. Routes require
 * access_sharing.manage and the right to view the record; here you additionally
 * cannot share an ability you do not hold on that record yourself.
 */
class EmployeeShareController extends AccessController
{
    private const SHAREABLE = ['employees.view', 'employees.update'];

    public function __construct(private readonly AccessGrantService $grants) {}

    public function store(Request $request, EmployeeProfile $employee): RedirectResponse
    {
        $type = $request->input('grantee_type');

        $data = $request->validate([
            'grantee_type' => ['required', Rule::in([ResourceShare::GRANTEE_USER, ResourceShare::GRANTEE_UNIT])],
            'grantee_id' => ['required', 'integer', Rule::exists($type === ResourceShare::GRANTEE_UNIT ? 'organizational_units' : 'users', 'id')],
            'permission' => ['required', Rule::in(self::SHAREABLE)],
            'expires_at' => ['nullable', 'date', 'after:now'],
        ]);

        abort_unless($request->user()->can($data['permission'], $employee), 403);

        $grantee = $data['grantee_type'] === ResourceShare::GRANTEE_UNIT
            ? OrganizationalUnit::query()->findOrFail($data['grantee_id'])
            : User::query()->findOrFail($data['grantee_id']);

        try {
            $this->grants->share($employee, $grantee, $data['permission'], $this->toCarbon($data['expires_at'] ?? null), $request->user());
        } catch (Throwable $e) {
            return $this->failure($e);
        }

        return back()->with('status', 'Record shared.');
    }

    public function revoke(Request $request, EmployeeProfile $employee, ResourceShare $share): RedirectResponse
    {
        abort_unless(
            $share->shareable_type === $employee->getMorphClass() && (int) $share->shareable_id === (int) $employee->getKey(),
            404,
        );

        if ($share->revoked_at === null) {
            $this->grants->revokeShare($share, $request->user());
        }

        return back()->with('status', 'Share revoked.');
    }
}
