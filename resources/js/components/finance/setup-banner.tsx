import { Link, usePage } from '@inertiajs/react';
import { AlertTriangle } from 'lucide-react';
import type { SharedProps } from '../../types';

/**
 * Amber banner shown on finance pages that stay reachable while setup is
 * incomplete (chart of accounts, fiscal periods) so users know why the rest
 * of Finance is locked. Renders nothing when setup is complete or the shared
 * prop is absent (non-finance pages).
 */
export default function FinanceSetupBanner() {
    const setup = usePage<SharedProps>().props.financeSetup;

    if (!setup || setup.ready) {
        return null;
    }

    const parts: string[] = [];
    if (setup.missing_accounts.length > 0) {
        parts.push(`${setup.missing_accounts.length} system account${setup.missing_accounts.length === 1 ? '' : 's'} missing`);
    }
    if (!setup.has_open_period_for_today) {
        parts.push('no open fiscal period for today');
    }

    return (
        <div
            role="status"
            className="flex flex-wrap items-center gap-x-3 gap-y-1.5 rounded-xl border border-amber-300 bg-amber-50 p-3.5 text-sm text-amber-900"
        >
            <AlertTriangle className="size-4.5 shrink-0 text-amber-600" aria-hidden="true" />
            <span className="font-semibold">Finance setup incomplete{parts.length > 0 ? ` — ${parts.join('; ')}` : ''}.</span>
            <Link href="/finance/setup" className="font-medium underline underline-offset-2 hover:text-amber-950">
                Open setup checklist
            </Link>
        </div>
    );
}
