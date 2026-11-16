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
                // Review KYC / branches icon link
                $buttons = [
                    DataTableHtml::eyeLink('/crm/schools/'.$school->id, 'View school'),
                    DataTableHtml::iconLink(
                        '/crm/schools/'.$school->id.'/branches',
                        '<svg viewBox="0 0 24 24" class="size-5" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <path d="M9 5H7a2 2 0 0 0-2 2v12a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V7a2 2 0 0 0-2-2h-2"/>
                            <rect x="9" y="3" width="6" height="4" rx="1"/>
                            <path d="m8.5 12 1.5 1.5 2.5-3M8.5 17h7"/>
                        </svg>',
                        'Review KYC & Branches'
                    ),
                ];

                if ($school->kyc_status === 'received') {
                    $buttons[] = DataTableHtml::iconPost(
                        '/crm/schools/'.$school->id.'/kyc/verify',
                        '<svg viewBox="0 0 24 24" class="size-4" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 22c5.523 0 10-4.477 10-10S17.523 2 12 2 2 6.477 2 12s4.477 10 10 10z"/><path d="m9 12 2 2 4-4"/></svg>',
                        'Verify KYC',
                        'text-emerald-600 hover:bg-emerald-50 hover:text-emerald-700'
                    );
                } elseif ($school->kyc_status === 'sent') {
                    $buttons[] = DataTableHtml::iconPost(
                        '/crm/schools/'.$school->id.'/kyc/submit',
                        '<svg viewBox="0 0 24 24" class="size-4" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/></svg>',
                        'Mark KYC Received',
                        'text-primary hover:bg-secondary'
                    );
                } elseif ($school->kyc_status === 'not_sent') {
                    $buttons[] = DataTableHtml::iconPost(
                        '/crm/schools/'.$school->id.'/kyc/send',
                        '<svg viewBox="0 0 24 24" class="size-4" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m22 2-7 20-4-9-9-4Z"/><path d="M22 2 11 13"/></svg>',
                        'Send KYC Packet',
                        'text-primary hover:bg-secondary'
                    );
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
