<?php

namespace DeptOfScrapyardRobotics\Sensors\GPS\Sentences;

use DeptOfScrapyardRobotics\Sensors\GPS\Enums\Constellation;
use DeptOfScrapyardRobotics\Sensors\GPS\Enums\Talker;
use DeptOfScrapyardRobotics\Sensors\GPS\GPSException;
use DeptOfScrapyardRobotics\Sensors\GPS\NmeaFields;
use DeptOfScrapyardRobotics\Sensors\GPS\NmeaSentence;
use DeptOfScrapyardRobotics\Sensors\GPS\Satellite;
use DeptOfScrapyardRobotics\Sensors\GPS\UtcTime;

/**
 * One sentence of a satellites-in-view group: how many sentences the group has, which this is, how many satellites
 * are in view, then up to four satellites as ID, elevation, azimuth and SNR. From NMEA 4.10 a signal ID follows them.
 *
 * $--GSV,t,n,vv,ii,ee,aaa,ss,...[,g]*hh
 */
final readonly class GSV implements GPSSentence
{
    /** @param  list<Satellite>  $satellites */
    public function __construct(
        public ?Talker $talker,
        public int $sentences,
        public int $number,
        public int $in_view,
        public array $satellites,
        public ?int $signal_id,
    ) {}

    public static function fromSentence(NmeaSentence $sentence): static
    {
        $f = new NmeaFields($sentence);
        [$sentences, $number, $in_view] = [$f->int(0), $f->int(1), $f->int(2)];

        if (is_null($sentences) || is_null($number) || $number < 1 || $number > $sentences) {
            throw GPSException::malformed($sentence->line(), 'has no sentence count and number a GSV group needs');
        }

        // what follows the count fields is satellites, four fields each, and one more field when a signal ID is sent;
        // a last satellite cut short (a dropped empty SNR) reads with its missing fields empty
        $rest = $f->count() - 3;
        $signal = $rest % 4 === 1 ? $f->int($f->count() - 1) : null;
        $groups = $rest % 4 === 1 ? intdiv($rest, 4) : intdiv($rest + 3, 4);
        $satellites = [];

        for ($group = 0; $group < $groups; $group++) {
            $at = 3 + 4 * $group;
            $id = $f->int($at);

            if (is_null($id)) {
                continue;
            }

            $satellites[] = new Satellite($id, Constellation::ofSatellite($sentence->talker(), $id), $f->int($at + 1), $f->int($at + 2), $f->int($at + 3), $signal);
        }

        return new static($sentence->talker(), $sentences, $number, $in_view ?? 0, $satellites, $signal);
    }

    public function last(): bool
    {
        return $this->number === $this->sentences;
    }

    public function talker(): ?Talker
    {
        return $this->talker;
    }

    public function utc(): ?UtcTime
    {
        return null;
    }
}
