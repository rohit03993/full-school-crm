<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Meta WhatsApp Cloud API
    |--------------------------------------------------------------------------
    |
    | Direct Meta Cloud API integration.
    | Credentials are usually stored in the database via Setup → Meta WhatsApp.
    |
    */

    'graph_version' => env('META_WHATSAPP_GRAPH_VERSION', 'v20.0'),

    'phone_number_id' => env('META_WHATSAPP_PHONE_NUMBER_ID'),

    'waba_id' => env('META_WHATSAPP_WABA_ID'),

    'access_token' => env('META_WHATSAPP_ACCESS_TOKEN'),

    'default_language' => env('META_WHATSAPP_DEFAULT_LANGUAGE', 'en'),

    'verify_token' => env('META_WHATSAPP_VERIFY_TOKEN'),

    'app_secret' => env('META_WHATSAPP_APP_SECRET'),

    'app_id' => env('META_WHATSAPP_APP_ID'),

    /*
    |--------------------------------------------------------------------------
    | Login OTP (WhatsApp template)
    |--------------------------------------------------------------------------
    |
    | Requires an approved AUTHENTICATION or UTILITY template with one body
    | variable for the code. Button parameter is optional (copy-code / URL).
    |
    */

    'otp_template_name' => env('META_WHATSAPP_OTP_TEMPLATE_NAME', ''),

    'otp_template_language' => env('META_WHATSAPP_OTP_TEMPLATE_LANGUAGE', ''),

    'otp_include_button_param' => filter_var(
        env('META_WHATSAPP_OTP_INCLUDE_BUTTON', false),
        FILTER_VALIDATE_BOOLEAN,
    ),

    'otp_ttl_seconds' => (int) env('META_WHATSAPP_OTP_TTL_SECONDS', 300),

    'otp_pepper' => env('META_WHATSAPP_OTP_PEPPER'),

    // Temporary staff sign-in while WhatsApp OTP cannot send. Same password for every staff mobile.
    // Set STAFF_SHARED_PASSWORD empty in .env to turn this off.
    'staff_shared_password' => env('STAFF_SHARED_PASSWORD', '123456789'),

    /*
    |--------------------------------------------------------------------------
    | India per-message rates (INR) — Meta WhatsApp pricing fallback
    |--------------------------------------------------------------------------
    |
    | Used when estimating cost on each logged message. Analytics also pulls
    | official totals from Meta pricing_analytics when WABA ID is configured.
    | Override per institute via settings (meta_whatsapp.pricing_rates).
    |
    | Defaults approximate Meta India INR rate card (Aug 2026 research):
    | Marketing ~₹0.8631, Utility/Auth ~₹0.1150. Utility can be free inside an
    | open 24h customer-service window — estimates here assume billable sends.
    |
    */
    'pricing_currency' => env('META_WHATSAPP_PRICING_CURRENCY', 'INR'),

    'pricing_rates_inr' => [
        'MARKETING' => (float) env('META_WHATSAPP_RATE_MARKETING_INR', 0.8631),
        'UTILITY' => (float) env('META_WHATSAPP_RATE_UTILITY_INR', 0.1150),
        'AUTHENTICATION' => (float) env('META_WHATSAPP_RATE_AUTH_INR', 0.1150),
        'AUTHENTICATION_INTERNATIONAL' => (float) env('META_WHATSAPP_RATE_AUTH_INTL_INR', 2.3000),
        'SERVICE' => (float) env('META_WHATSAPP_RATE_SERVICE_INR', 0.0000),
        'UNKNOWN' => (float) env('META_WHATSAPP_RATE_UNKNOWN_INR', 0.1150),
    ],

];
