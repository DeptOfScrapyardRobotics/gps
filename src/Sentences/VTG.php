<?php

namespace DeptOfScrapyardRobotics\Sensors\GPS\Sentences;

use DeptOfScrapyardRobotics\Sensors\GPS\Enums\PositioningMode;
use DeptOfScrapyardRobotics\Sensors\GPS\Enums\Talker;
use DeptOfScrapyardRobotics\Sensors\GPS\NmeaFields;
use DeptOfScrapyardRobotics\Sensors\GPS\NmeaSentence;
use DeptOfScrapyardRobotics\Sensors\GPS\UtcTime;

/**
 * Course and speed over ground. NMEA 3.01 put a unit letter after each value and 2.3 appended the positioning mode;
 * before that the four values came bare. Both forms read.
 *
 * $--VTG,x.x,T,x.x,M,x.x,N,x.x,K[,m]*hh  or  $--VTG,x.x,x.x,x.x,x.x*hh
 */
final readonly class VTG implements GPSSentence
{
    public function __construct(
        public ?Talker $talker,
        public ?float $course_true_degrees,
        public ?float $course_magnetic_degrees,
        public ?float $speed_knots,
        public ?float $speed_kmh,
        public ?PositioningMode $mode,
    ) {}

    public static function fromSentence(NmeaSentence $sentence): static
    {
        $f = new NmeaFields($sentence);

        if ($sentence->field(1) !== 'T' && $f->count() <= 4) {
            return new static($sentence->talker(), $f->float(0), $f->float(1), $f->float(2), $f->float(3), null);
        }

        return new static(
            $sentence->talker(),
            $f->float(0),
            $f->float(2),
            $f->float(4),
            $f->float(6),
            PositioningMode::tryFrom($f->text(8) ?? ''),
        );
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
