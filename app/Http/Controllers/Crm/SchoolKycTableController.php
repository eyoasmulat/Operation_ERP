<?php

namespace App\Http\Controllers\Crm;

use App\Http\Controllers\Controller;
use App\Models\CrmSchool;
use App\Support\DataTableHtml;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Yajra\DataTables\Facades\DataTables;

class SchoolKycTableController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $this->authorize('viewAny', CrmSchool::class);

        $query = CrmSchool::query()
            ->accessibleBy($request->user(), 'crm_customers.view')
            ->with(['schoolType:id,name', 'salesOwner:id,name', 'kycVerifier:id,name'])
            ->withCount('branches');

        if ($request->filled('kyc_status')) {
            $query->where('kyc_status', (string) $request->input('kyc_status'));
        }

        return DataTables::eloquent($query)
            ->filter(function (Builder $builder) use ($request): void {
                $keyword = is_array($request->input('search'))
                    ? ($request->input('search.value') ?: null)
                    : ($request->input('search') ?: null);

                if ($keyword && ! $request->has('columns')) {
                    $like = '%'.trim((string) $keyword).'%';
                    $builder->where(fn (Builder $q) => $q->where('name', 'like', $like)
                        ->orWhere('number', 'like', $like)
                        ->orWhere('code', 'like', $like)
                        ->orWhere('contact_name', 'like', $like)
                        ->orWhere('bank_manager_branch_name', 'like', $like));
                }
            }, true)
            ->addColumn('school', fn (CrmSchool $school): string => DataTableHtml::personLink(
                '/crm/schools/'.$school->id.'/branches',
                $school->name,
                implode(' · ', array_filter([$school->number, $school->code])),
                true,
            ))
            ->addColumn('kyc_status', function (CrmSchool $school): string {
                $labels = (array) config('crm_schools.kyc_statuses', []);
                $label = (string) ($labels[$school->kyc_status] ?? $school->kyc_status);
                $tone = match ($school->kyc_status) {
                    'verified' => 'emerald',
                    'received' => 'amber',
                    'sent' => 'blue',
                    default => 'slate',
                };

                return DataTableHtml::badge($label, $tone);
            })
            ->addColumn('branches', function (CrmSchool $school): string {
                $branches = (int) ($school->branches_count ?? 0);
                $students = number_format((int) $school->total_student_count);

                return '<div class="text-xs"><span class="font-semibold text-foreground">'.$branches.' '.($branches === 1 ? 'branch' : 'branches').'</span> · <span class="text-muted-foreground">'.$students.' students</span></div>';
            })
            ->addColumn('bank_district', function (CrmSchool $school): string {
                $branch = e((string) ($school->bank_manager_branch_name ?: '—'));
                $district = e((string) ($school->district_name ?: '—'));

                return '<div class="text-xs"><div class="font-semibold text-foreground">'.$branch.'</div><div class="text-muted-foreground">District: '.$district.'</div></div>';
            })
            ->addColumn('timestamps', function (CrmSchool $school): string {
                $sent = DataTableHtml::shortDate($school->kyc_sent_at);
                $rec = DataTableHtml::shortDate($school->kyc_received_at);
                $ver = DataTableHtml::shortDate($school->kyc_verified_at);

                return '<div class="text-xs text-muted-foreground">'
                    .'<div>Sent: <span class="text-foreground">'.$sent.'</span></div>'
                    .'<div>Received: <span class="text-foreground">'.$rec.'</span></div>'
                    .($school->kyc_verified_at ? '<div>Verified: <span class="text-emerald-700 font-semibold">'.$ver.'</span></div>' : '')
                    .'</div>';
            })
            ->addColumn('actions', function (CrmSchool $school): string {
                $buttons = [
                    DataTableHtml::linkButton('/crm/schools/'.$school->id.'/branches', 'Review KYC'),
                ];

                if ($school->kyc_status === 'received') {
                    $buttons[] = DataTableHtml::post('/crm/schools/'.$school->id.'/kyc/verify', 'Verify', 'success');
                } elseif ($school->kyc_status === 'sent') {
                    $buttons[] = DataTableHtml::post('/crm/schools/'.$school->id.'/kyc/submit', 'Mark Received', 'link');
                } elseif ($school->kyc_status === 'not_sent') {
                    $buttons[] = DataTableHtml::post('/crm/schools/'.$school->id.'/kyc/send', 'Mark Sent', 'link');
                }

                return DataTableHtml::actions($buttons);
            })
            ->filterColumn('school', function (Builder $q, string $keyword): void {
                $like = '%'.trim($keyword).'%';
                $q->where(fn (Builder $w) => $w->where('name', 'like', $like)->orWhere('number', 'like', $like)->orWhere('code', 'like', $like));
            })
            ->rawColumns(['school', 'kyc_status', 'branches', 'bank_district', 'timestamps', 'actions'])
            ->only(['school', 'kyc_status', 'branches', 'bank_district', 'timestamps', 'actions'])
            ->toJson();
    }
}
