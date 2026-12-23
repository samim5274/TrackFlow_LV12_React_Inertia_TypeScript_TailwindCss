<?php

namespace App\Http\Requests;

use App\Services\Tracking\ProviderRegistry;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class AnalyticsFilterRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'from' => ['nullable', 'required_with:to', 'date_format:Y-m-d', 'after:2020-01-01'],
            'to' => ['nullable', 'required_with:from', 'date_format:Y-m-d', 'after_or_equal:from', function ($attribute, $value, $fail) {
                if (strtotime((string) $value) - strtotime((string) $this->input('from')) > 366 * 86400) {
                    $fail(__('The range may cover at most 366 days.'));
                }
            }],
            'website_id' => ['nullable', 'integer', 'exists:websites,id'],
            'platform' => ['nullable', Rule::in(ProviderRegistry::keys())],
            'event_name' => ['nullable', 'string', 'max:100'],
        ];
    }
}
