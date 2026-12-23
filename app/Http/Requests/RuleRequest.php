<?php

namespace App\Http\Requests;

use App\Models\Website;
use App\Services\Tracking\IngestionService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class RuleRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'website_id' => ['required', 'integer', 'exists:websites,id'],
            'name' => ['required', 'string', 'max:255'],
            'trigger_type' => ['required', Rule::in(['page_view', 'click', 'form_submit', 'visible'])],
            'selector' => ['nullable', 'required_if:trigger_type,click,visible', 'string', 'max:500', 'not_regex:/[<>{}]\s*script|[{}]/i'],
            'url_operator' => ['required', Rule::in(['any', 'equals', 'contains', 'not_contains', 'starts_with', 'ends_with'])],
            'url_value' => ['nullable', 'required_unless:url_operator,any', 'string', 'max:500'],
            // All must match, together with the first condition above.
            'url_conditions' => ['array', 'max:5'],
            'url_conditions.*.operator' => ['required', Rule::in(['equals', 'contains', 'not_contains', 'starts_with', 'ends_with'])],
            'url_conditions.*.value' => ['required', 'string', 'max:500'],
            // Empty means every pixel of the website.
            'destinations' => ['array', 'max:50'],
            'destinations.*' => ['integer', 'distinct', function ($attribute, $value, $fail) {
                if (! Website::find((int) $this->input('website_id'))?->pixels()->whereKey($value)->exists()) {
                    $fail(__('Choose pixels that are assigned to this website.'));
                }
            }],
            'stop_others' => ['boolean'],
            'event_name' => ['required', 'string', 'regex:'.IngestionService::NAME_PATTERN],
            'value' => ['nullable', 'required_if:event_name,Purchase', 'numeric', 'min:0', 'max:99999999999'],
            'currency' => ['nullable', 'regex:/^[A-Z]{3}$/'],
            'once_per_page' => ['boolean'],
            'is_enabled' => ['boolean'],
            'priority' => ['integer', 'between:1,1000'],
            'parameters' => ['array', 'max:20'],
            'parameters.*.key' => ['required', 'string', 'regex:/^[A-Za-z][A-Za-z0-9_]{0,99}$/', 'distinct'],
            // Values are read from the page as text. No code is ever evaluated.
            'parameters.*.source' => ['required', Rule::in(['static', 'attribute', 'text', 'query'])],
            'parameters.*.value' => ['required', 'string', 'max:500'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['selector.required_if' => __('This trigger needs a CSS selector.'), 'value.required_if' => __('Purchase events need a value.')];
    }
}
