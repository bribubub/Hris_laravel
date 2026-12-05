<?php

use App\Services\Attendance\AttendanceService;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('attendance:flag-missing-clockout', function (AttendanceService $attendanceService) {
    $count = $attendanceService->flagMissingClockOuts();
    $this->info("Flagged {$count} overdue attendance session(s) as MISSING_CLOCK_OUT.");
})->purpose('Automatically flag overdue open attendance sessions missing clock-out and notify employees');

Schedule::command('attendance:flag-missing-clockout')->hourly();
