import { Link, useForm, usePage } from '@inertiajs/react';
import PerformancePage from '@/components/performance/performance-page';
import { CycleCriteriaFields, CycleDetailsFields, CycleScopeFields, emptyCycle, submitCriteria, type CycleOptions } from '@/components/performance/cycle-form';
import { Button } from '@/components/shadcn/button';

type Props = { options: CycleOptions; employee_count: number };

const Panel = ({ title, children }: { title: string; children: React.ReactNode }) => (
    <section className="rounded-2xl border border-border bg-card p-6">
        <h2 className="mb-4 text-lg font-bold text-foreground">{title}</h2>
        {children}
    </section>
);

export default function CycleCreate() {
    const { options, employee_count } = usePage<Props>().props;
    const form = useForm(emptyCycle());
    const error = (form.errors as Record<string, string>).cycle;

    const submit = () => {
        form.transform((data) => ({ ...data, criteria_ids: submitCriteria(data.criteria_ids, options.criteria) }));
        form.post('/performance/cycles');
    };

    return (
        <PerformancePage
            crumb="New cycle"
            title="New cycle"
            description="Created as a draft. Open it to create the reviews."
            actions={
                <Button asChild variant="outline">
                    <Link href="/performance/cycles">Cancel</Link>
                </Button>
            }
        >
            <form
                className="space-y-5"
                onSubmit={(event) => {
                    event.preventDefault();
                    submit();
                }}
            >
                <div className="grid items-start gap-5 lg:grid-cols-[minmax(0,7fr)_minmax(0,4fr)]">
                    <Panel title="Cycle details">
                        <CycleDetailsFields form={form} />
                    </Panel>
                    <div className="space-y-5">
                        <Panel title="Who takes part">
                            <CycleScopeFields form={form} options={options} employeeCount={employee_count} />
                        </Panel>
                        <Panel title="Rating criteria">
                            <CycleCriteriaFields form={form} options={options} />
                        </Panel>
                    </div>
                </div>

                {error && (
                    <p role="alert" className="text-sm text-destructive">
                        {error}
                    </p>
                )}

                <div className="flex justify-end gap-2">
                    <Button asChild variant="outline">
                        <Link href="/performance/cycles">Cancel</Link>
                    </Button>
                    <Button disabled={form.processing}>Create draft</Button>
                </div>
            </form>
        </PerformancePage>
    );
}
