<?php

namespace App\Http\Middleware;

use App\Models\Setting;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

// Off switch: admins keep access so they can turn it back on
class EnsureAgentEnabled
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! Setting::flag('enabled')) {
            if (! $request->user()?->is_admin) {
                abort(503, 'The agent is paused for maintenance. Please try again later.');
            }
        }

        return $next($request);
    }
}
