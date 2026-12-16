@extends('layouts.public')

@php
    $whatsappUrl = filled($institute['whatsapp'])
        ? 'https://wa.me/'.$institute['whatsapp'].'?text='.urlencode('Hello, I would like to enquire about courses at '.$institute['name'].'.')
        : null;
@endphp

@section('content')
    <section class="bg-navy-950 py-8 text-white sm:py-10">
        <div class="mx-auto max-w-xl px-4 text-center sm:px-6">
            <p class="text-sm font-semibold uppercase tracking-wider text-brand-400">Enquiry</p>
            <h1 class="mt-2 font-display text-3xl font-bold sm:text-4xl">Tell us about the student</h1>
        </div>
    </section>

    <section class="py-8 sm:py-12">
        <div class="mx-auto max-w-xl px-4 sm:px-6">
            @if (session('enquiry_success'))
                <div class="rounded-3xl border border-green-200 bg-green-50 p-6 text-green-900 sm:p-8">
                    <p class="font-display text-2xl font-bold">Thank you, {{ session('enquiry_success.name') }}.</p>
                    <p class="mt-3 text-base">
                        Your enquiry number is
                        <span class="font-mono font-semibold">{{ session('enquiry_success.number') }}</span>.
                    </p>
                    <p class="mt-2 text-sm text-green-800">Our team will contact you on WhatsApp shortly.</p>
                </div>
            @elseif ($enquiriesEnabled ?? true)
                @include('public.enquiry-wizard')
            @else
                <div class="rounded-3xl border border-navy-100 bg-white p-6 text-navy-800">
                    <h2 class="font-display text-2xl font-bold">Visit us</h2>
                    <p class="mt-2">Online enquiries are not available at the moment. Please call or visit the campus.</p>
                </div>
            @endif

            <div class="mt-8 rounded-3xl border border-navy-100 bg-navy-50 p-5 text-sm text-navy-700">
                <p class="font-semibold text-navy-900">Visit or call</p>
                <p class="mt-2">
                    <a href="tel:{{ preg_replace('/\s+/', '', $institute['phone']) }}" class="font-semibold text-navy-900">{{ $institute['phone'] }}</a>
                    <span class="px-1 text-navy-300">·</span>
                    <a href="mailto:{{ $institute['email'] }}" class="break-all font-semibold text-navy-900">{{ $institute['email'] }}</a>
                </p>
                <p class="mt-2">{{ $institute['address'] }}@if (filled($institute['city'])) , {{ $institute['city'] }}@endif</p>
                <p class="mt-1">{{ $institute['hours'] }}</p>
                @if ($whatsappUrl)
                    <a href="{{ $whatsappUrl }}" target="_blank" rel="noopener noreferrer" class="mt-4 inline-flex min-h-[44px] items-center rounded-xl bg-[#25D366] px-4 font-semibold text-white">WhatsApp Us</a>
                @endif
            </div>
        </div>
    </section>
@endsection
