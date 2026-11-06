<?php

namespace App\Services\Search;

use App\Models\Contact;
use App\Models\Customer;
use App\Models\EmployeeProfile;
use App\Models\Lead;
use App\Models\Opportunity;
use App\Models\Organization;
use App\Models\Project;
use App\Models\Task;
use App\Models\Ticket;
use App\Models\User;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;

/**
 * Cross-module quick search behind the ⌘K command palette.
 *
 * Every source is narrowed by the very same visibility rule its own list page uses,
 * so a record the person could not open never reaches the palette. Results are grouped
 * by module and capped per source so one busy module cannot flood the list.
 */
final class GlobalSearch
{
    public const MIN_LENGTH = 2;

    /** Results returned per source. */
    public const PER_SOURCE = 5;

    /**
     * @return list<array{key: string, label: string, items: list<array<string, mixed>>}>
     */
    public function search(User $user, string $term): array
    {
        $term = trim($term);

        if (mb_strlen($term) < self::MIN_LENGTH) {
            return [];
        }

        $like = '%'.addcslashes($term, '%_\\').'%';

        $groups = [
            $this->group('people', 'People', $this->people($user, $like), function (EmployeeProfile $employee): array {
                return [
                    'title' => $employee->full_name,
                    'subtitle' => $this->join([$employee->job_title, $employee->employee_number]),
                    'url' => route('employees.show', $employee),
                ];
            }),
            $this->group('projects', 'Projects', $this->projects($user, $like), function (Project $project): array {
                return [
                    'title' => $project->name,
                    'subtitle' => $this->join([$project->project_number, $project->description], 80),
                    'url' => route('projects.show', $project),
                ];
            }),
            $this->group('tasks', 'Tasks', $this->tasks($user, $like), function (Task $task): array {
                return [
                    'title' => $task->title,
                    'subtitle' => $this->join([$task->task_number, $task->project?->name]),
                    'url' => route('tasks.show', $task),
                ];
            }),
            $this->group('tickets', 'Tickets', $this->tickets($user, $like), function (Ticket $ticket): array {
                return [
                    'title' => $ticket->title,
                    'subtitle' => $this->join([$ticket->ticket_number, $ticket->severity?->value ?? $ticket->severity]),
                    'url' => route('tickets.show', $ticket),
                ];
            }),
            $this->group('leads', 'Leads', $this->leads($user, $like), function (Lead $lead): array {
                return [
                    'title' => $lead->fullName(),
                    'subtitle' => $this->join([$lead->company_name, $lead->number]),
                    'url' => route('crm.leads.show', $lead),
                ];
            }),
            $this->group('contacts', 'Contacts', $this->contacts($user, $like), function (Contact $contact): array {
                return [
                    'title' => $contact->fullName(),
                    'subtitle' => $this->join([$contact->organization?->name, $contact->number]),
                    'url' => route('crm.contacts.show', $contact),
                ];
            }),
            $this->group('opportunities', 'Opportunities', $this->opportunities($user, $like), function (Opportunity $opportunity): array {
                return [
                    'title' => $opportunity->name,
                    'subtitle' => $this->join([$opportunity->number, $opportunity->currency]),
                    'url' => route('crm.opportunities.show', $opportunity),
                ];
            }),
            $this->group('customers', 'Customers', $this->customers($user, $like), function (Customer $customer): array {
                return [
                    'title' => $customer->displayName(),
                    'subtitle' => $this->join([$customer->number, $customer->organization?->name]),
                    'url' => route('crm.customers.show', $customer),
                ];
            }),
            $this->group('organizations', 'Organizations', $this->organizations($user, $like), function (Organization $organization): array {
                return [
                    'title' => $organization->name,
                    'subtitle' => $this->join([$organization->legal_name, $organization->number]),
                    'url' => route('crm.organizations.show', $organization),
                ];
            }),
        ];

        return array_values(array_filter($groups, static fn (array $group): bool => $group['items'] !== []));
    }

    /**
     * Runs one permission-scoped source and shapes it into a palette group.
     *
     * @param  Closure(EloquentModel): array<string, mixed>  $shape
     * @return array{key: string, label: string, items: list<array<string, mixed>>}
     */
    private function group(string $key, string $label, Builder $query, Closure $shape): array
    {
        $items = [];

        foreach ($query->limit(self::PER_SOURCE)->get() as $record) {
            $items[] = array_merge(['group' => $key, 'id' => $record->getKey()], $shape($record));
        }

        return ['key' => $key, 'label' => $label, 'items' => $items];
    }

    /**
     * Joins the non-empty parts of a subtitle, truncated so a long description cannot
     * break the palette's layout.
     *
     * @param  list<string|null>  $parts
     */
    private function join(array $parts, int $max = 80): ?string
    {
        $text = collect($parts)
            ->filter(static fn (mixed $part): bool => $part !== null && $part !== '')
            ->map(static fn (mixed $part): string => trim((string) $part))
            ->implode(' · ');

        return $text === '' ? null : Str::limit($text, $max, '…');
    }

    private function people(User $user, string $like): Builder
    {
        return EmployeeProfile::query()
            ->accessibleBy($user, 'employees.view')
            ->whereNull('employee_profiles.deleted_at')
            ->where(function (Builder $query) use ($like): void {
                $query->whereRaw("LOWER(COALESCE(employee_profiles.full_name, '')) LIKE ? ESCAPE '\\'", [$like])
                    ->orWhereRaw("LOWER(COALESCE(employee_profiles.employee_number, '')) LIKE ? ESCAPE '\\'", [$like])
                    ->orWhereRaw("LOWER(COALESCE(employee_profiles.job_title, '')) LIKE ? ESCAPE '\\'", [$like]);
            });
    }

    private function projects(User $user, string $like): Builder
    {
        return Project::query()
            ->visibleTo($user)
            ->where(function (Builder $query) use ($like): void {
                $query->whereRaw("LOWER(COALESCE(projects.name, '')) LIKE ? ESCAPE '\\'", [$like])
                    ->orWhereRaw("LOWER(COALESCE(projects.project_number, '')) LIKE ? ESCAPE '\\'", [$like]);
            });
    }

    private function tasks(User $user, string $like): Builder
    {
        return Task::query()
            ->visibleTo($user)
            ->with('project:id,name')
            ->where(function (Builder $query) use ($like): void {
                $query->whereRaw("LOWER(COALESCE(tasks.title, '')) LIKE ? ESCAPE '\\'", [$like])
                    ->orWhereRaw("LOWER(COALESCE(tasks.task_number, '')) LIKE ? ESCAPE '\\'", [$like]);
            });
    }

    private function tickets(User $user, string $like): Builder
    {
        return Ticket::query()
            ->visibleTo($user)
            ->where(function (Builder $query) use ($like): void {
                $query->whereRaw("LOWER(COALESCE(tickets.title, '')) LIKE ? ESCAPE '\\'", [$like])
                    ->orWhereRaw("LOWER(COALESCE(tickets.ticket_number, '')) LIKE ? ESCAPE '\\'", [$like]);
            });
    }

    private function leads(User $user, string $like): Builder
    {
        return Lead::query()
            ->accessibleBy($user, 'crm_leads.view')
            ->whereNull('leads.deleted_at')
            ->where(function (Builder $query) use ($like): void {
                $query->whereRaw("LOWER(COALESCE(leads.first_name, '') || ' ' || COALESCE(leads.last_name, '')) LIKE ? ESCAPE '\\'", [$like])
                    ->orWhereRaw("LOWER(COALESCE(leads.company_name, '')) LIKE ? ESCAPE '\\'", [$like])
                    ->orWhereRaw("LOWER(COALESCE(leads.number, '')) LIKE ? ESCAPE '\\'", [$like]);
            });
    }

    private function contacts(User $user, string $like): Builder
    {
        return Contact::query()
            ->accessibleBy($user, 'crm_contacts.view')
            ->whereNull('contacts.deleted_at')
            ->with('organization:id,name')
            ->where(function (Builder $query) use ($like): void {
                $query->whereRaw("LOWER(COALESCE(contacts.first_name, '') || ' ' || COALESCE(contacts.last_name, '')) LIKE ? ESCAPE '\\'", [$like])
                    ->orWhereRaw("LOWER(COALESCE(contacts.email, '')) LIKE ? ESCAPE '\\'", [$like])
                    ->orWhereRaw("LOWER(COALESCE(contacts.number, '')) LIKE ? ESCAPE '\\'", [$like]);
            });
    }

    private function opportunities(User $user, string $like): Builder
    {
        return Opportunity::query()
            ->accessibleBy($user, 'crm_opportunities.view')
            ->whereNull('opportunities.deleted_at')
            ->where(function (Builder $query) use ($like): void {
                $query->whereRaw("LOWER(COALESCE(opportunities.name, '')) LIKE ? ESCAPE '\\'", [$like])
                    ->orWhereRaw("LOWER(COALESCE(opportunities.number, '')) LIKE ? ESCAPE '\\'", [$like]);
            });
    }

    private function customers(User $user, string $like): Builder
    {
        return Customer::query()
            ->accessibleBy($user, 'crm_customers.view')
            ->whereNull('customers.deleted_at')
            ->with(['organization:id,name', 'contact:id,first_name,last_name'])
            ->where(function (Builder $query) use ($like): void {
                $query->whereRaw("LOWER(COALESCE(customers.number, '')) LIKE ? ESCAPE '\\'", [$like])
                    ->orWhereExists(function ($sub) use ($like): void {
                        $sub->from('organizations')
                            ->selectRaw('1')
                            ->whereColumn('organizations.id', 'customers.organization_id')
                            ->whereNull('organizations.deleted_at')
                            ->whereRaw("LOWER(COALESCE(organizations.name, '')) LIKE ? ESCAPE '\\'", [$like]);
                    });
            });
    }

    private function organizations(User $user, string $like): Builder
    {
        return Organization::query()
            ->accessibleBy($user, 'crm_organizations.view')
            ->whereNull('organizations.deleted_at')
            ->where(function (Builder $query) use ($like): void {
                $query->whereRaw("LOWER(COALESCE(organizations.name, '')) LIKE ? ESCAPE '\\'", [$like])
                    ->orWhereRaw("LOWER(COALESCE(organizations.legal_name, '')) LIKE ? ESCAPE '\\'", [$like])
                    ->orWhereRaw("LOWER(COALESCE(organizations.number, '')) LIKE ? ESCAPE '\\'", [$like]);
            });
    }
}
