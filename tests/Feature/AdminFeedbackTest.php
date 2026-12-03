<?php

namespace Tests\Feature;

use App\Models\Counter;
use App\Models\DisplayMaterial;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminFeedbackTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Counter::create(['code' => 'A', 'name' => 'Original A', 'service_type' => 'Lain-lain']);
        Counter::create(['code' => 'B', 'name' => 'Original B', 'service_type' => 'Lain-lain']);
        $this->actingAs(User::create(['name' => 'Admin', 'email' => 'admin@test.local', 'password' => 'test-only-password', 'role' => 'admin']));
    }

    private function keepBrowserSession(): void
    {
        // Laravel 13 uses JSON sessions; redirected requests must send the same
        // cookie, including background fetches, just as a real browser does.
        $this->withCookie(config('session.cookie'), session()->getId())->withCredentials();
    }

    public function test_counter_errors_restore_only_the_failed_counter_and_unchecked_box(): void
    {
        $this->from('/admin')->post('/admin/counters/B', ['name' => 'Edited B', 'service_type' => 'Lain-lain', 'status' => 'OPEN', 'is_active' => '0', 'color_theme' => 'blue', 'display_order' => 999])
            ->assertRedirect('/admin')->assertSessionHasErrors('display_order')->assertSessionHas('feedback_section', 'counter-management')->assertSessionHas('_old_input._feedback_form', 'admin.counters.update:B');
        $this->keepBrowserSession();
        $response = $this->get('/admin');
        $html = $response->assertOk()->assertSee('data-feedback-section="counter-management"', false)->assertSee('Susunan Paparan di TV:', false)->getContent();
        $this->assertMatchesRegularExpression('/id="name_A"[^>]*value="Original A"/', $html);
        $this->assertMatchesRegularExpression('/id="name_B"[^>]*value="Edited B"/', $html);
        preg_match('~<form[^>]*action="[^"]*/admin/counters/B"[^>]*>(.*?)</form>~s', $html, $form);
        $this->assertMatchesRegularExpression('/type="checkbox" name="is_active" value="1"[^>]*>/', $form[1]);
        $this->assertDoesNotMatchRegularExpression('/type="checkbox" name="is_active" value="1"[^>]*\bchecked\b/', $form[1]);
        $this->assertMatchesRegularExpression('/id="new_counter_name" name="name" value=""/', $html);
    }

    public function test_material_creation_keeps_its_section_type_and_text_without_leaking(): void
    {
        $this->from('/admin')->post('/admin/display-materials', ['type' => 'announcement', 'title' => 'Draft notice', 'body' => 'Draft body', 'duration_seconds' => 999])->assertSessionHasErrors('duration_seconds');
        $this->keepBrowserSession();
        $html = $this->get('/admin')->assertOk()->assertSee('data-feedback-section="tv-materials"', false)->assertSee('Draft body')->getContent();
        $this->assertMatchesRegularExpression('/value="announcement"\s+selected/', $html);
        $this->assertMatchesRegularExpression('/id="material_title" name="title" value="Draft notice"/', $html);
        $this->assertMatchesRegularExpression('/id="name_A"[^>]*value="Original A"/', $html);
    }

    public function test_failed_material_edit_opens_only_its_details_and_restores_its_input(): void
    {
        $first = DisplayMaterial::create(['type' => 'announcement', 'title' => 'Original first', 'body' => 'First body', 'duration_seconds' => 12]);
        $second = DisplayMaterial::create(['type' => 'announcement', 'title' => 'Original second', 'body' => 'Second body', 'duration_seconds' => 12]);
        $this->from('/admin')->put('/admin/display-materials/'.$second->id, ['type' => 'announcement', 'title' => 'Edited second', 'body' => 'Edited body', 'duration_seconds' => 999])->assertSessionHasErrors('duration_seconds');
        $this->keepBrowserSession();
        $html = $this->get('/admin')->assertOk()->assertSee('data-feedback-section="tv-materials"', false)->getContent();
        $this->assertSame(1, preg_match_all('/<details\s+open\s+class="material-edit"/', $html));
        $this->assertMatchesRegularExpression('/id="edit_title_'.$first->id.'"[^>]*value="Original first"/', $html);
        $this->assertMatchesRegularExpression('/id="edit_title_'.$second->id.'"[^>]*value="Edited second"/', $html);
    }

    public function test_custom_chime_error_is_visible_and_keeps_settings_input(): void
    {
        $this->from('/admin')->post('/admin/display-settings', ['ticker_text' => 'Unsaved ticker', 'chime_sound' => 'custom', 'voice_enabled' => '0', 'voice_engine' => 'local', 'voice_id' => '', 'google_voice' => '', 'azure_voice' => ''])->assertSessionHas('error');
        $this->keepBrowserSession();
        $this->get('/admin')->assertOk()->assertSee('role="alert"', false)->assertSee('Sila muat naik fail audio tersuai')->assertSee('Unsaved ticker')->assertSee('data-feedback-section="tv-control"', false);
    }

    public function test_background_json_poll_does_not_consume_validation_feedback(): void
    {
        $this->from('/admin')->post('/admin/counters/B', ['name' => 'Keep this input'])->assertSessionHasErrors();
        $this->keepBrowserSession();
        $this->getJson('/display/state')->assertOk();
        $this->getJson('/display/calls')->assertOk();
        $this->get('/admin')->assertOk()->assertSee('Keep this input')->assertSee('data-feedback-section="counter-management"', false);
    }

    public function test_new_counter_input_and_recall_origin_are_scoped(): void
    {
        $this->from('/admin')->post('/admin/counters', ['code' => 'C', 'name' => 'New draft'])->assertSessionHasErrors();
        $this->keepBrowserSession();
        $html = $this->get('/admin')->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/id="new_counter_name" name="name" value="New draft"/', $html);
        $this->assertMatchesRegularExpression('/id="name_A"[^>]*value="Original A"/', $html);
        $this->from('/admin')->post('/admin/display-recall', ['counter' => 'A', '_section' => 'counter-management'])->assertSessionHasErrors()->assertSessionHas('feedback_section', 'counter-management');
    }

    public function test_tabs_render_accessible_controls_and_parent_panel(): void
    {
        $this->get('/admin')->assertOk()->assertSee('role="tablist"', false)->assertSee('aria-controls="admin-panel-tv-materials"', false)->assertSee('aria-labelledby="admin-tab-tv-materials"', false)->assertSee('id="display-materials"', false);
    }
}
