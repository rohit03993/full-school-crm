<?php

namespace App\Models;

use App\Models\Concerns\BlocksInactiveStudentWrites;
use App\Enums\CampusVisitOutcome;
use App\Enums\CampusVisitPurpose;
use App\Enums\VisitStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Visit extends Model
{
    use BlocksInactiveStudentWrites;
    /**
     * @var list<string>
     */
    public const PHONE_CALL_REMARKS = [
        'Outgoing call',
        'Incoming call',
    ];

    public const SCHOOL_LIST_IMPORT_REMARKS = 'school_list_import';

    public const LEADSQUARED_SYNC_REMARKS_PREFIX = 'leadsquared_sync:';

    public const NON_CAMPUS_LEAD_REMARKS = 'lead_enquiry_created';

    protected $fillable = [
        'student_id',
        'enquiry_id',
        'student_case_id',
        'visit_date',
        'staff_user_id',
        'discussion_summary',
        'remarks',
        'next_follow_up_date',
        'status',
        'campus_purpose',
        'campus_outcome',
    ];

    protected function casts(): array
    {
        return [
            'visit_date' => 'date',
            'next_follow_up_date' => 'date',
            'status' => VisitStatus::class,
            'campus_purpose' => CampusVisitPurpose::class,
            'campus_outcome' => CampusVisitOutcome::class,
        ];
    }

    public function isCampusVisit(): bool
    {
        return $this->campus_purpose !== null || $this->campus_outcome !== null;
    }

    public function isSchoolListNote(): bool
    {
        if ($this->remarks === self::SCHOOL_LIST_IMPORT_REMARKS) {
            return true;
        }

        return str_starts_with((string) $this->discussion_summary, 'School list import.');
    }

    public function isLeadSquaredNote(): bool
    {
        return str_starts_with((string) $this->remarks, self::LEADSQUARED_SYNC_REMARKS_PREFIX);
    }

    public function isPhoneCallLog(): bool
    {
        return $this->remarks !== null
            && in_array($this->remarks, self::PHONE_CALL_REMARKS, true);
    }

    /**
     * @param  \Illuminate\Database\Eloquent\Builder<static>  $query
     * @return \Illuminate\Database\Eloquent\Builder<static>
     */
    public function scopeInPerson($query)
    {
        return $query->where(function ($query): void {
            $query->whereNull('remarks')
                ->orWhereNotIn('remarks', self::PHONE_CALL_REMARKS);
        });
    }

    /**
     * @param  \Illuminate\Database\Eloquent\Builder<static>  $query
     * @return \Illuminate\Database\Eloquent\Builder<static>
     */
    public function scopeExcludingSchoolListImport($query)
    {
        return $query->where(function ($query): void {
            $query->where(function ($query): void {
                $query->whereNull('remarks')
                    ->orWhere('remarks', '!=', self::SCHOOL_LIST_IMPORT_REMARKS);
            })->where(function ($query): void {
                $query->whereNull('discussion_summary')
                    ->orWhere('discussion_summary', 'not like', 'School list import.%');
            });
        });
    }

    /**
     * Real physical/booked campus visits only — excludes Central Team sync notes,
     * school list / bulk imports, phone call mirror logs, website/digital lead notes,
     * and WhatsApp ad/form lead captures.
     *
     * @param  \Illuminate\Database\Eloquent\Builder<static>  $query
     * @return \Illuminate\Database\Eloquent\Builder<static>
     */
    public function scopeRealCampusVisits($query)
    {
        return $query
            ->inPerson()
            ->excludingSchoolListImport()
            ->where(function ($q): void {
                $q->whereNull('remarks')
                    ->orWhere(function ($r): void {
                        $r->where('remarks', '!=', self::NON_CAMPUS_LEAD_REMARKS)
                            ->where('remarks', 'not like', self::LEADSQUARED_SYNC_REMARKS_PREFIX.'%')
                            ->where('remarks', 'not like', 'whatsapp_ad:%')
                            ->where('remarks', 'not like', 'whatsapp_lead:%')
                            ->where('remarks', 'not like', 'Imported via Students & Admissions%');
                    });
            })
            ->where(function ($q): void {
                $q->whereNull('discussion_summary')
                    ->orWhere('discussion_summary', '!=', 'Online enquiry submitted via website.');
            })
            ->where(function ($q): void {
                $q->whereNotNull('staff_user_id')
                    ->orWhere('remarks', 'like', 'whatsapp_flow:%')
                    ->orWhere('remarks', 'WhatsApp campus visit');
            });
    }

    public function displayStatusLabel(): string
    {
        if ($this->campus_outcome) {
            return $this->campus_outcome->label();
        }

        if ($this->campus_purpose) {
            return $this->campus_purpose->label();
        }

        return $this->status?->label() ?? '—';
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function enquiry(): BelongsTo
    {
        return $this->belongsTo(Enquiry::class);
    }

    public function studentCase(): BelongsTo
    {
        return $this->belongsTo(StudentCase::class);
    }

    public function staff(): BelongsTo
    {
        return $this->belongsTo(User::class, 'staff_user_id');
    }
}
