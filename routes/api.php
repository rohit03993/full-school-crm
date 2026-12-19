<?php

use App\Http\Controllers\Api\AisensyCampaignTriggerController;
use App\Http\Controllers\Api\CallIntelligenceResultController;
use App\Http\Controllers\Api\FaceVerifyApproveController;
use App\Http\Controllers\Api\FaceVerifyCameraPunchController;
use App\Http\Controllers\Api\LeadSquaredSyncController;
use App\Http\Controllers\Api\WebsiteFormLeadController;
use App\Http\Controllers\Api\WebsiteFormOtpController;
use Illuminate\Support\Facades\Route;

Route::post('v1/campaign/t1/api/v2', AisensyCampaignTriggerController::class)
    ->middleware('throttle:60,1')
    ->name('api.aisensy.campaign.trigger');

Route::post('v1/forms/{slug}/leads', WebsiteFormLeadController::class)
    ->middleware('throttle:60,1')
    ->name('api.website-forms.leads');

Route::post('v1/forms/{slug}/register', [WebsiteFormLeadController::class, 'register'])
    ->middleware('throttle:10,1')
    ->name('api.website-forms.register');

Route::post('v1/forms/{slug}/otp', [WebsiteFormOtpController::class, 'send'])
    ->middleware('throttle:5,1')
    ->name('api.website-forms.otp');

Route::post('v1/forms/{slug}/otp/check', [WebsiteFormOtpController::class, 'check'])
    ->middleware('throttle:10,1')
    ->name('api.website-forms.otp.check');

Route::post('face-verify/approve', FaceVerifyApproveController::class)
    ->middleware('throttle:120,1')
    ->name('api.face-verify.approve');

Route::post('face-verify/camera-punch', FaceVerifyCameraPunchController::class)
    ->middleware('throttle:120,1')
    ->name('api.face-verify.camera-punch');

Route::post('call-intelligence/result', CallIntelligenceResultController::class)
    ->middleware('throttle:120,1')
    ->name('api.call-intelligence.result');

Route::get('v1/leadsquared/ping', [LeadSquaredSyncController::class, 'ping'])
    ->middleware('throttle:60,1')
    ->name('api.leadsquared.ping');

Route::post('v1/leadsquared/sync', [LeadSquaredSyncController::class, 'sync'])
    ->middleware('throttle:30,1')
    ->name('api.leadsquared.sync');
