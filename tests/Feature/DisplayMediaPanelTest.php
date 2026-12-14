<?php

namespace Tests\Feature;

use App\Models\Counter;
use App\Models\DisplayMaterial;
use App\Models\QueueTicket;
use App\Models\SystemSetting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DisplayMediaPanelTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    private function admin(): User
    {
        return User::query()->create(['name' => 'Admin', 'email' => 'panel@test.local', 'password' => 'test-password', 'role' => 'admin']);
    }

    private function material(array $overrides = []): DisplayMaterial
    {
        return DisplayMaterial::query()->create($overrides + [
            'type' => 'announcement', 'title' => 'Hebahan', 'body' => 'Teks hebahan', 'duration_seconds' => 10,
            'sort_order' => 0, 'is_active' => true,
        ]);
    }

    public function test_media_panel_is_disabled_by_default_and_hides_materials(): void
    {
        $this->material();

        $this->getJson('/display/state')->assertOk()->assertJsonPath('settings.media_panel_enabled', false);
        $this->getJson('/display/media')->assertOk()->assertJsonPath('enabled', false)->assertJsonCount(0, 'materials');
        $this->get('/display')->assertOk()->assertSee('data-media-panel', false)->assertDontSee('is-media-on', false);
    }

    public function test_admin_can_enable_and_disable_media_panel(): void
    {
        $this->material();
        $this->material(['title' => 'Tidak aktif', 'is_active' => false, 'sort_order' => 1]);
        $this->actingAs($this->admin());

        $this->post('/admin/display-media-panel', ['enabled' => '1'])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame('1', SystemSetting::get('media_panel_enabled'));
        $this->getJson('/display/state')->assertJsonPath('settings.media_panel_enabled', true);
        $this->getJson('/display/media')->assertJsonPath('enabled', true)
            ->assertJsonCount(1, 'materials')->assertJsonPath('materials.0.title', 'Hebahan');
        $this->get('/display')->assertSee('is-media-on', false);

        $this->post('/admin/display-media-panel', ['enabled' => '0'])->assertRedirect();
        $this->assertSame('0', SystemSetting::get('media_panel_enabled'));
        $this->getJson('/display/media')->assertJsonPath('enabled', false)->assertJsonCount(0, 'materials');
    }

    public function test_media_panel_switch_rejects_invalid_values_and_non_admins(): void
    {
        $this->actingAs($this->admin());
        $this->post('/admin/display-media-panel', ['enabled' => 'yes'])->assertSessionHasErrors('enabled');
        $this->assertNull(SystemSetting::get('media_panel_enabled'));

        $operator = User::query()->create(['name' => 'Petugas', 'email' => 'op@test.local', 'password' => 'test-password', 'role' => 'counter', 'counter_code' => 'A']);
        $this->actingAs($operator)->post('/admin/display-media-panel', ['enabled' => '1'])->assertForbidden();
        $this->assertNull(SystemSetting::get('media_panel_enabled'));
    }

    public function test_guest_cannot_switch_media_panel(): void
    {
        $this->post('/admin/display-media-panel', ['enabled' => '1'])->assertRedirect();
        $this->assertNull(SystemSetting::get('media_panel_enabled'));
    }

    public function test_qr_material_requires_a_safe_http_url(): void
    {
        $this->actingAs($this->admin());
        $base = ['type' => 'qr', 'title' => 'Borang maklum balas', 'duration_seconds' => 15];

        $this->post('/admin/display-materials', $base)->assertSessionHasErrors('body');
        $this->post('/admin/display-materials', $base + ['body' => 'javascript:alert(1)'])->assertSessionHasErrors('body');
        $this->post('/admin/display-materials', $base + ['body' => 'bukan pautan'])->assertSessionHasErrors('body');
        $this->assertDatabaseCount('display_materials', 0);

        $this->post('/admin/display-materials', $base + ['body' => 'https://forms.gle/contoh'])->assertRedirect()->assertSessionHasNoErrors();
        $material = DisplayMaterial::query()->firstOrFail();
        $this->assertSame('qr', $material->type);
        $this->assertNull($material->file_path);

        SystemSetting::set('media_panel_enabled', '1');
        $this->getJson('/display/media')->assertJsonPath('materials.0.type', 'qr')
            ->assertJsonPath('materials.0.body', 'https://forms.gle/contoh')->assertJsonPath('materials.0.url', null);
    }

    public function test_qr_material_can_be_edited_without_a_file(): void
    {
        $this->actingAs($this->admin());
        $material = $this->material(['type' => 'qr', 'body' => 'https://a.example']);

        $this->put('/admin/display-materials/'.$material->id, ['type' => 'qr', 'title' => 'QR baharu', 'body' => 'https://b.example', 'duration_seconds' => 20])
            ->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame('https://b.example', $material->fresh()->body);
        $this->get('/admin')->assertOk()->assertSee('Panel Bahan Paparan di Skrin TV');
    }

    public function test_ticket_history_can_filter_by_partial_ticket_number_and_export_csv(): void
    {
        $this->actingAs($this->admin());
        Counter::query()->create(['code' => 'A', 'name' => 'Kaunter A', 'service_type' => 'Sekolah Rendah', 'sort_order' => 1]);
        $today = today()->toDateString();
        QueueTicket::query()->create(['ticket_no' => '1087', 'counter_code' => 'A', 'service_type' => 'Sekolah Rendah', 'status' => 'COMPLETED', 'sequence_number' => 1, 'business_date' => $today, 'queue_date' => $today, 'visitor_token_hash' => str_repeat('a', 64)]);
        QueueTicket::query()->create(['ticket_no' => '2493', 'counter_code' => 'A', 'service_type' => 'Sekolah Rendah', 'status' => 'WAITING', 'sequence_number' => 2, 'business_date' => $today, 'queue_date' => $today, 'visitor_token_hash' => str_repeat('b', 64)]);

        $this->get('/admin?section=ticket-history&ticket=108')
            ->assertOk()
            ->assertSee('1087')
            ->assertDontSee('2493');

        $csv = $this->get('/admin/history/export?ticket=108')->assertOk()->streamedContent();
        $this->assertStringContainsString('1087', $csv);
        $this->assertStringNotContainsString('2493', $csv);
    }
}
