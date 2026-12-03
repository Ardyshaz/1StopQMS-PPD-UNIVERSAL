<?php

// Dependency-free SQLite primitive checks, not a replacement for Laravel regressions.
$path = tempnam(sys_get_temp_dir(), 'qms-init-');
if ($path === false) {
    throw new RuntimeException('Could not allocate isolated database.');
}
$first = $second = null;
$check = static function (bool $condition, string $message): void {
    if (! $condition) {
        throw new RuntimeException($message);
    }
};
try {
    $first = new PDO('sqlite:'.$path, null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    $second = new PDO('sqlite:'.$path, null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    foreach ([$first, $second] as $connection) {
        $connection->exec('PRAGMA foreign_keys = ON');
        $connection->exec('PRAGMA busy_timeout = 100');
    }
    $first->exec('CREATE TABLE counters (code TEXT PRIMARY KEY, name TEXT, updated_at TEXT)');
    $first->exec('CREATE TABLE daily_sequences (counter_code TEXT PRIMARY KEY REFERENCES counters(code), last_number INTEGER)');
    $first->exec("INSERT INTO counters VALUES ('A', 'Operational name', '2026-10-08 08:00:00')");
    $first->exec("INSERT INTO daily_sequences VALUES ('A', 75)");

    $first->beginTransaction();
    $first->exec('UPDATE counters SET code = code WHERE 1 = 0');
    $second->beginTransaction();
    $blocked = false;
    try {
        $second->exec("INSERT INTO counters VALUES ('C', 'Concurrent request', NULL)");
    } catch (PDOException $e) {
        $blocked = str_contains($e->getMessage(), 'locked');
    }
    $second->rollBack();
    $check($blocked, 'Zero-row provisioning update did not acquire SQLite writer.');
    $first->commit();
    $check($first->query("SELECT updated_at FROM counters WHERE code = 'A'")->fetchColumn() === '2026-10-08 08:00:00', 'Provisioning lock changed counter metadata.');
    echo "PASS: zero-row update acquires writer and preserves metadata.\n";

    $first->exec("CREATE TEMP TRIGGER fail_sequence BEFORE INSERT ON daily_sequences WHEN NEW.counter_code = 'C' BEGIN SELECT RAISE(ABORT, 'sequence unavailable'); END");
    $first->beginTransaction();
    $first->exec("INSERT INTO counters VALUES ('C', 'New counter', NULL)");
    $failed = false;
    try {
        $first->exec("INSERT INTO daily_sequences VALUES ('C', 0)");
    } catch (PDOException $e) {
        $failed = str_contains($e->getMessage(), 'sequence unavailable');
    }
    $first->rollBack();
    $check($failed && (int) $first->query("SELECT COUNT(*) FROM counters WHERE code = 'C'")->fetchColumn() === 0, 'Counter did not roll back after sequence failure.');
    $first->exec('DROP TRIGGER fail_sequence');
    echo "PASS: counter/sequence writes roll back together on sequence failure.\n";

    $first->beginTransaction();
    $first->exec("INSERT INTO counters VALUES ('C', 'New counter', NULL)");
    $first->exec("INSERT INTO daily_sequences VALUES ('C', 0)");
    $first->commit();
    $check((int) $first->query("SELECT COUNT(*) FROM daily_sequences WHERE counter_code = 'C'")->fetchColumn() === 1, 'Counter C did not receive sequence.');
    $check((int) $first->query("SELECT last_number FROM daily_sequences WHERE counter_code = 'A'")->fetchColumn() === 75, 'Existing numbering changed.');
    echo "PASS: new counter/sequence commits preserve existing numbering.\n";
} finally {
    foreach ([$first, $second] as $connection) {
        if ($connection?->inTransaction()) {
            $connection->rollBack();
        }
    }
    $connection = $first = $second = null;
    foreach ([$path, $path.'-wal', $path.'-shm', $path.'-journal'] as $temporaryFile) {
        if (is_file($temporaryFile)) {
            unlink($temporaryFile);
        }
    }
}
