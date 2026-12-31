<?php

namespace App\Models;

use App\Enums\LeadSource;
use App\Enums\LostReason;
use App\Enums\VisitStatus;
use App\Enums\VisitType;
use App\Support\LeadClassName;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

class Enquiry extends Model
{
    use SoftDeletes;

    protected static function booted(): void
    {
        static::saved(function (self $enquiry): void {
            if ($enquiry->student_id && ($enquiry->wasRecentlyCreated || $enquiry->wasChanged('latest_visit_status'))) {
                app(\App\Services\WhatsAppConversationIndexService::class)
                    ->refreshLeadStatusForStudent((int) $enquiry->student_id);
            }
        });
    }

    protected $fillable = [
        'student_id',
        'enquiry_number',
        'course_id',
        'lead_source',
        'lead_school_tag_id',
        'lead_class_tag_id',
        'lead_import_id',
        'excel_source_name',
        'website_form_id',
        'leadsquared_prospect_id',
        'leadsquared_meta',
        'leadsquared_modified_at',
        'leadsquared_created_at',
        'meeting_with_user_id',
        'calling_assigned_at',
        'calling_assigned_by_user_id',
        'calling_handoff_note',
        'meeting_for',
        'visit_type',
        'follow_up_reason',
        'latest_visit_status',
        'lost_reason',
        'custom_data',
    ];

    protected function casts(): array
    {
        return [
            'lead_source' => LeadSource::class,
            'visit_type' => VisitType::class,
            'latest_visit_status' => VisitStatus::class,
            'lost_reason' => LostReason::class,
            'calling_assigned_at' => 'datetime',
            'custom_data' => 'array',
            'leadsquared_meta' => 'array',
            'leadsquared_modified_at' => 'datetime',
            'leadsquared_created_at' => 'datetime',
        ];
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function websiteForm(): BelongsTo
    {
        return $this->belongsTo(WebsiteForm::class);
    }

    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class);
    }

    public function schoolTag(): BelongsTo
    {
        return $this->belongsTo(LeadTag::class, 'lead_school_tag_id');
    }

    public function classTag(): BelongsTo
    {
        return $this->belongsTo(LeadTag::class, 'lead_class_tag_id');
    }

    public function leadClassLabel(): string
    {
        $meta = is_array($this->leadsquared_meta) ? $this->leadsquared_meta : [];
        $classVal = $this->classTag?->name
            ?? (filled($meta['current_class'] ?? null) ? trim((string) $meta['current_class']) : null);

        if (! filled($classVal)) {
            return '—';
        }

        $label = LeadClassName::display((string) $classVal);

        return $label !== '' ? $label : '—';
    }

    public function leadImport(): BelongsTo
    {
        return $this->belongsTo(LeadImport::class);
    }

    public function meetingWith(): BelongsTo
    {
        return $this->belongsTo(User::class, 'meeting_with_user_id');
    }

    public function callingAssignedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'calling_assigned_by_user_id');
    }

    public function visits(): HasMany
    {
        return $this->hasMany(Visit::class);
    }

    public function admission(): HasOne
    {
        return $this->hasOne(Admission::class);
    }

    /**
     * Open leads only — excludes enrolled students and converted (Joined) enquiries.
     *
     * @param  Builder<Enquiry>  $query
     * @return Builder<Enquiry>
     */
    public function scopeActiveLeads(Builder $query): Builder
    {
        return $query
            ->whereDoesntHave('student.activeEnrollment')
            ->where(function (Builder $inner): void {
                $inner->whereNull('latest_visit_status')
                    ->orWhere('latest_visit_status', '!=', VisitStatus::Joined);
            });
    }

    /**
     * Callable / active pipeline leads — excludes closed/lost (Not Interested, Unreachable)
     * and call-blocked leads so the main calling lists stay clean.
     *
     * @param  Builder<Enquiry>  $query
     * @return Builder<Enquiry>
     */
    public function scopeOpenPipelineLeads(Builder $query): Builder
    {
        return $query
            ->activeLeads()
            ->where(function (Builder $inner): void {
                $inner->whereNull('latest_visit_status')
                    ->orWhereNotIn('latest_visit_status', VisitStatus::closedValues());
            })
            ->whereHas('student', fn (Builder $student): Builder => $student->where('is_call_blocked', false));
    }

    /**
     * Closed / lost leads — Not Interested, Unreachable (5 failed attempts), or call-blocked.
     * Shown in the dedicated Closed / Lost tab where managers can review or reopen them.
     *
     * @param  Builder<Enquiry>  $query
     * @return Builder<Enquiry>
     */
    public function scopeClosedLostLeads(Builder $query): Builder
    {
        return $query
            ->activeLeads()
            ->where(function (Builder $inner): void {
                $inner->whereIn('latest_visit_status', VisitStatus::closedValues())
                    ->orWhereHas('student', fn (Builder $student): Builder => $student->where('is_call_blocked', true));
            });
    }
}
