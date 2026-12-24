<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WhatsAppChatSession extends Model
{
    protected $table = 'whatsapp_chat_sessions';

    protected $fillable = [
        'phone',
        'whatsapp_inchat_form_id',
        'whatsapp_chat_button_id',
        'question_index',
        'answers',
        'status',
        'nudged_at',
    ];

    protected function casts(): array
    {
        return [
            'answers' => 'array',
            'nudged_at' => 'datetime',
        ];
    }

    public function form(): BelongsTo
    {
        return $this->belongsTo(WhatsAppInchatForm::class, 'whatsapp_inchat_form_id');
    }

    public function button(): BelongsTo
    {
        return $this->belongsTo(WhatsAppChatButton::class, 'whatsapp_chat_button_id');
    }
}
