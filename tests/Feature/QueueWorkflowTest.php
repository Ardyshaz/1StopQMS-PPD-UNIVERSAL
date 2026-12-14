<?php

namespace Tests\Feature;

use App\Models\CheckinToken;
use App\Models\Counter;
use App\Models\DailySequence;
use App\Models\DisplayMaterial;
use App\Models\QueueTicket;
use App\Models\SystemSetting;
use App\Models\User;
use App\Services\CheckinService;
use App\Services\TtsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class QueueWorkflowTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $counterA;

    private User $counterB;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();

        Counter::query()->create(['code' => 'A', 'name' => 'Sekolah Rendah', 'service_type' => 'Sekolah Rendah']);
        Counter::query()->create(['code' => 'B', 'name' => 'Sekolah Menengah', 'service_type' => 'Sekolah Menengah']);
        DailySequence::query()->create(['counter_code' => 'A', 'business_date' => today()->toDateString(), 'last_number' => 0]);
        DailySequence::query()->create(['counter_code' => 'B', 'business_date' => today()->toDateString(), 'last_number' => 0]);
        $this->admin = User::query()->create(['name' => 'Admin', 'email' => 'admin@test.local', 'password' => 'secret-pass', 'role' => 'admin']);
        $this->counterA = User::query()->create(['name' => 'Counter A', 'email' => 'a@test.local', 'password' => 'secret-pass', 'role' => 'counter', 'counter_code' => 'A']);
        $this->counterB = User::query()->create(['name' => 'Counter B', 'email' => 'b@test.local', 'password' => 'secret-pass', 'role' => 'counter', 'counter_code' => 'B']);
    }

    private function snapshot(QueueTicket $ticket): array
    {
        return ['ticket_id' => $ticket->id, 'expected_status' => $ticket->status, 'expected_version' => $ticket->version];
    }

    public function test_physical_checkin_creates_ticket_with_separate_remote_status_token(): void
    {
        $rotated = app(CheckinService::class)->rotate($this->admin->id);
        $this->get('/')->assertOk()->assertDontSee('/checkin/');
        $this->get('/checkin/'.$rotated['token'])->assertOk()->assertSee('Terima kasih kerana hadir')->assertSee('data-local-date')->assertSee('data-local-time');
        $submission = $this->get('/checkin/'.$rotated['token'])->viewData('submissionKey');
        $response = $this->post('/checkin/'.$rotated['token'].'/ticket', ['counter' => 'A', 'service_type' => 'Pertukaran Murid', 'submission_key' => $submission]);
        $response->assertStatus(303);

        $ticket = QueueTicket::query()->firstOrFail();
        $visitorToken = basename(parse_url($response->headers->get('Location'), PHP_URL_PATH));
        $this->assertNotEmpty($visitorToken);
        $this->assertSame(hash('sha256', $rotated['token']), CheckinToken::query()->firstOrFail()->token_hash);
        $this->assertSame(1, CheckinToken::query()->firstOrFail()->use_count);
        $this->assertSame(CheckinToken::query()->firstOrFail()->id, $ticket->checkin_token_id);
        $this->assertSame(hash('sha256', $visitorToken), $ticket->visitor_token_hash);
        $this->get('/queue/'.$visitorToken)->assertOk()->assertSee('1001');
        $this->post('/queue/'.$visitorToken)->assertStatus(405);
        $this->get('/queue/'.$rotated['token'])->assertNotFound();
        $this->assertSame('WAITING', $ticket->fresh()->status);
    }

    public function test_expired_or_invalid_checkin_cannot_create_a_ticket(): void
    {
        $rotated = app(CheckinService::class)->rotate($this->admin->id);
        CheckinToken::query()->whereKey($rotated['record']->id)->update(['expires_at' => now()->subMinute()]);

        $this->get('/checkin/'.$rotated['token'])->assertStatus(410);
        $this->post('/checkin/'.$rotated['token'].'/ticket', ['counter' => 'A', 'service_type' => 'Lain-lain'])->assertStatus(410);
        $this->get('/checkin/not-a-real-token')->assertStatus(410);
        $this->assertDatabaseCount('queue_tickets', 0);
    }

    public function test_counter_authorization_and_complete_display_workflow(): void
    {
        $rotated = app(CheckinService::class)->rotate($this->admin->id);
        $submission = $this->get('/checkin/'.$rotated['token'])->viewData('submissionKey');
        $creation = $this->post('/checkin/'.$rotated['token'].'/ticket', ['counter' => 'A', 'service_type' => 'Penempatan Murid', 'submission_key' => $submission])->assertStatus(303);
        $ticket = QueueTicket::query()->firstOrFail();
        $visitorToken = basename(parse_url($creation->headers->get('Location'), PHP_URL_PATH));

        $this->actingAs($this->counterA)->get('/kaunter/B')->assertForbidden();
        $this->actingAs($this->counterA)->post('/kaunter/B/panggil')->assertForbidden();
        $this->post('/queue/'.$visitorToken)->assertStatus(405);

        $this->actingAs($this->counterA)->post('/kaunter/A/panggil', $this->snapshot($ticket->fresh()))->assertRedirect()->assertSessionHasNoErrors();
        $this->actingAs($this->counterA)->post('/kaunter/A/tindakan/recall', $this->snapshot($ticket->fresh()))->assertRedirect()->assertSessionHasNoErrors();
        $this->get('/display/state')->assertOk()->assertJsonPath('counters.A.current.ticket_no', '1001');
        $this->get('/display/calls?after=0')->assertJsonCount(2, 'events');
        $this->get('/display')->assertOk()->assertSee('data-enable-audio')->assertSee('data-recent-calls');
        $this->get('/display?preview=1')->assertOk()->assertSee('display-preview')->assertSee('data-display-preview="true"', false)->assertDontSee('requestFullscreen');
        $this->actingAs($this->counterA)->post('/kaunter/A/tindakan/serving', $this->snapshot($ticket->fresh()))->assertRedirect()->assertSessionHasNoErrors();
        $this->actingAs($this->counterA)->post('/kaunter/A/tindakan/complete', $this->snapshot($ticket->fresh()))->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame('COMPLETED', $ticket->fresh()->status);
        $this->get('/queue/'.$visitorToken)->assertOk()->assertSee('Selesai');
    }

    public function test_admin_can_manage_public_display_materials_and_display_only_serves_active_media(): void
    {
        Storage::fake('local');
        SystemSetting::set('media_panel_enabled', '1');
        $this->actingAs($this->admin)->post('/admin/display-materials', [
            'type' => 'image',
            'title' => 'Hebahan waktu operasi',
            'duration_seconds' => 12,
            'file' => UploadedFile::fake()->image('waktu-operasi.jpg'),
        ])->assertRedirect();

        $material = DisplayMaterial::query()->firstOrFail();
        Storage::disk('local')->assertExists($material->file_path);
        $mediaUrl = $this->getJson('/display/media')->assertOk()->assertJsonPath('materials.0.title', 'Hebahan waktu operasi')->json('materials.0.url');
        $this->get($mediaUrl)->assertOk();
        $this->actingAs($this->admin)->post('/admin/display-materials', [
            'type' => 'announcement',
            'title' => 'Makluman pelanggan',
            'body' => 'Sila tunggu nombor dipanggil.',
            'duration_seconds' => 12,
        ])->assertRedirect();
        $this->getJson('/display/media')->assertOk()->assertJsonCount(2, 'materials')->assertJsonPath('materials.1.body', 'Sila tunggu nombor dipanggil.');
        $this->actingAs($this->counterA)->patch('/admin/display-materials/'.$material->id.'/toggle')->assertForbidden();

        $this->actingAs($this->admin)->patch('/admin/display-materials/'.$material->id.'/toggle')->assertRedirect();
        $this->getJson('/display/media')->assertOk()->assertJsonCount(1, 'materials')->assertJsonPath('materials.0.type', 'announcement');
        $this->get($mediaUrl)->assertNotFound();
        $this->actingAs($this->admin)->delete('/admin/display-materials/'.$material->id)->assertRedirect();
        $this->assertDatabaseMissing('display_materials', ['id' => $material->id]);
        Storage::disk('local')->assertMissing($material->file_path);
    }

    public function test_admin_can_edit_material_with_media_options(): void
    {
        Storage::fake('local');
        SystemSetting::set('media_panel_enabled', '1');
        $this->actingAs($this->admin)->post('/admin/display-materials', [
            'type' => 'video',
            'title' => 'Teaser',
            'category' => 'Video Korporat',
            'duration_seconds' => 15,
            'loop' => '0',
            'muted' => '0',
            'file' => UploadedFile::fake()->createWithContent('teaser.mp4', pack('N', 24).'ftypisom'.pack('N', 0).'isommp41'),
        ])->assertRedirect();

        $material = DisplayMaterial::query()->firstOrFail();
        $this->assertSame('Video Korporat', $material->category);
        $this->assertFalse($material->loop);
        $this->assertFalse($material->muted);

        $this->actingAs($this->counterA)->put('/admin/display-materials/'.$material->id, [
            'type' => 'video', 'title' => 'Hack', 'duration_seconds' => 15, 'loop' => '1', 'muted' => '1',
        ])->assertForbidden();

        $this->actingAs($this->admin)->put('/admin/display-materials/'.$material->id, [
            'type' => 'video', 'title' => 'Teaser Media', 'category' => 'Hebahan', 'duration_seconds' => 20, 'loop' => '1', 'muted' => '1',
        ])->assertRedirect();

        $material->refresh();
        $this->assertSame('Teaser Media', $material->title);
        $this->assertSame('Hebahan', $material->category);
        $this->assertSame(20, $material->duration_seconds);
        $this->assertTrue($material->loop);
        $this->assertTrue($material->muted);

        $this->getJson('/display/media')->assertOk()
            ->assertJsonPath('materials.0.category', 'Hebahan')
            ->assertJsonPath('materials.0.loop', true)
            ->assertJsonPath('materials.0.muted', true);
    }

    public function test_admin_only_can_issue_admin_functions_and_counters_cannot_cross_operate(): void
    {
        $this->actingAs($this->counterA)->get('/admin')->assertForbidden();
        $this->actingAs($this->counterA)->get('/kaunter/A')->assertOk();
        $this->actingAs($this->counterB)->get('/kaunter/A')->assertForbidden();
        $this->actingAs($this->admin)->get('/admin')->assertOk()->assertSee('Selamat datang, Admin')->assertSee('JANA SESI HARI INI')->assertSee('Pratonton langsung paparan TV')->assertSee('/display?preview=1')->assertSee('Urus bahan paparan TV')->assertSee('Pengurusan bahan paparan TV')->assertDontSee('Tempoh token (minit)');
        $this->travelTo(now()->setTime(13, 46));
        $this->actingAs($this->admin)->post('/admin/checkin-token')->assertRedirect();
        $this->assertDatabaseCount('checkin_tokens', 1);
        $firstToken = CheckinToken::query()->firstOrFail();
        $expectedExpiry = now()->addDay()->startOfDay();
        $this->assertSame($expectedExpiry->format('Y-m-d H:i:s'), $firstToken->expires_at->format('Y-m-d H:i:s'));
        // QR origin is explicit configuration; changing the request host must not change it.
        config(['qms.visitor_base_url' => 'http://192.168.1.100:8000']);
        $this->actingAs($this->admin)->get('http://untrusted.invalid/admin')->assertOk()->assertSee('data-qr-url')->assertSee('http://192.168.1.100:8000/checkin/');
        $this->actingAs($this->admin)->post('/admin/checkin-token')->assertRedirect();
        $this->assertDatabaseCount('checkin_tokens', 2);
        $this->assertNotNull($firstToken->fresh()->revoked_at);
        $this->assertSame($expectedExpiry->format('Y-m-d H:i:s'), CheckinToken::query()->orderByDesc('id')->firstOrFail()->expires_at->format('Y-m-d H:i:s'));
    }

    public function test_daily_checkin_session_stays_valid_until_midnight_then_expires(): void
    {
        $this->travelTo(now()->setTime(8, 0));
        $rotated = app(CheckinService::class)->rotate($this->admin->id);
        $this->travelTo(now()->setTime(23, 59));
        $this->get('/checkin/'.$rotated['token'])->assertOk();

        $this->travelTo(now()->addDay()->startOfDay());
        $this->get('/checkin/'.$rotated['token'])->assertStatus(410);
    }

    public function test_admin_emergency_tickets_can_be_skipped_or_cancelled_and_are_audited(): void
    {
        $this->actingAs($this->admin)->post('/admin/ticket', ['counter' => 'A', 'service_type' => 'Lain-lain'])->assertRedirect();
        $skipped = QueueTicket::query()->firstOrFail();
        $this->assertNull($skipped->checkin_token_id);
        $this->assertDatabaseHas('queue_events', ['queue_ticket_id' => $skipped->id, 'event_type' => 'ticket_created', 'user_id' => $this->admin->id]);
        $this->actingAs($this->admin)->post('/admin/ticket/'.$skipped->id.'/skip', $this->snapshot($skipped))->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame('SKIPPED', $skipped->fresh()->status);

        $this->actingAs($this->admin)->post('/admin/ticket', ['counter' => 'B', 'service_type' => 'Penempatan Murid'])->assertRedirect();
        $cancelled = QueueTicket::query()->where('counter_code', 'B')->firstOrFail();
        $this->actingAs($this->admin)->post('/admin/ticket/'.$cancelled->id.'/cancel', $this->snapshot($cancelled))->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame('CANCELLED', $cancelled->fresh()->status);
    }

    public function test_admin_can_update_tv_control_panel_settings_and_flash_announcements(): void
    {
        $this->actingAs($this->counterA)->post('/admin/display-settings', [
            'ticker_text' => 'Teks baharu',
            'chime_sound' => 'harmonic',
            'voice_enabled' => '1',
            'voice_engine' => 'local',
            'voice_id' => null,
        ])->assertForbidden();

        $this->actingAs($this->admin)->post('/admin/display-settings', [
            'ticker_text' => 'Makluman baharu PPD Contoh.',
            'chime_sound' => 'single',
            'voice_enabled' => '0',
            'voice_engine' => 'ai',
            'voice_id' => 'pNInz6obpgDQGcFmaJgB',
        ])->assertRedirect();

        $this->assertSame('Makluman baharu PPD Contoh.', SystemSetting::get('ticker_text'));
        $this->assertSame('single', SystemSetting::get('chime_sound'));
        $this->assertSame('0', SystemSetting::get('voice_enabled'));
        $this->assertSame('ai', SystemSetting::get('voice_engine'));
        $this->assertSame('pNInz6obpgDQGcFmaJgB', SystemSetting::get('voice_id'));

        $this->getJson('/display/state')->assertOk()
            ->assertJsonPath('settings.ticker_text', 'Makluman baharu PPD Contoh.')
            ->assertJsonPath('settings.chime_sound', 'single')
            ->assertJsonPath('settings.voice_enabled', false)
            ->assertJsonPath('settings.voice_engine', 'ai')
            ->assertJsonPath('settings.voice_id', 'pNInz6obpgDQGcFmaJgB');

        $this->actingAs($this->admin)->post('/admin/display-flash', [
            'flash_message' => 'PERHATIAN: Kaunter rehat tengah hari.',
            'flash_active' => '1',
        ])->assertRedirect();

        $this->assertSame('PERHATIAN: Kaunter rehat tengah hari.', SystemSetting::get('flash_message'));
        $this->assertSame('1', SystemSetting::get('flash_active'));

        $this->getJson('/display/state')->assertOk()
            ->assertJsonPath('settings.flash_message', 'PERHATIAN: Kaunter rehat tengah hari.')
            ->assertJsonPath('settings.flash_active', true);

        $this->get('/display')->assertOk()->assertSee('PERHATIAN: Kaunter rehat tengah hari.')->assertSee('Makluman baharu PPD Contoh.');
    }

    public function test_ai_voice_text_endpoint_is_admin_only_and_requires_params(): void
    {
        $tts = app(TtsService::class);
        $this->assertSame('A kosong kosong satu', $tts->ticketToSpeech('A-001'));
        $this->assertSame('B satu dua tiga', $tts->ticketToSpeech('B-123'));

        // Voice endpoint requires ticket + counter params.
        $this->get('/display/voice')->assertStatus(400);

        // Arbitrary text synthesis is admin-only.
        $this->actingAs($this->counterA)->postJson('/display/voice/text', ['text' => 'Ujian'])->assertForbidden();
    }

    public function test_admin_can_reorder_display_materials(): void
    {
        $mat1 = DisplayMaterial::query()->create([
            'type' => 'announcement',
            'title' => 'Bahan 1',
            'body' => 'Kandungan 1',
            'duration_seconds' => 10,
            'sort_order' => 0,
            'is_active' => true,
            'created_by' => $this->admin->id,
        ]);

        $mat2 = DisplayMaterial::query()->create([
            'type' => 'announcement',
            'title' => 'Bahan 2',
            'body' => 'Kandungan 2',
            'duration_seconds' => 10,
            'sort_order' => 1,
            'is_active' => true,
            'created_by' => $this->admin->id,
        ]);

        $this->actingAs($this->admin)->post('/admin/display-materials/'.$mat2->id.'/order', ['direction' => 'up'])->assertRedirect();
        $this->assertSame(0, $mat2->fresh()->sort_order);
        $this->assertSame(1, $mat1->fresh()->sort_order);
    }

    public function test_admin_can_upload_and_manage_custom_audio_file(): void
    {
        Storage::fake('local');
        $this->actingAs($this->counterA)->post('/admin/display-audio-upload', [
            'audio_file' => UploadedFile::fake()->create('custom-chime.mp3', 100, 'audio/mpeg'),
        ])->assertForbidden();

        $this->actingAs($this->admin)->post('/admin/display-audio-upload', [
            'audio_file' => UploadedFile::fake()->create('custom-chime.mp3', 100, 'audio/mpeg'),
        ])->assertRedirect();

        $path = SystemSetting::get('custom_audio_path');
        $this->assertNotNull($path);
        Storage::disk('local')->assertExists($path);
        $this->assertSame('custom-chime.mp3', SystemSetting::get('custom_audio_name'));
        $this->assertSame('custom', SystemSetting::get('chime_sound'));

        $this->get('/display/custom-audio')->assertOk();

        $this->getJson('/display/state')->assertOk()
            ->assertJsonPath('settings.chime_sound', 'custom')
            ->assertJsonPath('settings.custom_audio_name', 'custom-chime.mp3')
            ->assertJsonPath('settings.custom_audio_url', route('display.custom-audio'));

        $this->actingAs($this->admin)->post('/admin/display-audio-delete')->assertRedirect();
        $this->assertEmpty(SystemSetting::get('custom_audio_path'));
        $this->assertSame('doorbell', SystemSetting::get('chime_sound'));
        Storage::disk('local')->assertMissing($path);
    }

    public function test_admin_and_operator_can_manage_counter_settings_and_status(): void
    {
        $this->actingAs($this->admin)->get('/admin')
            ->assertOk()
            ->assertSee('Pengurusan Kaunter')
            ->assertSee('Kaunter A')
            ->assertSee('Kaunter B');

        $this->actingAs($this->counterA)->post('/admin/counters/A', [
            'name' => 'Unit Rendah Baru',
            'staff_name' => 'Cikgu Ahmad',
            'service_type' => 'Sekolah Rendah',
            'status' => 'OPEN',
            'status_note' => 'Kaunter 1',
            'services_handled' => 'Pertukaran Murid Rendah',
            'is_active' => '1',
            'color_theme' => 'blue',
            'display_order' => 1,
        ])->assertForbidden();

        $this->actingAs($this->admin)->post('/admin/counters/A', [
            'name' => 'Unit Rendah Kemas Kini',
            'staff_name' => 'Pn. Noraini Hassan',
            'service_type' => 'Sekolah Rendah (Sains)',
            'status' => 'PAUSED',
            'status_note' => 'Waktu Rehat 1.00 - 2.00 PM',
            'services_handled' => 'Pertukaran Rendah & Pendaftaran Khas',
            'is_active' => '1',
            'color_theme' => 'blue',
            'display_order' => 1,
        ])->assertRedirect();

        $counterA = Counter::query()->findOrFail('A');
        $this->assertSame('Unit Rendah Kemas Kini', $counterA->name);
        $this->assertSame('Pn. Noraini Hassan', $counterA->staff_name);
        $this->assertSame('PAUSED', $counterA->status);
        $this->assertSame('Waktu Rehat 1.00 - 2.00 PM', $counterA->status_note);

        $this->actingAs($this->admin)->post('/admin/counters/A/status', [
            'status' => 'OPEN',
            'status_note' => 'Beroperasi Semula',
        ])->assertRedirect();

        $this->assertSame('OPEN', $counterA->fresh()->status);

        $this->actingAs($this->counterA)->post('/kaunter/A/status', [
            'status' => 'PAUSED',
            'status_note' => 'Rehat Petugas',
        ])->assertRedirect();

        $this->assertSame('PAUSED', $counterA->fresh()->status);

        $state = $this->getJson('/display/state')->assertOk();
        $state->assertJsonPath('counters.A.name', 'Unit Rendah Kemas Kini');
        $state->assertJsonPath('counters.A.staff_name', 'Pn. Noraini Hassan');
        $state->assertJsonPath('counters.A.status', 'PAUSED');
    }
}
