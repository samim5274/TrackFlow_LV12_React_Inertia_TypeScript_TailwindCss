<?php

namespace App\Http\Requests;

use App\Models\Website;
use App\Services\Tracking\IngestionService;
use App\Services\Websites\WebsiteService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class WebsiteRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $url = trim((string) $this->input('url'));
        if ($url !== '' && ! str_contains($url, '://')) {
            $this->merge(['url' => 'https://'.$url]);
        }
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'url' => ['required', 'string', 'url:http,https', 'max:2048', function ($attribute, $value, $fail) {
                $host = WebsiteService::host((string) $value);
                if (! $host) {
                    $fail('Enter a URL with a valid domain.');
                } elseif (Website::query()->where('domain', $host)
                    ->when($this->route('website'), fn ($q, $site) => $q->whereKeyNot($site->id))->exists()) {
                    $fail('A website with this domain already exists.');
                }
            }],
            'description' => ['nullable', 'string', 'max:2000'],
            'timezone' => ['required', 'timezone:all'],
            'currency' => ['required', 'string', 'regex:/^[A-Za-z]{3}$/'],
            'is_active' => ['boolean'],

            'attribution_settings' => ['nullable', 'array:model,window_days,capture_utm,capture_click_ids'],
            'attribution_settings.model' => [Rule::in(['last_touch', 'first_touch'])],
            'attribution_settings.window_days' => ['integer', 'between:1,390'],
            'attribution_settings.capture_utm' => ['boolean'],
            'attribution_settings.capture_click_ids' => ['boolean'],

            'retention_settings' => ['nullable', 'array:events_days,pii_days,logs_days'],
            'retention_settings.events_days' => ['nullable', 'integer', 'between:1,3650'],
            'retention_settings.pii_days' => ['nullable', 'integer', 'between:1,3650'],
            'retention_settings.logs_days' => ['nullable', 'integer', 'between:1,3650'],

            'tracking_config' => ['nullable', 'array:auto_page_view,spa_tracking,auto_forms,auto_clicks,auto_product_view,cookies,consent_mode,bot_filter,require_verified_domain,default_phone_country_code,meta_pixel_bridge,disabled_events'],
            'tracking_config.auto_page_view' => ['boolean'],
            'tracking_config.spa_tracking' => ['boolean'],
            'tracking_config.auto_forms' => ['boolean'],
            'tracking_config.auto_clicks' => ['boolean'],
            'tracking_config.auto_product_view' => ['boolean'],
            'tracking_config.cookies' => ['boolean'],
            'tracking_config.bot_filter' => ['boolean'],
            'tracking_config.require_verified_domain' => ['boolean'],
            'tracking_config.meta_pixel_bridge' => ['boolean'],
            'tracking_config.consent_mode' => [Rule::in(['none', 'opt_in', 'opt_out'])],
            'tracking_config.default_phone_country_code' => ['nullable', 'string', 'regex:/^[1-9]\d{0,3}$/'],
            'tracking_config.disabled_events' => ['array', 'max:100'],
            'tracking_config.disabled_events.*' => ['string', 'regex:'.IngestionService::NAME_PATTERN],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['tracking_config.default_phone_country_code.regex' => 'Enter digits only, for example 880.'];
    }
}
