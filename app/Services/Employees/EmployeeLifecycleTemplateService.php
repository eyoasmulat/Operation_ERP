<?php

namespace App\Services\Employees;

use App\Models\EmployeeLifecycleTemplate;
use App\Models\User;
use DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Configure onboarding and offboarding checklists. Steps are copied onto a case
 * when a process starts; editing a template never rewrites an open or closed case.
 */
final class EmployeeLifecycleTemplateService
{
    /**
     * @param  array{
     *     type: string,
     *     name: string,
     *     code: string,
     *     description?: ?string,
     *     is_default?: bool,
     *     steps: list<array{title: string, is_required?: bool}>
     * }  $data
     */
    public function create(array $data, ?User $actor = null): EmployeeLifecycleTemplate
    {
        return DB::transaction(function () use ($data): EmployeeLifecycleTemplate {
            $template = EmployeeLifecycleTemplate::query()->create([
                'type' => $data['type'],
                'name' => $data['name'],
                'code' => $data['code'],
                'description' => $data['description'] ?? null,
                'is_active' => true,
                'is_default' => false,
            ]);

            $this->syncSteps($template, $data['steps']);

            if (! empty($data['is_default'])) {
                $this->makeDefault($template);
            }

            return $template->load('steps');
        });
    }

    /**
     * @param  array{
     *     name: string,
     *     code: string,
     *     description?: ?string,
     *     is_default?: bool,
     *     steps: list<array{title: string, is_required?: bool}>
     * }  $data
     */
    public function update(EmployeeLifecycleTemplate $template, array $data, ?User $actor = null): EmployeeLifecycleTemplate
    {
        return DB::transaction(function () use ($template, $data): EmployeeLifecycleTemplate {
            $template->fill([
                'name' => $data['name'],
                'code' => $data['code'],
                'description' => $data['description'] ?? null,
            ])->save();

            $this->syncSteps($template, $data['steps']);

            if (array_key_exists('is_default', $data)) {
                if ($data['is_default']) {
                    $this->makeDefault($template);
                } elseif ($template->is_default) {
                    $template->forceFill(['is_default' => false])->save();
                }
            }

            return $template->load('steps');
        });
    }

    public function activate(EmployeeLifecycleTemplate $template): EmployeeLifecycleTemplate
    {
        $template->forceFill(['is_active' => true])->save();

        return $template;
    }

    public function deactivate(EmployeeLifecycleTemplate $template): EmployeeLifecycleTemplate
    {
        if ($template->is_default) {
            throw new DomainException('Clear the default flag before deactivating this template, or make another template the default first.');
        }

        $template->forceFill(['is_active' => false])->save();

        return $template;
    }

    public function makeDefault(EmployeeLifecycleTemplate $template): EmployeeLifecycleTemplate
    {
        if (! $template->is_active) {
            throw new DomainException('Only an active template can be the default.');
        }

        return DB::transaction(function () use ($template): EmployeeLifecycleTemplate {
            EmployeeLifecycleTemplate::query()
                ->where('type', $template->type)
                ->where('id', '!=', $template->getKey())
                ->where('is_default', true)
                ->update(['is_default' => false]);

            $template->forceFill(['is_default' => true])->save();

            return $template;
        });
    }

    /**
     * Active templates of a type, for starting a case. Default first, then name.
     *
     * @return list<array{id: int, name: string, code: string, is_default: bool, steps_count: int}>
     */
    public function optionsFor(string $type): array
    {
        return EmployeeLifecycleTemplate::query()
            ->active()
            ->ofType($type)
            ->withCount('steps')
            ->orderByDesc('is_default')
            ->orderBy('name')
            ->get()
            ->map(fn (EmployeeLifecycleTemplate $t) => [
                'id' => $t->id,
                'name' => $t->name,
                'code' => $t->code,
                'is_default' => $t->is_default,
                'steps_count' => $t->steps_count,
            ])->all();
    }

    public static function normalizeCode(string $code): string
    {
        return Str::upper(trim($code));
    }

    /**
     * @param  list<array{title: string, is_required?: bool}>  $steps
     */
    private function syncSteps(EmployeeLifecycleTemplate $template, array $steps): void
    {
        $template->steps()->delete();

        foreach (array_values($steps) as $index => $step) {
            $title = trim((string) ($step['title'] ?? ''));

            if ($title === '') {
                continue;
            }

            $template->steps()->create([
                'title' => $title,
                'is_required' => (bool) ($step['is_required'] ?? true),
                'position' => $index,
            ]);
        }
    }
}
