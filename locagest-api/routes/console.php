<?php

use Illuminate\Support\Facades\Schedule;

// Traitements automatiques (cahier des charges §6) — en production : cron « * * * * * php artisan schedule:run »
Schedule::command('invoices:generate')->dailyAt('00:30')->withoutOverlapping();
Schedule::command('expenses:recurring')->dailyAt('00:45')->withoutOverlapping();
Schedule::command('invoices:mark-late')->dailyAt('01:00')->withoutOverlapping();
Schedule::command('budgets:check')->dailyAt('07:00')->withoutOverlapping();
Schedule::command('invoices:remind')->dailyAt('08:00')->withoutOverlapping();
Schedule::command('invoices:late-summary')->weeklyOn(1, '08:30')->withoutOverlapping(); // F91 : le lundi
