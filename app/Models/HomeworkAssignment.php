<?php

namespace App\Models;

use App\Enums\HomeworkAssignmentStatus;
use App\Enums\HomeworkContentType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

class HomeworkAssignment extends Model
{
    protected $fillable = [
        'batch_id',
        'course_subject_id',
        'created_by_user_id',
        'submitted_by_user_id',
        'approved_by_user_id',
        'title',
        'description',
        'status',
        'homework_date',
        'content_type',
        'file_path',
        'public_token',
        'published_at',
        'submitted_at',
        'approved_at',
        'combined_sent_at',
        'combined_sent_by_user_id',
        'whatsapp_sent_count',
        'whatsapp_failed_count',
    ];

    public const PUBLIC_TOKEN_LENGTH = 8;

    protected static function booted(): void
    {
        static::creating(function (HomeworkAssignment $assignment): void {
            if (blank($assignment->public_token)) {
                $assignment->public_token = static::generateUniquePublicToken();
            }
        });
    }

    public static function generateUniquePublicToken(): string
    {
        do {
            $token = Str::random(static::PUBLIC_TOKEN_LENGTH);
        } while (static::shareTokenIsTaken($token));

        return $token;
    }

    public static function generateShareToken(): string
    {
        return static::generateUniquePublicToken();
    }

    public static function shareTokenIsTaken(string $token): bool
    {
        if (static::query()->where('public_token', $token)->exists()) {
            return true;
        }

        if (! Schema::hasTable('homework_student_links')) {
            return false;
        }

        return HomeworkStudentLink::query()->where('token', $token)->exists();
    }

    public function ensurePublicToken(): string
    {
        if (filled($this->public_token)) {
            return (string) $this->public_token;
        }

        $this->forceFill(['public_token' => static::generateUniquePublicToken()])->save();

        return (string) $this->public_token;
    }

    protected function casts(): array
    {
        return [
            'content_type' => HomeworkContentType::class,
            'status' => HomeworkAssignmentStatus::class,
            'homework_date' => 'date',
            'published_at' => 'datetime',
            'submitted_at' => 'datetime',
            'approved_at' => 'datetime',
            'combined_sent_at' => 'datetime',
            'whatsapp_sent_count' => 'integer',
            'whatsapp_failed_count' => 'integer',
        ];
    }

    public function batch(): BelongsTo
    {
        return $this->belongsTo(Batch::class);
    }

    public function courseSubject(): BelongsTo
    {
        return $this->belongsTo(CourseSubject::class);
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_user_id');
    }

    public function submittedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'submitted_by_user_id');
    }

    public function teacherSubjectLabel(): string
    {
        $name = trim((string) ($this->courseSubject?->name ?: $this->title ?: 'Homework'));
        $teacher = trim((string) ($this->submittedBy?->name ?: $this->createdBy?->name ?: ''));

        return $teacher !== '' ? $name.' ('.$teacher.')' : $name;
    }

    public function approvedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by_user_id');
    }

    public function combinedSentBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'combined_sent_by_user_id');
    }

    public function studentLinks(): HasMany
    {
        return $this->hasMany(HomeworkStudentLink::class);
    }

    public function views(): HasMany
    {
        return $this->hasMany(HomeworkView::class);
    }

    public function portalUrl(): string
    {
        return route('portal.homework.show', $this);
    }

    public function publicUrl(): string
    {
        return route('homework.public.show', ['token' => $this->ensurePublicToken()]);
    }

    /**
     * Date parents should see: the class homework day, not the WhatsApp send day.
     */
    public function homeworkDateLabel(): ?string
    {
        $date = $this->homework_date ?? $this->published_at;

        return $date?->timezone(config('app.timezone'))->format('d M Y');
    }

    public function publicViewUrl(): ?string
    {
        if (! $this->hasFile()) {
            return null;
        }

        return route('homework.public.view', ['token' => $this->ensurePublicToken()]);
    }

    public function publicDownloadUrl(): ?string
    {
        if (! $this->hasFile()) {
            return null;
        }

        return route('homework.public.download', ['token' => $this->ensurePublicToken()]);
    }

    public function portalViewUrl(): ?string
    {
        if (! $this->hasFile()) {
            return null;
        }

        return route('portal.homework.view', $this);
    }

    public function staffPreviewUrl(): ?string
    {
        if (! $this->hasFile()) {
            return null;
        }

        return route('admin.homework.preview', $this);
    }

    public function staffDownloadUrl(): ?string
    {
        if (! $this->hasFile()) {
            return null;
        }

        return route('admin.homework.download', $this);
    }

    public function isPreviewable(): bool
    {
        return $this->hasFile() && in_array($this->content_type, [
            HomeworkContentType::Pdf,
            HomeworkContentType::Image,
        ], true);
    }

    /**
     * Strict allowlist of MIME types safe to preview inline on the CRM origin.
     *
     * @var list<string>
     */
    protected const SAFE_INLINE_MIMES = [
        'image/jpeg',
        'image/jpg',
        'image/png',
        'image/webp',
        'image/gif',
        'application/pdf',
    ];

    public function inlineFileResponse(): StreamedResponse
    {
        abort_unless($this->hasFile(), 404);
        abort_unless(Storage::disk('public')->exists($this->file_path), 404);

        $filename = str_replace(['"', "\r", "\n"], '', basename((string) $this->file_path));
        $mime = strtolower(trim(explode(';', $this->previewMimeType())[0]));

        if (! in_array($mime, self::SAFE_INLINE_MIMES, true)) {
            return Storage::disk('public')->download(
                (string) $this->file_path,
                $filename,
                [
                    'Content-Type' => 'application/octet-stream',
                    'X-Content-Type-Options' => 'nosniff',
                ],
            );
        }

        $response = Storage::disk('public')->response(
            (string) $this->file_path,
            $filename,
            [
                'Content-Type' => $mime,
                'X-Content-Type-Options' => 'nosniff',
                'Content-Security-Policy' => "default-src 'none'; sandbox",
            ],
        );

        $response->headers->set('Content-Disposition', 'inline; filename="'.$filename.'"');
        $response->headers->set('X-Frame-Options', 'SAMEORIGIN');
        $response->headers->set('Cache-Control', 'private, max-age=3600');

        return $response;
    }

    public function downloadFileResponse(): StreamedResponse
    {
        abort_unless($this->hasFile(), 404);
        abort_unless(Storage::disk('public')->exists($this->file_path), 404);

        $extension = pathinfo((string) $this->file_path, PATHINFO_EXTENSION);

        return Storage::disk('public')->download(
            (string) $this->file_path,
            $this->title.($extension !== '' ? '.'.$extension : ''),
            ['X-Content-Type-Options' => 'nosniff'],
        );
    }

    public function previewMimeType(): string
    {
        if (filled($this->file_path) && Storage::disk('public')->exists($this->file_path)) {
            $detected = Storage::disk('public')->mimeType($this->file_path);

            if (is_string($detected) && $detected !== '') {
                return $detected;
            }
        }

        return match ($this->content_type) {
            HomeworkContentType::Pdf => 'application/pdf',
            HomeworkContentType::Image => 'image/jpeg',
            default => 'application/octet-stream',
        };
    }

    public function hasFile(): bool
    {
        return filled($this->file_path);
    }

    public function totalStudentsCount(): int
    {
        return (int) BatchStudent::query()
            ->where('batch_id', $this->batch_id)
            ->where('is_active', true)
            ->whereHas('student', fn ($query) => $query->whereNotNull('mobile')->where('mobile', '!=', ''))
            ->count();
    }

    public function viewedStudentsCount(): int
    {
        return $this->views()->count();
    }

    public function viewPercentage(): int
    {
        $total = $this->totalStudentsCount();

        if ($total < 1) {
            return 0;
        }

        return (int) round(($this->viewedStudentsCount() / $total) * 100);
    }
}
