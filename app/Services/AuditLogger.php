<?php

namespace App\Services;

use App\Models\AuditLog;
use Illuminate\Database\Eloquent\Model;

class AuditLogger
{
    /** Record names of changed fields, never secret values. @param array<string, mixed> $changes */
    public function log(string $action, ?Model $subject = null, array $changes = [], ?int $websiteId = null): void
    {
        $request = app()->runningInConsole() && ! app()->runningUnitTests() ? null : request();

        AuditLog::create([
            'website_id' => $websiteId,
            'user_id' => $request?->user()?->id,
            'user_name' => $request?->user()?->name,
            'action' => $action,
            'subject_type' => $subject ? class_basename($subject) : null,
            'subject_id' => $subject?->getKey(),
            'subject_label' => $subject?->getAttribute('name') ?? $subject?->getAttribute('host'),
            'ip_address' => $request?->ip(),
            'user_agent' => mb_substr((string) $request?->userAgent(), 0, 500) ?: null,
            'changes' => $changes ?: null,
        ]);
    }
}
