<?php

namespace DeptOfScrapyardRobotics\Sensors\GPS\Providers;

use DeptOfScrapyardRobotics\Sensors\GPS\Enums\GPSReceiver;
use Voyager\NutsAndBolts\ServiceProvider;

class GPSServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        foreach (GPSReceiver::cases() as $receiver) {
            $this->mergeConfigFrom($this->config($receiver), "circuits.{$receiver->value}");
        }
    }

    public function boot(): void
    {
        $this->publishes(array_combine(
            array_map($this->config(...), GPSReceiver::cases()),
            array_map(fn (GPSReceiver $receiver): string => $this->app->configPath("circuits/{$receiver->value}.php"), GPSReceiver::cases()),
        ), 'gps-config');

        // With the GPIO catalog installed, each receiver is conjurable by slug: app('circuit')->conjure('mtk-gps').
        if ($this->app->isBound('circuit')) {
            $catalog = $this->app->make('circuit');

            foreach (GPSReceiver::cases() as $receiver) {
                $catalog->addCircuit($receiver->value, $receiver->class());
            }
        }
    }

    private function config(GPSReceiver $receiver): string
    {
        return dirname(__DIR__, 2)."/config/{$receiver->value}.php";
    }
}
