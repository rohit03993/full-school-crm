<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Storage;

class WhatsAppClickAd extends Model
{
    protected $table = 'whatsapp_click_ads';

    protected $fillable = [
        'created_by_user_id',
        'name',
        'headline',
        'primary_text',
        'welcome_text',
        'image_path',
        'daily_budget_minor',
        'currency',
        'age_min',
        'age_max',
        'country',
        'city_key',
        'city_name',
        'meta_campaign_id',
        'meta_adset_id',
        'meta_creative_id',
        'meta_ad_id',
        'image_hash',
        'status',
        'last_error',
        'spend_amount',
        'impressions',
        'clicks',
        'insights_synced_at',
    ];

    protected function casts(): array
    {
        return [
            'spend_amount' => 'float',
            'insights_synced_at' => 'datetime',
        ];
    }

    public function chats(): HasMany
    {
        return $this->hasMany(WhatsAppClickAdChat::class, 'whatsapp_click_ad_id');
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_user_id');
    }

    public function imageUrl(): ?string
    {
        if ($this->image_path === '' || ! Storage::disk('public')->exists($this->image_path)) {
            return null;
        }

        return Storage::disk('public')->url($this->image_path);
    }

    public function budgetLabel(): string
    {
        $major = $this->daily_budget_minor / $this->currencyOffset();
        $amount = rtrim(rtrim(number_format($major, 2, '.', ''), '0'), '.');

        return $this->currency === 'INR' ? '₹'.$amount : $amount.' '.$this->currency;
    }

    public function spendLabel(): string
    {
        if ($this->spend_amount === null) {
            return '—';
        }

        $amount = number_format($this->spend_amount, 2, '.', '');

        return $this->currency === 'INR' ? '₹'.$amount : $amount.' '.$this->currency;
    }

    public function statusLabel(): string
    {
        return match ($this->status) {
            'active' => 'Running',
            'error' => 'Needs a fix',
            default => 'Paused',
        };
    }

    public function officeError(): string
    {
        $error = trim((string) $this->last_error);

        if ($error === '') {
            return '';
        }

        if (str_contains($error, 'is_adset_budget_sharing_enabled')) {
            return 'Meta needs a budget answer. Press Try again.';
        }

        return 'Meta did not take this ad. Press Try again.';
    }

    public function audienceLabel(): string
    {
        $place = filled($this->city_name) ? (string) $this->city_name : 'All India';

        return $place.' · age '.$this->age_min.'–'.$this->age_max;
    }

    public function currencyOffset(): int
    {
        return in_array($this->currency, ['JPY', 'KRW', 'VND'], true) ? 1 : 100;
    }
}
