<?php

use Illuminate\Support\Facades\Schedule;

Schedule::command('koperasi:cadangkan')->dailyAt(config('koperasi.cadangan.jam'))->withoutOverlapping();
Schedule::command('koperasi:periksa')->dailyAt('05:00')->withoutOverlapping();
