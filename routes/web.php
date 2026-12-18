<?php

use App\Http\Controllers\AdminController;
use App\Http\Controllers\AgentSettingsController;
use App\Http\Controllers\AuditController;
use App\Http\Controllers\ConnectorController;
use App\Http\Controllers\EmbedController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\LeadController;
use App\Http\Controllers\RunController;
use App\Http\Controllers\SystemController;
use App\Http\Controllers\TriggerController;
use App\Http\Middleware\EnsureAdmin;
use Illuminate\Support\Facades\Route;

// Embed script and frame stay up even when the app UI is paused (their API checks the switch)
Route::get('embed.js', [EmbedController::class, 'script'])->name('embed.script');
Route::get('embed/{key}', [EmbedController::class, 'frame'])->where('key', 'emb_[A-Za-z0-9]+')->name('embed.frame');

Route::middleware('agent.enabled')->group(function () {
    Route::get('/', [HomeController::class, 'index'])->name('home');
    Route::get('docs', [HomeController::class, 'docs'])->name('docs');

    // Runs work for guests too (demo or own key); ownership is checked per run
    Route::post('runs', [RunController::class, 'store'])->middleware('throttle:20,1')->name('runs.store');
    Route::get('runs/{run}', [RunController::class, 'show'])->name('runs.show');
    Route::middleware('throttle:120,1')->group(function () {
        Route::post('runs/{run}/advance', [RunController::class, 'advance'])->name('runs.advance');
        Route::post('runs/{run}/decide', [RunController::class, 'decide'])->name('runs.decide');
        Route::post('runs/{run}/reply', [RunController::class, 'reply'])->name('runs.reply');
        Route::post('runs/{run}/stop', [RunController::class, 'stop'])->name('runs.stop');
        Route::post('runs/{run}/retry', [RunController::class, 'retry'])->name('runs.retry');
    });

    Route::middleware('auth')->group(function () {
        Route::get('runs', [RunController::class, 'index'])->name('runs.index');

        Route::get('connect', [SystemController::class, 'index'])->name('systems.index');
        Route::post('connect', [SystemController::class, 'store'])->middleware('throttle:10,1')->name('systems.store');
        Route::get('connect/{system}', [SystemController::class, 'show'])->name('systems.show');
        Route::put('connect/{system}/rules', [SystemController::class, 'rules'])->name('systems.rules');
        Route::delete('connect/{system}', [SystemController::class, 'destroy'])->name('systems.destroy');

        Route::get('connectors', [ConnectorController::class, 'index'])->name('connectors.index');
        Route::put('connectors/{kind}', [ConnectorController::class, 'save'])->name('connectors.save');
        Route::post('connectors/{kind}/test', [ConnectorController::class, 'test'])->middleware('throttle:10,1')->name('connectors.test');
        Route::delete('connectors/{kind}', [ConnectorController::class, 'destroy'])->name('connectors.destroy');

        Route::get('leads', [LeadController::class, 'index'])->name('leads.index');
        Route::get('leads/rules', [LeadController::class, 'rules'])->name('leads.rules');
        Route::put('leads/rules', [LeadController::class, 'saveRules'])->name('leads.rules.save');
        Route::get('leads/{lead}', [LeadController::class, 'show'])->whereNumber('lead')->name('leads.show');
        Route::post('leads/{lead}/takeover', [LeadController::class, 'takeover'])->name('leads.takeover');
        Route::post('lead-messages/{message}/send', [LeadController::class, 'send'])->name('leads.send');
        Route::post('lead-messages/{message}/skip', [LeadController::class, 'skip'])->name('leads.skip');

        Route::get('audit', [AuditController::class, 'index'])->name('audit.index');

        Route::get('embeds', [EmbedController::class, 'index'])->name('embeds.index');
        Route::post('embeds', [EmbedController::class, 'save'])->name('embeds.store');
        Route::put('embeds/{embed}', [EmbedController::class, 'save'])->name('embeds.update');
        Route::delete('embeds/{embed}', [EmbedController::class, 'destroy'])->name('embeds.destroy');

        Route::get('triggers', [TriggerController::class, 'index'])->name('triggers.index');
        Route::post('triggers', [TriggerController::class, 'save'])->name('triggers.store');
        Route::put('triggers/{trigger}', [TriggerController::class, 'save'])->name('triggers.update');
        Route::post('triggers/{trigger}/rotate', [TriggerController::class, 'rotate'])->name('triggers.rotate');
        Route::delete('triggers/{trigger}', [TriggerController::class, 'destroy'])->name('triggers.destroy');

        Route::get('settings/agent', [AgentSettingsController::class, 'edit'])->name('agent-settings.edit');
        Route::put('settings/agent', [AgentSettingsController::class, 'update'])->name('agent-settings.update');
        Route::delete('settings/agent/key', [AgentSettingsController::class, 'forgetKey'])->name('agent-settings.forget-key');
        Route::post('settings/agent/token', [AgentSettingsController::class, 'token'])->name('agent-settings.token');
    });
});

// Admin stays reachable when the agent is paused
Route::middleware(['auth', EnsureAdmin::class])->prefix('admin')->group(function () {
    Route::get('/', [AdminController::class, 'index'])->name('admin.index');
    Route::post('invites', [AdminController::class, 'invite'])->name('admin.invites.store');
    Route::delete('invites/{code}', [AdminController::class, 'revoke'])->name('admin.invites.destroy');
    Route::put('flags', [AdminController::class, 'flags'])->name('admin.flags');
});

require __DIR__.'/settings.php';
