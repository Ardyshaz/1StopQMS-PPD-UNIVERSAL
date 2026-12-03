<?php

namespace App\Http\Controllers;

use App\Contracts\GoogleWorkspaceAuthenticator;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use RuntimeException;

class AuthController extends Controller
{
    public function show(): View
    {
        return view('auth.login');
    }

    public function redirectToGoogle(Request $request, GoogleWorkspaceAuthenticator $google): RedirectResponse
    {
        $authorization = $google->begin();
        $request->session()->put('google_workspace_oauth', $authorization['pending']);

        return redirect()->away($authorization['redirect_url']);
    }

    public function callback(Request $request, GoogleWorkspaceAuthenticator $google): RedirectResponse
    {
        $pending = $request->session()->pull('google_workspace_oauth', []);

        try {
            if ($request->filled('error') || ! is_string($request->query('code'))
                || ! is_string($request->query('state')) || ! is_array($pending)) {
                throw new RuntimeException('Permintaan log masuk tidak sah.');
            }
            $identity = $google->complete($request->query('code'), $request->query('state'), $pending);
            $user = DB::transaction(function () use ($identity): User {
                $user = User::query()->where('email', $identity['email'])->lockForUpdate()->first();
                if (! $user || ! $user->workspace_access_enabled
                    || ($user->google_sub !== null && ! hash_equals($user->google_sub, $identity['sub']))) {
                    throw new RuntimeException('Akaun belum dibenarkan oleh pentadbir QMS.');
                }
                if ($user->google_sub === null) {
                    $user->update(['google_sub' => $identity['sub'], 'google_linked_at' => now()]);
                }

                return $user;
            }, 5);
        } catch (\Throwable $exception) {
            report($exception);

            return redirect()->route('login')->with('error', 'Log masuk tidak berjaya. Gunakan akaun MOE yang telah diluluskan oleh pentadbir QMS.');
        }

        Auth::login($user);
        $request->session()->regenerate();
        $request->session()->put('google_workspace_sub', $identity['sub']);

        return $user->isAdmin() ? redirect()->route('admin') : redirect()->route('kaunter.show', $user->counter_code);
    }

    public function logout(Request $request): RedirectResponse
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('home');
    }
}
