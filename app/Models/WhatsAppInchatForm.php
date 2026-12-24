<?php

namespace App\Models;

use App\Enums\WhatsAppInchatAudience;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class WhatsAppInchatForm extends Model
{
    protected $table = 'whatsapp_inchat_forms';
    protected $fillable = [
        'name',
        'kind',
        'audience',
        'trigger_word',
        'trigger_keywords',
        'button_label',
        'welcome_message',
        'thanks_message',
        'fallback_message',
        'default_stream',
        'assign_to_user_id',
        'nudge_enabled',
        'nudge_delay_minutes',
        'nudge_message',
        'canvas_layout',
        'is_welcome_fallback',
        'enabled',
        'status',
        'flow_id',
        'flow_token',
        'needs_republish',
        'published_at',
    ];

    protected function casts(): array
    {
        return [
            'audience' => WhatsAppInchatAudience::class,
            'nudge_enabled' => 'boolean',
            'nudge_delay_minutes' => 'integer',
            'canvas_layout' => 'array',
            'is_welcome_fallback' => 'boolean',
            'enabled' => 'boolean',
            'needs_republish' => 'boolean',
            'published_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::created(function (WhatsAppInchatForm $form): void {
            if (filled($form->flow_token)) {
                return;
            }

            $form->forceFill([
                'flow_token' => 'form_'.$form->id,
            ])->saveQuietly();
        });
    }

    public function fields(): HasMany
    {
        return $this->hasMany(WhatsAppInchatFormField::class, 'whatsapp_inchat_form_id')->orderBy('sort')->orderBy('id');
    }

    public function chatButtons(): HasMany
    {
        return $this->hasMany(WhatsAppChatButton::class, 'whatsapp_inchat_form_id')->orderBy('sort')->orderBy('id');
    }

    public function rootButtons(): HasMany
    {
        return $this->chatButtons()->whereNull('parent_id');
    }

    public function isChat(): bool
    {
        return $this->kind === 'chat';
    }

    public function stateLabel(): string
    {
        if ($this->status !== 'published') {
            return 'Draft';
        }

        if ($this->needs_republish) {
            return 'Not updated on WhatsApp';
        }

        return 'Live';
    }
}
