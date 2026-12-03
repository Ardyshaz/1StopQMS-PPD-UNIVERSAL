<?php

// Dependency-free check of the SQLite locking primitive used by QueueService.
// This does not replace Laravel feature or multi-process service tests.
if (! extension_loaded('pdo_sqlite')) {
    fwrite(STDERR, "BLOCKED: pdo_sqlite unavailable\n");
    exit(2);
}
$path = tempnam(sys_get_temp_dir(), 'qms-lock-check-');
if ($path === false) throw new RuntimeException('Cannot create isolated test database');

try {
    $first = new PDO('sqlite:'.$path, null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    $second = new PDO('sqlite:'.$path, null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    $first->exec('CREATE TABLE counters (code TEXT PRIMARY KEY, status TEXT, updated_at TEXT)');
    $first->exec("INSERT INTO counters VALUES ('A', 'OPEN', 'unchanged')");
    $second->exec('PRAGMA busy_timeout = 50');
    $first->beginTransaction();
    $first->exec("UPDATE counters SET code = 'A' WHERE code = 'A'");
    $first->exec("UPDATE counters SET status = 'CLOSED' WHERE code = 'A'");
    $second->beginTransaction();
    $blocked = false;
    try {
        $second->exec("UPDATE counters SET code = 'A' WHERE code = 'A'");
    } catch (PDOException $e) {
        if (($e->errorInfo[1] ?? null) !== 5) throw $e;
        $blocked = true;
    }
    if (! $blocked) throw new RuntimeException('Concurrent writer did not block before reading state');
    $second->rollBack();
    $first->commit();
    $second->beginTransaction();
    $second->exec("UPDATE counters SET code = 'A' WHERE code = 'A'");
    $row = $second->query("SELECT status, updated_at FROM counters WHERE code = 'A'")->fetch(PDO::FETCH_ASSOC);
    if ($row !== ['status' => 'CLOSED', 'updated_at' => 'unchanged']) {
        throw new RuntimeException('Retry did not read the committed state or no-op changed timestamps');
    }
    $second->commit();
    fwrite(STDOUT, "PASS: SQLite no-op write serializes writers; retry sees committed availability; timestamps preserved\n");
} finally {
    if (isset($first) && $first->inTransaction()) $first->rollBack();
    if (isset($second) && $second->inTransaction()) $second->rollBack();
    $first = $second = null;
    foreach ([$path, $path.'-journal', $path.'-wal', $path.'-shm'] as $temporaryFile) {
        if (is_file($temporaryFile)) unlink($temporaryFile);
    }
}
