<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

use App\Services\ChampionshipService;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

#Schedule::call(function() {
#    \Log::info("Mise à jour des championnats");
#    $srv = app(ChampionshipService::class);
#    $srv->refreshAll();    
#})->twiceDaily(10, 18);

if (config('app.demo')) {
Schedule::command('migrate:fresh --seed --force')
    ->dailyAt('03:00')
    ->timezone('Europe/Paris')
    ->when(fn () => config('app.demo'))
    ->withoutOverlapping();
}
