<?php

use DeptOfScrapyardRobotics\Sensors\GPS\GPS;
use DeptOfScrapyardRobotics\Sensors\GPS\GPSFixEvent;
use DeptOfScrapyardRobotics\Sensors\GPS\GPSFixPinEvent;
use DeptOfScrapyardRobotics\Sensors\GPS\MTKGPS;
use DeptOfScrapyardRobotics\Sensors\GPS\Tests\Support\FakeFixPin;
use DeptOfScrapyardRobotics\Sensors\GPS\Tests\Support\FakeReceiver;

/*
| Each loop runs until what the test expects has happened, with a deadline of seconds, never for a fixed time: a slow
| machine only takes longer.
*/

it('mails each epoch as it completes, woken by the port, and nothing of the port\'s own', function () {
    $mail = [];
    $loop = testLoop($mail);
    [$gps, $receiver] = receiver(GPS::class, fn (FakeReceiver $receiver) => $receiver->streaming = false, boot: false);
    $gps->attach($loop, 'sky');
    $loop->every(0.02, fn () => $receiver->epoch(), 'receiver');
    runUntil($loop, function () use (&$mail): bool {
        return count($mail) >= 4;
    });

    expect($gps->transport()->wakes())->toHaveCount(1)
        ->and(count($mail))->toBeGreaterThanOrEqual(4)
        ->and(array_unique(array_map(fn (object $event): string => $event::class, $mail)))->toBe([GPSFixEvent::class])
        ->and($mail[0]->name())->toBe('sky.fix')
        ->and($mail[0]->fix->hasFix())->toBeTrue();
});

it('reads a port that cannot wake the loop on a timer, as on an FT232H', function () {
    $mail = [];
    $loop = testLoop($mail);
    [$gps, $receiver] = receiver(MTKGPS::class, fn (FakeReceiver $receiver) => $receiver->streaming = false, device: 'ftdi', boot: false);
    $gps->attach($loop, interval_s: 0.01);
    $loop->every(0.02, fn () => $receiver->epoch(), 'receiver');
    runUntil($loop, function () use (&$mail): bool {
        return count($mail) >= 4;
    });

    expect($gps->transport()->wakes())->toBe([])
        ->and(count($mail))->toBeGreaterThanOrEqual(4)
        ->and($mail[0]->name())->toBe('gps.fix');
});

it('mails when the fix pin starts blinking, and when it stops', function () {
    $mail = [];
    $loop = testLoop($mail);
    $pin = new FakeFixPin(16);
    [$gps] = receiver(GPS::class, fn (FakeReceiver $receiver) => $receiver->streaming = false, boot: false, fix_pin: $pin);
    // a blink whose last edge was 1.5 s ago: blinking for a second yet, then stopped
    $pin->blink(3, ago_ms: 1_500);
    $gps->attach($loop);
    $pin_mail = function () use (&$mail): array {
        return array_values(array_filter($mail, fn (object $event): bool => $event instanceof GPSFixPinEvent));
    };
    runUntil($loop, fn (): bool => count($pin_mail()) >= 2);

    expect(array_map(fn (GPSFixPinEvent $event): bool => $event->blinking, $pin_mail()))->toBe([true, false])
        ->and($pin_mail()[0]->name())->toBe('gps.fix_pin')
        ->and($pin_mail()[1]->level)->toBe($pin->level);
});

it('stops mailing once detached', function () {
    $mail = [];
    $sent = 0;
    $loop = testLoop($mail);
    [$gps, $receiver] = receiver(GPS::class, fn (FakeReceiver $receiver) => $receiver->streaming = false, boot: false);
    $gps->attach($loop);
    $gps->detach();
    $loop->every(0.02, function () use ($receiver, &$sent): void {
        $receiver->epoch();
        $sent++;
    }, 'receiver');
    runUntil($loop, function () use (&$sent): bool {
        return $sent >= 4;
    });

    expect($sent)->toBeGreaterThanOrEqual(4)->and($mail)->toBe([]);
});
