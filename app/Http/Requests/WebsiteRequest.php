<?php

namespace App\Http\Requests;

use App\Models\Website;
use App\Services\Tracking\IngestionService;
use App\Services\Tracking\PrivacyPolicy;
use App\Services\Websites\WebsiteService;
use App\Support\SensitiveData;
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
                    $fail(__('Enter a URL with a valid domain.'));
                } elseif (Website::query()->where('domain', $host)
                    ->when($this->route('website'), fn ($q, $site) => $q->whereKeyNot($site->id))->exists()) {
                    $fail(__('A website with this domain already exists.'));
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

            'tracking_config' => ['nullable', 'array:auto_page_view,spa_tracking,auto_forms,auto_clicks,auto_product_view,cookies,consent_mode,bot_filter,require_verified_domain,default_phone_country_code,meta_pixel_bridge,disabled_events,healthcare_mode,allowed_events,allowed_paths,allowed_custom_keys,healthcare_click_ids,excluded_urls,blocked_keys,consent_banner,report_in_own_timezone'],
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
            'tracking_config.report_in_own_timezone' => ['boolean'],

            'tracking_config.healthcare_mode' => ['boolean'],
            'tracking_config.healthcare_click_ids' => ['boolean'],
            'tracking_config.allowed_events' => ['array', 'max:50'],
            'tracking_config.allowed_events.*' => ['string', 'distinct', 'regex:'.IngestionService::NAME_PATTERN],
            'tracking_config.allowed_paths' => ['array', 'max:100'],
            'tracking_config.allowed_paths.*' => ['string', 'distinct', 'max:300', 'starts_with:/', 'not_regex:/[?#]/'],
            'tracking_config.allowed_custom_keys' => ['array', 'max:50'],
            'tracking_config.allowed_custom_keys.*' => ['string', 'distinct', 'regex:/^[A-Za-z][A-Za-z0-9_]{0,99}$/', function ($attribute, $value, $fail) {
                if (SensitiveData::isBlockedKey((string) $value)) {
                    $fail(__('":key" is a blocked key and is never stored.', ['key' => $value]));
                }
            }],
            'tracking_config.excluded_urls' => ['array', 'max:100'],
            'tracking_config.excluded_urls.*' => ['array:type,value'],
            'tracking_config.excluded_urls.*.type' => ['required', Rule::in(PrivacyPolicy::URL_TYPES)],
            'tracking_config.excluded_urls.*.value' => ['required', 'string', 'max:300'],
            'tracking_config.blocked_keys' => ['array', 'max:100'],
            'tracking_config.blocked_keys.*' => ['string', 'distinct', 'max:60', 'regex:/^[A-Za-z][A-Za-z0-9 _\-]*$/'],
            'tracking_config.consent_banner' => ['array:enabled,language,privacy_url'],
            'tracking_config.consent_banner.enabled' => ['boolean'],
            'tracking_config.consent_banner.language' => [Rule::in(['auto', 'bn', 'en'])],
            'tracking_config.consent_banner.privacy_url' => ['nullable', 'url:http,https', 'max:500'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'tracking_config.default_phone_country_code.regex' => __('Enter digits only, for example 880.'),
            'tracking_config.allowed_paths.*.starts_with' => __('Each allowed path must start with "/".'),
            'tracking_config.allowed_paths.*.not_regex' => __('Allowed paths cannot contain "?" or "#".'),
        ];
    }
}
