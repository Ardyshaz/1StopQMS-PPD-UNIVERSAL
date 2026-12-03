<?php

namespace App\Http\Controllers;

use App\Models\Counter;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class StaffAccessController extends Controller
{
    private function guard(Request $request): void
    {
        abort_unless($request->user()?->isAdmin(), 403);
    }

    public function index(Request $request): View
    {
        $this->guard($request);

        return view('admin.staff', [
            'staff' => User::query()->orderBy('role')->orderBy('name')->get(),
            'counters' => Counter::query()->orderBy('display_order')->get(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->guard($request);
        $data = $this->validated($request);

        if (User::query()->where('email', $data['email'])->exists()) {
            return back()->withInput()->with('error', 'E-mel ini sudah wujud. Gunakan Kemaskini untuk menukar kaunter atau akses.');
        }

        DB::transaction(function () use ($data): void {
            $staff = User::query()->create($data + [
                'password' => Str::random(64),
                'workspace_access_enabled' => true,
            ]);

            $this->syncCounterOfficer($staff->counter_code, $staff->name);
        });

        return redirect()->route('admin.staff.index')->with('success', 'Akses petugas Google Workspace berjaya ditambah. Akses akan dipautkan pada log masuk Google pertama.');
    }

    public function update(Request $request, User $user): RedirectResponse
    {
        $this->guard($request);
        abort_if($user->isAdmin(), 422, 'Peranan pentadbir tidak boleh ditukar pada skrin ini.');
        $data = $this->validated($request, $user);
        $accessEnabled = $request->boolean('workspace_access_enabled');

        DB::transaction(function () use ($user, $data, $accessEnabled): void {
            $previousCounter = $user->counter_code;
            $previousName = $user->name;
            $changedEmail = $user->email !== $data['email'];
            $user->update($data + [
                'workspace_access_enabled' => $accessEnabled,
                'google_sub' => $changedEmail ? null : $user->google_sub,
                'google_linked_at' => $changedEmail ? null : $user->google_linked_at,
            ]);

            if ($previousCounter && (! $accessEnabled || $previousCounter !== $user->counter_code || $previousName !== $user->name)) {
                $this->clearCounterOfficerIfMatched($previousCounter, $previousName);
            }

            if ($accessEnabled) {
                $this->syncCounterOfficer($user->counter_code, $user->name);
            }
        });

        return redirect()->route('admin.staff.index')->with('success', 'Akses petugas berjaya dikemas kini.');
    }

    /** @return array{name: string, email: string, role: string, counter_code: ?string} */
    private function validated(Request $request, ?User $user = null): array
    {
        $counterCodes = Counter::query()->pluck('code')->all();
        $email = strtolower((string) $request->input('email'));
        $domain = config('services.google_workspace.workspace_domain');
        $rules = [
            'name' => ['required', 'string', 'max:100'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user?->id)],
            'role' => ['required', Rule::in(['counter'])],
            'counter_code' => ['required', Rule::in($counterCodes)],
        ];
        $data = $request->merge(['email' => $email])->validate($rules);
        abort_unless(str_ends_with($email, '@'.$domain), 422, 'Gunakan e-mel Google Workspace MOE yang diluluskan.');

        return $data;
    }

    private function syncCounterOfficer(?string $counterCode, string $name): void
    {
        if ($counterCode !== null) {
            Counter::query()->whereKey($counterCode)->update(['staff_name' => $name]);
        }
    }

    private function clearCounterOfficerIfMatched(string $counterCode, string $name): void
    {
        Counter::query()->whereKey($counterCode)->where('staff_name', $name)->update(['staff_name' => null]);
    }
}
