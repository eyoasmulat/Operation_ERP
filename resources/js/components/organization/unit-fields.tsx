
import { useForm } from '@inertiajs/react';
import { Input } from '@/components/shadcn/input';
import { Label } from '@/components/shadcn/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/shadcn/select';

export type UnitData = {
    id: number;
    name: string;
    code: string | null;
    type: string;
    parent_id: number | null;
    is_active: boolean;
    status: 'active' | 'inactive' | 'scheduled' | 'ended';
    starts_on: string | null;
    ends_on: string | null;
    lead_employee_profile_id: number | null;
};

export type UnitFormProps = {
    unit: UnitData | null;
    parents: { id: number; label: string }[];
    types: { key: string; label: string }[];
    lead_options: { id: number; label: string }[];
    unit_roles: {
        id: number;
        role: string | null;
        include_descendants: boolean;
        reason: string | null;
        starts_at: string | null;
        expires_at: string | null;
        status: string;
    }[];
    role_options: { id: number; name: string; description: string | null }[];
    members: { id: number; employee_number: string; full_name: string; is_primary: boolean }[];
    hidden_members_count: number;
    candidates: { id: number; label: string }[];
    can: { update: boolean; deactivate: boolean; viewRoles: boolean; assignRoles: boolean };
};

export type UnitFormData = {
    name: string;
    code: string;
    type: string;
    parent_id: string;
    starts_on: string;
    ends_on: string;
    lead_employee_profile_id: string;
};

export function useUnitForm(unit: UnitData | null) {
    return useForm<UnitFormData>({
        name: unit?.name ?? '',
        code: unit?.code ?? '',
        type: unit?.type ?? 'department',
        parent_id: unit?.parent_id == null ? '' : String(unit.parent_id),
        starts_on: unit?.starts_on ?? '',
        ends_on: unit?.ends_on ?? '',
        lead_employee_profile_id: unit?.lead_employee_profile_id == null ? '' : String(unit.lead_employee_profile_id),
    });
}

export type UnitFormHandle = ReturnType<typeof useUnitForm>;

const NONE = '__none__';

function Hint({ error, children }: { error?: string; children?: string }) {
    if (error) {
        return (
            <p role="alert" className="mt-1.5 text-sm text-destructive">
                {error}
            </p>
        );
    }

    return children ? <p className="mt-1.5 text-xs text-muted-foreground">{children}</p> : null;
}

/** The unit form fields, shared by the add/edit dialog and the full unit page. */
export default function UnitFields({
    form,
    parents,
    types,
    lead_options,
    disabled = false,
    idPrefix = 'unit',
}: Pick<UnitFormProps, 'parents' | 'types' | 'lead_options'> & { form: UnitFormHandle; disabled?: boolean; idPrefix?: string }) {
    const id = (name: string) => `${idPrefix}_${name}`;

    return (
        <div className="grid gap-5 sm:grid-cols-2">
            <div>
                <Label htmlFor={id('name')}>Name</Label>
                <Input
                    id={id('name')}
                    value={form.data.name}
                    onChange={(event) => form.setData('name', event.target.value)}
                    disabled={disabled}
                    aria-invalid={Boolean(form.errors.name)}
                />
                <Hint error={form.errors.name} />
            </div>

            <div>
                <Label htmlFor={id('code')}>Code (optional)</Label>
                <Input
                    id={id('code')}
                    value={form.data.code}
                    onChange={(event) => form.setData('code', event.target.value)}
                    disabled={disabled}
                    aria-invalid={Boolean(form.errors.code)}
                />
                <Hint error={form.errors.code} />
            </div>

            <div>
                <Label htmlFor={id('type')}>Type</Label>
                <Select
                    value={form.data.type}
                    onValueChange={(value) => form.setData('type', value)}
                    disabled={disabled}
                >
                    <SelectTrigger id={id('type')}>
                        <SelectValue placeholder="Select unit type" />
                    </SelectTrigger>
                    <SelectContent>
                        {types.map((type) => (
                            <SelectItem key={type.key} value={type.key}>
                                {type.label}
                            </SelectItem>
                        ))}
                    </SelectContent>
                </Select>
                <Hint error={form.errors.type}>
                    Managed on the Unit types page. Use Working group or Project for temporary units.
                </Hint>
            </div>

            <div>
                <Label htmlFor={id('parent')}>Part of</Label>
                <Select
                    value={form.data.parent_id || NONE}
                    onValueChange={(value) => form.setData('parent_id', value === NONE ? '' : value)}
                    disabled={disabled}
                >
                    <SelectTrigger id={id('parent')}>
                        <SelectValue />
                    </SelectTrigger>
                    <SelectContent>
                        <SelectItem value={NONE}>Top level</SelectItem>
                        {parents.map((parent) => (
                            <SelectItem key={parent.id} value={String(parent.id)}>
                                {parent.label}
                            </SelectItem>
                        ))}
                    </SelectContent>
                </Select>
                <Hint error={form.errors.parent_id}>
                    A unit cannot be placed under itself or its own sub-units.
                </Hint>
            </div>

            <div className="sm:col-span-2">
                <Label htmlFor={id('lead')}>
                    Unit Lead <span className="text-destructive">*</span>
                </Label>

                <Select
                    value={form.data.lead_employee_profile_id}
                    onValueChange={(value) => form.setData('lead_employee_profile_id', value)}
                    disabled={disabled || lead_options.length === 0}
                >
                    <SelectTrigger
                        id={id('lead')}
                        aria-invalid={Boolean(form.errors.lead_employee_profile_id)}
                    >
                        <SelectValue placeholder="Select a unit lead" />
                    </SelectTrigger>

                    <SelectContent>
                        {lead_options.map((option) => (
                            <SelectItem key={option.id} value={String(option.id)}>
                                {option.label}
                            </SelectItem>
                        ))}
                    </SelectContent>
                </Select>

                <Hint error={form.errors.lead_employee_profile_id}>
                    {lead_options.length === 0
                        ? 'No employees are available to assign as unit lead.'
                        : 'Required. Select the head of this unit, team lead or project lead.'}
                </Hint>
            </div>

            <div>
                <Label htmlFor={id('starts')}>Starts on (optional)</Label>
                <Input
                    id={id('starts')}
                    type="date"
                    value={form.data.starts_on}
                    onChange={(event) => form.setData('starts_on', event.target.value)}
                    disabled={disabled}
                />
                <Hint error={form.errors.starts_on}>
                    Leave both dates empty for a permanent unit.
                </Hint>
            </div>

            <div>
                <Label htmlFor={id('ends')}>Ends on (optional)</Label>
                <Input
                    id={id('ends')}
                    type="date"
                    value={form.data.ends_on}
                    onChange={(event) => form.setData('ends_on', event.target.value)}
                    disabled={disabled}
                />
                <Hint error={form.errors.ends_on}>
                    After this day the unit stops giving its members any access.
                </Hint>
            </div>
        </div>
    );
}
