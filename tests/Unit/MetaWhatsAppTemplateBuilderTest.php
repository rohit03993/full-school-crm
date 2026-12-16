<?php

namespace Tests\Unit;

use App\Support\MetaWhatsAppTemplateBuilder;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

class MetaWhatsAppTemplateBuilderTest extends TestCase
{
    public function test_builds_body_without_variables(): void
    {
        $payload = MetaWhatsAppTemplateBuilder::buildCreatePayload(
            'hello_parents',
            'en',
            'UTILITY',
            'School will remain closed tomorrow.',
        );

        $this->assertSame('hello_parents', $payload['name']);
        $this->assertCount(1, $payload['components']);
        $this->assertSame('BODY', $payload['components'][0]['type']);
        $this->assertArrayNotHasKey('parameter_format', $payload);
    }

    public function test_builds_positional_body_with_examples(): void
    {
        $payload = MetaWhatsAppTemplateBuilder::buildCreatePayload(
            'parent_checkin',
            'en',
            'UTILITY',
            'Hello {{1}}, your child checked in at {{2}}.',
            null,
            null,
            'Rohit Sharma, 9:15 AM',
        );

        $this->assertSame('positional', $payload['parameter_format']);
        $this->assertSame(
            [['Rohit Sharma', '9:15 AM']],
            $payload['components'][0]['example']['body_text'],
        );
    }

    public function test_rejects_missing_examples_when_body_has_variables(): void
    {
        $this->expectException(InvalidArgumentException::class);

        MetaWhatsAppTemplateBuilder::buildCreatePayload(
            'missing_examples',
            'en',
            'UTILITY',
            'Hello {{1}}, welcome back.',
        );
    }

    public function test_rejects_variable_at_start_of_body(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('very start');

        MetaWhatsAppTemplateBuilder::buildCreatePayload(
            'bad_start',
            'en',
            'UTILITY',
            '{{1}} checked in at school.',
            null,
            null,
            'Riya Sharma',
        );
    }

    public function test_rejects_variable_at_end_of_body(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('very end');

        MetaWhatsAppTemplateBuilder::buildCreatePayload(
            'bad_end',
            'en',
            'UTILITY',
            'Hello parent, homework link: {{1}}',
            null,
            null,
            'https://example.com/h/token',
        );
    }

    public function test_preset_homework_bodies_pass_meta_edge_rule(): void
    {
        foreach ([
            \App\Support\HomeworkNotDoneWhatsAppTemplate::BODY,
            \App\Support\HomeworkShareWhatsAppTemplate::BODY,
            \App\Support\CombinedHomeworkWhatsAppTemplate::BODY,
            \App\Support\TestMarksWhatsAppTemplate::BODY,
        ] as $body) {
            MetaWhatsAppTemplateBuilder::assertBodyVariablesNotAtEdges($body);
            $this->addToAssertionCount(1);
        }
    }

    public function test_builds_image_header_with_sample_handle(): void
    {
        $payload = MetaWhatsAppTemplateBuilder::buildCreatePayload(
            'admission_poster',
            'en',
            'MARKETING',
            'Admissions are open for {{1}}.',
            null,
            null,
            'Class 11',
            true,
            null,
            'IMAGE',
            '4::sample-handle',
        );

        $this->assertSame('HEADER', $payload['components'][0]['type']);
        $this->assertSame('IMAGE', $payload['components'][0]['format']);
        $this->assertSame(['4::sample-handle'], $payload['components'][0]['example']['header_handle']);
        $this->assertSame('BODY', $payload['components'][1]['type']);
    }

    public function test_builds_pdf_header_with_sample_handle(): void
    {
        $payload = MetaWhatsAppTemplateBuilder::buildCreatePayload(
            'fee_receipt',
            'en',
            'UTILITY',
            'Your fee receipt is attached.',
            null,
            null,
            null,
            true,
            null,
            'DOCUMENT',
            '4::pdf-handle',
        );

        $this->assertSame('HEADER', $payload['components'][0]['type']);
        $this->assertSame('DOCUMENT', $payload['components'][0]['format']);
        $this->assertSame(['4::pdf-handle'], $payload['components'][0]['example']['header_handle']);
        $this->assertSame('BODY', $payload['components'][1]['type']);
    }

    public function test_image_header_requires_a_sample_handle(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('sample JPG');

        MetaWhatsAppTemplateBuilder::buildCreatePayload(
            'admission_poster',
            'en',
            'MARKETING',
            'Admissions are open.',
            null,
            null,
            null,
            true,
            null,
            'IMAGE',
            null,
        );
    }

    public function test_text_header_stays_plain_text(): void
    {
        $payload = MetaWhatsAppTemplateBuilder::buildCreatePayload(
            'holiday_notice',
            'en',
            'UTILITY',
            'School will remain closed tomorrow.',
            'Holiday notice',
        );

        $this->assertSame('TEXT', $payload['components'][0]['format']);
        $this->assertSame('Holiday notice', $payload['components'][0]['text']);
    }

    public function test_normalizes_template_name(): void
    {
        $this->assertSame('parent_check_in', MetaWhatsAppTemplateBuilder::normalizeName('Parent Check In'));
    }

    public function test_login_otp_name_submits_authentication_copy_code_payload(): void
    {
        $payload = MetaWhatsAppTemplateBuilder::buildCreatePayload(
            'login_otp',
            'en',
            'UTILITY',
            'Your login code is {{1}}. Do not share this code with anyone. It expires in 5 minutes.',
            null,
            null,
            '4821',
        );

        $this->assertSame('AUTHENTICATION', $payload['category']);
        $this->assertFalse($payload['allow_category_change']);
        $this->assertSame(300, $payload['message_send_ttl_seconds']);
        $this->assertSame('BODY', $payload['components'][0]['type']);
        $this->assertTrue($payload['components'][0]['add_security_recommendation']);
        $this->assertSame(5, $payload['components'][1]['code_expiration_minutes']);
        $this->assertSame('OTP', $payload['components'][2]['buttons'][0]['type']);
        $this->assertSame('COPY_CODE', $payload['components'][2]['buttons'][0]['otp_type']);
        $this->assertArrayNotHasKey('parameter_format', $payload);
    }

    public function test_authentication_category_does_not_require_custom_body(): void
    {
        $payload = MetaWhatsAppTemplateBuilder::buildCreatePayload(
            'staff_login_otp',
            'en_US',
            'AUTHENTICATION',
            '',
        );

        $this->assertSame('AUTHENTICATION', $payload['category']);
        $this->assertSame('staff_login_otp', $payload['name']);
    }

    public function test_no_buttons_keeps_the_old_payload(): void
    {
        $payload = MetaWhatsAppTemplateBuilder::buildCreatePayload(
            'holiday_notice',
            'en',
            'UTILITY',
            'School will remain closed tomorrow.',
            null,
            null,
            null,
            true,
            null,
            null,
            null,
            [],
        );

        $this->assertCount(1, $payload['components']);
        $this->assertSame('BODY', $payload['components'][0]['type']);
    }

    public function test_builds_quick_reply_website_and_call_buttons(): void
    {
        $payload = MetaWhatsAppTemplateBuilder::buildCreatePayload(
            'visit_invite',
            'en',
            'MARKETING',
            'Admissions are open. Tap a button below.',
            null,
            'School office',
            null,
            true,
            null,
            null,
            null,
            [
                [
                    'type' => 'PHONE_NUMBER',
                    'text' => 'Call office',
                    'phone_number' => '9876543210',
                ],
                [
                    'type' => 'URL',
                    'text' => 'Website',
                    'url' => 'https://school.example/admissions',
                ],
                [
                    'type' => 'QUICK_REPLY',
                    'text' => 'Admission',
                ],
            ],
        );

        $buttons = $payload['components'][2]['buttons'];

        $this->assertSame('BUTTONS', $payload['components'][2]['type']);
        $this->assertSame('QUICK_REPLY', $buttons[0]['type']);
        $this->assertSame('Admission', $buttons[0]['text']);
        $this->assertSame('URL', $buttons[1]['type']);
        $this->assertSame('https://school.example/admissions', $buttons[1]['url']);
        $this->assertSame('PHONE_NUMBER', $buttons[2]['type']);
        $this->assertSame('919876543210', $buttons[2]['phone_number']);
    }

    public function test_rejects_a_website_button_without_https(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('https');

        MetaWhatsAppTemplateBuilder::buildCreatePayload(
            'bad_link',
            'en',
            'UTILITY',
            'Please open the school website.',
            null,
            null,
            null,
            true,
            null,
            null,
            null,
            [[
                'type' => 'URL',
                'text' => 'Website',
                'url' => 'http://school.example',
            ]],
        );
    }

    public function test_login_otp_ignores_custom_buttons(): void
    {
        $payload = MetaWhatsAppTemplateBuilder::buildCreatePayload(
            'login_otp',
            'en',
            'AUTHENTICATION',
            '',
            null,
            null,
            null,
            true,
            null,
            null,
            null,
            [[
                'type' => 'QUICK_REPLY',
                'text' => 'Admission',
            ]],
        );

        $this->assertSame('OTP', $payload['components'][2]['buttons'][0]['type']);
        $this->assertSame('COPY_CODE', $payload['components'][2]['buttons'][0]['otp_type']);
    }

    public function test_replaced_body_keeps_header_and_footer(): void
    {
        $components = MetaWhatsAppTemplateBuilder::componentsWithReplacedBody([
            ['type' => 'HEADER', 'format' => 'TEXT', 'text' => 'Motion'],
            ['type' => 'BODY', 'text' => 'Hello {{1}}.'],
            ['type' => 'FOOTER', 'text' => 'Thank you'],
        ], 'Hello {{1}}, class is {{2}}.', ['Aarav', '10-A']);

        $this->assertSame('HEADER', $components[0]['type']);
        $this->assertSame('Motion', $components[0]['text']);
        $this->assertSame('Hello {{1}}, class is {{2}}.', $components[1]['text']);
        $this->assertSame(['Aarav', '10-A'], $components[1]['example']['body_text'][0]);
        $this->assertSame('FOOTER', $components[2]['type']);
        $this->assertSame('Thank you', $components[2]['text']);
    }
}
