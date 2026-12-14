<?php

namespace App\Http\Controllers;

use App\Models\DisplayMaterial;
use App\Models\SystemSetting;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class DisplayMaterialController extends Controller
{
    public const MAX_FILE_SIZE_KB = 51200;

    private const TYPES = ['image', 'video', 'pdf', 'announcement', 'qr'];

    /** Types whose content lives in `body` instead of an uploaded file. */
    public const TEXT_TYPES = ['announcement', 'qr'];

    private const IMAGE_FITS = ['contain', 'cover'];

    private function guard(Request $request): void
    {
        abort_unless($request->user()->isAdmin(), 403);
    }

    public static function maxUploadKilobytes(): int
    {
        $limits = [self::MAX_FILE_SIZE_KB];
        foreach (['upload_max_filesize', 'post_max_size'] as $directive) {
            $bytes = ini_parse_quantity((string) ini_get($directive));
            if ($bytes > 0) {
                $limits[] = intdiv($bytes, 1024);
            }
        }

        return max(1, min($limits));
    }

    private function rulesFor(string $type, bool $fileRequired): array
    {
        $rules = [
            'type' => ['required', Rule::in(self::TYPES)],
            'category' => ['nullable', 'string', 'max:50'],
            'title' => ['required', 'string', 'max:120'],
            'body' => ['nullable', 'string', 'max:800'],
            'duration_seconds' => ['required', 'integer', 'min:5', 'max:120'],
            'loop' => ['nullable', 'in:0,1'],
            'muted' => ['nullable', 'in:0,1'],
            'image_fit' => ['nullable', Rule::in(self::IMAGE_FITS)],
        ];

        $filePresence = $fileRequired ? 'required' : 'nullable';
        $fileSize = 'max:'.self::maxUploadKilobytes();
        if ($type === 'image') {
            $rules['file'] = [$filePresence, 'file', 'mimes:jpg,jpeg,png,webp,gif', $fileSize];
        } elseif ($type === 'video') {
            $rules['file'] = [$filePresence, 'file', 'mimes:mp4,webm', $fileSize];
        } elseif ($type === 'pdf') {
            $rules['file'] = [$filePresence, 'file', 'mimes:pdf', $fileSize];
        } elseif ($type === 'announcement') {
            $rules['file'] = ['prohibited'];
            $rules['body'] = ['required', 'string', 'max:800'];
        } elseif ($type === 'qr') {
            $rules['file'] = ['prohibited'];
            $rules['body'] = ['required', 'string', 'max:800', 'url:http,https'];
        }

        return $rules;
    }

    public function store(Request $request): RedirectResponse
    {
        $this->guard($request);

        $type = (string) $request->input('type', 'image');
        $data = $request->validate($this->rulesFor($type, true));

        $filePath = null;
        $mimeType = null;
        if (isset($data['file'])) {
            $filePath = $data['file']->store('display-materials', 'local');
            if (! $filePath) {
                throw new \RuntimeException('Penyimpanan bahan gagal.');
            }
            $mimeType = $data['file']->getMimeType();
        }

        try {
            DB::transaction(fn () => DisplayMaterial::query()->create([
                'type' => $data['type'],
                'category' => $data['category'] ?? null,
                'title' => $data['title'],
                'body' => $data['body'] ?? null,
                'file_path' => $filePath,
                'mime_type' => $mimeType,
                'duration_seconds' => (int) $data['duration_seconds'],
                'loop' => ($data['loop'] ?? '1') === '1',
                'muted' => ($data['muted'] ?? '1') === '1',
                'image_fit' => $data['image_fit'] ?? 'contain',
                'sort_order' => (DisplayMaterial::query()->max('sort_order') ?? -1) + 1,
                'is_active' => true,
                'created_by' => $request->user()->id,
            ]));
        } catch (\Throwable $e) {
            if ($filePath) {
                Storage::disk('local')->delete($filePath);
            }
            throw $e;
        }

        return back()->with('success', 'Bahan paparan berjaya ditambah.');
    }

    public function update(Request $request, DisplayMaterial $material): RedirectResponse
    {
        $this->guard($request);

        $type = (string) $request->input('type', $material->type);
        $data = $request->validate($this->rulesFor($type, ! in_array($type, self::TEXT_TYPES, true) && $type !== 'announcement' && $type !== $material->type));

        $attributes = [
            'type' => $data['type'],
            'category' => $data['category'] ?? null,
            'title' => $data['title'],
            'body' => $data['body'] ?? null,
            'duration_seconds' => (int) $data['duration_seconds'],
            'loop' => ($data['loop'] ?? '1') === '1',
            'muted' => ($data['muted'] ?? '1') === '1',
            'image_fit' => $data['image_fit'] ?? 'contain',
        ];

        $newPath = null;
        $isText = in_array($type, self::TEXT_TYPES, true);
        if (isset($data['file']) && ! $isText) {
            $attributes['file_path'] = $data['file']->store('display-materials', 'local');
            $attributes['mime_type'] = $data['file']->getMimeType();
            $newPath = $attributes['file_path'];
            if (! $newPath) {
                throw new \RuntimeException('Penyimpanan bahan gagal.');
            }
        } elseif ($isText) {
            $attributes['file_path'] = null;
            $attributes['mime_type'] = null;
        }

        try {
            $oldPath = DB::transaction(function () use ($material, $attributes, $type, $newPath, $isText): ?string {
                $current = DisplayMaterial::query()->whereKey($material->id)->lockForUpdate()->firstOrFail();
                if (! $isText && $newPath === null) {
                    $allowed = ['image' => ['image/jpeg', 'image/png', 'image/webp', 'image/gif'], 'video' => ['video/mp4', 'video/webm'], 'pdf' => ['application/pdf']];
                    $detected = $current->file_path && Storage::disk('local')->exists($current->file_path)
                        ? mime_content_type(Storage::disk('local')->path($current->file_path)) : null;
                    if ($current->type !== $type || ! $current->file_path || ! Storage::disk('local')->exists($current->file_path)
                        || ! in_array($detected, $allowed[$type], true)) {
                        throw ValidationException::withMessages(['file' => 'Muat naik fail yang sepadan dengan jenis bahan akhir.']);
                    }
                }
                $old = $current->file_path;
                $current->update($attributes);

                return ($newPath !== null || $isText) ? $old : null;
            });
        } catch (\Throwable $e) {
            if ($newPath) {
                Storage::disk('local')->delete($newPath);
            }
            throw $e;
        }
        if ($oldPath) {
            DB::afterCommit(fn () => Storage::disk('local')->delete($oldPath));
        }

        return back()->with('success', 'Bahan paparan berjaya dikemas kini.');
    }

    /**
     * Global switch: show the rotating media panel on /display (TV) or keep the
     * full-screen queue board. Individual materials keep their own is_active flag.
     */
    public function panel(Request $request): RedirectResponse
    {
        $this->guard($request);
        $enabled = $request->validate(['enabled' => ['required', 'in:0,1']])['enabled'] === '1';
        SystemSetting::set('media_panel_enabled', $enabled ? '1' : '0');

        return back()->with('success', $enabled
            ? 'Panel bahan paparan DIAKTIFKAN. Skrin TV kini memaparkan giliran bersama bahan media.'
            : 'Panel bahan paparan DINYAHAKTIFKAN. Skrin TV kembali ke papan giliran penuh.');
    }

    public function toggle(Request $request, DisplayMaterial $material): RedirectResponse
    {
        $this->guard($request);
        $material->update(['is_active' => ! $material->is_active]);

        return back()->with('success', $material->is_active ? 'Bahan diaktifkan pada paparan TV.' : 'Bahan dinyahaktifkan.');
    }

    public function file(Request $request, DisplayMaterial $material): BinaryFileResponse
    {
        $this->guard($request);
        abort_unless(in_array($material->type, ['image', 'video', 'pdf'], true) && $material->file_path !== null, 404);

        $path = Storage::disk('local')->path($material->file_path);
        abort_unless(is_file($path), 404);

        return response()->file($path, [
            'Content-Type' => $material->mime_type ?: 'application/octet-stream',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function destroy(Request $request, DisplayMaterial $material): RedirectResponse
    {
        $this->guard($request);

        if ($material->file_path !== null) {
            Storage::disk('local')->delete($material->file_path);
        }

        $material->delete();

        return back()->with('success', 'Bahan paparan dipadam.');
    }

    public function reorder(Request $request, DisplayMaterial $material): RedirectResponse
    {
        $this->guard($request);
        $direction = $request->validate(['direction' => ['required', 'in:up,down']])['direction'];

        $adjacent = $direction === 'up'
            ? DisplayMaterial::query()->where('sort_order', '<', $material->sort_order)->orderByDesc('sort_order')->first()
            : DisplayMaterial::query()->where('sort_order', '>', $material->sort_order)->orderBy('sort_order')->first();

        if ($adjacent) {
            $currentOrder = $material->sort_order;
            $material->update(['sort_order' => $adjacent->sort_order]);
            $adjacent->update(['sort_order' => $currentOrder]);
        }

        return back()->with('success', 'Susunan bahan berjaya dikemas kini.');
    }
}
