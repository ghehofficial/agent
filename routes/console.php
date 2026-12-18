<?php

use App\Agent\Leads\LeadResponder;
use App\Agent\Samples\SampleSystems;
use App\Models\InviteCode;
use App\Models\LeadMessage;
use App\Models\Run;
use App\Models\User;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\Str;

Artisan::command('agent:install {email? : Make this existing user an admin}', function (?string $email = null) {
    SampleSystems::install();
    SampleSystems::reset();
    $this->info('Sample systems installed and seeded.');
    if ($email) {
        $user = User::query()->where('email', $email)->first();
        $user ? $user->forceFill(['is_admin' => true])->save() : $this->warn("No user {$email} yet: sign up first, then run this again.");
        $user && $this->info("{$email} is now an admin.");
    }
    if (! User::query()->where('is_admin', true)->exists()) {
        $code = InviteCode::query()->create(['code' => strtoupper(Str::random(4).'-'.Str::random(4)), 'note' => 'First account', 'uses_left' => 1]);
        $this->info("No admin yet. Sign up with invite code {$code->code}, then run: php artisan agent:install your@email");
    }
})->purpose('Install sample systems and set up the first admin');

Artisan::command('agent:reset-samples', function () {
    SampleSystems::install();
    SampleSystems::reset();
    $this->info('Sample data reset.');
})->purpose('Reset the sample systems to their starting data');

// Backup for replies whose after-response handling did not run
Artisan::command('agent:process-leads', function (LeadResponder $responder) {
    LeadMessage::query()->where('status', 'queued')->where('direction', 'in')
        ->where('created_at', '<', now()->subMinutes(2))->where('created_at', '>', now()->subDay())
        ->limit(10)->get()->each(fn (LeadMessage $m) => $responder->respond($m));
})->purpose('Answer lead messages still waiting');

Artisan::command('agent:prune', function () {
    $n = Run::query()->whereNull('user_id')->where('created_at', '<', now()->subDays(7))->delete();
    $this->info("Removed {$n} old guest runs.");
})->purpose('Remove guest runs older than a week');

// Shared hosting cron: callbacks only (proc_open is disabled there)
Schedule::call(fn () => Artisan::call('agent:reset-samples'))->name('agent-reset-samples')->dailyAt('03:50')->timezone('Asia/Manila')->withoutOverlapping();
Schedule::call(fn () => Artisan::call('agent:process-leads'))->name('agent-process-leads')->everyMinute()->withoutOverlapping();
Schedule::call(fn () => Artisan::call('agent:prune'))->name('agent-prune')->dailyAt('04:10')->timezone('Asia/Manila');
