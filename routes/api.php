<?php

use App\Http\Controllers\ApiRunController;
use App\Http\Controllers\EmbedController;
use App\Http\Controllers\HookController;
use Illuminate\Support\Facades\Route;

// No session or CSRF here: every route checks its own signature, token or visitor
Route::middleware(['agent.enabled', 'throttle:120,1'])->group(function () {
    Route::get('hooks/whatsapp/{connector}', [HookController::class, 'whatsappVerify'])->name('hooks.whatsapp.verify');
    Route::post('hooks/whatsapp/{connector}', [HookController::class, 'whatsapp'])->name('hooks.whatsapp');
    Route::post('hooks/ghl/{connector}/{token}', [HookController::class, 'ghl'])->name('hooks.ghl');
    Route::post('hooks/shopify/{connector}', [HookController::class, 'shopify'])->name('hooks.shopify');
    Route::post('hooks/trigger/{trigger}', [HookController::class, 'trigger'])->name('hooks.trigger');

    Route::prefix('embed/{key}')->where(['key' => 'emb_[A-Za-z0-9]+'])->group(function () {
        Route::post('runs', [EmbedController::class, 'start'])->name('embed.start');
        Route::post('runs/{run}/advance', [EmbedController::class, 'advance'])->name('embed.advance');
        Route::post('runs/{run}/decide', [EmbedController::class, 'decide'])->name('embed.decide');
        Route::post('runs/{run}/reply', [EmbedController::class, 'reply'])->name('embed.reply');
    });
});

Route::middleware(['agent.enabled', 'throttle:30,1'])->prefix('v1')->group(function () {
    Route::post('runs', [ApiRunController::class, 'store'])->name('api.runs.store');
    Route::get('runs/{run}', [ApiRunController::class, 'show'])->name('api.runs.show');
});
