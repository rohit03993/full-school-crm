<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WhatsAppChatQuestion extends Model
{
    protected $table = 'whatsapp_chat_questions';

    protected $fillable = [
        'whatsapp_chat_button_id',
        'sort',
        'field_type',
        'label',
        'saves_as',
        'is_required',
        'choices',
    ];

    protected function casts(): array
    {
        return [
            'is_required' => 'boolean',
            'choices' => 'array',
        ];
    }

    public function button(): BelongsTo
    {
        return $this->belongsTo(WhatsAppChatButton::class, 'whatsapp_chat_button_id');
    }
}
