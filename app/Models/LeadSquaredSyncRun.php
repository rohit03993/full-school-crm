<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class LeadSquaredSyncRun extends Model
{
    protected $table = 'leadsquared_sync_runs';

    protected $fillable = [
        'source_url',
        'synced_by_label',
        'received_count',
        'created_count',
        'existing_noted_count',
        'already_synced_count',
        'enrolled_noted_count',
        'invalid_count',
        'sample_results',
    ];

    protected function casts(): array
    {
        return [
            'received_count' => 'integer',
            'created_count' => 'integer',
            'existing_noted_count' => 'integer',
            'already_synced_count' => 'integer',
            'enrolled_noted_count' => 'integer',
            'invalid_count' => 'integer',
            'sample_results' => 'array',
        ];
    }
}
