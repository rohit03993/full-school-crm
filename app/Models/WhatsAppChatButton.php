<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class WhatsAppChatButton extends Model
{
    protected $table = 'whatsapp_chat_buttons';

    protected $fillable = [
        'whatsapp_inchat_form_id',
        'sort',
        'title',
        'action',
        'handoff_message',
    ];

    public function form(): BelongsTo
    {
        return $this->belongsTo(WhatsAppInchatForm::class, 'whatsapp_inchat_form_id');
    }

    public function questions(): HasMany
    {
        return $this->hasMany(WhatsAppChatQuestion::class, 'whatsapp_chat_button_id')->orderBy('sort')->orderBy('id');
    }
}
