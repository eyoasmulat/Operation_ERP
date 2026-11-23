<?php

namespace App\Policies\Finance;

use App\Models\FinanceInvoice;
use App\Models\User;

class FinanceInvoicePolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->can('finance_invoices.view');
    }

    public function view(User $actor, FinanceInvoice $invoice): bool
    {
        return $actor->can('finance_invoices.view');
    }

    public function create(User $actor): bool
    {
        return $actor->can('finance_invoices.create');
    }

    public function update(User $actor, FinanceInvoice $invoice): bool
    {
        return $invoice->isDraft() && $actor->can('finance_invoices.update');
    }

    public function send(User $actor, FinanceInvoice $invoice): bool
    {
        return $invoice->isDraft() && $actor->can('finance_invoices.send');
    }

    public function recordPayment(User $actor, FinanceInvoice $invoice): bool
    {
        return ! $invoice->isDraft() && ! $invoice->isVoid() && ! $invoice->isPaid() && $actor->can('finance_invoices.record_payment');
    }

    public function void(User $actor, FinanceInvoice $invoice): bool
    {
        return ! $invoice->isVoid()
            && (float) $invoice->amount_paid <= 0
            && (float) $invoice->credited_total <= 0
            && $actor->can('finance_invoices.void');
    }

    public function issueCreditNote(User $actor, FinanceInvoice $invoice): bool
    {
        return ! $invoice->isDraft()
            && ! $invoice->isVoid()
            && ! $invoice->isPaid()
            && (float) $invoice->balance_due > 0
            && $actor->can('finance_invoices.void');
    }
}
