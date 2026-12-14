<?php

namespace Tests\Feature;

use App\Contracts\GoogleWorkspaceAuthenticator;
use App\Models\Counter;
use App\Models\User;
use App\Services\GoogleWorkspaceService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class GoogleWorkspaceAuthTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        config(['app.key' => 'base64:'.base64_encode(str_repeat('g', 32))]);
        Counter::query()->create(['code' => 'A', 'name' => 'Kaunter A', 'service_type' => 'Urusan A']);
        Counter::query()->create(['code' => 'B', 'name' => 'Kaunter B', 'service_type' => 'Urusan B']);
        $this->app->instance(GoogleWorkspaceAuthenticator::class, new class implements GoogleWorkspaceAuthenticator {
            public function begin(): array
            {
                return ['pending' => ['state' => 'state-test'], 'redirect_url' => 'https://accounts.google.com/test'];
            }

            public function complete(string $code, string $state, array $pending): array
            {
                if ($code !== 'good-code' || $state !== 'state-test' || ($pending['state'] ?? null) !== 'state-test') {
                    throw new \RuntimeException('Invalid test OAuth response.');
                }

                return ['sub' => 'google-subject-1', 'email' => 'staff@moe.gov.my'];
            }
        });
    }

    public function test_login_starts_workspace_authorization_without_local_password_fields(): void
    {
        $this->get('/login')->assertOk()->assertSee('Log masuk menggunakan akaun MOE')->assertDontSee('Kata laluan');
        $this->post('/login')->assertRedirect('https://accounts.google.com/test')->assertSessionHas('google_workspace_oauth.state', 'state-test');
    }

    public function test_google_claims_require_the_expected_workspace_identity(): void
    {
        $service = new GoogleWorkspaceService([
            'client_id' => 'qms-client-id',
            'client_secret' => 'qms-client-secret',
            'workspace_domain' => 'moe.gov.my',
            'app_url' => 'https://qms.ppdkiu.net',
        ]);
        $claims = [
            'aud' => 'qms-client-id',
            'iss' => 'https://accounts.google.com',
            'exp' => time() + 300,
            'iat' => time() - 30,
            'nonce' => 'test-nonce',
            'email_verified' => true,
            'hd' => 'moe.gov.my',
            'sub' => 'subject-1',
            'email' => 'staff@moe.gov.my',
        ];

        $this->assertSame(['sub' => 'subject-1', 'email' => 'staff@moe.gov.my'], $service->validateClaims($claims, 'test-nonce'));
        $this->expectException(\RuntimeException::class);
        $service->validateClaims(array_merge($claims, ['nonce' => 'other-nonce']), 'test-nonce');
    }

    public function test_approved_counter_staff_is_bound_to_google_subject_on_first_login(): void
    {
        $staff = User::query()->create([
            'name' => 'Petugas', 'email' => 'staff@moe.gov.my', 'password' => 'not-used', 'role' => 'counter', 'counter_code' => 'A', 'workspace_access_enabled' => true,
        ]);

        $this->withSession(['google_workspace_oauth' => ['state' => 'state-test']])
            ->get('/auth/google/callback?code=good-code&state=state-test')
            ->assertRedirect('/kaunter/A');

        $this->assertAuthenticatedAs($staff);
        $this->assertSame('google-subject-1', $staff->fresh()->google_sub);
        $this->get('/kaunter/A')->assertOk();
    }

    public function test_unapproved_or_mismatched_workspace_identity_is_rejected(): void
    {
        User::query()->create([
            'name' => 'Tidak aktif', 'email' => 'staff@moe.gov.my', 'password' => 'not-used', 'role' => 'counter', 'counter_code' => 'A', 'workspace_access_enabled' => false,
        ]);
        $this->withSession(['google_workspace_oauth' => ['state' => 'state-test']])
            ->get('/auth/google/callback?code=good-code&state=state-test')
            ->assertRedirect('/login')->assertSessionHas('error');

        User::query()->update(['workspace_access_enabled' => true, 'google_sub' => 'different-subject']);
        $this->withSession(['google_workspace_oauth' => ['state' => 'state-test']])
            ->get('/auth/google/callback?code=good-code&state=state-test')
            ->assertRedirect('/login')->assertSessionHas('error');
    }

    public function test_admin_can_create_reassign_and_revoke_counter_staff(): void
    {
        $admin = User::query()->create([
            'name' => 'Admin', 'email' => 'admin.contoh@moe.gov.my', 'password' => 'not-used', 'role' => 'admin', 'workspace_access_enabled' => true,
        ]);
        $this->actingAs($admin)->get('/admin/staff')->assertOk()->assertSee('Urus Akses Petugas');
        $this->actingAs($admin)->post('/admin/staff', [
            'name' => 'Suzaini Binti Mansor', 'email' => 'suzaini.mansor@moe.gov.my', 'role' => 'counter', 'counter_code' => 'A',
        ])->assertRedirect('/admin/staff');
        $staff = User::query()->where('email', 'suzaini.mansor@moe.gov.my')->firstOrFail();
        $this->assertSame('A', $staff->counter_code);
        $this->assertTrue($staff->workspace_access_enabled);
        $this->assertSame('Suzaini Binti Mansor', Counter::query()->findOrFail('A')->staff_name);

        $this->actingAs($admin)->put('/admin/staff/'.$staff->id, [
            'name' => 'Suzaini Binti Mansor', 'email' => 'suzaini.mansor@moe.gov.my', 'role' => 'counter', 'counter_code' => 'B',
        ])->assertRedirect('/admin/staff');
        $this->assertSame('B', $staff->fresh()->counter_code);
        $this->assertFalse($staff->fresh()->workspace_access_enabled);
        $this->assertNull(Counter::query()->findOrFail('A')->staff_name);
        $this->assertNull(Counter::query()->findOrFail('B')->staff_name);

        $this->actingAs($admin)->put('/admin/staff/'.$staff->id, [
            'name' => 'Suzaini Binti Mansor', 'email' => 'suzaini.mansor@moe.gov.my', 'role' => 'counter', 'counter_code' => 'B', 'workspace_access_enabled' => '1',
        ])->assertRedirect('/admin/staff');
        $this->assertSame('Suzaini Binti Mansor', Counter::query()->findOrFail('B')->staff_name);
    }
}
