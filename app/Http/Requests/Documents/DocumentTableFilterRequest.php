<?php

namespace App\Http\Requests\Documents;

use Illuminate\Foundation\Http\FormRequest;

class DocumentTableFilterRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        $rules = [
            'type' => ['nullable', 'string', 'max:50'],
            'category' => ['nullable', 'string', 'max:50'],
            'status' => ['nullable', 'string', 'max:50'],
            'unit' => ['nullable', 'integer'],
            'owner' => ['nullable', 'integer'],
            'mine' => ['nullable', 'boolean'],
            'awaiting' => ['nullable', 'boolean'],
            'expiring' => ['nullable', 'boolean'],
            'review_due' => ['nullable', 'boolean'],
            'archived_only' => ['nullable', 'boolean'],
            'search' => ['nullable'],
            'format' => ['nullable', 'in:csv,xlsx'],
            'queue' => ['nullable', 'boolean'],
        ];

        foreach (array_keys((array) config('documents.linkable', [])) as $linkType) {
            $rules[$linkType] = ['nullable', 'integer'];
        }

        return $rules;
    }

    /**
     * @return array{
     *     type?: ?string,
     *     category?: ?string,
     *     status?: ?string,
     *     unit?: ?int,
     *     owner?: ?int,
     *     mine?: bool,
     *     awaiting?: bool,
     *     expiring?: bool,
     *     review_due?: bool,
     *     archived_only?: bool,
     *     project?: ?int,
     *     task?: ?int,
     *     ticket?: ?int,
     *     employee?: ?int
     * }
     */
    public function filters(): array
    {
        $filters = [
            'type' => filled($this->query('type')) && $this->query('type') !== 'all' ? (string) $this->query('type') : null,
            'category' => filled($this->query('category')) && $this->query('category') !== 'all' ? (string) $this->query('category') : null,
            'status' => filled($this->query('status')) && $this->query('status') !== 'all' ? (string) $this->query('status') : null,
            'unit' => $this->filled('unit') ? (int) $this->query('unit') : null,
            'owner' => $this->filled('owner') ? (int) $this->query('owner') : null,
            'mine' => $this->boolean('mine'),
            'awaiting' => $this->boolean('awaiting'),
            'expiring' => $this->boolean('expiring'),
            'review_due' => $this->boolean('review_due'),
            'archived_only' => $this->boolean('archived_only'),
        ];

        foreach (array_keys((array) config('documents.linkable', [])) as $linkType) {
            $filters[$linkType] = $this->filled($linkType) ? (int) $this->query($linkType) : null;
        }

        return $filters;
    }
}
