<?php

use App\Http\Controllers\Api\AisensyCampaignTriggerController;
use App\Http\Controllers\Api\CallIntelligenceResultController;
use App\Http\Controllers\Api\FaceVerifyApproveController;
use App\Http\Controllers\Api\FaceVerifyCameraPunchController;
use App\Http\Controllers\Api\WebsiteFormLeadController;
use Illuminate\Support\Facades\Route;

Route::post('v1/campaign/t1/api/v2', AisensyCampaignTriggerController::class)
    ->name('api.aisensy.campaign.trigger');

Route::post('v1/forms/{slug}/leads', WebsiteFormLeadController::class)
    ->middleware('throttle:60,1')
    ->name('api.website-forms.leads');

Route::post('v1/forms/{slug}/register', [WebsiteFormLeadController::class, 'register'])
    ->middleware('throttle:60,1')
    ->name('api.website-forms.register');

Route::post('face-verify/approve', FaceVerifyApproveController::class)
    ->name('api.face-verify.approve');

Route::post('face-verify/camera-punch', FaceVerifyCameraPunchController::class)
    ->name('api.face-verify.camera-punch');

Route::post('call-intelligence/result', CallIntelligenceResultController::class)
    ->name('api.call-intelligence.result');
