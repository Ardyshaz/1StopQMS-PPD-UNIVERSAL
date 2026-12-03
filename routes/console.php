<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use App\Services\QueueService;
use App\Services\TtsService;

Artisan::command('tts:prune', function (TtsService $tts): void {
    $this->info('Fail cache audio dibuang: '.$tts->prune());
})->purpose('Buang hanya cache TTS melebihi tujuh hari');

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('queue:roll-business-day', function (QueueService $queues): void {
    $queues->rollBusinessDay();
    $this->info('Giliran belum selesai dibawa ke hari operasi semasa dan diaudit.');
})->purpose('Carry unfinished tickets into the current business day without resetting operational data');
