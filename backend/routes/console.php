<?php

use App\Jobs\SendMonthlyFinanceReportJob;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('finance:send-monthly-report {--email=} {--month=}', function () {
    SendMonthlyFinanceReportJob::dispatch(
        $this->option('email') ?: null,
        $this->option('month') ?: null,
    );
    $this->info('Queued monthly finance report email.');
})->purpose('Queue the monthly finance P&L email report');

Schedule::job(new SendMonthlyFinanceReportJob())->monthlyOn(1, '08:00');
