<?php

namespace App\Models;

use App\Enums\WebsiteFormStatus;
use App\Support\UttarPradeshCities;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
class WebsiteForm extends Model
{
    protected $fillable = [
        'name',
        'slug',
        'website_url',
        'status',
        'name_field',
        'mobile_field',
        'parent_field',
        'question_labels',
        'extra_fields',
        'asks_one_by_one',
        'is_contact_page',
        'whatsapp_enabled',
        'whatsapp_live_campaign_id',
        'template_fields',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'status' => WebsiteFormStatus::class,
            'whatsapp_enabled' => 'boolean',
            'template_fields' => 'array',
            'extra_fields' => 'array',
            'question_labels' => 'array',
            'asks_one_by_one' => 'boolean',
            'is_contact_page' => 'boolean',
        ];
    }

    public function campaign(): BelongsTo
    {
        return $this->belongsTo(WhatsAppLiveCampaign::class, 'whatsapp_live_campaign_id');
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function keys(): HasMany
    {
        return $this->hasMany(WebsiteFormKey::class)->orderByDesc('id');
    }

    public function currentKey(): ?WebsiteFormKey
    {
        return $this->keys->first(fn (WebsiteFormKey $key): bool => $key->revoked_at === null);
    }

    public function submissions(): HasMany
    {
        return $this->hasMany(WebsiteFormSubmission::class);
    }

    public function enquiries(): HasMany
    {
        return $this->hasMany(Enquiry::class);
    }

    public function isActive(): bool
    {
        return $this->status === WebsiteFormStatus::Active;
    }

    public function asksOneByOne(): bool
    {
        return $this->asks_one_by_one === true;
    }

    public function prompt(string $which): string
    {
        $saved = is_array($this->question_labels) ? trim((string) ($this->question_labels[$which] ?? '')) : '';

        if ($saved !== '') {
            return $saved;
        }

        return match ($which) {
            'parent' => "Guardian's name?",
            'mobile' => 'WhatsApp number?',
            default => "What is the student's name?",
        };
    }

    /**
     * @param  array{key: string, label: string, options: list<string>}  $question
     */
    public function questionKind(array $question): string
    {
        $key = strtolower(trim($question['key']));
        $label = strtolower(trim($question['label']));

        if ($key === 'gender' || $label === 'gender') {
            return 'gender';
        }

        if ($key === 'city' || $label === 'city') {
            return 'city';
        }

        if (str_contains($key, 'class') || str_contains($key, 'course') || str_contains($label, 'class') || str_contains($label, 'course')) {
            return 'class';
        }

        return 'answer';
    }

    /**
     * @param  array{key: string, label: string, options: list<string>}  $question
     * @return list<string>
     */
    public function choiceOptions(array $question): array
    {
        if ($this->asksOneByOne() && $this->questionKind($question) === 'city' && $question['options'] === []) {
            return UttarPradeshCities::names();
        }

        return $question['options'];
    }

    public function endpointUrl(): string
    {
        return url('/api/v1/forms/'.$this->slug.'/leads');
    }

    public function publicUrl(): string
    {
        if ($this->is_contact_page === true) {
            return route('contact');
        }

        return url('/f/'.$this->slug);
    }

    /**
     * The answers a website must send. Built from this form, so each form has its own example.
     */
    public function apiExample(): string
    {
        $body = [
            'apiKey' => 'paste the key from Generate API key',
            $this->name_field => 'Student name',
            $this->mobile_field => '9876543210',
        ];

        if (filled($this->parent_field)) {
            $body[$this->parent_field] = 'Parent name';
        }

        foreach ($this->questions() as $question) {
            $body[$question['key']] = $question['options'][0] ?? $question['label'];
        }

        return json_encode($body, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '';
    }

    public function returnUrl(): ?string
    {
        $url = trim((string) $this->website_url);

        return preg_match('#^https?://#i', $url) === 1 ? $url : null;
    }

    /**
     * @return list<array{key: string, label: string, options: list<string>}>
     */
    public function questions(): array
    {
        $rows = is_array($this->extra_fields) ? $this->extra_fields : [];
        $questions = [];

        foreach ($rows as $row) {
            if (! is_array($row)) {
                continue;
            }

            $key = trim((string) ($row['key'] ?? ''));
            $label = trim((string) ($row['label'] ?? ''));

            if ($key === '' || $label === '') {
                continue;
            }

            $options = [];

            foreach ($row['options'] ?? [] as $option) {
                $option = trim((string) $option);

                if ($option !== '') {
                    $options[] = $option;
                }
            }

            $questions[] = [
                'key' => $key,
                'label' => $label,
                'options' => $options,
            ];
        }

        return $questions;
    }

    /**
     * @param  list<string>  $reserved
     * @return list<array{key: string, label: string, options: list<string>}>
     */
    public static function questionsFromText(string $text, array $reserved = []): array
    {
        $used = [];

        foreach ($reserved as $key) {
            $key = trim($key);

            if ($key !== '') {
                $used[$key] = true;
            }
        }

        $questions = [];

        foreach (preg_split('/\r\n|\r|\n/', $text) ?: [] as $line) {
            $line = trim($line);

            if ($line === '' || count($questions) >= 12) {
                continue;
            }

            [$label, $optionText] = array_pad(explode('|', $line, 2), 2, '');
            $label = trim($label);

            if ($label === '') {
                continue;
            }

            $label = mb_substr($label, 0, 80);
            $base = str($label)->slug('_')->toString();
            $base = $base !== '' ? $base : 'question';
            $key = $base;
            $suffix = 2;

            while (isset($used[$key])) {
                $key = $base.'_'.$suffix;
                $suffix++;
            }

            $used[$key] = true;
            $options = [];

            foreach (explode(',', (string) $optionText) as $option) {
                $option = trim($option);

                if ($option === '' || in_array($option, $options, true)) {
                    continue;
                }

                $options[] = mb_substr($option, 0, 80);

                if (count($options) >= 30) {
                    break;
                }
            }

            $questions[] = [
                'key' => $key,
                'label' => $label,
                'options' => $options,
            ];
        }

        return $questions;
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @param  list<string>  $reserved
     * @return list<array{key: string, label: string, options: list<string>}>
     */
    public static function questionsFromRows(array $rows, array $reserved = []): array
    {
        $used = [];

        foreach ($reserved as $key) {
            $key = trim($key);

            if ($key !== '') {
                $used[$key] = true;
            }
        }

        $questions = [];

        foreach ($rows as $row) {
            if (! is_array($row) || count($questions) >= 12) {
                continue;
            }

            $label = trim((string) ($row['label'] ?? ''));

            if ($label === '') {
                continue;
            }

            $label = mb_substr($label, 0, 80);
            $key = trim((string) ($row['key'] ?? ''));

            if ($key === '' || isset($used[$key])) {
                $base = str($label)->slug('_')->toString();
                $base = $base !== '' ? $base : 'question';
                $key = $base;
                $suffix = 2;

                while (isset($used[$key])) {
                    $key = $base.'_'.$suffix;
                    $suffix++;
                }
            }

            $used[$key] = true;
            $options = [];
            $rawOptions = $row['options'] ?? [];

            if (! is_array($rawOptions)) {
                $rawOptions = [$rawOptions];
            }

            foreach ($rawOptions as $option) {
                $option = trim((string) $option);

                if ($option === '' || in_array($option, $options, true)) {
                    continue;
                }

                $options[] = mb_substr($option, 0, 80);

                if (count($options) >= 30) {
                    break;
                }
            }

            $questions[] = [
                'key' => $key,
                'label' => $label,
                'options' => $options,
            ];
        }

        return $questions;
    }

    /**
     * @param  list<array<string, mixed>>  $questions
     */
    public static function questionsToText(array $questions): string
    {
        $lines = [];

        foreach ($questions as $question) {
            if (! is_array($question)) {
                continue;
            }

            $label = trim((string) ($question['label'] ?? ''));

            if ($label === '') {
                continue;
            }

            $options = [];

            foreach ($question['options'] ?? [] as $option) {
                $option = trim((string) $option);

                if ($option !== '') {
                    $options[] = $option;
                }
            }

            $lines[] = $options === [] ? $label : $label.' | '.implode(', ', $options);
        }

        return implode("\n", $lines);
    }
}
