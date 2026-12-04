
import { useForm } from '@inertiajs/react';
import { Input } from '@/components/shadcn/input';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/shadcn/select';
import FormField from '@/components/ui/form-field';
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
    default_parent_id: number | null;
    parents: { id: number; label: string }[];
    types: { key: string; label: string }[];
    lead_options: { id: number; label: string; unit_id?: number; is_current?: boolean }[];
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
    unit_assigned_roles?: { id: number; name: string; description: string | null }[];
    unit_assigned_roles_by_unit?: Record<number, { id: number; name: string; description: string | null }[]>;
    members: { id: number; employee_number: string; full_name: string; unit_name?: string; is_primary: boolean; roles?: { id: number; name: string }[] }[];
    parent_members: {
        id: number;
        employee_profile_id: number;
        full_name: string;
        employee_number: string;
        is_primary: boolean;
    }[];
    hidden_members_count: number;
    is_unit_lead: boolean;
    candidates: {
        id: number;
        label: string;
        has_user_account: boolean;
    }[];
    can: {
        update: boolean;
        deactivate: boolean;
        viewRoles: boolean;
        assignRoles: boolean;
        addMembers: boolean;
        moveMembers: boolean;
    };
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

export function useUnitForm(unit: UnitData | null, defaultParentId: number | null = null) {
    return useForm<UnitFormData>({
        name: unit?.name ?? '',
        code: unit?.code ?? '',
        type: unit?.type ?? 'department',
        parent_id: unit === null
            ? defaultParentId === null ? '' : String(defaultParentId)
            : unit.parent_id === null ? '' : String(unit.parent_id),
        starts_on: unit?.starts_on ?? '',
        ends_on: unit?.ends_on ?? '',
        lead_employee_profile_id:
            unit?.lead_employee_profile_id == null
                ? ''
                : String(unit.lead_employee_profile_id),
    });
}

export type UnitFormHandle = ReturnType<typeof useUnitForm>;

const NONE = '__none__';

function Hint({
    error,
    children,
}: {
    error?: string;
    children?: string;
}) {
    if (error) {
        return (
            <p role="alert" className="mt-1.5 text-sm text-destructive">
                {error}
            </p>
        );
    }

    return children ? (
        <p className="mt-1.5 text-xs text-muted-foreground">
            {children}
        </p>
    ) : null;
}

/** The unit form fields, shared by the add/edit dialog and the full unit page. */
export default function UnitFields({
    form,
    parents,
    types,
    lead_options,
    disabled = false,
    idPrefix = 'unit',
    unitId,
    isUnitLead = false,
}: Pick<UnitFormProps, 'parents' | 'types' | 'lead_options'> & {
    form: UnitFormHandle;
    disabled?: boolean;
    idPrefix?: string;
    unitId?: number;
    isUnitLead?: boolean;
}) {
    const id = (name: string) => `${idPrefix}_${name}`;
    const availableLeadOptions = lead_options.filter((option) => {
        if (!isUnitLead || option.unit_id === undefined) {
            return true;
        }

        return option.is_current === true
            || String(option.unit_id) === form.data.parent_id
            || option.unit_id === unitId;
    });

    return (
        <div className="grid gap-5 sm:grid-cols-2">
            <FormField
                label="Name"
                htmlFor={id('name')}
                required
                error={form.errors.name}
            >
                <Input
                    id={id('name')}
                    value={form.data.name}
                    onChange={(event) =>
                        form.setData('name', event.target.value)
                    }
                    disabled={disabled}
                    aria-invalid={Boolean(form.errors.name)}
                />
            </FormField>

            <FormField
                label="Code (optional)"
                htmlFor={id('code')}
                error={form.errors.code}
            >
                <Input
                    id={id('code')}
                    value={form.data.code}
                    onChange={(event) =>
                        form.setData('code', event.target.value)
                    }
                    disabled={disabled}
                    aria-invalid={Boolean(form.errors.code)}
                />
            </FormField>

            <FormField
                label="Type"
                htmlFor={id('type')}
                required
                error={form.errors.type}
            >
                <>
                    <Select
                        value={form.data.type}
                        onValueChange={(value) =>
                            form.setData('type', value)
                        }
                        disabled={disabled}
                    >
                        <SelectTrigger id={id('type')}>
                            <SelectValue placeholder="Select unit type" />
                        </SelectTrigger>

                        <SelectContent>
                            {types.map((type) => (
                                <SelectItem
                                    key={type.key}
                                    value={type.key}
                                >
                                    {type.label}
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>

                    <Hint>
                        Managed on the Unit types page. Use Working group or
                        Project for temporary units.
                    </Hint>
                </>
            </FormField>

            <FormField
                label="Part of"
                htmlFor={id('parent')}
                required={isUnitLead}
                error={form.errors.parent_id}
            >
                <>
                    <Select
                        value={form.data.parent_id || NONE}
                        onValueChange={(value) =>
                            form.setData(
                                'parent_id',
                                value === NONE ? '' : value,
                            )
                        }
                        disabled={disabled}
                    >
                        <SelectTrigger id={id('parent')}>
                            <SelectValue placeholder={isUnitLead ? 'Select a parent unit' : 'Top level or choose a parent'} />
                        </SelectTrigger>

                        <SelectContent>
                            {(!isUnitLead || (unitId !== undefined && form.data.parent_id === '')) && (
                                <SelectItem value={NONE}>Top level</SelectItem>
                            )}

                            {parents.map((parent) => (
                                <SelectItem
                                    key={parent.id}
                                    value={String(parent.id)}
                                >
                                    {parent.label}
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>

                    <Hint>
                        {isUnitLead
                            ? 'A parent unit in your led hierarchy is required.'
                            : 'A unit cannot be placed under itself or its own sub-units.'}
                    </Hint>
                </>
            </FormField>

            <div className="sm:col-span-2">
                <FormField
                    label="Unit Lead"
                    htmlFor={id('lead')}
                    required
                    error={form.errors.lead_employee_profile_id}
                >
                    <>
                        <Select
                            value={form.data.lead_employee_profile_id}
                            onValueChange={(value) =>
                                form.setData(
                                    'lead_employee_profile_id',
                                    value,
                                )
                            }
                            disabled={disabled || availableLeadOptions.length === 0}
                        >
                            <SelectTrigger
                                id={id('lead')}
                                aria-invalid={Boolean(
                                    form.errors.lead_employee_profile_id,
                                )}
                            >
                                <SelectValue placeholder="Select a unit lead" />
                            </SelectTrigger>

                            <SelectContent>
                                {availableLeadOptions.map((option) => (
                                    <SelectItem
                                        key={option.id}
                                        value={String(option.id)}
                                    >
                                        {option.label}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>

                        <Hint>
                            {availableLeadOptions.length === 0
                                ? 'No employees are available to assign as unit lead.'
                                : 'Required. Select the head of this unit, team lead or project lead.'}
                        </Hint>
                    </>
                </FormField>
            </div>

            <FormField
                label="Starts on (optional)"
                htmlFor={id('starts')}
                error={form.errors.starts_on}
            >
                <>
                    <Input
                        id={id('starts')}
                        type="date"
                        value={form.data.starts_on}
                        onChange={(event) =>
                            form.setData('starts_on', event.target.value)
                        }
                        disabled={disabled}
                    />
                    <Hint>
                        Leave both dates empty for a permanent unit.
                    </Hint>
                </>
            </FormField>

            <FormField
                label="Ends on (optional)"
                htmlFor={id('ends')}
                error={form.errors.ends_on}
            >
                <>
                    <Input
                        id={id('ends')}
                        type="date"
                        value={form.data.ends_on}
                        onChange={(event) =>
                            form.setData('ends_on', event.target.value)
                        }
                        disabled={disabled}
                    />
                    <Hint>
                        After this day the unit stops giving its members any
                        access.
                    </Hint>
                </>
            </FormField>

        </div>
    );
}
