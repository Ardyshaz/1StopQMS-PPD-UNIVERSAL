<?php

namespace Tests\Feature;

use App\Http\Controllers\DisplayMaterialController;
use App\Models\DisplayMaterial;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class DisplayMaterialValidationTest extends TestCase
{
    use RefreshDatabase;

    private array $uploadPaths = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Storage::fake('local');
        $admin = User::query()->create(['name' => 'Admin', 'email' => 'media@test.local', 'password' => 'test-password', 'role' => 'admin']);
        $this->actingAs($admin);
    }

    protected function tearDown(): void
    {
        foreach ($this->uploadPaths as $path) {
            if (is_file($path)) {
                unlink($path);
            }
        }
        parent::tearDown();
    }

    public static function mediaTypes(): array
    {
        return ['image' => ['image'], 'video' => ['video'], 'pdf' => ['pdf']];
    }

    private function payload(string $type): array
    {
        return ['type' => $type, 'title' => 'Hebahan ujian', 'duration_seconds' => 12];
    }

    private function upload(string $type, bool $invalid = false, bool $oversized = false): UploadedFile
    {
        [$extension, $mime, $content] = match ($type) {
            'image' => ['png', 'image/png', base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jz1EAAAAASUVORK5CYII=')],
            'video' => ['mp4', 'video/mp4', pack('N', 24).'ftypisom'.pack('N', 0).'isommp41'],
            'pdf' => ['pdf', 'application/pdf', "%PDF-1.4\n1 0 obj\n<< /Type /Catalog >>\nendobj\n%%EOF\n"],
        };
        $path = tempnam(sys_get_temp_dir(), 'qms-media-test-');
        $this->assertNotFalse($path);
        $this->uploadPaths[] = $path;
        file_put_contents($path, $invalid ? '<html><script>alert(1)</script></html>' : $content);
        if ($oversized) {
            $handle = fopen($path, 'c+b');
            $this->assertNotFalse($handle);
            $this->assertTrue(ftruncate($handle, (DisplayMaterialController::maxUploadKilobytes() + 1) * 1024));
            fclose($handle);
        }

        // A real UploadedFile lets Fileinfo sniff the bytes. In particular,
        // invalid content claims an allowed extension and client MIME type.
        return new UploadedFile($path, 'hebahan.'.$extension, $mime, UPLOAD_ERR_OK, true);
    }

    private function createMaterial(string $type): DisplayMaterial
    {
        $this->post('/admin/display-materials', $this->payload($type) + ['file' => $this->upload($type)])
            ->assertRedirect()->assertSessionHasNoErrors();

        return DisplayMaterial::query()->latest('id')->firstOrFail();
    }

    #[DataProvider('mediaTypes')]
    public function test_valid_media_is_accepted_using_its_detected_content_type(string $type): void
    {
        $material = $this->createMaterial($type);
        $this->assertSame($type, $material->type);
        $this->assertDatabaseCount('display_materials', 1);
        Storage::disk('local')->assertExists($material->file_path);
    }

    #[DataProvider('mediaTypes')]
    public function test_creation_rejects_invalid_bytes_despite_allowed_filename_and_claimed_mime(string $type): void
    {
        $upload = $this->upload($type, invalid: true);
        $this->assertNotSame($upload->getClientMimeType(), $upload->getMimeType());
        $this->post('/admin/display-materials', $this->payload($type) + ['file' => $upload])
            ->assertRedirect()->assertSessionHasErrors('file');
        $this->assertDatabaseCount('display_materials', 0);
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    #[DataProvider('mediaTypes')]
    public function test_creation_rejects_files_above_the_effective_size_limit(string $type): void
    {
        $this->post('/admin/display-materials', $this->payload($type) + ['file' => $this->upload($type, oversized: true)])
            ->assertRedirect()->assertSessionHasErrors('file');
        $this->assertDatabaseCount('display_materials', 0);
    }

    #[DataProvider('mediaTypes')]
    public function test_new_media_requires_a_file(string $type): void
    {
        $this->post('/admin/display-materials', $this->payload($type))
            ->assertRedirect()->assertSessionHasErrors('file');
        $this->assertDatabaseCount('display_materials', 0);
    }

    #[DataProvider('mediaTypes')]
    public function test_editing_metadata_without_a_replacement_keeps_the_original_file(string $type): void
    {
        $material = $this->createMaterial($type);
        $originalPath = $material->file_path;
        $data = $this->payload($type);
        $data['title'] = 'Tajuk baharu';
        $this->put('/admin/display-materials/'.$material->id, $data)->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame($originalPath, $material->fresh()->file_path);
        $this->assertSame('Tajuk baharu', $material->fresh()->title);
        Storage::disk('local')->assertExists($originalPath);
    }

    #[DataProvider('mediaTypes')]
    public function test_replacement_preserves_type_and_size_validation_and_accepts_valid_files(string $type): void
    {
        $material = $this->createMaterial($type);
        $originalPath = $material->file_path;
        foreach ([$this->upload($type, invalid: true), $this->upload($type, oversized: true)] as $upload) {
            $this->put('/admin/display-materials/'.$material->id, $this->payload($type) + ['file' => $upload])
                ->assertRedirect()->assertSessionHasErrors('file');
            $this->assertSame($originalPath, $material->fresh()->file_path);
            Storage::disk('local')->assertExists($originalPath);
        }

        $this->put('/admin/display-materials/'.$material->id, $this->payload($type) + ['file' => $this->upload($type)])
            ->assertRedirect()->assertSessionHasNoErrors();
        $this->assertNotSame($originalPath, $material->fresh()->file_path);
        Storage::disk('local')->assertExists($material->fresh()->file_path);
    }

    public function test_announcement_creation_still_requires_text_instead_of_a_file(): void
    {
        $this->post('/admin/display-materials', $this->payload('announcement') + ['body' => 'Sila tunggu nombor dipanggil.'])
            ->assertRedirect()->assertSessionHasNoErrors();
        $this->assertNull(DisplayMaterial::query()->firstOrFail()->file_path);
    }
}
