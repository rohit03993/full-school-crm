<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LeadImport extends Model
{
    protected $fillable = [
        'user_id',
        'original_filename',
        'source_name',
        'rows_path',
        'status',
        'total_rows',
        'processed_rows',
        'rows_byte_offset',
        'created_count',
        'skipped_existing_lead',
        'skipped_enrolled',
        'skipped_invalid',
        'school_counts',
        'class_counts',
        'skipped_samples',
        'error_message',
    ];

    protected function casts(): array
    {
        return [
            'school_counts' => 'array',
            'class_counts' => 'array',
            'skipped_samples' => 'array',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function isFinished(): bool
    {
        return $this->status === 'completed' || $this->processed_rows >= $this->total_rows;
    }
}
