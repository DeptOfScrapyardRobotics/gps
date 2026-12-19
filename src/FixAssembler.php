<?php

namespace DeptOfScrapyardRobotics\Sensors\GPS;

use DeptOfScrapyardRobotics\Sensors\GPS\Sentences\GPSSentence;
use DeptOfScrapyardRobotics\Sensors\GPS\Sentences\GSA;
use DeptOfScrapyardRobotics\Sensors\GPS\Sentences\GSV;

/**
 * Groups sentences into epochs, the way gpsd finds where one ends. NMEA marks no end, so three things do:
 *
 * - a sentence with a UTC time other than the epoch's starts the next one;
 * - a sentence the epoch already holds starts the next one, which still works before the receiver knows the time
 *   and sends its times empty;
 * - the sentence that ended the last epoch ends this one as soon as it arrives. It is learned from the first two,
 *   so after one epoch a fix is out the moment its last sentence lands rather than when the next epoch begins.
 *
 * The epoch the stream was joined in is dropped, since its start was missed. A change to what the receiver sends can
 * make the learned end wrong: forgetEnd() unlearns it.
 */
final class FixAssembler
{
    /** @var list<array{string, GPSSentence}> */
    private array $epoch = [];

    /** @var array<string, true> */
    private array $keys = [];

    private ?UtcTime $time = null;

    private int $bytes = 0;

    /** Whether the epoch being gathered began at a known boundary. */
    private bool $aligned = false;

    private ?string $end = null;

    /** @return list<Fix> the epochs this sentence completed: none, or one, or one ended and one begun and ended */
    public function feed(string $address, GPSSentence $sentence, int $bytes): array
    {
        $fixes = [];
        $key = $this->keyOf($address, $sentence);
        $utc = $sentence->utc();
        $repeated = ! is_null($key) && isset($this->keys[$key]);
        $new_time = ! is_null($utc) && ! is_null($this->time) && ! $utc->equals($this->time);

        if ($this->epoch !== [] && ($repeated || $new_time)) {
            array_push($fixes, ...$this->close(learn: true));
        }

        $this->epoch[] = [$address, $sentence];
        $this->bytes += $bytes;
        $this->time ??= $utc;

        if (! is_null($key)) {
            $this->keys[$key] = true;
        }

        if ($this->aligned && ! is_null($this->end) && $this->endKeyOf($address, $sentence) === $this->end) {
            array_push($fixes, ...$this->close(learn: false));
        }

        return $fixes;
    }

    /** The end it learned, as an address and a part: GPRMC, or GPGSV#last. */
    public function learnedEnd(): ?string
    {
        return $this->end;
    }

    /** Unlearns the end: the next boundary learns it again. */
    public function forgetEnd(): void
    {
        $this->end = null;
    }

    /** Drops what was gathered and what was learned, as for a stream joined anew. */
    public function reset(): void
    {
        [$this->epoch, $this->keys, $this->time, $this->bytes, $this->aligned, $this->end] = [[], [], null, 0, false, null];
    }

    /** @return list<Fix> */
    private function close(bool $learn): array
    {
        if ($learn) {
            [$address, $last] = $this->epoch[array_key_last($this->epoch)];
            $this->end = $this->endKeyOf($address, $last);
        }

        $fixes = $this->aligned ? [Fix::fromSentences($this->epoch, $this->bytes)] : [];
        [$this->epoch, $this->keys, $this->time, $this->bytes, $this->aligned] = [[], [], null, 0, true];

        return $fixes;
    }

    /**
     * What makes a sentence the same one again. A GSV part is keyed by its number, so a new group's first part
     * repeats. A GSA is keyed by its system, so a receiver solving with two sends two per epoch; one with no
     * satellites names no system and is keyed by nothing.
     */
    private function keyOf(string $address, GPSSentence $sentence): ?string
    {
        if ($sentence instanceof GSV) {
            return "{$address}{$sentence->signal_id}#{$sentence->number}";
        }

        if ($sentence instanceof GSA) {
            $first = $sentence->satellite_ids[0] ?? null;

            return is_null($first) ? null : "{$address}:{$sentence->constellationOf($first)?->value}";
        }

        return $address;
    }

    /** As keyOf(), but a GSV group's last part is one key whatever the group's length, which changes epoch to epoch. */
    private function endKeyOf(string $address, GPSSentence $sentence): string
    {
        if ($sentence instanceof GSV) {
            return "{$address}{$sentence->signal_id}#".($sentence->last() ? 'last' : $sentence->number);
        }

        return $this->keyOf($address, $sentence) ?? $address;
    }
}
