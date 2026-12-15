<?php

use App\Console\Commands\ReleaseExpiredStockReservationsCommand;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

<<<<<<< HEAD
// Master Part 3 F — Proses reservasi kedaluwarsa.
// Scli: schedule aman (idempotent), interval 30 menit (cara disetujui; aman dijalankan berulang).
Schedule::command(ReleaseExpiredStockReservationsCommand::class)->everyTenMinutes();
=======
// Master Part 3 F — Proses reservasi & pesanan kedaluwarsa secara berkala (idempotent).
Schedule::command(ReleaseExpiredStockReservationsCommand::class)->everyMinute();
>>>>>>> 52750915b22fe8739f5fd4e4bfe566d17d26ab7f
