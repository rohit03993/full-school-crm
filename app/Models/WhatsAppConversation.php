<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;

class WhatsAppConversation extends Model
{
    protected $table = 'whatsapp_conversations';

    protected $fillable = [
        'phone',
        'student_id',
        'staff_user_id',
        'contact_name',
        'phone_display',
        'contact_kind',
        'contact_tags',
        'lead_status',
        'is_linked',
        'last_message_id',
        'last_direction',
        'last_preview',
        'last_at',
        'needs_reply',
        'last_send_failed',
        'session_expires_at',
        'seen_by',
    ];

    protected function casts(): array
    {
        return [
            'student_id' => 'integer',
            'staff_user_id' => 'integer',
            'contact_tags' => 'array',
            'is_linked' => 'boolean',
            'last_message_id' => 'integer',
            'last_at' => 'datetime',
            'needs_reply' => 'boolean',
            'last_send_failed' => 'boolean',
            'session_expires_at' => 'datetime',
            'seen_by' => 'array',
        ];
    }

    public function toInboxArray(): array
    {
        $sessionOpen = $this->session_expires_at !== null && $this->session_expires_at->isFuture();

        return [
            'student_id' => $this->student_id,
            'student_name' => $this->contact_name,
            'phone' => $this->phone,
            'phone_display' => $this->phone_display,
            'preview' => (string) ($this->last_preview ?? ''),
            'last_direction' => $this->last_direction,
            'last_at' => $this->last_at?->toIso8601String(),
            'last_at_label' => $this->lastAtLabel($this->last_at),
            'session_open' => $sessionOpen,
            'needs_reply' => (bool) $this->needs_reply,
            'last_send_failed' => (bool) $this->last_send_failed,
            'is_linked' => (bool) $this->is_linked,
            'contact_kind' => $this->contact_kind,
            'contact_tags' => is_array($this->contact_tags) ? $this->contact_tags : [],
            'staff_user_id' => $this->staff_user_id,
            'last_message_id' => $this->last_message_id,
            'seen_by' => is_array($this->seen_by) ? $this->seen_by : [],
            'lead_status' => $this->lead_status,
            'lead_status_label' => $this->leadStatusLabel($this->lead_status),
        ];
    }

    protected function lastAtLabel(?Carbon $lastAt): string
    {
        if ($lastAt === null) {
            return '';
        }

        $local = $lastAt->copy()->timezone(config('app.timezone'));

        if ($local->isToday()) {
            return $local->format('g:i A');
        }

        if ($local->isYesterday()) {
            return 'Yesterday';
        }

        return $local->format('d M');
    }

    protected function leadStatusLabel(?string $value): ?string
    {
        if (! filled($value)) {
            return null;
        }

        return \App\Enums\VisitStatus::tryFrom((string) $value)?->label();
    }
}
