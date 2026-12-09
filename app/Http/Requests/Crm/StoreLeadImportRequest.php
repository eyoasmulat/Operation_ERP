<?php

namespace App\Http\Requests\Crm;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;

class StoreLeadImportRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('crm_leads.import') ?? false;
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'file' => ['required', 'file', 'max:10240', function (string $attribute, mixed $value, \Closure $fail): void {
                if (! $value instanceof UploadedFile) {
                    return;
                }

                $ext = strtolower($value->getClientOriginalExtension() ?: $value->extension() ?: '');

                if (! in_array($ext, ['csv', 'txt', 'xlsx'], true)) {
                    $fail('Please upload a .csv or .xlsx spreadsheet file.');
                }
            }],
        ];
    }
}
