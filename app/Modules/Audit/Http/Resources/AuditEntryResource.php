<?php

namespace App\Modules\Audit\Http\Resources;

use App\Models\User;
use App\Modules\Audit\Domain\Models\AuditEntry;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin AuditEntry
 */
class AuditEntryResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $causer = $this->causer;
        $changes = $this->attribute_changes?->toArray() ?? [];
        $properties = $this->properties?->toArray() ?? [];

        return [
            'id' => $this->id,
            'log' => $this->log_name,
            'event' => $this->event,
            'description' => $this->description,
            'subject' => $this->subject_type ? class_basename($this->subject_type).' #'.$this->subject_id : null,
            'causer' => $causer instanceof User ? ['id' => $causer->id, 'name' => $causer->name, 'email' => $causer->email] : null,
            'changes' => [
                'old' => $changes['old'] ?? $properties['old'] ?? null,
                'new' => $changes['attributes'] ?? $properties['attributes'] ?? null,
            ],
            'context' => array_diff_key($properties, array_flip(['old', 'attributes'])) ?: null,
            'ip_address' => $this->ip_address,
            'user_agent' => $this->user_agent,
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
