<?php

namespace App\Http\Requests\Organization;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * Creating a type needs a label (the key is derived from it); renaming only changes the label.
 */
class UnitTypeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // authorized on the route (organizational_units.update)
    }

    protected function prepareForValidation(): void
    {
        if ($this->route('type') === null && is_string($this->input('label'))) {
            $this->merge(['key' => Str::slug($this->input('label'), '_')]);
        }
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        $rules = ['label' => ['required', 'string', 'max:255']];

        if ($this->route('type') === null) {
            $rules['key'] = ['required', 'string', 'max:100', 'regex:/^[a-z][a-z0-9_]*$/', Rule::unique('organizational_unit_types', 'key')];
        }

        return $rules;
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'key.unique' => 'A type with that name already exists.',
            'key.required' => 'Use a name that contains letters.',
            'key.regex' => 'Start the name with a letter.',
        ];
    }
}
