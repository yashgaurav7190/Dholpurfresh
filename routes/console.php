<?php

use Illuminate\Support\Facades\Schedule;

// The descriptions are the task names on the Queue page.
Schedule::command('vendors:disable-inactive')->dailyAt('01:00')->withoutOverlapping()
    ->description('Disable vendors without recent milk');
Schedule::command('logs:prune')->dailyAt('00:30')
    ->description('Delete old system logs');
