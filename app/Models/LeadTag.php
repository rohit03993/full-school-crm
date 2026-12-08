<?php

namespace App\Models;

use App\Enums\LeadTagKind;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class LeadTag extends Model
{
    protected $fillable = [
        'kind',
        'name',
        'name_key',
    ];

    protected function casts(): array
    {
        return [
            'kind' => LeadTagKind::class,
        ];
    }

    public function schoolEnquiries(): HasMany
    {
        return $this->hasMany(Enquiry::class, 'lead_school_tag_id');
    }

    public function classEnquiries(): HasMany
    {
        return $this->hasMany(Enquiry::class, 'lead_class_tag_id');
    }
}
