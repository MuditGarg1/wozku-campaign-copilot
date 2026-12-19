<?php

use App\Http\Controllers\AgentController;
use App\Http\Controllers\AuditLogController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\CampaignController;
use App\Http\Controllers\ConversationController;
use App\Http\Controllers\EventController;
use App\Http\Controllers\ParticipantController;
use Illuminate\Support\Facades\Route;

Route::get('/health', function () {
    return response()->json([
        'status' => 'ok',
        'application' => config('app.name'),
    ]);
});

Route::post('/login', [AuthController::class, 'login']);

Route::middleware('auth:sanctum')->group(function () {
    Route::get('/me', [AuthController::class, 'me']);
    Route::post('/logout', [AuthController::class, 'logout']);
});

Route::middleware(['auth:sanctum', 'brand.context'])->group(function () {
    Route::get('/participants', [ParticipantController::class, 'index']);
    Route::get('/participants/{id}', [ParticipantController::class, 'show'])->whereNumber('id');

    Route::get('/events', [EventController::class, 'index']);
    Route::get('/events/{id}', [EventController::class, 'show'])->whereNumber('id');

    Route::get('/campaigns', [CampaignController::class, 'index']);
    Route::post('/campaigns', [CampaignController::class, 'store']);
    Route::get('/campaigns/latest-sent/stats', [CampaignController::class, 'latestSentStats']);
    Route::get('/campaigns/{id}', [CampaignController::class, 'show'])->whereNumber('id');
    Route::patch('/campaigns/{id}', [CampaignController::class, 'update'])->whereNumber('id');
    Route::post('/campaigns/{id}/approve', [CampaignController::class, 'approve'])->whereNumber('id');
    Route::post('/campaigns/{id}/reject', [CampaignController::class, 'reject'])->whereNumber('id');
    Route::post('/campaigns/{id}/send', [CampaignController::class, 'send'])->whereNumber('id');
    Route::get('/campaigns/{id}/delivery-status', [CampaignController::class, 'deliveryStatus'])->whereNumber('id');
    Route::get('/campaigns/{id}/stats', [CampaignController::class, 'stats'])->whereNumber('id');

    Route::get('/audit-logs', [AuditLogController::class, 'index']);
    Route::get('/audit-logs/{id}', [AuditLogController::class, 'show'])->whereNumber('id');

    Route::post('/agent/chat', [AgentController::class, 'chat'])->middleware('throttle:20,1');

    Route::get('/conversations', [ConversationController::class, 'index']);
    Route::post('/conversations', [ConversationController::class, 'store']);
    Route::get('/conversations/{id}', [ConversationController::class, 'show'])->whereNumber('id');
    Route::delete('/conversations/{id}', [ConversationController::class, 'destroy'])->whereNumber('id');
});
