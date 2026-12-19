<?php

use DeptOfScrapyardRobotics\Sensors\GPS\Enums\Constellation;
use DeptOfScrapyardRobotics\Sensors\GPS\Enums\FixQuality;
use DeptOfScrapyardRobotics\Sensors\GPS\Enums\FixType;
use DeptOfScrapyardRobotics\Sensors\GPS\Fix;
use DeptOfScrapyardRobotics\Sensors\GPS\FixAssembler;
use DeptOfScrapyardRobotics\Sensors\GPS\NmeaSentence;
use DeptOfScrapyardRobotics\Sensors\GPS\Tests\Support\FakeReceiver;

/**
 * Feeds $lines to $assembler; each entry of the result is what one line completed.
 *
 * @return list<list<Fix>>
 */
function feed(FixAssembler $assembler, array $lines): array
{
    return array_map(function (string $line) use ($assembler): array {
        $sentence = NmeaSentence::frame($line);

        return $assembler->feed($sentence->address, $sentence->sentenceType()->class()::fromSentence($sentence), strlen($line));
    }, $lines);
}

/** @return list<string> $epochs epochs from a FakeReceiver as it would send them */
function epochs(int $epochs, ?Closure $setup = null): array
{
    $receiver = new FakeReceiver;
    $setup?->__invoke($receiver);
    $lines = [];

    for ($epoch = 0; $epoch < $epochs; $epoch++) {
        array_push($lines, ...$receiver->epochLines());
        (fn () => $this->clock += $this->interval_ms / 1000)->call($receiver);
    }

    return $lines;
}

it('drops the epoch the stream was joined in, then closes the next at its last sentence', function () {
    $assembler = new FixAssembler;
    $lines = epochs(3);
    $per_epoch = count($lines) / 3;
    // join two sentences into the first epoch
    $completed = feed($assembler, array_slice($lines, 2));

    $done = array_keys(array_filter($completed));

    // the joined epoch is dropped at the second's GGA, and teaches the end: the second and third each complete on
    // their own last sentence
    expect($done)->toBe([2 * $per_epoch - 3, 3 * $per_epoch - 3])
        ->and($assembler->learnedEnd())->toBe('GPVTG');
});

it('puts one epoch\'s sentences into one fix', function () {
    $assembler = new FixAssembler;
    $fixes = array_merge(...feed($assembler, epochs(3)));
    $fix = $fixes[0];

    expect($fixes)->toHaveCount(2)
        ->and($fix->sentences)->toBe(['GPGGA', 'GPGSA', 'GPGSV', 'GPGSV', 'GPGSV', 'GPRMC', 'GPVTG'])
        ->and($fix->time->format())->toBe('12:00:01.000')
        ->and($fix->at()->format('Y-m-d H:i:s'))->toBe('2026-12-15 12:00:01')
        ->and($fix->latitude)->toEqualWithDelta(40 + 42.6142 / 60, 1e-12)
        ->and($fix->longitude)->toEqualWithDelta(-(74 + 0.4168 / 60), 1e-12)
        ->and($fix->quality)->toBe(FixQuality::GPS)
        ->and($fix->fix_type)->toBe(FixType::FIX_3D)
        ->and($fix->hasFix())->toBeTrue()
        ->and([$fix->pdop, $fix->hdop, $fix->vdop])->toBe([1.32, 1.02, 0.84])
        ->and($fix->speed_knots)->toBe(0.1)
        ->and($fix->speedMetersPerSecond())->toEqualWithDelta(0.0514, 1e-4)
        ->and($fix->satellites)->toHaveCount(10)
        ->and(count($fix->satellitesOf(used_only: true)))->toBe(7)
        ->and($fix->satellitesOf(Constellation::SBAS))->toHaveCount(1)
        ->and($fix->bytes)->toBe(array_sum(array_map(strlen(...), array_slice(epochs(2), 7))));
});

it('finds epochs before the receiver knows the time, when every time is empty', function () {
    $assembler = new FixAssembler;
    $fixes = array_merge(...feed($assembler, epochs(4, function (FakeReceiver $receiver): void {
        [$receiver->has_fix, $receiver->empty_times] = [false, true];
    })));

    expect($fixes)->toHaveCount(3)
        ->and($fixes[0]->hasFix())->toBeFalse()
        ->and($fixes[0]->time)->toBeNull()
        ->and($fixes[0]->fix_type)->toBe(FixType::NO_FIX)
        ->and($fixes[0]->sentences)->toBe(['GPGGA', 'GPGSA', 'GPGSV', 'GPRMC', 'GPVTG']);
});

it('keeps two GSAs of one epoch together when the receiver solves with two systems', function () {
    $assembler = new FixAssembler;
    $epoch = fn (string $time): array => [
        NmeaSentence::compose('GNGGA', [$time, '4042.6142', 'N', '07400.4168', 'W', '1', '09', '0.9', '10.5', 'M', '-34.2', 'M', '', '']),
        NmeaSentence::compose('GNGSA', ['A', '3', '04', '09', '16', '', '', '', '', '', '', '', '', '', '1.5', '0.9', '1.2']),
        NmeaSentence::compose('GNGSA', ['A', '3', '65', '72', '', '', '', '', '', '', '', '', '', '', '1.5', '0.9', '1.2']),
        NmeaSentence::compose('GLGSV', ['1', '1', '02', '65', '40', '120', '33', '72', '22', '300', '28']),
        NmeaSentence::compose('GNRMC', [$time, 'A', '4042.6142', 'N', '07400.4168', 'W', '0.0', '0.0', '151226', '', '', 'A']),
    ];
    $fixes = array_merge(...feed($assembler, [...$epoch('120000'), ...$epoch('120001'), ...$epoch('120002')]));

    expect($fixes)->toHaveCount(2)
        ->and($fixes[0]->sentences)->toBe(['GNGGA', 'GNGSA', 'GNGSA', 'GLGSV', 'GNRMC'])
        ->and(array_map(fn ($satellite) => [$satellite->id, $satellite->used], $fixes[0]->satellites))->toBe([[65, true], [72, true]]);
});

it('learns the end again once it is forgotten, as after the receiver is told to send other sentences', function () {
    $assembler = new FixAssembler;
    feed($assembler, epochs(3));
    $assembler->forgetEnd();
    feed($assembler, epochs(3, function (FakeReceiver $receiver): void {
        $receiver->output[2] = 0;
        (fn () => $this->clock += 10)->call($receiver);
    }));

    expect($assembler->learnedEnd())->toBe('GPRMC');
});

it('gives a fix that crosses a wire and comes back the same', function () {
    $fix = array_merge(...feed(new FixAssembler, epochs(3)))[0];

    expect(Fix::fromArray(json_decode(json_encode($fix->toArray()), true)))->toEqual($fix);
});
