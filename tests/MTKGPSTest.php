<?php

use DeptOfScrapyardRobotics\Sensors\GPS\Enums\GPSReceiver;
use DeptOfScrapyardRobotics\Sensors\GPS\Enums\MTKAckFlag;
use DeptOfScrapyardRobotics\Sensors\GPS\Enums\MTKBaudRate;
use DeptOfScrapyardRobotics\Sensors\GPS\Enums\MTKDatum;
use DeptOfScrapyardRobotics\Sensors\GPS\Enums\MTKDgpsSource;
use DeptOfScrapyardRobotics\Sensors\GPS\Enums\MTKPeriodicType;
use DeptOfScrapyardRobotics\Sensors\GPS\Enums\MTKRestart;
use DeptOfScrapyardRobotics\Sensors\GPS\Enums\MTKSbasMode;
use DeptOfScrapyardRobotics\Sensors\GPS\Enums\SentenceType;
use DeptOfScrapyardRobotics\Sensors\GPS\GPSException;
use DeptOfScrapyardRobotics\Sensors\GPS\GPSTransport;
use DeptOfScrapyardRobotics\Sensors\GPS\MTK\MTKEphemerisExtension;
use DeptOfScrapyardRobotics\Sensors\GPS\MTK\MTKNmeaOutput;
use DeptOfScrapyardRobotics\Sensors\GPS\MTK\MTKPeriodicMode;
use DeptOfScrapyardRobotics\Sensors\GPS\MTKGPS;
use DeptOfScrapyardRobotics\Sensors\GPS\Tests\Support\FakeReceiver;

it('asks for the firmware release at boot', function () {
    [$gps, $receiver] = receiver();
    $release = $gps->release();

    expect($gps->receiver())->toBe(GPSReceiver::MTK)
        ->and($release->release)->toBe('AXN_2.31_3339_13101700')
        ->and($release->build_id)->toBe('5632')
        ->and($release->internal)->toBe(['PA6H', '1.0'])
        ->and($receiver->heard)->toBe(['PMTK605']);
});

it('fails at boot on a receiver of another make, and says to conjure gps', function () {
    expect(fn () => receiver(setup: fn (FakeReceiver $receiver) => $receiver->mtk = false))
        ->toThrow(GPSException::class, "did not answer PMTK605 with PMTK705 in 1000 ms. A receiver that is not MediaTek's has no PMTK: conjure 'gps' for it instead.");
});

it('sends a setting and takes its acknowledgement', function () {
    [$gps, $receiver] = receiver();
    $ack = $gps->ping();
    $gps->setSbas(false);
    $gps->setDgpsSource(MTKDgpsSource::NONE);
    $gps->setSbasMode(MTKSbasMode::TESTING);
    $gps->setDatum(MTKDatum::TOKYO_M);
    $gps->setAic(false);
    $gps->setEasy(false);

    expect($ack->packet)->toBe(0)
        ->and($ack->flag)->toBe(MTKAckFlag::SUCCEEDED)
        ->and([$receiver->sbas, $receiver->dgps, $receiver->sbas_mode, $receiver->datum, $receiver->aic, $receiver->easy])->toBe([false, 0, 0, 1, false, false])
        ->and(array_slice($receiver->heard, 1))->toBe(['PMTK000', 'PMTK313,0', 'PMTK301,0', 'PMTK319,0', 'PMTK330,1', 'PMTK286,0', 'PMTK869,1,0']);
});

it('reads a setting back with its query', function () {
    [$gps, $receiver] = receiver(setup: function (FakeReceiver $receiver): void {
        [$receiver->sbas, $receiver->dgps, $receiver->sbas_mode, $receiver->datum, $receiver->threshold, $receiver->easy] = [false, 1, 0, 2, '0.40', false];
    });

    expect($gps->sbas())->toBeFalse()
        ->and($gps->dgpsSource())->toBe(MTKDgpsSource::RTCM)
        ->and($gps->sbasMode())->toBe(MTKSbasMode::TESTING)
        ->and($gps->datum())->toBe(2)
        ->and($gps->navigationThreshold())->toBe(0.4)
        ->and($gps->easy())->toBeFalse();
});

it('throws with the receiver\'s answer when it refuses a setting', function () {
    [$gps] = receiver(setup: fn (FakeReceiver $receiver) => $receiver->refuse[313] = 2);

    expect(fn () => $gps->setSbas(true))->toThrow(GPSException::class, 'The receiver refused PMTK313,1: the command was valid, but the action failed.');
});

it('throws when a query is refused instead of answered', function () {
    [$gps] = receiver(setup: fn (FakeReceiver $receiver) => $receiver->refuse[430] = 1);

    expect(fn () => $gps->datum())->toThrow(GPSException::class, 'The receiver refused PMTK430: it does not support that command or packet type.');
});

it('changes one sentence of the output and keeps the rest as the receiver had them', function () {
    [$gps, $receiver] = receiver();
    $receiver->output[10] = 1;
    $gps->setOutput($gps->output()->with(SentenceType::GLL, 2)->with(SentenceType::VTG, 0));
    $changed = $receiver->output;
    $gps->restoreDefaultOutput();

    expect($changed)->toBe([2, 1, 0, 1, 1, 1, 0, 0, 0, 0, 1, 0, 0, 0, 0, 0, 0, 0, 0])
        ->and($receiver->output[2])->toBe(1)
        ->and(end($receiver->heard))->toBe('PMTK314,-1');
});

it('reads and writes back an MT3333 output of twenty-two fields, as the Adafruit Ultimate GPS sends it', function () {
    [$gps, $receiver] = receiver(setup: function (FakeReceiver $receiver) {
        $receiver->default_output = [0, 1, 1, 1, 1, 5, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0];
        $receiver->output = $receiver->default_output;
    });
    $output = $gps->output();
    $gps->setOutput($output->with(SentenceType::GLL, 1));

    expect([$output->gll, $output->rmc, $output->vtg, $output->gga, $output->gsa, $output->gsv])->toBe([0, 1, 1, 1, 1, 5])
        ->and($output->extra)->toBe([0, 0, 0])
        ->and($output->fields())->toHaveCount(22)
        ->and($receiver->output)->toBe([1, 1, 1, 1, 1, 5, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0]);
});

it('sets a fix interval the baud rate carries, and refuses one it cannot', function () {
    [$gps, $receiver] = receiver();
    $gps->setFixInterval(500);

    expect($receiver->interval_ms)->toBe(500)
        ->and(fn () => $gps->setFixInterval(100))->toThrow(GPSException::class, 'A fix every 100 ms sends')
        ->and(fn () => $gps->setFixInterval(50))->toThrow(GPSException::class, 'The fix interval takes 100 to 10000; got 50.');
});

it('measures the epoch again after the output changes before judging an interval', function () {
    [$gps, $receiver] = receiver();
    $gps->setOutput(MTKNmeaOutput::only('RMC'));
    $gps->setFixInterval(100);

    expect($receiver->interval_ms)->toBe(100)
        ->and($gps->latest()->sentences)->toBe(['GPRMC']);
});

it('changes baud rate, and the port follows', function () {
    [$gps, $receiver, $ports] = receiver();
    $gps->setBaudRate(MTKBaudRate::BAUD_115200);
    $fix = $gps->measure();

    expect($receiver->baud)->toBe(115_200)
        ->and($gps->transport()->baud())->toBe(115_200)
        ->and(end($ports->opened))->toBe(['serial0', 115_200])
        ->and($fix->hasFix())->toBeTrue();
});

it('puts the port back when the receiver is not heard at the new rate', function () {
    [$gps, $receiver] = receiver(setup: fn (FakeReceiver $receiver) => $receiver->refuse[251] = 1);

    expect(fn () => $gps->setBaudRate(MTKBaudRate::BAUD_38400))->toThrow(GPSException::class, 'was told to talk at 38400 baud, but was not heard there; the port is back at 9600.')
        ->and($gps->transport()->baud())->toBe(9_600)
        ->and($gps->measure()->hasFix())->toBeTrue();
});

it('sleeps, follows the receiver back to its default rate, and wakes it', function () {
    [$gps, $receiver] = receiver();
    $gps->setBaudRate(MTKBaudRate::BAUD_57600);
    $gps->standby();
    $asleep = $receiver->standby;
    $baud = $gps->transport()->baud();
    $gps->wake();

    expect($asleep)->toBeTrue()
        ->and($baud)->toBe(9_600)
        ->and($receiver->standby)->toBeFalse()
        ->and($gps->measure()->hasFix())->toBeTrue();
});

it('restarts and waits for the receiver to say it is up', function () {
    [$gps, $receiver] = receiver();
    $gps->restart(MTKRestart::WARM);

    expect(end($receiver->heard))->toBe('PMTK102')
        ->and($gps->measure()->hasFix())->toBeTrue();
});

it('follows a full cold start back to the default rate', function () {
    [$gps, $receiver] = receiver();
    $gps->setBaudRate(MTKBaudRate::BAUD_19200);
    $gps->restart(MTKRestart::FULL_COLD);

    expect($receiver->baud)->toBe(9_600)
        ->and($gps->transport()->baud())->toBe(9_600)
        ->and($gps->measure()->hasFix())->toBeTrue();
});

it('sends PMTK397 for the navigation threshold to a receiver that does not know 386', function () {
    [$gps, $receiver] = receiver(setup: fn (FakeReceiver $receiver) => $receiver->knows_386 = false);
    $gps->setNavigationThreshold(0.6);

    expect($receiver->threshold)->toBe('0.60')
        ->and(array_slice($receiver->heard, -2))->toBe(['PMTK386,0.6', 'PMTK397,0.6'])
        ->and(fn () => $gps->setNavigationThreshold(0.5))->toThrow(GPSException::class, 'The navigation threshold takes one of 0, 0.2, 0.4, 0.6, 0.8, 1, 1.5, 2; got 0.5.');
});

it('sends the periodic and ephemeris settings as single values, checked before they go', function () {
    [$gps, $receiver] = receiver();
    $gps->setEphemerisExtension(new MTKEphemerisExtension(1, 25, 180_000, 60_000));
    $gps->setPeriodicMode(new MTKPeriodicMode(MTKPeriodicType::PERIODIC_STANDBY, 3_000, 12_000, 18_000, 72_000));
    $gps->setPeriodicMode(MTKPeriodicMode::normal());

    expect(array_slice($receiver->heard, -3))->toBe(['PMTK223,1,25,180000,60000', 'PMTK225,2,3000,12000,18000,72000', 'PMTK225,0'])
        ->and(fn () => new MTKPeriodicMode(MTKPeriodicType::PERIODIC_BACKUP, 3_000, 12_000, 2_000, 72_000))->toThrow(GPSException::class, 'needs a second run time longer than the first')
        ->and(fn () => new MTKEphemerisExtension(snr_db: 31))->toThrow(GPSException::class, 'PMTK223 snr_db takes 25 to 30; got 31.');
});

it('completes the epochs that arrive while a command waits for its answer', function () {
    [$gps, $receiver] = receiver();
    $gps->poll();
    $receiver->streaming = false;
    $receiver->epoch();
    $receiver->epoch();
    $gps->ping();

    expect($gps->poll())->not->toBeEmpty();
});

it('sets what boot was given: the sentences, then the fix interval', function () {
    $bench = fakeBench();
    $bench['uart']->connectTo('serial0')->baud(9_600)->register();
    $transport = new GPSTransport($bench['uart']->device('serial0'), 9_600);
    new MTKGPS($transport, boot_now: true, boot_fix_interval_ms: 200, boot_output: MTKNmeaOutput::only('GGA', 'RMC'));

    expect($bench['receiver']->heard)->toBe(['PMTK605', 'PMTK314,0,1,0,1,0,0,0,0,0,0,0,0,0,0,0,0,0,0,0', 'PMTK220,200'])
        ->and($bench['receiver']->interval_ms)->toBe(200);
});

it('cannot change the baud rate of a port it was handed rather than conjured', function () {
    $bench = fakeBench();
    $bench['uart']->connectTo('serial0')->baud(9_600)->register();
    $gps = new MTKGPS(new GPSTransport($bench['uart']->device('serial0'), 9_600), boot_now: true);

    expect(fn () => $gps->setBaudRate(MTKBaudRate::BAUD_38400))->toThrow(GPSException::class, 'cannot be opened again at a new baud rate');
});
