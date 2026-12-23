<?php

namespace App\Http\Requests;

use App\Services\Tracking\IngestionService;
use App\Services\Tracking\MappingResolver;
use App\Services\Tracking\ProviderRegistry;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class MappingRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'website_id' => ['required', 'integer', 'exists:websites,id'],
            'platform' => ['required', Rule::in(ProviderRegistry::keys())],
            'tracking_pixel_id' => ['nullable', 'integer', function ($attribute, $value, $fail) {
                $valid = DB::table('tracking_pixel_website as pw')->join('tracking_pixels as p', 'p.id', '=', 'pw.tracking_pixel_id')
                    ->join('integrations as i', 'i.id', '=', 'p.integration_id')
                    ->where(['pw.website_id' => $this->input('website_id'), 'p.id' => $value, 'i.platform' => $this->input('platform')])->exists();
                if (! $valid) {
                    $fail(__('Choose a pixel of this platform that is assigned to the website.'));
                }
            }],
            'source_event' => ['required', 'string', 'regex:'.IngestionService::NAME_PATTERN],
            'target_event' => ['required', 'string', 'regex:'.IngestionService::NAME_PATTERN],
            'is_enabled' => ['boolean'],
            'priority' => ['integer', 'between:1,1000'],
            'conditions' => ['array', 'max:10'],
            'conditions.*.field' => ['required', 'string', 'max:200', 'regex:'.MappingResolver::FIELD_PATTERN],
            'conditions.*.operator' => ['required', Rule::in(MappingResolver::OPERATORS)],
            'conditions.*.value' => ['nullable', 'string', 'max:500'],
            'parameters' => ['array', 'max:20'],
            'parameters.*.target_key' => ['required', 'string', 'regex:/^[A-Za-z][A-Za-z0-9_]{0,99}$/', 'distinct'],
            'parameters.*.source_type' => ['required', Rule::in(['field', 'static'])],
            'parameters.*.source_value' => ['required', 'string', 'max:500', function ($attribute, $value, $fail) {
                $type = data_get($this->all(), str_replace('source_value', 'source_type', $attribute));
                if ($type === 'field' && ! preg_match(MappingResolver::FIELD_PATTERN, $value)) {
                    $fail(__('Use a field such as custom_data.order_id.'));
                }
            }],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'conditions.*.field.regex' => __('Use a field such as custom_data.value or event_source_url.'),
            'parameters.*.target_key.regex' => __('Use letters, digits and underscores.'),
        ];
    }
}
