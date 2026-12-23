<?php

namespace App\Http\Requests;

use App\Models\Integration;
use App\Models\TrackingPixel;
use App\Services\Security\WebhookUrlGuard;
use App\Services\Tracking\Adapters\WebhookAdapter;
use App\Services\Tracking\Adapters\WebhookTemplate;
use App\Services\Tracking\ProviderRegistry;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use InvalidArgumentException;

class PixelRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        $pixel = $this->route('pixel');
        $integration = $pixel instanceof TrackingPixel ? $pixel->integration : Integration::find((int) $this->input('integration_id'));
        $rules = [
            'integration_id' => $pixel ? ['prohibited'] : ['required', 'integer', 'exists:integrations,id'],
            'name' => ['required', 'string', 'max:255'],
            'external_id' => ['required', 'string', 'max:255'],
            'mode' => ['required', Rule::in(['production', 'test'])],
            'test_event_code' => ['nullable', 'string', 'max:100', 'regex:/^[A-Za-z0-9_\-]+$/'],
            'clear_test_event_code' => ['boolean'],
            'is_active' => ['boolean'],
            'website_ids' => ['array'],
            'settings' => ['array:send_ip,send_user_agent,method,timeout,template'],
            'settings.send_ip' => ['boolean'],
            'settings.send_user_agent' => ['boolean'],
            'website_ids.*' => ['integer', 'distinct', 'exists:websites,id'],
        ];
        if (! $integration) {
            return $rules;
        }

        $field = app(ProviderRegistry::class)->for($integration->platform)->pixelField();
        $rules['external_id'][] = 'regex:'.$field['pattern'];
        $rules['external_id'][] = Rule::unique('tracking_pixels')->where('integration_id', $integration->id)->ignore($pixel);

        $only = $integration->platform === 'webhook' ? 'nullable' : 'prohibited';
        $rules['settings.method'] = [$only, Rule::in(WebhookAdapter::METHODS)];
        $rules['settings.timeout'] = [$only, 'integer', 'between:1,'.WebhookAdapter::MAX_TIMEOUT];
        $rules['settings.template'] = [$only, 'string', 'max:10000', function ($attribute, $value, $fail) {
            if ($error = WebhookTemplate::error((string) $value)) {
                $fail($error);
            }
        }];

        if ($integration->platform === 'webhook') {
            $rules['external_id'][] = function ($attribute, $value, $fail) {
                try {
                    app(WebhookUrlGuard::class)->inspect((string) $value);
                } catch (InvalidArgumentException $e) {
                    $fail($e->getMessage());
                }
            };
        } elseif ($integration->platform !== 'google_ads' && ! ($pixel?->test_event_code && ! $this->boolean('clear_test_event_code'))) {
            $rules['test_event_code'][] = 'required_if:mode,test';
        }

        return $rules;
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'external_id.regex' => __('This ID does not have the expected format.'),
            'external_id.unique' => __('This account already has that ID.'),
            'test_event_code.required_if' => __('Test mode needs a test event code.'),
        ];
    }
}
