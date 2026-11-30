<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WebsiteFormKey extends Model
{
    protected $fillable = [
        'website_form_id',
        'key_hash',
        'key_prefix',
        'revoked_at',
        'last_used_at',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'revoked_at' => 'datetime',
            'last_used_at' => 'datetime',
        ];
    }

    public function form(): BelongsTo
    {
        return $this->belongsTo(WebsiteForm::class, 'website_form_id');
    }

    public function isActive(): bool
    {
        return $this->revoked_at === null;
    }
}
