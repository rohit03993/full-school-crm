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

    public function personLabel(): string
    {
        $name = trim((string) ($this->enquiry?->student?->name ?? ''));

        if ($name !== '' && $name !== 'WhatsApp ad') {
            return $name;
        }

        return $this->phoneLabel();
    }

    public function phoneLabel(): string
    {
        $digits = preg_replace('/\D+/', '', (string) $this->phone) ?? '';

        if (strlen($digits) === 12 && str_starts_with($digits, '91')) {
            return '+91 '.substr($digits, 2, 5).' '.substr($digits, 7);
        }

        return $digits === '' ? (string) $this->phone : '+'.$digits;
    }
}
