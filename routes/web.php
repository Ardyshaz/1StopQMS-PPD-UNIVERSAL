<?php

use App\Http\Controllers\AdminController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\CounterController;
use App\Http\Controllers\DisplayController;
use App\Http\Controllers\DisplayMaterialController;
use App\Http\Controllers\FeedbackController;
use App\Http\Controllers\FeedbackManagementController;
use App\Http\Controllers\KioskConnectorController;
use App\Http\Controllers\StaffAccessController;
use App\Http\Controllers\VisitorController;
use Illuminate\Support\Facades\Route;

Route::get('/', [VisitorController::class, 'home'])->name('home');
Route::get('/checkin/{token}', [VisitorController::class, 'checkin'])->middleware('throttle:checkin')->name('checkin.show');
Route::post('/checkin/{token}/ticket', [VisitorController::class, 'create'])->middleware('throttle:ticket-create')->name('checkin.create');
Route::get('/queue/{token}/state', [VisitorController::class, 'state'])->name('queue.state');
Route::post('/queue/{token}/nilai', [FeedbackController::class, 'storeForTicket'])->middleware('throttle:12,1')->name('queue.feedback');
Route::get('/queue/{token}', [VisitorController::class, 'status'])->name('queue.status');
Route::get('/nilai/{counter?}', [FeedbackController::class, 'show'])->name('feedback.show');
Route::post('/nilai', [FeedbackController::class, 'storePublic'])->middleware('throttle:4,10')->name('feedback.store');
Route::get('/display', [DisplayController::class, 'page'])->name('display');
Route::get('/display/state', [DisplayController::class, 'state'])->name('display.state');
Route::get('/display/calls', [DisplayController::class, 'calls'])->name('display.calls');
Route::get('/display/media', [DisplayController::class, 'media'])->name('display.media');
Route::get('/display/media/{material}/file', [DisplayController::class, 'mediaFile'])->name('display.media.file');
Route::get('/display/custom-audio', [DisplayController::class, 'customAudioFile'])->name('display.custom-audio');
Route::get('/display/voice', [DisplayController::class, 'voice'])->middleware('throttle:display-voice')->name('display.voice');
Route::get('/display/voice/{hash}.mp3', [DisplayController::class, 'voiceFile'])->name('display.voice.file');

Route::prefix('/api/kiosk')->middleware(['kiosk.connector', 'throttle:60,1'])->group(function (): void {
    Route::get('/counters', [KioskConnectorController::class, 'counters'])->name('kiosk.counters');
    Route::post('/tickets', [KioskConnectorController::class, 'issue'])->name('kiosk.tickets.issue');
    Route::get('/tickets/{ticket}', [KioskConnectorController::class, 'show'])->name('kiosk.tickets.show');
    Route::post('/tickets/{ticket}/print-result', [KioskConnectorController::class, 'printResult'])->name('kiosk.tickets.print-result');
});

Route::middleware(['auth', 'workspace.active'])->group(function (): void {
    Route::post('/display/voice/text', [DisplayController::class, 'voiceText'])->middleware('throttle:display-voice')->name('display.voice.text');
});

Route::middleware('guest')->group(function (): void {
    Route::get('/login', [AuthController::class, 'show'])->name('login');
    Route::post('/login', [AuthController::class, 'redirectToGoogle'])->middleware('throttle:google-login')->name('login.submit');
    Route::get('/auth/google/callback', [AuthController::class, 'callback'])->middleware('throttle:google-login')->name('login.google.callback');
});
Route::post('/logout', [AuthController::class, 'logout'])->middleware('auth')->name('logout');

Route::middleware(['auth', 'workspace.active'])->group(function (): void {
    Route::get('/kaunter/{counter}', [CounterController::class, 'show'])->name('kaunter.show');
    Route::get('/kaunter/{counter}/keadaan', [CounterController::class, 'state'])->name('kaunter.state');
    Route::post('/kaunter/{counter}/panggil', [CounterController::class, 'next'])->name('kaunter.next');
    Route::post('/kaunter/{counter}/selesai-panggil', [CounterController::class, 'completeAndNext'])->name('kaunter.complete-next');
    Route::post('/kaunter/{counter}/pindah', [CounterController::class, 'transfer'])->name('kaunter.transfer');
    Route::post('/kaunter/{counter}/panggil-langkau', [CounterController::class, 'recallSkipped'])->name('kaunter.recall-skipped');
    Route::post('/kaunter/{counter}/kosongkan-menunggu', [CounterController::class, 'clearWaiting'])->name('kaunter.clear-waiting');
    Route::post('/kaunter/{counter}/tindakan/{action}', [CounterController::class, 'action'])->where('action', 'recall|serving|complete|skip')->name('kaunter.action');
    Route::post('/kaunter/{counter}/status', [CounterController::class, 'status'])->name('kaunter.status');
    Route::get('/laporan', [AdminController::class, 'staffReports'])->name('staff.reports');
    Route::get('/laporan/analytics', [AdminController::class, 'staffAnalytics'])->name('staff.reports.analytics');
    Route::get('/laporan/analytics/export', [AdminController::class, 'staffExportAnalyticsCsv'])->name('staff.reports.analytics.export');
    Route::get('/laporan/pdf', [AdminController::class, 'staffReportPdf'])->name('staff.reports.pdf');
    Route::get('/laporan/export', [AdminController::class, 'staffExportHistory'])->name('staff.reports.export');
    Route::get('/penilaian', [FeedbackManagementController::class, 'index'])->name('feedback.dashboard');
    Route::get('/penilaian/export', [FeedbackManagementController::class, 'exportCsv'])->name('feedback.export');
    Route::get('/penilaian/pdf', [FeedbackManagementController::class, 'reportPdf'])->name('feedback.pdf');
    Route::patch('/penilaian/{feedback}/review', [FeedbackManagementController::class, 'updateReview'])->name('feedback.review');
    Route::patch('/penilaian/{feedback}/archive', [FeedbackManagementController::class, 'toggleArchive'])->name('feedback.archive');
    Route::post('/penilaian/settings', [FeedbackManagementController::class, 'updateSettings'])->name('feedback.settings');

    // Retain the former English portal URLs for bookmarked staff devices while
    // making all newly rendered links use the Malay route names above.
    Route::get('/counter/{counter}/state', fn (string $counter) => redirect()->route('kaunter.state', $counter, 302));
    Route::get('/counter/{counter}', fn (string $counter) => redirect()->route('kaunter.show', $counter, 301));
    Route::post('/counter/{counter}/next', [CounterController::class, 'next']);
    Route::post('/counter/{counter}/action/{action}', [CounterController::class, 'action'])->where('action', 'recall|serving|complete|skip');
    Route::post('/counter/{counter}/status', [CounterController::class, 'status']);
    Route::get('/admin', [AdminController::class, 'index'])->name('admin');
    Route::get('/admin/stats', [AdminController::class, 'stats'])->name('admin.stats');
    Route::get('/admin/analytics', [AdminController::class, 'analytics'])->name('admin.analytics');
    Route::get('/admin/analytics/export', [AdminController::class, 'exportAnalyticsCsv'])->name('admin.analytics.export');
    Route::get('/admin/report/pdf', [AdminController::class, 'reportPdf'])->name('admin.report.pdf');
    Route::get('/admin/history/export', [AdminController::class, 'exportHistory'])->name('admin.history.export');
    Route::get('/admin/qr-poster', [AdminController::class, 'qrPoster'])->name('admin.qr.poster');
    Route::get('/admin/feedback-qr-poster/{counter?}', [FeedbackController::class, 'poster'])->name('admin.feedback.poster');
    Route::post('/admin/checkin-token', [AdminController::class, 'rotateToken'])->name('admin.token');
    Route::post('/admin/display-materials', [DisplayMaterialController::class, 'store'])->name('admin.display-materials.store');
    Route::post('/admin/display-media-panel', [DisplayMaterialController::class, 'panel'])->name('admin.display-materials.panel');
    Route::get('/admin/display-materials/{material}/file', [DisplayMaterialController::class, 'file'])->name('admin.display-materials.file');
    Route::put('/admin/display-materials/{material}', [DisplayMaterialController::class, 'update'])->name('admin.display-materials.update');
    Route::patch('/admin/display-materials/{material}/toggle', [DisplayMaterialController::class, 'toggle'])->name('admin.display-materials.toggle');
    Route::delete('/admin/display-materials/{material}', [DisplayMaterialController::class, 'destroy'])->name('admin.display-materials.destroy');
    Route::post('/admin/ticket', [AdminController::class, 'createTicket'])->name('admin.ticket');
    Route::post('/admin/ticket/{ticket}/cancel', [AdminController::class, 'cancelTicket'])->name('admin.ticket.cancel');
    Route::post('/admin/ticket/{ticket}/skip', [AdminController::class, 'skipTicket'])->name('admin.ticket.skip');
    Route::post('/admin/tickets/bulk-cancel', [AdminController::class, 'bulkCancelTickets'])->name('admin.tickets.bulk-cancel');
    Route::post('/admin/display-settings', [AdminController::class, 'updateDisplaySettings'])->name('admin.display.settings');
    Route::post('/admin/display-flash', [AdminController::class, 'updateFlashAnnouncement'])->name('admin.display.flash');
    Route::post('/admin/display-recall', [AdminController::class, 'recallLatest'])->name('admin.display.recall');
    Route::post('/admin/display-materials/{material}/order', [DisplayMaterialController::class, 'reorder'])->name('admin.display-materials.reorder');
    Route::post('/admin/display-audio-upload', [AdminController::class, 'uploadCustomAudio'])->name('admin.display.audio.upload');
    Route::post('/admin/display-audio-delete', [AdminController::class, 'deleteCustomAudio'])->name('admin.display.audio.delete');
    Route::post('/admin/counters/{counter}', [AdminController::class, 'updateCounter'])->name('admin.counters.update');
    Route::post('/admin/counters/{counter}/status', [AdminController::class, 'updateCounterStatus'])->name('admin.counters.status');
    Route::post('/admin/counters', [AdminController::class, 'storeCounter'])->name('admin.counters.store');
    Route::get('/admin/staff', [StaffAccessController::class, 'index'])->name('admin.staff.index');
    Route::post('/admin/staff', [StaffAccessController::class, 'store'])->name('admin.staff.store');
    Route::put('/admin/staff/{user}', [StaffAccessController::class, 'update'])->name('admin.staff.update');
});
