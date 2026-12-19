<?php

use DeptOfScrapyardRobotics\Sensors\GPS\GPS;
use DeptOfScrapyardRobotics\Sensors\GPS\MTKGPS;
use DeptOfScrapyardRobotics\Sensors\GPS\Providers\GPSServiceProvider;
use DeptOfScrapyardRobotics\Sensors\GPS\Tests\Support\ConfigPathVessel;
use GeneralPurposeIO\IntegratedCircuits\CircuitRegistry;
use Voyager\Config\Repository;
use Voyager\NutsAndBolts\ServiceProvider;

it('registers each receiver\'s wiring config under the circuits tree, keeping what the app set', function (): void {
    $app = new ConfigPathVessel;
    $app->registerInstance('config', new Repository(['circuits' => ['gps' => ['default_config' => 'bench']]]));

    (new GPSServiceProvider($app))->register();
    $config = $app->make('config');

    expect($config->get('circuits.gps.default_config'))->toBe('bench')
        ->and($config->get('circuits.mtk-gps.configs.uart.baud'))->toBe(9_600)
        ->and($config->get('circuits.mtk-gps.configs.uart.fix_pin'))->toBe(['enabled' => false, 'driver' => 'none', 'device' => '', 'pin' => 0])
        ->and($config->get('circuits.mtk-gps.configs.uart.sentences'))->toBeNull();
});

it('publishes both configs into config/circuits under the gps-config tag', function (): void {
    $app = new ConfigPathVessel('/app/config');
    $app->registerInstance('config', new Repository);

    $provider = new GPSServiceProvider($app);
    $provider->register();
    $provider->boot();

    $root = dirname(__DIR__, 2).'/config';

    expect(ServiceProvider::pathsToPublish(GPSServiceProvider::class, 'gps-config'))->toBe([
        "{$root}/gps.php" => '/app/config/circuits/gps.php',
        "{$root}/mtk-gps.php" => '/app/config/circuits/mtk-gps.php',
    ]);
});

it('adds both receivers to the circuit catalog when one is bound, and boots without one', function (): void {
    $app = new ConfigPathVessel;
    $app->registerInstance('config', new Repository);
    $app->registerInstance('circuit', $catalog = new CircuitRegistry);
    $bare = new ConfigPathVessel;
    $bare->registerInstance('config', new Repository);

    foreach ([$app, $bare] as $vessel) {
        $provider = new GPSServiceProvider($vessel);
        $provider->register();
        $provider->boot();
    }

    expect($catalog->listCircuits())->toBe(['gps' => GPS::class, 'mtk-gps' => MTKGPS::class])
        ->and($bare->isBound('circuit'))->toBeFalse();
});
