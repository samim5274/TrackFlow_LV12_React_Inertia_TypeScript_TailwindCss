<?php

namespace App\Http\Requests;

use App\Models\Integration;
use App\Services\Tracking\Adapters\WebhookAdapter;
use App\Services\Tracking\ProviderRegistry;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use InvalidArgumentException;

class IntegrationRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        $existing = $this->route('integration');
        $platform = $existing instanceof Integration ? $existing->platform : (string) $this->input('platform');
        $rules = [
            'name' => ['required', 'string', 'max:255'],
            'platform' => $existing ? ['prohibited'] : ['required', Rule::in(ProviderRegistry::keys())],
            'api_version' => ['nullable', 'string', 'max:16', 'regex:/^v\d+(\.\d+)?$/'],
            'is_active' => ['boolean'],
            'credentials' => ['nullable', 'array'],
            'settings' => ['nullable', 'array'],
        ];
        if (! in_array($platform, ProviderRegistry::keys(), true)) {
            return $rules;
        }

        $adapter = app(ProviderRegistry::class)->for($platform);
        $saved = $existing instanceof Integration ? $existing->credentials()->pluck('key')->all() : [];
        foreach ($adapter->credentialFields() as $field) {
            // On update a blank field keeps the stored value.
            $required = $field['required'] && ! in_array($field['key'], $saved, true);
            $rules["credentials.{$field['key']}"] = [$required ? 'required' : 'nullable', 'string', 'max:8000'];
        }
        foreach ($adapter->settingFields() as $field) {
            $rules["settings.{$field['key']}"] = [
                $field['required'] ? 'required' : 'nullable', 'string', 'max:255',
                str_ends_with($field['key'], 'customer_id') ? 'regex:/^[\d\-]{10,14}$/' : 'regex:/^[A-Za-z0-9\-_.:]+$/',
            ];
        }
        if ($platform === 'webhook') {
            $rules['credentials.custom_headers'][] = function ($attribute, $value, $fail) {
                try {
                    WebhookAdapter::parseHeaders($value);
                } catch (InvalidArgumentException $e) {
                    $fail($e->getMessage());
                }
            };
        }

        return $rules;
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        $names = [];
        foreach (app(ProviderRegistry::class)->catalog() as $platform) {
            foreach ($platform['credential_fields'] as $field) {
                $names["credentials.{$field['key']}"] = strtolower($field['label']);
            }
            foreach ($platform['setting_fields'] as $field) {
                $names["settings.{$field['key']}"] = $field['label'];
            }
        }

        return $names;
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['api_version.regex' => __('Use a version such as v27.0.')];
    }
}
