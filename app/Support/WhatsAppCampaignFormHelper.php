<?php

namespace App\Support;

use App\Models\MetaWhatsAppTemplate;
use App\Models\WhatsAppCampaign;
use App\Models\WhatsAppTemplate;
use App\Services\WhatsAppTemplateParamResolver;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\TimePicker;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Utilities\Get;
use Illuminate\Support\HtmlString;

class WhatsAppCampaignFormHelper
{
    /** @var list<string> */
    private const AUTO_SOURCES = [
        'student.name',
        'student.father_name',
        'student.mobile',
        'student.enrollment_number',
        'batch.name',
        'enrollment.course.name',
        'course.name',
        'institute.name',
        'institute.phone',
        'fee.pending_amount',
        'fee.due_date',
        'fee.installment_label',
        'fee.days_overdue',
        'fee.penalty_pending',
        'caller.name',
        'caller.mobile',
    ];

    public static function generateDefaultName(): string
    {
        $date = now()->format('Y-m-d');
        $sequence = WhatsAppCampaign::query()
            ->whereDate('created_at', today())
            ->count() + 1;

        return sprintf('%s-%03d', $date, $sequence);
    }

    public static function template(?int $templateId): ?WhatsAppTemplate
    {
        if (blank($templateId)) {
            return null;
        }

        return WhatsAppTemplate::query()->find($templateId);
    }

    public static function renderTemplatePreviewCard(?int $templateId): HtmlString
    {
        $template = self::template($templateId);

        if (! $template) {
            return new HtmlString('');
        }

        $meta = MetaWhatsAppTemplate::query()
            ->where('name', $template->name)
            ->orderByDesc('is_active')
            ->orderByDesc('synced_at')
            ->first();

        $components = is_array($meta?->components) ? $meta->components : [];
        $headerFormat = strtoupper(trim((string) (
            data_get($meta?->provider_meta, 'header_format')
            ?: MetaWhatsAppTemplateParser::headerFormat($components)
            ?: ''
        )));
        $headerText = null;
        $footerText = null;
        $buttons = [];

        foreach ($components as $component) {
            if (! is_array($component)) {
                continue;
            }
            $type = strtoupper((string) ($component['type'] ?? ''));
            if ($type === 'HEADER' && $headerFormat === 'TEXT' && filled($component['text'] ?? null)) {
                $headerText = (string) $component['text'];
            } elseif ($type === 'FOOTER' && filled($component['text'] ?? null)) {
                $footerText = (string) $component['text'];
            } elseif ($type === 'BUTTONS' && is_array($component['buttons'] ?? null)) {
                foreach ($component['buttons'] as $button) {
                    if (is_array($button) && filled($button['text'] ?? null)) {
                        $buttons[] = [
                            'type' => strtoupper((string) ($button['type'] ?? 'QUICK_REPLY')),
                            'text' => (string) $button['text'],
                            'url' => (string) ($button['url'] ?? ''),
                            'phone' => (string) ($button['phone_number'] ?? ''),
                        ];
                    }
                }
            }
        }

        $headerChip = match ($headerFormat) {
            'IMAGE' => '<span class="inline-flex items-center gap-1 rounded-full bg-sky-100 px-2.5 py-0.5 text-[11px] font-semibold text-sky-800 dark:bg-sky-500/20 dark:text-sky-200">Image Header</span>',
            'VIDEO' => '<span class="inline-flex items-center gap-1 rounded-full bg-purple-100 px-2.5 py-0.5 text-[11px] font-semibold text-purple-800 dark:bg-purple-500/20 dark:text-purple-200">Video Header</span>',
            'DOCUMENT' => '<span class="inline-flex items-center gap-1 rounded-full bg-rose-100 px-2.5 py-0.5 text-[11px] font-semibold text-rose-800 dark:bg-rose-500/20 dark:text-rose-200">PDF Header</span>',
            'TEXT' => '<span class="inline-flex items-center gap-1 rounded-full bg-slate-200 px-2.5 py-0.5 text-[11px] font-semibold text-slate-700 dark:bg-white/10 dark:text-slate-200">Text Header</span>',
            default => '',
        };

        $mediaBanner = match ($headerFormat) {
            'IMAGE' => '<div class="mb-2.5 flex items-center gap-2.5 rounded-xl border border-dashed border-sky-300/80 bg-sky-50/90 px-3 py-2.5 text-xs font-medium text-sky-900 dark:border-sky-400/30 dark:bg-sky-950/40 dark:text-sky-100"><span class="inline-flex h-7 w-7 shrink-0 items-center justify-center rounded-lg bg-sky-500/15 text-sky-700 dark:text-sky-300">IMG</span><span>Photo attachment (JPG/PNG uploaded below)</span></div>',
            'VIDEO' => '<div class="mb-2.5 flex items-center gap-2.5 rounded-xl border border-dashed border-purple-300/80 bg-purple-50/90 px-3 py-2.5 text-xs font-medium text-purple-900 dark:border-purple-400/30 dark:bg-purple-950/40 dark:text-purple-100"><span class="inline-flex h-7 w-7 shrink-0 items-center justify-center rounded-lg bg-purple-500/15 text-purple-700 dark:text-purple-300">MP4</span><span>Video attachment (MP4 uploaded below)</span></div>',
            'DOCUMENT' => '<div class="mb-2.5 flex items-center gap-2.5 rounded-xl border border-dashed border-rose-300/80 bg-rose-50/90 px-3 py-2.5 text-xs font-medium text-rose-900 dark:border-rose-400/30 dark:bg-rose-950/40 dark:text-rose-100"><span class="inline-flex h-7 w-7 shrink-0 items-center justify-center rounded-lg bg-rose-500/15 text-rose-700 dark:text-rose-300">PDF</span><span>PDF document attachment (uploaded below)</span></div>',
            default => '',
        };

        $bodyText = $meta?->body ?? $template->body;
        $bodyHtml = filled($bodyText)
            ? e((string) $bodyText)
            : '<span class="text-slate-500 dark:text-slate-400">No preview text returned from Meta for this template.</span>';

        $buttonsHtml = '';
        if ($buttons !== []) {
            $rows = collect($buttons)->map(function (array $btn): string {
                $prefix = match ($btn['type']) {
                    'URL' => '↗',
                    'PHONE_NUMBER' => '☎',
                    default => '↩',
                };
                $sub = $btn['type'] === 'URL' && $btn['url'] !== ''
                    ? '<span class="ml-1.5 truncate text-[11px] font-normal text-slate-400">'.e($btn['url']).'</span>'
                    : ($btn['type'] === 'PHONE_NUMBER' && $btn['phone'] !== ''
                        ? '<span class="ml-1.5 text-[11px] font-normal text-slate-400">'.e($btn['phone']).'</span>'
                        : '');

                return '<div class="flex items-center justify-center gap-1.5 border-t border-emerald-900/10 px-3 py-2 text-center text-xs font-semibold text-emerald-700 dark:border-white/10 dark:text-emerald-300">'
                    .'<span>'.$prefix.'</span><span>'.e($btn['text']).'</span>'.$sub
                    .'</div>';
            })->implode('');

            $buttonsHtml = '<div class="mt-2 -mx-4 -mb-3.5 overflow-hidden rounded-b-xl bg-white/80 dark:bg-slate-900/60">'.$rows.'</div>';
        }

        $badges = self::paramBadgeHtml($template);

        return new HtmlString(
            '<div class="rounded-2xl border border-slate-200/90 bg-gradient-to-br from-slate-50 via-white to-emerald-50/40 p-4 shadow-xs dark:border-white/10 dark:from-slate-900 dark:via-slate-900 dark:to-emerald-950/20">'
            .'<div class="mb-3 flex flex-wrap items-center justify-between gap-2">'
            .'<div class="flex items-center gap-2">'
            .'<span class="inline-flex h-2 w-2 rounded-full bg-emerald-500"></span>'
            .'<p class="text-xs font-semibold uppercase tracking-[0.06em] text-slate-600 dark:text-slate-300">WhatsApp Message Preview</p>'
            .'</div>'
            .'<div class="flex flex-wrap items-center gap-1.5">'.$headerChip.'</div>'
            .'</div>'
            .'<div class="max-w-xl rounded-2xl rounded-tl-sm border border-emerald-200/80 bg-[#e7ffdb]/70 px-4 py-3.5 shadow-xs dark:border-emerald-500/20 dark:bg-emerald-950/35">'
            .$mediaBanner
            .($headerText !== null ? '<p class="mb-1.5 text-sm font-bold text-slate-950 dark:text-white">'.e($headerText).'</p>' : '')
            .'<div class="text-sm leading-relaxed whitespace-pre-wrap text-slate-900 dark:text-slate-100">'.$bodyHtml.'</div>'
            .($footerText !== null ? '<p class="mt-2 text-xs text-slate-500 dark:text-slate-400">'.e($footerText).'</p>' : '')
            .$buttonsHtml
            .'</div>'
            .($badges !== '' ? '<div class="mt-3 flex flex-wrap items-center gap-2"><span class="text-[11px] font-semibold uppercase tracking-wide text-slate-400">Variables:</span>'.$badges.'</div>' : '')
            .'</div>'
        );
    }

    public static function renderRecipientEstimate(int $count, bool $isLarge): HtmlString
    {
        if ($count < 1) {
            return new HtmlString(
                '<div class="rounded-xl border border-dashed border-gray-300 bg-gray-50 px-4 py-3 text-sm text-gray-500 dark:border-white/10 dark:bg-white/5 dark:text-gray-400">'
                .'No students with a mobile number match this audience.'
                .'</div>'
            );
        }

        $tone = $isLarge
            ? 'border-warning-200 bg-warning-50 dark:border-warning-500/20 dark:bg-warning-500/10'
            : 'border-primary-200 bg-primary-50 dark:border-primary-500/20 dark:bg-primary-500/10';

        $countTone = $isLarge
            ? 'text-warning-700 dark:text-warning-300'
            : 'text-primary-700 dark:text-primary-300';

        $note = $isLarge
            ? '<p class="mt-1 text-xs text-gray-600 dark:text-gray-300">Large campaign — sending may take a few minutes. You can leave this page and check status later.</p>'
            : '<p class="mt-1 text-xs text-gray-600 dark:text-gray-300">Each student receives their own name, roll number, and batch in the message.</p>';

        return new HtmlString(
            '<div class="rounded-xl border px-4 py-3 '.$tone.'">'
            .'<p class="text-sm text-gray-700 dark:text-gray-200">'
            .'<strong class="text-2xl tabular-nums '.$countTone.'">'.$count.'</strong>'
            .' student'.($count === 1 ? '' : 's').' will receive this message'
            .'</p>'
            .$note
            .'</div>'
        );
    }

    /**
     * @return list<\Filament\Forms\Components\Field|\Filament\Forms\Components\Placeholder|\Filament\Schemas\Components\Grid>
     */
    public static function messageDetailFields(?int $templateId): array
    {
        $template = self::template($templateId);

        if (! $template) {
            return [];
        }

        if ((int) $template->param_count < 1) {
            return [
                Placeholder::make('no_template_params')
                    ->label('')
                    ->content('This template has no parameters — the same message goes to every recipient.'),
            ];
        }

        $fields = [];
        $manualFields = [];
        $autoItems = [];

        foreach ($template->paramSources() as $index => $source) {
            if (self::isAutoSource($source)) {
                $autoItems[] = [
                    'slot' => $index + 1,
                    'label' => self::variableLabel($template, $index),
                    'source' => self::sourceLabel($source),
                ];

                continue;
            }

            if (self::isLiteralSource($source)) {
                $autoItems[] = [
                    'slot' => $index + 1,
                    'label' => self::variableLabel($template, $index),
                    'source' => 'Fixed: '.self::literalValue($source),
                ];

                continue;
            }

            $manualFields[] = self::fieldForParamSlot($template, $index, $source);
        }

        if ($autoItems !== []) {
            $fields[] = Placeholder::make('auto_params_summary')
                ->label('Automatic per recipient')
                ->content(new HtmlString(self::renderAutoParamsList($autoItems)))
                ->columnSpanFull();
        }

        if ($manualFields !== []) {
            $fields[] = Grid::make(['default' => 1, 'sm' => 2])
                ->schema($manualFields)
                ->columnSpanFull();
        }

        if (filled($template->body)) {
            $fields[] = Placeholder::make('live_message_preview')
                ->label('Live message preview (what recipients will receive)')
                ->content(fn (Get $get): HtmlString => self::renderLiveMessagePreview(
                    $template,
                    is_array($get('template_manual_params')) ? $get('template_manual_params') : [],
                    is_array($get('campaign_variables')) ? $get('campaign_variables') : [],
                ))
                ->columnSpanFull();
        }

        return $fields;
    }

    /**
     * @param  array<int|string, mixed>  $manualParams
     * @param  array<string, mixed>  $campaignVariables
     */
    public static function renderLiveMessagePreview(WhatsAppTemplate $template, array $manualParams = [], array $campaignVariables = []): HtmlString
    {
        $body = e((string) ($template->body ?? ''));
        $sources = $template->paramSources();

        $rendered = preg_replace_callback('/\{\{(\d+)\}\}/', function (array $m) use ($template, $sources, $manualParams, $campaignVariables): string {
            $slot = (int) $m[1];
            $idx = $slot - 1;
            $source = $sources[$idx] ?? null;

            if (self::isAutoSource($source)) {
                return '<span style="display:inline-block; border-radius:4px; background:#d1fae5; color:#065f46; padding:0 5px; font-weight:600; font-size:12px;">['.e(self::sourceLabel($source)).']</span>';
            }

            if (self::isLiteralSource($source)) {
                return '<span style="font-weight:600; color:#0f172a;">'.e(self::literalValue($source)).'</span>';
            }

            if (is_string($source) && str_starts_with($source, 'campaign.')) {
                $key = substr($source, 9);
                $val = trim((string) ($campaignVariables[$key] ?? ''));
                if ($val !== '') {
                    return '<span style="font-weight:600; color:#0f172a;">'.e($val).'</span>';
                }
            }

            $typed = trim((string) ($manualParams[$idx] ?? ''));
            if ($typed !== '') {
                return '<span style="font-weight:600; color:#0f172a; background:#fef9c3; padding:0 4px; border-radius:3px;">'.e($typed).'</span>';
            }

            return '<span style="display:inline-block; border-radius:4px; background:#fee2e2; color:#991b1b; padding:0 5px; font-weight:600; font-size:12px;">[Enter '.e(self::variableLabel($template, $idx)).']</span>';
        }, $body) ?? $body;

        return new HtmlString(
            '<div style="border-radius:12px; border:1px solid #bbf7d0; background:#f0fdf4; padding:14px 16px;">'
            .'<div style="white-space:pre-wrap; font-size:13px; line-height:1.55; color:#0f172a;">'.$rendered.'</div>'
            .'</div>'
        );
    }

    /**
     * @param  list<array{slot: int, label: string, source: string}>  $items
     */
    public static function renderAutoParamsList(array $items): string
    {
        $rows = collect($items)->map(function (array $item): string {
            return '<li class="flex items-start gap-3 rounded-lg bg-white px-3 py-2 ring-1 ring-gray-200 dark:bg-gray-900 dark:ring-white/10">'
                .'<span class="mt-0.5 inline-flex h-6 w-6 shrink-0 items-center justify-center rounded-full bg-success-100 text-xs font-semibold text-success-700 dark:bg-success-500/15 dark:text-success-300">'
                .e((string) $item['slot'])
                .'</span>'
                .'<span><span class="font-medium text-gray-950 dark:text-white">'.e($item['label']).'</span>'
                .'<span class="block text-xs text-gray-500 dark:text-gray-400">'.e($item['source']).' for each recipient</span></span>'
                .'</li>';
        })->implode('');

        return '<ul class="grid gap-2 sm:grid-cols-2">'.$rows.'</ul>';
    }

    public static function fieldForParamSlot(WhatsAppTemplate $template, int $index, ?string $source): TextInput|DatePicker|TimePicker
    {
        if (is_string($source) && str_starts_with($source, 'campaign.')) {
            return self::campaignVariableField($template, $index, $source);
        }

        $label = self::variableLabel($template, $index);

        return TextInput::make('template_manual_params.'.$index)
            ->label('{{'.($index + 1).'}} · '.$label)
            ->placeholder('Enter '.$label.' (same for all recipients)')
            ->live(debounce: 250)
            ->required()
            ->maxLength(255);
    }

    /**
     * @return array<string, string>
     */
    public static function defaultCampaignVariables(?int $templateId): array
    {
        $template = self::template($templateId);

        if (! $template) {
            return [];
        }

        $variables = [];

        foreach ($template->paramSources() as $source) {
            if ($source === 'campaign.date' && ! array_key_exists('date', $variables)) {
                $variables['date'] = now()->toDateString();
            }

            if ($source === 'campaign.time' && ! array_key_exists('time', $variables)) {
                $variables['time'] = now()->format('H:i');
            }
        }

        return $variables;
    }

    public static function isAutoSource(?string $source): bool
    {
        return filled($source) && in_array($source, self::AUTO_SOURCES, true);
    }

    public static function isLiteralSource(?string $source): bool
    {
        return is_string($source)
            && str_starts_with($source, '"')
            && str_ends_with($source, '"');
    }

    public static function literalValue(?string $source): string
    {
        return trim((string) $source, '"');
    }

    public static function sourceLabel(?string $source): string
    {
        if (blank($source)) {
            return 'Parameter value';
        }

        if (self::isLiteralSource($source)) {
            return self::literalValue($source);
        }

        return WhatsAppTemplateParamResolver::sourceOptions()[$source] ?? (string) $source;
    }

    public static function variableLabel(WhatsAppTemplate $template, int $index): string
    {
        $variables = data_get($template->provider_meta, 'body_variables', []);

        if (is_array($variables) && filled($variables[$index] ?? null)) {
            $label = (string) $variables[$index];

            return ucwords(str_replace('_', ' ', $label));
        }

        return 'Parameter '.($index + 1);
    }

    private static function campaignVariableField(WhatsAppTemplate $template, int $index, string $source): TextInput|DatePicker|TimePicker
    {
        $key = substr($source, strlen('campaign.'));
        $label = self::variableLabel($template, $index);
        $statePath = 'campaign_variables.'.$key;

        return match ($key) {
            'date' => DatePicker::make($statePath)
                ->label($label)
                ->helperText('Same date for all recipients')
                ->native(false)
                ->required(),
            'time' => TimePicker::make($statePath)
                ->label($label)
                ->helperText('Same time for all recipients')
                ->seconds(false)
                ->required(),
            default => TextInput::make($statePath)
                ->label($label)
                ->helperText('Same value for all recipients')
                ->required()
                ->maxLength(255),
        };
    }

    private static function paramBadgeHtml(WhatsAppTemplate $template): string
    {
        $variables = data_get($template->provider_meta, 'body_variables', []);
        $sources = $template->paramSources();
        $badges = [];

        for ($i = 0; $i < (int) $template->param_count; $i++) {
            $label = is_array($variables) && filled($variables[$i] ?? null)
                ? (string) $variables[$i]
                : (string) ($i + 1);
            $source = $sources[$i] ?? null;

            if (self::isAutoSource($source)) {
                $badges[] = self::badge($label, 'success', 'Auto');
            } elseif (is_string($source) && str_starts_with($source, 'campaign.')) {
                $badges[] = self::badge($label, 'warning', 'You fill once');
            } else {
                $badges[] = self::badge($label, 'warning', 'You fill once');
            }
        }

        return implode('', $badges);
    }

    private static function badge(string $label, string $tone, string $prefix): string
    {
        $classes = match ($tone) {
            'success' => 'bg-success-50 text-success-700 ring-success-600/20 dark:bg-success-500/10 dark:text-success-300 dark:ring-success-500/30',
            default => 'bg-warning-50 text-warning-800 ring-warning-600/20 dark:bg-warning-500/10 dark:text-warning-300 dark:ring-warning-500/30',
        };

        return '<span class="inline-flex items-center gap-1 rounded-md px-2 py-1 text-xs font-medium ring-1 ring-inset '.$classes.'">'
            .'<span class="opacity-70">'.e($prefix).'</span> '
            .e(str_replace('_', ' ', $label))
            .'</span>';
    }
}
