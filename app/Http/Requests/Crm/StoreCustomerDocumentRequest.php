<?php

namespace App\Http\Requests\Crm;

use App\Services\Settings\SettingsService;
use Illuminate\Foundation\Http\FormRequest;
use Throwable;

class StoreCustomerDocumentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('crm_customers.manage_documents') ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $maxKb = null;
        $mimes = null;

        if (app()->bound(SettingsService::class)) {
            try {
                $maxKb = (int) app(SettingsService::class)->get('uploads.customer_documents.max_kb');
                $mimes = (array) app(SettingsService::class)->get('uploads.customer_documents.types');
            } catch (Throwable) {
                // Fall back to config below
            }
        }

        $maxKb = $maxKb ?? (int) config('crm.documents.max_kb', 10240);
        $mimes = $mimes ?? (array) config('crm.documents.mimes', ['pdf', 'jpg', 'jpeg', 'png', 'docx', 'xlsx']);

        $mimesRule = empty($mimes) ? 'mimes:pdf,jpg,jpeg,png,docx,xlsx' : 'mimes:'.implode(',', $mimes);

        return [
            'file' => ['required', 'file', "max:{$maxKb}", $mimesRule],
        ];
    }
}
