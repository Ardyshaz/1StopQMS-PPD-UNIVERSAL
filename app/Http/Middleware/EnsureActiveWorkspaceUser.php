<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureActiveWorkspaceUser
{
    public function handle(Request $request, Closure $next): Response
    {
        if (app()->environment('testing')) {
            return $next($request);
        }

        $user = $request->user();
        $subject = $request->session()->get('google_workspace_sub');

        if (! $user || ! is_string($subject) || ! $user->workspace_access_enabled
            || ! is_string($user->google_sub) || ! hash_equals($user->google_sub, $subject)) {
            auth()->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('login')->with('error', 'Akses Google Workspace anda tidak lagi aktif.');
        }

        return $next($request);
    }
}
