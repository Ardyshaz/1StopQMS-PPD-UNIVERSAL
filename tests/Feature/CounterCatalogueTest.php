<?php

namespace Tests\Feature;

use App\Models\Counter;
use App\Models\DailySequence;
use App\Models\QueueTicket;
use App\Models\User;
use App\Services\CheckinService;
use App\Services\CounterCatalogue;
use App\Services\InitializationService;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class CounterCatalogueTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        config(['app.key' => 'base64:'.base64_encode(str_repeat('c', 32))]);
        app(InitializationService::class)->initialize([
            'name' => 'Admin', 'email' => 'admin@catalogue.test',
            'password' => 'TestOnlySecure123!', 'password_confirmation' => 'TestOnlySecure123!',
        ]);
        $this->admin = User::query()->where('role', 'admin')->firstOrFail();
    }

    private function counterPayload(string $code = 'C'): array
    {
        return ['code' => $code, 'name' => 'Unit Tambahan', 'service_type' => 'Khidmat Tambahan',
            'staff_name' => 'Petugas Tambahan', 'status' => 'OPEN', 'is_active' => '1', 'color_theme' => 'indigo', 'display_order' => 3];
    }

    private function snapshot(QueueTicket $ticket): array
    {
        return ['ticket_id' => $ticket->id, 'expected_status' => $ticket->status, 'expected_version' => $ticket->version];
    }

    public function test_counter_c_works_through_creation_assignment_visitor_queue_emergency_and_tv(): void
    {
        $this->actingAs($this->admin)->post('/admin/counters', $this->counterPayload(' c '))
            ->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseHas('counters', ['code' => 'C', 'name' => 'Unit Tambahan']);
        $this->assertDatabaseHas('daily_sequences', ['counter_code' => 'C', 'last_number' => 0]);
        $staff = app(InitializationService::class)->createStaff([
            'name' => 'Petugas C', 'email' => 'c@catalogue.test',
            'password' => 'StaffSecure123!', 'password_confirmation' => 'StaffSecure123!',
        ], 'c');
        $this->get('/admin')->assertOk()->assertSee('c@catalogue.test')->assertSee('/kaunter/C');
        $rotated = app(CheckinService::class)->rotate($this->admin->id);
        $this->post('/logout')->assertRedirect();
        $this->get('/')->assertOk()->assertSee('Kaunter C')->assertSee('Unit Tambahan');
        $form = $this->get('/checkin/'.$rotated['token'])->assertOk()->assertSee('value="C"', false);
        $this->post('/checkin/'.$rotated['token'].'/ticket', [
            'counter' => 'C', 'service_type' => 'Pendaftaran Sekolah', 'submission_key' => $form->viewData('submissionKey'),
        ])->assertStatus(303)->assertSessionHasNoErrors();
        $ticket = QueueTicket::query()->where('counter_code', 'C')->firstOrFail();
        $this->assertSame('C-001', $ticket->ticket_no);
        $this->actingAs($staff);
        $this->get('/kaunter/C')->assertOk()->assertSee('C-001');
        $this->get('/kaunter/A')->assertForbidden();
        $this->post('/kaunter/C/panggil', $this->snapshot($ticket))->assertRedirect()->assertSessionHasNoErrors();
        $ticket->refresh();
        $this->getJson('/display/state')->assertOk()->assertJsonPath('counters.C.current.ticket_no', 'C-001')
            ->assertJsonPath('counters.C.name', 'Unit Tambahan')->assertJsonPath('counters.C.color_theme', 'indigo');
        $this->getJson('/display/calls?after=0')->assertOk()->assertJsonFragment(['counter_code' => 'C', 'ticket_no' => 'C-001']);
        $this->actingAs($this->admin)->get('/admin')->assertOk()->assertSee('Panggil Semula Kaunter C')->assertSee('C-001');
        $this->post('/admin/display-recall', ['counter' => 'C'] + $this->snapshot($ticket))->assertRedirect()->assertSessionHasNoErrors();
        $ticket->refresh();
        $this->actingAs($staff)->post('/kaunter/C/tindakan/serving', $this->snapshot($ticket))->assertRedirect()->assertSessionHasNoErrors();
        $ticket->refresh();
        $this->post('/kaunter/C/tindakan/complete', $this->snapshot($ticket))->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame('COMPLETED', $ticket->fresh()->status);
        $this->actingAs($this->admin)->post('/admin/ticket', ['counter' => 'C', 'service_type' => 'Pendaftaran Sekolah'])
            ->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseHas('queue_tickets', ['ticket_no' => 'C-002', 'counter_code' => 'C', 'checkin_token_id' => null]);
        $this->assertSame(2, (int) DailySequence::query()->findOrFail('C')->last_number);
    }

    public function test_code_is_normalized_before_uniqueness_validation(): void
    {
        $this->actingAs($this->admin)->postJson('/admin/counters', $this->counterPayload(' a '))
            ->assertUnprocessable()->assertJsonValidationErrors('code');
        $this->assertDatabaseCount('counters', 2);
        $this->assertDatabaseCount('daily_sequences', 2);
    }

    public function test_unique_database_constraint_also_protects_counter_creation(): void
    {
        try {
            app(CounterCatalogue::class)->create($this->counterPayload('a'));
            $this->fail('Duplicate normalized code was accepted.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('code', $e->errors());
        }
        $this->assertDatabaseCount('counters', 2);
        $this->assertSame('Sekolah Rendah', Counter::query()->findOrFail('A')->name);
    }

    public function test_sequence_failure_rolls_back_new_counter(): void
    {
        DB::unprepared("CREATE TEMP TRIGGER fail_c_sequence BEFORE INSERT ON daily_sequences WHEN NEW.counter_code = 'C' BEGIN SELECT RAISE(ABORT, 'sequence unavailable'); END");
        try {
            try {
                app(CounterCatalogue::class)->create($this->counterPayload());
                $this->fail('Expected sequence failure.');
            } catch (QueryException $e) {
                $this->assertStringContainsString('sequence unavailable', $e->getMessage());
            }
            $this->assertDatabaseMissing('counters', ['code' => 'C']);
            $this->assertDatabaseMissing('daily_sequences', ['counter_code' => 'C']);
        } finally {
            DB::unprepared('DROP TRIGGER fail_c_sequence');
        }
    }

    public function test_staff_command_and_repeat_preserve_workspace_assignment(): void
    {
        app(CounterCatalogue::class)->create($this->counterPayload());
        $this->artisan('qms:staff', ['email' => 'C@catalogue.test', 'counter' => 'c', '--name' => 'Petugas C'])
            ->assertSuccessful();
        $staff = User::query()->where('email', 'c@catalogue.test')->firstOrFail();
        $before = $staff->getAttributes();
        $this->artisan('qms:staff', ['email' => 'c@catalogue.test', 'counter' => 'C', '--no-interaction' => true])->assertSuccessful();
        $this->assertSame($before, $staff->fresh()->getAttributes());
        $this->artisan('qms:staff', ['email' => 'c@catalogue.test', 'counter' => 'A', '--no-interaction' => true])->assertFailed();
        $this->assertSame($before, $staff->fresh()->getAttributes());
        $this->assertTrue($staff->workspace_access_enabled);
    }

    public function test_staff_provisioning_rejects_missing_counter_and_noninteractive_new_account(): void
    {
        $this->artisan('qms:staff', ['email' => 'c@catalogue.test', 'counter' => 'C', '--no-interaction' => true])->assertFailed();
        $this->artisan('qms:staff', ['email' => 'a@catalogue.test', 'counter' => 'A', '--no-interaction' => true])->assertFailed();
        $this->assertDatabaseCount('users', 1);
    }

    public function test_staff_cannot_create_counters_or_use_another_counter(): void
    {
        $staff = app(InitializationService::class)->createStaff([
            'name' => 'Petugas A', 'email' => 'a@catalogue.test',
            'password' => 'StaffSecure123!', 'password_confirmation' => 'StaffSecure123!',
        ], 'A');
        $this->actingAs($staff)->post('/admin/counters', $this->counterPayload())->assertForbidden();
        $this->get('/kaunter/B')->assertForbidden();
        $this->assertDatabaseCount('counters', 2);
    }

    public function test_visitor_and_emergency_forms_use_same_service_catalogue(): void
    {
        $rotated = app(CheckinService::class)->rotate($this->admin->id);
        $visitor = $this->get('/checkin/'.$rotated['token'])->assertOk();
        $admin = $this->actingAs($this->admin)->get('/admin')->assertOk();
        $this->assertSame(app(CounterCatalogue::class)->services(), $visitor->viewData('services'));
        $this->assertSame($visitor->viewData('services'), $admin->viewData('services'));
        $this->postJson('/admin/ticket', ['counter' => 'Z', 'service_type' => 'Lain-lain'])->assertUnprocessable()->assertJsonValidationErrors('counter');
    }
}
