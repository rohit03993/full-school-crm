<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WhatsAppClickAdChat extends Model
{
    public $timestamps = false;

    protected $table = 'whatsapp_click_ad_chats';

    protected $fillable = [
        'whatsapp_click_ad_id',
        'meta_ad_id',
        'phone',
        'wamid',
        'headline',
        'enquiry_id',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'created_at' => 'datetime',
        ];
    }

    public function ad(): BelongsTo
    {
        return $this->belongsTo(WhatsAppClickAd::class, 'whatsapp_click_ad_id');
    }

    public function enquiry(): BelongsTo
    {
        return $this->belongsTo(Enquiry::class);
    }
}
