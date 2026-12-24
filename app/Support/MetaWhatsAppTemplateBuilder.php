<?php

namespace App\Support;

use InvalidArgumentException;

class MetaWhatsAppTemplateBuilder
{
    /**
     * Build Meta message_templates POST body from CRM form fields.
     *
     * @return array{
     *     name: string,
     *     language: string,
     *     category: string,
     *     components: list<array<string, mixed>>,
     *     parameter_format?: string,
     *     allow_category_change: bool
     * }
     */
    public static function buildCreatePayload(
        string $name,
        string $language,
        string $category,
        string $bodyText,
        ?string $headerText = null,
        ?string $footerText = null,
        ?string $bodyExamplesCsv = null,
        bool $allowCategoryChange = true,
        ?array $bodyExamples = null,
        ?string $headerFormat = null,
        ?string $headerSampleHandle = null,
        ?array $buttons = null,
    ): array {
        $name = self::normalizeName($name);
        $language = trim($language);
        $category = strtoupper(trim($category));
        $bodyText = trim($bodyText);

        if ($name === '' || strlen($name) < 3) {
            throw new InvalidArgumentException('Template name must be at least 3 characters (lowercase letters, numbers, underscores).');
        }

        if (! preg_match('/^[a-z][a-z0-9_]*$/', $name)) {
            throw new InvalidArgumentException('Template name must use lowercase letters, numbers, and underscores only.');
        }

        if (self::isAuthenticationOtp($name, $category)) {
            return self::buildAuthenticationOtpPayload($name, $language);
        }

        if ($bodyText === '') {
            throw new InvalidArgumentException('Message body is required.');
        }

        self::assertBodyVariablesNotAtEdges($bodyText);

        $components = [];
        $headerFormat = strtoupper(trim((string) $headerFormat));

        if (in_array($headerFormat, ['IMAGE', 'VIDEO', 'DOCUMENT'], true)) {
            $handle = trim((string) $headerSampleHandle);

            if ($handle === '') {
                throw new InvalidArgumentException(match ($headerFormat) {
                    'VIDEO' => 'Upload a sample MP4 video so Meta can review this template.',
                    'DOCUMENT' => 'Upload a sample PDF so Meta can review this template.',
                    default => 'Upload a sample JPG or PNG so Meta can review this template.',
                });
            }

            $components[] = [
                'type' => 'HEADER',
                'format' => $headerFormat,
                'example' => [
                    'header_handle' => [$handle],
                ],
            ];
        } elseif (filled($headerText)) {
            $components[] = [
                'type' => 'HEADER',
                'format' => 'TEXT',
                'text' => trim($headerText),
            ];
        }

        [$bodyComponent, $parameterFormat] = self::buildBodyComponent($bodyText, $bodyExamplesCsv, $bodyExamples);
        $components[] = $bodyComponent;

        if (filled($footerText)) {
            $components[] = [
                'type' => 'FOOTER',
                'text' => trim($footerText),
            ];
        }

        $buttonComponent = self::buildButtonsComponent($buttons);

        if ($buttonComponent !== null) {
            $components[] = $buttonComponent;
        }

        $payload = [
            'name' => $name,
            'language' => $language,
            'category' => $category,
            'components' => $components,
            'allow_category_change' => $allowCategoryChange,
        ];

        if ($parameterFormat !== null) {
            $payload['parameter_format'] = $parameterFormat;
        }

        return $payload;
    }

    /**
     * Keep the header, footer, and buttons. Replace only the message body.
     *
     * @param  list<array<string, mixed>>  $existingComponents
     * @param  list<string>|null  $bodyExamples
     * @return list<array<string, mixed>>
     */
    public static function componentsWithReplacedBody(
        array $existingComponents,
        string $bodyText,
        ?array $bodyExamples = null,
        ?string $headerHandle = null,
        ?string $mediaHeaderFormat = null,
    ): array {
        $bodyText = trim($bodyText);

        if ($bodyText === '') {
            throw new InvalidArgumentException('Message body is required.');
        }

        self::assertBodyVariablesNotAtEdges($bodyText);

        [$bodyComponent] = self::buildBodyComponent($bodyText, null, $bodyExamples);
        $components = [];
        $replacedBody = false;
        $hasHeader = false;

        foreach ($existingComponents as $component) {
            if (! is_array($component)) {
                continue;
            }

            $type = strtoupper((string) ($component['type'] ?? ''));

            if ($type === 'HEADER') {
                $hasHeader = true;
                $format = strtoupper((string) ($component['format'] ?? ''));

                if ($headerHandle !== null && in_array($format, ['IMAGE', 'VIDEO', 'DOCUMENT'], true)) {
                    $component['example'] = ['header_handle' => [$headerHandle]];
                }

                $components[] = $component;

                continue;
            }

            if ($type === 'BODY') {
                $components[] = $bodyComponent;
                $replacedBody = true;

                continue;
            }

            $components[] = $component;
        }

        if (! $hasHeader && $headerHandle !== null && in_array($mediaHeaderFormat, ['IMAGE', 'VIDEO', 'DOCUMENT'], true)) {
            array_unshift($components, [
                'type' => 'HEADER',
                'format' => $mediaHeaderFormat,
                'example' => [
                    'header_handle' => [$headerHandle],
                ],
            ]);
        }

        if (! $replacedBody) {
            $components[] = $bodyComponent;
        }

        return $components;
    }

    /**
     * @param  list<string>|null  $bodyExamples
     * @return array{0: array<string, mixed>, 1: string|null}
     */
    protected static function buildBodyComponent(string $bodyText, ?string $bodyExamplesCsv, ?array $bodyExamples = null): array
    {
        $indices = self::positionalPlaceholderOrder($bodyText);

        if ($indices === []) {
            return [['type' => 'BODY', 'text' => $bodyText], null];
        }

        if (preg_match('/\{\{\s*[a-zA-Z_][a-zA-Z0-9_]*\s*\}\}/', $bodyText)) {
            throw new InvalidArgumentException('Use positional placeholders like {{1}}, {{2}} — not named variables.');
        }

        $examples = is_array($bodyExamples) && $bodyExamples !== []
            ? array_values(array_filter(array_map(
                static fn (mixed $value): string => trim((string) $value),
                $bodyExamples,
            ), static fn (string $value): bool => $value !== ''))
            : self::parseExamplesCsv($bodyExamplesCsv);

        if (count($examples) < count($indices)) {
            throw new InvalidArgumentException(
                'The body has '.count($indices).' variable(s). Provide that many sample values (one per {{n}}).'
            );
        }

        return [
            [
                'type' => 'BODY',
                'text' => $bodyText,
                'example' => [
                    'body_text' => [array_slice($examples, 0, count($indices))],
                ],
            ],
            'positional',
        ];
    }

    /**
     * @return list<int>
     */
    public static function positionalPlaceholderOrder(string $bodyText): array
    {
        if (! preg_match_all('/\{\{\s*(\d+)\s*\}\}/', $bodyText, $matches)) {
            return [];
        }

        $seen = [];
        $order = [];

        foreach ($matches[1] as $index) {
            $n = (int) $index;

            if (! in_array($n, $seen, true)) {
                $seen[] = $n;
                $order[] = $n;
            }
        }

        return $order;
    }

    /**
     * @return list<string>
     */
    public static function parseExamplesCsv(?string $csv): array
    {
        if ($csv === null || trim($csv) === '') {
            return [];
        }

        return array_values(array_filter(
            array_map('trim', explode(',', $csv)),
            fn (string $value): bool => $value !== '',
        ));
    }

    public static function normalizeName(string $name): string
    {
        $name = strtolower(trim($name));
        $name = preg_replace('/\s+/', '_', $name) ?? $name;
        $name = preg_replace('/[^a-z0-9_]/', '', $name) ?? $name;

        return $name;
    }

    /**
     * Meta rejects Utility/Marketing bodies when a {{n}} placeholder is the first or last content.
     */
    public static function assertBodyVariablesNotAtEdges(string $bodyText): void
    {
        $bodyText = trim($bodyText);

        if ($bodyText === '') {
            return;
        }

        if (preg_match('/^\{\{\s*\d+\s*\}\}/', $bodyText)) {
            throw new InvalidArgumentException(
                'Meta does not allow a {{variable}} at the very start of the body. Add fixed text before the first {{n}}.'
            );
        }

        if (preg_match('/\{\{\s*\d+\s*\}\}\s*$/', $bodyText)) {
            throw new InvalidArgumentException(
                'Meta does not allow a {{variable}} at the very end of the body. Add fixed text after the last {{n}} (for example "Thank you.").'
            );
        }
    }

    /**
     * Optional Meta template buttons. Null when the form left this blank,
     * so a template with no buttons keeps the same payload as before.
     *
     * @param  list<array<string, mixed>>|null  $buttons
     * @return array{type: string, buttons: list<array<string, string>>}|null
     */
    public static function buildButtonsComponent(?array $buttons): ?array
    {
        if ($buttons === null || $buttons === []) {
            return null;
        }

        $clean = [];

        foreach ($buttons as $row) {
            if (! is_array($row)) {
                continue;
            }

            $type = strtoupper(trim((string) ($row['type'] ?? '')));
            $text = trim((string) ($row['text'] ?? ''));
            $url = trim((string) ($row['url'] ?? ''));
            $phone = preg_replace('/[\s\-().]/', '', trim((string) ($row['phone_number'] ?? ''))) ?? '';
            $phone = ltrim($phone, '+');

            if ($type === '' && $text === '' && $url === '' && $phone === '') {
                continue;
            }

            if (! in_array($type, ['QUICK_REPLY', 'URL', 'PHONE_NUMBER'], true)) {
                throw new InvalidArgumentException('Each button must be a quick reply, a website link, or a call button.');
            }

            if ($text === '') {
                throw new InvalidArgumentException('Type a label for every button.');
            }

            if (mb_strlen($text) > 25) {
                throw new InvalidArgumentException('A button label can be at most 25 characters.');
            }

            if (preg_match('/[\r\n]/', $text) === 1) {
                throw new InvalidArgumentException('A button label must be one line.');
            }

            $item = [
                'type' => $type,
                'text' => $text,
            ];

            if ($type === 'URL') {
                if (! str_starts_with(strtolower($url), 'https://') || preg_match('/\s/', $url) === 1 || str_contains($url, '{{')) {
                    throw new InvalidArgumentException('A website button needs one full https link, with no blank and no {{variable}}.');
                }

                if (mb_strlen($url) > 2000) {
                    throw new InvalidArgumentException('The website link is too long.');
                }

                $item['url'] = $url;
            }

            if ($type === 'PHONE_NUMBER') {
                if (preg_match('/^\d{10}$/', $phone) === 1) {
                    $phone = '91'.$phone;
                }

                if (preg_match('/^\d{8,15}$/', $phone) !== 1) {
                    throw new InvalidArgumentException('The call button needs a phone number with the country code, for example 919876543210.');
                }

                $item['phone_number'] = $phone;
            }

            $clean[] = $item;
        }

        if ($clean === []) {
            return null;
        }

        if (count($clean) > 10) {
            throw new InvalidArgumentException('A template can have at most 10 buttons.');
        }

        $urls = 0;
        $phones = 0;
        $seen = [];

        foreach ($clean as $item) {
            $key = mb_strtolower($item['text']);

            if (isset($seen[$key])) {
                throw new InvalidArgumentException('Two buttons cannot use the same label.');
            }

            $seen[$key] = true;

            if ($item['type'] === 'URL') {
                $urls++;
            }

            if ($item['type'] === 'PHONE_NUMBER') {
                $phones++;
            }
        }

        if ($urls > 2) {
            throw new InvalidArgumentException('A template can have at most 2 website buttons.');
        }

        if ($phones > 1) {
            throw new InvalidArgumentException('A template can have only 1 call button.');
        }

        $order = ['QUICK_REPLY' => 0, 'URL' => 1, 'PHONE_NUMBER' => 2];
        $ranked = [];

        foreach ($clean as $index => $item) {
            $item['_i'] = $index;
            $ranked[] = $item;
        }

        usort($ranked, static function (array $left, array $right) use ($order): int {
            $byType = $order[$left['type']] <=> $order[$right['type']];

            return $byType !== 0 ? $byType : $left['_i'] <=> $right['_i'];
        });

        $ready = [];

        foreach ($ranked as $item) {
            unset($item['_i']);
            $ready[] = $item;
        }

        return [
            'type' => 'BUTTONS',
            'buttons' => $ready,
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $components
     */
    public static function buttonSummary(array $components): string
    {
        $lines = [];

        foreach ($components as $component) {
            if (! is_array($component) || strtoupper((string) ($component['type'] ?? '')) !== 'BUTTONS') {
                continue;
            }

            foreach ($component['buttons'] ?? [] as $button) {
                if (! is_array($button)) {
                    continue;
                }

                $type = strtoupper((string) ($button['type'] ?? ''));
                $text = trim((string) ($button['text'] ?? ''));

                $lines[] = match ($type) {
                    'QUICK_REPLY' => $text.' (quick reply)',
                    'URL' => $text.' (website)',
                    'PHONE_NUMBER' => $text.' (call)',
                    'OTP' => 'Copy code',
                    default => $text !== '' ? $text : $type,
                };
            }
        }

        return implode(' · ', array_values(array_filter(
            $lines,
            static fn (string $line): bool => trim($line) !== '',
        )));
    }

    public static function isAuthenticationOtp(string $name, string $category = ''): bool
    {
        if (strtoupper(trim($category)) === 'AUTHENTICATION') {
            return true;
        }

        return LoginOtpWhatsAppTemplate::looksLikeName($name);
    }

    /**
     * Meta Authentication OTP (copy-code). Custom Utility bodies with "login code" are rejected.
     *
     * @return array{
     *     name: string,
     *     language: string,
     *     category: string,
     *     components: list<array<string, mixed>>,
     *     allow_category_change: bool,
     *     message_send_ttl_seconds: int
     * }
     */
    protected static function buildAuthenticationOtpPayload(string $name, string $language): array
    {
        $ttl = max(60, LoginOtpWhatsAppTemplate::EXPIRY_MINUTES * 60);

        return [
            'name' => $name,
            'language' => $language !== '' ? $language : 'en',
            'category' => 'AUTHENTICATION',
            'allow_category_change' => false,
            'message_send_ttl_seconds' => $ttl,
            'components' => [
                [
                    'type' => 'BODY',
                    'add_security_recommendation' => true,
                ],
                [
                    'type' => 'FOOTER',
                    'code_expiration_minutes' => LoginOtpWhatsAppTemplate::EXPIRY_MINUTES,
                ],
                [
                    'type' => 'BUTTONS',
                    'buttons' => [
                        [
                            'type' => 'OTP',
                            'otp_type' => 'COPY_CODE',
                        ],
                    ],
                ],
            ],
        ];
    }
}
