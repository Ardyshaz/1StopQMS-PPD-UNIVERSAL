<?php

namespace Tests\Feature;

use App\Models\Counter;
use App\Models\QueueTicket;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class WeeklyMonthlyReportTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Counter::query()->create(['code' => 'A', 'name' => 'Sekolah Rendah', 'service_type' => 'Sekolah Rendah', 'sort_order' => 1]);
        Counter::query()->create(['code' => 'B', 'name' => 'Sekolah Menengah', 'service_type' => 'Sekolah Menengah', 'sort_order' => 2]);
    }

    private function admin(): User
    {
        return User::query()->create(['name' => 'Admin', 'email' => 'rep-admin@test.local', 'password' => 'test-password', 'role' => 'admin']);
    }

    private function operator(): User
    {
        return User::query()->create(['name' => 'Petugas', 'email' => 'rep-op@test.local', 'password' => 'test-password', 'role' => 'counter', 'counter_code' => 'A']);
    }

    private function ticket(string $no, string $date, string $counter = 'A', string $status = 'COMPLETED'): void
    {
        QueueTicket::query()->create([
            'ticket_no' => $no,
            'counter_code' => $counter,
            'service_type' => $counter === 'A' ? 'Sekolah Rendah' : 'Sekolah Menengah',
            'status' => $status,
            'sequence_number' => (int) preg_replace('/\D+/', '', $no) ?: 1,
            'business_date' => $date,
            'queue_date' => $date,
            'visitor_token_hash' => hash('sha256', $no.'|'.$date),
        ]);
    }

    public function test_weekly_analytics_returns_daily_trend_and_weekly_title(): void
    {
        $this->ticket('1001', '2026-12-07', 'A');
        $this->ticket('1002', '2026-12-08', 'A');
        $this->ticket('1003', '2026-12-08', 'B');
        $this->ticket('1004', '2026-12-15', 'A'); // outside week

        $this->actingAs($this->admin())
            ->getJson('/admin/analytics?from=2026-12-07&to=2026-12-13')
            ->assertOk()
            ->assertJsonPath('filters.period_type', 'weekly')
            ->assertJsonPath('summary.total', 3)
            ->assertJsonPath('summary.operating_days', 2)
            ->assertJsonPath('summary.avg_per_day', 1.5)
            ->assertJsonPath('summary.peak_day', '2026-12-08')
            ->assertJsonPath('summary.peak_day_count', 2)
            ->assertJsonCount(7, 'daily');

        $this->get('/admin/report/pdf?from=2026-12-07&to=2026-12-13')
            ->assertOk()
            ->assertSee('LAPORAN PRESTASI MINGGUAN')
            ->assertSee('Trend Giliran Harian');
    }

    public function test_monthly_report_detects_full_month_and_exports_range_csv(): void
    {
        $this->ticket('2001', '2026-11-03', 'A');
        $this->ticket('2002', '2026-11-20', 'B');
        $this->ticket('2003', '2026-12-01', 'A'); // outside November

        $this->actingAs($this->admin())
            ->getJson('/admin/analytics?from=2026-11-01&to=2026-11-30')
            ->assertOk()
            ->assertJsonPath('filters.period_type', 'monthly')
            ->assertJsonPath('summary.total', 2)
            ->assertJsonCount(30, 'daily');

        $this->get('/admin/report/pdf?from=2026-11-01&to=2026-11-30')
            ->assertOk()
            ->assertSee('LAPORAN PRESTASI BULANAN');

        $csv = $this->get('/admin/analytics/export?from=2026-11-01&to=2026-11-30')->assertOk()->streamedContent();
        $this->assertStringContainsString('2001', $csv);
        $this->assertStringContainsString('2002', $csv);
        $this->assertStringNotContainsString('2003', $csv);
    }

    public function test_staff_can_export_range_csv_via_laporan_but_cannot_hit_admin_export(): void
    {
        $this->ticket('3001', '2026-12-08', 'A');
        $op = $this->operator();

        $this->actingAs($op)->get('/admin/analytics/export?from=2026-12-01&to=2026-12-31')->assertForbidden();

        $csv = $this->actingAs($op)->get('/laporan/analytics/export?from=2026-12-01&to=2026-12-31')->assertOk()->streamedContent();
        $this->assertStringContainsString('3001', $csv);
    }

    public function test_hourly_analytics_and_peak_hour_use_12_hour_am_pm_format(): void
    {
        $this->ticket('4001', '2026-12-09', 'A');
        QueueTicket::query()->where('ticket_no', '4001')->update(['created_at' => '2026-12-09 14:15:00']);

        $this->actingAs($this->admin())
            ->getJson('/admin/analytics?from=2026-12-09&to=2026-12-09')
            ->assertOk()
            ->assertJsonPath('summary.peak_hour', '2:00 PM – 3:00 PM')
            ->assertJsonPath('summary.peak_count', 1)
            ->assertJsonPath('hourly.0.label', '8:00 AM')
            ->assertJsonPath('hourly.0.short', '8 AM')
            ->assertJsonPath('hourly.4.label', '12:00 PM')
            ->assertJsonPath('hourly.4.short', '12 PM')
            ->assertJsonPath('hourly.6.label', '2:00 PM')
            ->assertJsonPath('hourly.6.short', '2 PM')
            ->assertJsonPath('hourly.9.label', '5:00 PM')
            ->assertJsonPath('hourly.9.short', '5 PM');

        $this->get('/admin/report/pdf?from=2026-12-09&to=2026-12-09')
            ->assertOk()
            ->assertSee('8:00 AM – 5:00 PM')
            ->assertSee('2:00 PM – 3:00 PM')
            ->assertSee('2 PM');
    }
}
