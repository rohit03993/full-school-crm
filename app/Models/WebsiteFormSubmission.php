<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WebsiteFormSubmission extends Model
{
    protected $fillable = [
        'website_form_id',
        'enquiry_id',
        'payload',
        'whatsapp_status',
        'whatsapp_error',
        'message_id',
    ];

    protected function casts(): array
    {
        return [
            'payload' => 'array',
        ];
    }

    public function form(): BelongsTo
    {
        return $this->belongsTo(WebsiteForm::class, 'website_form_id');
    }

    public function enquiry(): BelongsTo
    {
        return $this->belongsTo(Enquiry::class);
    }
}
