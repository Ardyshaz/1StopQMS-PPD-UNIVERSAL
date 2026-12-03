<?php

namespace App\Services;

use Dotenv\Dotenv;
use Illuminate\Support\Facades\File;
use RuntimeException;
use SQLite3;

class BackupService
{
    private const ITERATIONS = 600000;

    private function newDirectory(string $path): string
    {
        $parent = realpath(dirname($path));
        if ($parent === false || file_exists($path) || is_link($path) || in_array(basename($path), ['.', '..', ''], true)) {
            throw new RuntimeException('Gunakan folder baharu dalam direktori induk yang wujud. Tiada fail sedia ada akan ditulis ganti.');
        }

        return $parent.DIRECTORY_SEPARATOR.basename($path);
    }

    private function contained(string $path, string $parent): bool
    {
        $path = strtolower(str_replace('\\', '/', $path));
        $parent = rtrim(strtolower(str_replace('\\', '/', $parent)), '/');

        return $path === $parent || str_starts_with($path, $parent.'/');
    }

    private function safeName(string $name): bool
    {
        return ! str_contains($name, '\\') && ! str_contains($name, ':') && ! str_contains($name, "\0")
            && ! str_starts_with($name, '/') && ! preg_match('#(^|/)\.\.?(/|$)#', $name)
            && (bool) preg_match('#^(database/database\.sqlite|storage/app/private/.+)$#', $name);
    }

    private function write(string $path, string $content): void
    {
        File::ensureDirectoryExists(dirname($path), 0700);
        if (file_put_contents($path, $content, LOCK_EX) !== strlen($content)) {
            throw new RuntimeException('Fail backup/restore tidak dapat ditulis. Semak ruang dan kebenaran storan.');
        }
    }

    public function backup(string $database, string $mediaRoot, string $envPath, string $output, #[\SensitiveParameter] string $password, array $credentials = []): string
    {
        if (strlen($password) < 16 || ! is_file($database) || ! is_file($envPath) || ! is_dir($mediaRoot)) {
            throw new RuntimeException('Backup memerlukan database, konfigurasi, storan dan frasa laluan sekurang-kurangnya 16 aksara.');
        }
        $environment = file_get_contents($envPath);
        if (empty(Dotenv::parse($environment)['APP_KEY'])) {
            throw new RuntimeException('APP_KEY asal mesti tersedia dalam konfigurasi backup.');
        }
        $output = $this->newDirectory($output);
        foreach ([public_path(), $mediaRoot] as $forbidden) {
            if ($this->contained($output, realpath($forbidden) ?: $forbidden)) {
                throw new RuntimeException('Backup tidak boleh disimpan dalam public atau direktori media sumber.');
            }
        }
        File::makeDirectory($output, 0700);
        $source = $destination = null;
        try {
            File::ensureDirectoryExists($output.'/database', 0700);
            $source = new SQLite3($database, SQLITE3_OPEN_READONLY);
            $source->enableExceptions(true);
            $source->busyTimeout(5000);
            $destination = new SQLite3($output.'/database/database.sqlite');
            if (! $source->backup($destination) || $destination->querySingle('PRAGMA integrity_check') !== 'ok') {
                throw new RuntimeException('Snapshot SQLite tidak lengkap atau tidak sihat.');
            }
            $source->close();
            $source = null;
            $destination->close();
            $destination = null;
            $files = ['database/database.sqlite' => hash_file('sha256', $output.'/database/database.sqlite')];
            $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($mediaRoot, \FilesystemIterator::SKIP_DOTS));
            foreach ($iterator as $file) {
                if ($file->isLink()) {
                    throw new RuntimeException('Symlink tidak dibenarkan dalam backup media.');
                }
                if (! $file->isFile()) {
                    continue;
                }
                $name = 'storage/app/private/'.str_replace('\\', '/', substr($file->getPathname(), strlen(rtrim($mediaRoot, '/\\')) + 1));
                if (! $this->safeName($name)) {
                    throw new RuntimeException('Nama media tidak selamat.');
                }
                File::ensureDirectoryExists(dirname($output.'/'.$name), 0700);
                if (! copy($file->getPathname(), $output.'/'.$name)) {
                    throw new RuntimeException('Salinan media gagal.');
                }
                $files[$name] = hash_file('sha256', $output.'/'.$name);
            }
            $secretFiles = [];
            foreach ($credentials as $path) {
                if (! is_file($path) || is_link($path)) {
                    throw new RuntimeException('Fail credential yang dikonfigurasi tidak dapat disandarkan.');
                }
                $secretFiles[] = base64_encode(file_get_contents($path));
            }
            $manifest = ['format' => 1, 'created_at' => now()->toIso8601String(), 'files' => $files];
            $payload = json_encode(['manifest' => $manifest, 'env' => base64_encode($environment), 'credentials' => $secretFiles], JSON_THROW_ON_ERROR);
            $salt = random_bytes(16);
            $iv = random_bytes(12);
            $key = hash_pbkdf2('sha256', $password, $salt, self::ITERATIONS, 32, true);
            $cipher = openssl_encrypt($payload, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $iv, $tag, 'QMS-BACKUP-1', 16);
            if ($cipher === false) {
                throw new RuntimeException('Enkripsi backup gagal.');
            }
            $this->write($output.'/configuration.enc', 'QMS1'.$salt.$iv.$tag.$cipher);
            $this->write($output.'/manifest.json', json_encode($manifest, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR));

            return $output;
        } catch (\Throwable $e) {
            $source?->close();
            $destination?->close();
            // Only this freshly created, verified bundle is removed on failure.
            File::deleteDirectory($output);
            throw $e;
        }
    }

    public function restore(string $bundle, string $target, #[\SensitiveParameter] string $password): string
    {
        $bundle = realpath($bundle) ?: throw new RuntimeException('Folder backup tidak wujud.');
        $target = $this->newDirectory($target);
        $operational = realpath(base_path());
        if ($this->contained($target, $operational) || $this->contained($operational, $target)
            || $this->contained($target, $bundle) || $this->contained($bundle, $target)) {
            throw new RuntimeException('Restore mesti ke folder berasingan daripada aplikasi operasi dan backup.');
        }
        $encrypted = file_get_contents($bundle.'/configuration.enc');
        if (strlen($encrypted) < 49 || substr($encrypted, 0, 4) !== 'QMS1') {
            throw new RuntimeException('Format backup tidak sah.');
        }
        $key = hash_pbkdf2('sha256', $password, substr($encrypted, 4, 16), self::ITERATIONS, 32, true);
        $plain = openssl_decrypt(substr($encrypted, 48), 'aes-256-gcm', $key, OPENSSL_RAW_DATA,
            substr($encrypted, 20, 12), substr($encrypted, 32, 16), 'QMS-BACKUP-1');
        if ($plain === false) {
            throw new RuntimeException('Frasa laluan salah atau backup rosak.');
        }
        $config = json_decode($plain, true, 512, JSON_THROW_ON_ERROR);
        $manifest = $config['manifest'];
        if (($manifest['format'] ?? null) !== 1 || empty($manifest['files']['database/database.sqlite'])) {
            throw new RuntimeException('Manifest backup tidak sah.');
        }
        foreach ($manifest['files'] as $name => $hash) {
            $source = realpath($bundle.'/'.$name);
            if (! $this->safeName($name) || $source === false || ! $this->contained($source, $bundle) || is_link($bundle.'/'.$name)
                || ! is_file($source) || ! hash_equals($hash, hash_file('sha256', $source))) {
                throw new RuntimeException('Pengesahan integriti fail backup gagal.');
            }
        }
        $env = base64_decode($config['env'], true);
        if ($env === false) {
            throw new RuntimeException('Konfigurasi backup tidak sah.');
        }
        $this->setEnv($env, 'DB_DATABASE', str_replace('\\', '/', $target).'/database/database.sqlite');
        $this->setEnv($env, 'DB_URL', '');
        $this->setEnv($env, 'DB_CONNECTION', 'sqlite');
        $this->setEnv($env, 'APP_ENV', 'local');
        $this->setEnv($env, 'APP_DEBUG', 'false');
        if (! empty($config['credentials'])) {
            $this->setEnv($env, 'GOOGLE_APPLICATION_CREDENTIALS', str_replace('\\', '/', $target).'/storage/keys/recovery-0.json');
        }
        File::makeDirectory($target, 0700);
        try {
            foreach ($manifest['files'] as $name => $hash) {
                File::ensureDirectoryExists(dirname($target.'/'.$name), 0700);
                if (! copy($bundle.'/'.$name, $target.'/'.$name)) {
                    throw new RuntimeException('Restore fail gagal.');
                }
            }
            File::ensureDirectoryExists($target.'/storage/app/private', 0700);
            $this->write($target.'/.env', $env);
            foreach ($config['credentials'] as $i => $content) {
                $decoded = base64_decode($content, true);
                if ($decoded === false) {
                    throw new RuntimeException('Credential backup rosak.');
                }
                $this->write($target.'/storage/keys/recovery-'.$i.'.json', $decoded);
            }

            return $target;
        } catch (\Throwable $e) {
            File::deleteDirectory($target);
            throw $e;
        }
    }

    private function setEnv(string &$env, string $key, string $value): void
    {
        $line = $key.'="'.str_replace(['\\', '"', '$', "\n", "\r"], ['\\\\', '\\"', '\\$', '', ''], $value).'"';
        $pattern = '/^'.preg_quote($key, '/').'=.*$/m';
        $env = preg_match($pattern, $env) ? preg_replace_callback($pattern, fn () => $line, $env) : rtrim($env)."\n".$line."\n";
    }
}
