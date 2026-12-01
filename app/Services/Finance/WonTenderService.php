<?php

namespace App\Services\Finance;

use App\Enums\CustomerPartyType;
use App\Enums\CustomerStatus;
use App\Models\Customer;
use App\Models\FinanceAccount;
use App\Models\FinanceInvoice;
use App\Models\Opportunity;
use App\Models\OpportunityStageHistory;
use App\Models\Organization;
use App\Models\PipelineStage;
use App\Models\User;
use App\Services\Crm\CrmAuditService;
use App\Services\Crm\NumberSequenceService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class WonTenderService
{
    public function __construct(
        private readonly NumberSequenceService $crmNumbers,
        private readonly CrmAuditService $crmAudit,
        private readonly FinanceInvoiceService $invoices,
    ) {}

    /**
     * Register a Won Tender in a single transaction, creating the underlying Won Opportunity
     * (with deal_type='tender') and optionally generating a linked FinanceInvoice so all billing,
     * VAT/WHT, AR Aging, General Ledger, and Cash Flow stay unified.
     *
     * @param  array<string, mixed>  $data
     * @return array{opportunity: Opportunity, customer: Customer, invoice: ?FinanceInvoice}
     */
    public function register(array $data, User $actor): array
    {
        return DB::transaction(function () use ($data, $actor): array {
            $wonStage = PipelineStage::query()
                ->where('is_won', true)
                ->orderByDesc('is_active')
                ->orderBy('sort_order')
                ->first();

            if ($wonStage === null) {
                throw ValidationException::withMessages([
                    'pipeline_stage_id' => 'No Closed Won pipeline stage is configured in CRM.',
                ]);
            }

            $customer = $this->resolveCustomer($data, $actor);

            $awardDate = CarbonImmutable::parse((string) ($data['award_date'] ?? now()->toDateString()));
            $currency = strtoupper(trim((string) ($data['currency'] ?? 'ETB')));
            $contractValue = round((float) $data['contract_value'], 2);
            $unitId = ! empty($data['organizational_unit_id']) ? (int) $data['organizational_unit_id'] : null;

            $opportunity = Opportunity::query()->create([
                'number' => $this->crmNumbers->next('opportunity'),
                'name' => trim((string) $data['title']),
                'customer_id' => $customer->id,
                'organization_id' => $customer->party_type === CustomerPartyType::Organization ? $customer->organization_id : null,
                'primary_contact_id' => $customer->party_type === CustomerPartyType::Individual ? $customer->contact_id : null,
                'pipeline_stage_id' => $wonStage->id,
                'opportunity_status' => 'won',
                'deal_type' => 'tender',
                'tender_reference' => isset($data['tender_reference']) ? trim((string) $data['tender_reference']) ?: null : null,
                'estimated_amount' => $contractValue,
                'probability' => 100,
                'currency' => $currency,
                'expected_close_date' => $awardDate->toDateString(),
                'actual_close_date' => $awardDate->toDateString(),
                'won_at' => $awardDate->startOfDay(),
                'owner_id' => ! empty($data['owner_id']) ? (int) $data['owner_id'] : $actor->id,
                'assigned_to_id' => ! empty($data['assigned_to_id']) ? (int) $data['assigned_to_id'] : $actor->id,
                'organizational_unit_id' => $unitId,
                'project_id' => ! empty($data['project_id']) ? (int) $data['project_id'] : null,
                'notes' => isset($data['notes']) ? trim((string) $data['notes']) ?: null : null,
                'created_by_user_id' => $actor->id,
                'updated_by_user_id' => $actor->id,
            ]);

            OpportunityStageHistory::query()->create([
                'opportunity_id' => $opportunity->id,
                'from_stage_id' => null,
                'to_stage_id' => $wonStage->id,
                'changed_by' => $actor->id,
                'note' => 'Registered won tender'.($opportunity->tender_reference ? " ({$opportunity->tender_reference})" : ''),
            ]);

            $this->crmAudit->record($opportunity, 'created', $actor, [
                'source' => 'won_tender',
                'tender_reference' => $opportunity->tender_reference,
                'contract_value' => $contractValue,
                'organizational_unit_id' => $opportunity->organizational_unit_id,
                'project_id' => $opportunity->project_id,
            ]);

            $invoice = null;
            $createInvoice = filter_var($data['create_invoice'] ?? true, FILTER_VALIDATE_BOOLEAN);

            if ($createInvoice) {
                $revenueAccountId = ! empty($data['revenue_account_id'])
                    ? (int) $data['revenue_account_id']
                    : (int) (FinanceAccount::query()->where('code', '4000')->value('id')
                        ?? FinanceAccount::query()->where('type', 'revenue')->where('is_active', true)->orderBy('code')->value('id'));

                if ($revenueAccountId <= 0) {
                    throw ValidationException::withMessages([
                        'revenue_account_id' => 'Select an active revenue account to generate the tender invoice.',
                    ]);
                }

                $invoiceAmount = isset($data['invoice_amount']) && $data['invoice_amount'] !== '' && $data['invoice_amount'] !== null
                    ? round((float) $data['invoice_amount'], 2)
                    : $contractValue;

                $issueDate = ! empty($data['issue_date'])
                    ? CarbonImmutable::parse((string) $data['issue_date'])->toDateString()
                    : $awardDate->toDateString();

                $dueDate = ! empty($data['due_date'])
                    ? CarbonImmutable::parse((string) $data['due_date'])->toDateString()
                    : CarbonImmutable::parse($issueDate)->addDays(30)->toDateString();

                $lineDescription = trim((string) ($data['invoice_description'] ?? ''))
                    ?: 'Tender Contract: '.$opportunity->name.($opportunity->tender_reference ? " ({$opportunity->tender_reference})" : '');

                $invoice = $this->invoices->createDraft([
                    'customer_id' => $customer->id,
                    'opportunity_id' => $opportunity->id,
                    'project_id' => $opportunity->project_id,
                    'cost_center_id' => ! empty($data['cost_center_id']) ? (int) $data['cost_center_id'] : null,
                    'issue_date' => $issueDate,
                    'due_date' => $dueDate,
                    'currency' => $currency,
                    'notes' => $opportunity->tender_reference
                        ? "Tender Ref: {$opportunity->tender_reference}".($opportunity->notes ? "\n{$opportunity->notes}" : '')
                        : $opportunity->notes,
                    'items' => [
                        [
                            'description' => $lineDescription,
                            'quantity' => 1,
                            'unit_price' => $invoiceAmount,
                            'account_id' => $revenueAccountId,
                            'tax_rate_id' => ! empty($data['tax_rate_id']) ? (int) $data['tax_rate_id'] : null,
                        ],
                    ],
                ], $actor);

                if (filter_var($data['send_invoice'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
                    $invoice = $this->invoices->send($invoice, $actor);
                }
            }

            return [
                'opportunity' => $opportunity->fresh(['customer.organization', 'customer.contact', 'organizationalUnit', 'project']),
                'customer' => $customer,
                'invoice' => $invoice,
            ];
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function resolveCustomer(array $data, User $actor): Customer
    {
        if (! empty($data['customer_id'])) {
            return Customer::query()->with(['organization', 'contact'])->findOrFail((int) $data['customer_id']);
        }

        $orgName = trim((string) ($data['new_organization_name'] ?? ''));
        if ($orgName === '') {
            throw ValidationException::withMessages([
                'customer_id' => 'Select an existing customer or provide a new awarding organization name.',
            ]);
        }

        $unitId = ! empty($data['organizational_unit_id']) ? (int) $data['organizational_unit_id'] : null;

        $organization = Organization::query()->create([
            'number' => $this->crmNumbers->next('organization'),
            'name' => $orgName,
            'owner_id' => $actor->id,
            'organizational_unit_id' => $unitId,
        ]);

        $customer = Customer::query()->create([
            'number' => $this->crmNumbers->next('customer'),
            'party_type' => CustomerPartyType::Organization,
            'organization_id' => $organization->id,
            'contact_id' => null,
            'status' => CustomerStatus::Active,
            'owner_id' => $actor->id,
            'organizational_unit_id' => $unitId,
        ]);

        return $customer->load(['organization', 'contact']);
    }
}
