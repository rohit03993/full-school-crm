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
        'parent_id',
        'sort',
        'title',
        'action',
        'target_form_id',
        'handoff_message',
        'menu_message',
        'image_path',
        'image_name',
        'document_path',
        'document_name',
        'video_path',
        'video_name',
        'location_name',
        'location_address',
        'location_lat',
        'location_lng',
    ];

    public function form(): BelongsTo
    {
        return $this->belongsTo(WhatsAppInchatForm::class, 'whatsapp_inchat_form_id');
    }

    public function targetForm(): BelongsTo
    {
        return $this->belongsTo(WhatsAppInchatForm::class, 'target_form_id');
    }

    public function questions(): HasMany
    {
        return $this->hasMany(WhatsAppChatQuestion::class, 'whatsapp_chat_button_id')->orderBy('sort')->orderBy('id');
    }

    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id')->orderBy('sort')->orderBy('id');
    }
}
