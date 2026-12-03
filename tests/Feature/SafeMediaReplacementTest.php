<?php

namespace Tests\Feature;

use App\Models\DisplayMaterial;
use App\Models\SystemSetting;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class SafeMediaReplacementTest extends TestCase
{
    use DatabaseMigrations;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Storage::fake('local');
        $this->actingAs(User::create(['name' => 'Admin', 'email' => 'media@test.local', 'password' => 'test-only-password', 'role' => 'admin']));
    }

    private function payload(array $overrides = []): array
    {
        return $overrides + ['type' => 'image', 'title' => 'Poster', 'duration_seconds' => 12];
    }

    private function original(): DisplayMaterial
    {
        $this->post('/admin/display-materials', $this->payload(['file' => UploadedFile::fake()->image('poster.png')]))->assertSessionHasNoErrors();

        return DisplayMaterial::firstOrFail();
    }

    public function test_type_change_without_matching_file_is_rejected_and_old_asset_preserved(): void
    {
        $material = $this->original();
        $this->put('/admin/display-materials/'.$material->id, $this->payload(['type' => 'pdf']))->assertSessionHasErrors('file');
        $this->assertSame('image', $material->fresh()->type);
        Storage::disk('local')->assertExists($material->file_path);
    }

    public function test_replacement_removes_old_asset_only_after_commit_and_text_conversion_clears_file(): void
    {
        $material = $this->original();
        $old = $material->file_path;
        $this->put('/admin/display-materials/'.$material->id, $this->payload(['file' => UploadedFile::fake()->image('new.png')]))->assertSessionHasNoErrors();
        Storage::disk('local')->assertMissing($old);
        $material->refresh();
        Storage::disk('local')->assertExists($material->file_path);
        $old = $material->file_path;
        $this->put('/admin/display-materials/'.$material->id, $this->payload(['type' => 'announcement', 'body' => 'Makluman']))->assertSessionHasNoErrors();
        Storage::disk('local')->assertMissing($old);
        $this->assertNull($material->fresh()->file_path);
        $this->assertNull($material->fresh()->mime_type);
    }

    public function test_failed_metadata_commit_preserves_original_and_cleans_new_file(): void
    {
        $material = $this->original();
        DB::statement("CREATE TRIGGER reject_material BEFORE UPDATE ON display_materials BEGIN SELECT RAISE(ABORT, 'test metadata failure'); END");
        $this->put('/admin/display-materials/'.$material->id, $this->payload(['file' => UploadedFile::fake()->image('new.png')]))->assertStatus(500);
        $this->assertSame($material->file_path, $material->fresh()->file_path);
        Storage::disk('local')->assertExists($material->file_path);
        $this->assertCount(1, Storage::disk('local')->allFiles('display-materials'));
    }

    public function test_failed_creation_cleans_asset_and_missing_or_corrupted_existing_file_is_rejected(): void
    {
        $material = $this->original();
        Storage::disk('local')->put($material->file_path, '<script>alert(1)</script>');
        $this->put('/admin/display-materials/'.$material->id, $this->payload())->assertSessionHasErrors('file');
        Storage::disk('local')->delete($material->file_path);
        $this->put('/admin/display-materials/'.$material->id, $this->payload())->assertSessionHasErrors('file');
        DB::statement("CREATE TRIGGER reject_material_insert BEFORE INSERT ON display_materials BEGIN SELECT RAISE(ABORT, 'test metadata failure'); END");
        $this->post('/admin/display-materials', $this->payload(['file' => UploadedFile::fake()->image('new.png')]))->assertStatus(500);
        $this->assertSame([], Storage::disk('local')->allFiles('display-materials'));
        $this->assertDatabaseCount('display_materials', 1);
    }

    public function test_custom_chime_failure_keeps_original_and_success_deletes_only_after_commit(): void
    {
        $wave = 'RIFF'.pack('V', 36).'WAVEfmt '.pack('VvvVVvv', 16, 1, 1, 8000, 16000, 2, 16).'data'.pack('V', 0);
        $this->post('/admin/display-audio-upload', ['audio_file' => UploadedFile::fake()->createWithContent('first.wav', $wave)])->assertSessionHasNoErrors();
        $original = SystemSetting::get('custom_audio_path');
        DB::statement("CREATE TRIGGER reject_audio BEFORE UPDATE ON system_settings WHEN OLD.key = 'custom_audio_path' BEGIN SELECT RAISE(ABORT, 'test audio metadata failure'); END");
        $this->post('/admin/display-audio-upload', ['audio_file' => UploadedFile::fake()->createWithContent('second.wav', $wave)])->assertStatus(500);
        $this->assertSame($original, SystemSetting::get('custom_audio_path'));
        Storage::disk('local')->assertExists($original);
        $this->assertCount(1, Storage::disk('local')->allFiles('custom-audio'));
        DB::statement('DROP TRIGGER reject_audio');
        $this->post('/admin/display-audio-upload', ['audio_file' => UploadedFile::fake()->createWithContent('third.wav', $wave)])->assertSessionHasNoErrors();
        Storage::disk('local')->assertMissing($original);
        Storage::disk('local')->assertExists(SystemSetting::get('custom_audio_path'));
    }
}
