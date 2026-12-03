<?php

// Test worker: all paths point to an isolated temporary SQLite test database.
$databasePath = realpath($argv[1] ?? '');
if ($databasePath === false || basename($databasePath) !== 'queue.sqlite'
    || ! str_starts_with(basename(dirname($databasePath)), 'qms-concurrency-')
    || strcasecmp(dirname(dirname($databasePath)), realpath(sys_get_temp_dir())) !== 0) {
    throw new RuntimeException('Worker requires an isolated qms-concurrency temporary database.');
}
require dirname(__DIR__, 2).'/vendor/autoload.php';

$app = require dirname(__DIR__, 2).'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
config([
    'database.default' => 'sqlite',
    'database.connections.sqlite.url' => null,
    'database.connections.sqlite.database' => $argv[1],
    'cache.default' => 'array',
]);
Illuminate\Support\Facades\DB::purge('sqlite');
$job = json_decode(file_get_contents($argv[2]), true, 512, JSON_THROW_ON_ERROR);
touch($argv[4]);
$deadline = microtime(true) + 15;
while (! is_file($argv[5])) {
    if (microtime(true) > $deadline) {
        file_put_contents($argv[3], json_encode(['result' => 'error', 'message' => 'Test start barrier timed out']));
        exit(1);
    }
    usleep(10000);
}

try {
    $queues = $app->make(App\Services\QueueService::class);
    if ($job['operation'] === 'create') {
        $ticket = $queues->createTicket('A', 'Lain-lain', $job['visitor_token'], null, $job['checkin_id']);
    } elseif ($job['operation'] === 'next') {
        $ticket = $queues->next('A', $job['user_id'], $job['ticket_id'], $job['expected_status'], $job['expected_version']);
    } else {
        $displayed = App\Models\QueueTicket::query()->findOrFail($job['ticket_id']);
        $ticket = $job['operation'] === 'cancel'
            ? $queues->cancel($displayed, $job['user_id'], $job['expected_status'], $job['expected_version'])
            : $queues->act($displayed, $job['operation'], $job['user_id'], $job['expected_status'], $job['expected_version'], 'A');
    }
    $result = ['result' => 'ok', 'ticket_id' => $ticket->id, 'status' => $ticket->status];
} catch (Illuminate\Validation\ValidationException $e) {
    $result = ['result' => 'rejected', 'errors' => $e->errors()];
} catch (Throwable $e) {
    $result = ['result' => 'error', 'message' => $e->getMessage()];
}
file_put_contents($argv[3].'.tmp', json_encode($result, JSON_THROW_ON_ERROR));
rename($argv[3].'.tmp', $argv[3]);
Illuminate\Support\Facades\DB::disconnect('sqlite');
