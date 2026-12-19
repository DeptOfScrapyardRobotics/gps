<?php

namespace DeptOfScrapyardRobotics\Sensors\GPS\Sentences;

use DeptOfScrapyardRobotics\Sensors\GPS\Enums\PositioningMode;
use DeptOfScrapyardRobotics\Sensors\GPS\Enums\Talker;
use DeptOfScrapyardRobotics\Sensors\GPS\NmeaFields;
use DeptOfScrapyardRobotics\Sensors\GPS\NmeaSentence;
use DeptOfScrapyardRobotics\Sensors\GPS\UtcTime;

/**
 * Position, time and status; NMEA 2.3 appended the positioning mode.
 *
 * $--GLL,llll.ll,a,yyyyy.yy,a,hhmmss.ss,A[,m]*hh
 */
final readonly class GLL implements GPSSentence
{
    public function __construct(
        public ?Talker $talker,
        public ?float $latitude,
        public ?float $longitude,
        public ?UtcTime $time,
        public bool $valid,
        public ?PositioningMode $mode,
    ) {}

    public static function fromSentence(NmeaSentence $sentence): static
    {
        $f = new NmeaFields($sentence);

        return new static(
            $sentence->talker(),
            $f->latitude(0),
            $f->longitude(2),
            $f->time(4),
            $f->letter(5, 'AV') === 'A',
            PositioningMode::tryFrom($f->text(6) ?? ''),
        );
    }

    public function talker(): ?Talker
    {
        return $this->talker;
    }

    public function utc(): ?UtcTime
    {
        return $this->time;
    }
}
