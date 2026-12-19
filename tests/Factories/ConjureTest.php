<?php

use DeptOfScrapyardRobotics\Sensors\GPS\GPS;
use DeptOfScrapyardRobotics\Sensors\GPS\MTKGPS;
use DeptOfScrapyardRobotics\Sensors\GPS\Providers\GPSServiceProvider;
use DeptOfScrapyardRobotics\Sensors\GPS\Tests\Support\FakeReceiver;
use GeneralPurposeIO\Contracts\Digital\LineBias;

/** The bench with the provider's config merged under the app's own, as an app boots it. */
function conjureBench(array $circuits, ?FakeReceiver $receiver = null): array
{
    $bench = fakeBench(['circuits' => $circuits], $receiver);
    $provider = new GPSServiceProvider($bench['app']);
    $provider->register();
    $provider->boot();

    return $bench;
}

$wired = fn (array $more = []): array => ['configs' => ['uart' => ['driver' => 'fake', 'device' => 'serial0', 'baud' => 9_600, ...$more]]];

it('conjures a booted MediaTek receiver from config alone, with what boot sets', function () use ($wired) {
    $bench = conjureBench(['mtk-gps' => $wired(['fix_interval_ms' => 1_000, 'sentences' => ['RMC', 'GGA', 'GSA']])]);
    $gps = $bench['app']->make('circuit')->conjure('mtk-gps');

    expect($gps)->toBeInstanceOf(MTKGPS::class)
        ->and($gps->hasBooted())->toBeTrue()
        ->and($gps->transport()->baud())->toBe(9_600)
        ->and($gps->default_baud)->toBe(9_600)
        ->and($bench['receiver']->heard)->toBe(['PMTK605', 'PMTK314,0,1,0,1,1,0,0,0,0,0,0,0,0,0,0,0,0,0,0', 'PMTK220,1000'])
        ->and($bench['uart']->opened)->toBe([['serial0', 9_600]]);
});

it('conjures any NMEA receiver as gps, and sends it nothing', function () use ($wired) {
    $bench = conjureBench(['gps' => $wired()], tap(new FakeReceiver, fn (FakeReceiver $receiver) => $receiver->mtk = false));
    $gps = $bench['app']->make('circuit')->conjure('gps');

    expect($gps)->toBeInstanceOf(GPS::class)
        ->and($gps)->not->toBeInstanceOf(MTKGPS::class)
        ->and($gps->measure()->hasFix())->toBeTrue()
        ->and($bench['receiver']->heard)->toBe([]);
});

it('shares a port the app opened, at the rate it was opened at, and can still reopen it', function () use ($wired) {
    $receiver = tap(new FakeReceiver, fn (FakeReceiver $receiver) => [$receiver->baud, $receiver->default_baud] = [38_400, 9_600]);
    $bench = conjureBench(['mtk-gps' => $wired()], $receiver);
    $bench['uart']->connectTo('serial0')->baud(38_400)->register();
    $gps = $bench['app']->make('circuit')->conjure('mtk-gps');
    $gps->restoreDefaultBaudRate();

    expect($bench['uart']->opened)->toBe([['serial0', 38_400], ['serial0', 9_600]])
        ->and($gps->transport()->baud())->toBe(9_600);
});

it('wires the fix pin with no bias, only when enabled', function () use ($wired) {
    $bench = conjureBench(['gps' => $wired(['fix_pin' => ['enabled' => true, 'driver' => 'fake', 'device' => 'gpiochip0', 'pin' => 16]])]);
    $gps = $bench['app']->make('circuit')->conjure('gps');

    expect($gps->fixPin())->toBe($bench['digital']->inputs['gpiochip0:16'])
        ->and($bench['digital']->biases['gpiochip0:16'])->toBe(LineBias::AS_IS)
        ->and(conjureBench(['gps' => $wired()])['app']->make('circuit')->conjure('gps')->fixPin())->toBeNull();
});
