<?php

use DeptOfScrapyardRobotics\Sensors\GPS\Enums\GPSReceiver;
use DeptOfScrapyardRobotics\Sensors\GPS\GPS;
use DeptOfScrapyardRobotics\Sensors\GPS\GPSException;
use DeptOfScrapyardRobotics\Sensors\GPS\NmeaSentence;
use DeptOfScrapyardRobotics\Sensors\GPS\Tests\Support\FakeReceiver;

it('boots once it hears a good sentence, and measures the next epoch to complete', function () {
    [$gps, $receiver] = receiver(GPS::class);
    $sent = $receiver->epochs;
    $fix = $gps->measure();

    expect($gps->hasBooted())->toBeTrue()
        ->and($gps->receiver())->toBe(GPSReceiver::NMEA)
        ->and($fix->hasFix())->toBeTrue()
        ->and($fix->satellites_used)->toBe(7)
        ->and($receiver->epochs)->toBeGreaterThan($sent)
        ->and($gps->latest())->toBe($fix);
});

it('says when a receiver sends nothing at all', function () {
    expect(fn () => receiver(GPS::class, fn (FakeReceiver $receiver) => $receiver->powered = false))
        ->toThrow(GPSException::class, 'sent nothing in 3000 ms at 9600 baud');
});

it('says when a receiver talks at another baud rate than the port', function () {
    expect(fn () => receiver(GPS::class, fn (FakeReceiver $receiver) => [$receiver->default_baud, $receiver->baud] = [9_600, 115_200]))
        ->toThrow(GPSException::class, 'but no sentence with a good checksum. Is the baud rate right?');
});

it('measures a fresh epoch, not one that waited in the port', function () {
    [$gps, $receiver] = receiver(GPS::class);
    $receiver->streaming = false;
    $receiver->epoch();
    $receiver->epoch();
    $receiver->streaming = true;

    $fix = $gps->measure();

    expect($fix->time->format())->toBe(sprintf('12:00:%06.3f', $receiver->epochs - 1));
});

it('keeps completed epochs for poll(), which measure() leaves there', function () {
    [$gps] = receiver(GPS::class);
    $gps->poll();
    $measured = $gps->measure();
    $polled = $gps->poll();

    expect($polled)->not->toBeEmpty()
        ->and(end($polled))->toBe($measured)
        ->and($gps->poll())->toBe([]);
});

it('waits for the first epoch with a position', function () {
    [$gps, $receiver] = receiver(GPS::class, fn (FakeReceiver $receiver) => $receiver->fix_after = 6);
    $searching = $gps->measure();
    $fix = $gps->awaitFix(2_000);

    expect($searching->hasFix())->toBeFalse()
        ->and($fix->hasFix())->toBeTrue()
        ->and($receiver->epochs)->toBeGreaterThanOrEqual(7);
});

it('gives up waiting for a position when none comes', function () {
    [$gps] = receiver(GPS::class, fn (FakeReceiver $receiver) => $receiver->has_fix = false);

    expect(fn () => $gps->awaitFix(100))->toThrow(GPSException::class, 'found no position in 100 ms');
});

it('counts noise and bad checksums, and drops a run of bytes that never ends a line', function () {
    [$gps, $receiver] = receiver(GPS::class);
    $before = $gps->statistics();
    $receiver->streaming = false;
    $receiver->say("\$GPVTG,220.86,T,,M,2.550,N,4.725,K,A*34\r\n");
    $receiver->say("not a sentence\r\n");
    $receiver->say(NmeaSentence::compose('GPTXT', ['01', '01', '02', 'ANTSTATUS=OK']));
    $receiver->say(str_repeat("\xF8", 600));
    $gps->poll();
    $after = $gps->statistics();

    expect($after->checksum_failures - $before->checksum_failures)->toBe(1)
        ->and($after->malformed - $before->malformed)->toBe(1)
        ->and($after->unread - $before->unread)->toBe(1)
        ->and($after->dropped_bytes - $before->dropped_bytes)->toBe(600);
});

it('keeps 32 epochs for poll() and counts the ones it drops', function () {
    [$gps] = receiver(GPS::class);
    $gps->poll();
    $start = $gps->completedCount();

    while ($gps->completedCount() - $start < 40) {
        $gps->measure();
    }

    $completed = $gps->completedCount() - $start;

    expect($gps->poll())->toHaveCount(32)
        ->and($gps->statistics()->dropped_fixes)->toBe($completed - 32);
});

it('says whether the fix pin blinks', function () {
    $pin = new \DeptOfScrapyardRobotics\Sensors\GPS\Tests\Support\FakeFixPin(16);
    [$gps] = receiver(GPS::class, fix_pin: $pin);
    $steady = $gps->fixPinBlinking();
    $pin->blink(3, ago_ms: 200);
    $blinking = $gps->fixPinBlinking();

    expect($steady)->toBeFalse()
        ->and($blinking)->toBeTrue()
        ->and($gps->fixPin())->toBe($pin)
        ->and(receiver(GPS::class)[0]->fixPinBlinking())->toBeNull();
});
