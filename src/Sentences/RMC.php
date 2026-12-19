<?php

namespace DeptOfScrapyardRobotics\Sensors\GPS\Sentences;

use DeptOfScrapyardRobotics\Sensors\GPS\Enums\PositioningMode;
use DeptOfScrapyardRobotics\Sensors\GPS\Enums\Talker;
use DeptOfScrapyardRobotics\Sensors\GPS\NmeaFields;
use DeptOfScrapyardRobotics\Sensors\GPS\NmeaSentence;
use DeptOfScrapyardRobotics\Sensors\GPS\UtcDate;
use DeptOfScrapyardRobotics\Sensors\GPS\UtcTime;

/**
 * The recommended minimum: time, status, position, speed and track over ground, date and magnetic variation. NMEA 2.3
 * appended the positioning mode, 4.1 a navigational status.
 *
 * $--RMC,hhmmss.ss,A,llll.ll,a,yyyyy.yy,a,x.x,x.x,ddmmyy,x.x,a[,m[,s]]*hh
 *
 * The navigational status is kept as its letter: gpsd's own notes give it two readings that disagree, and the
 * receivers this package was built on do not send it.
 */
final readonly class RMC implements GPSSentence
{
    public function __construct(
        public ?Talker $talker,
        public ?UtcTime $time,
        public bool $valid,
        public ?float $latitude,
        public ?float $longitude,
        public ?float $speed_knots,
        public ?float $course_degrees,
        public ?UtcDate $date,
        public ?float $magnetic_variation_degrees,
        public ?PositioningMode $mode,
        public ?string $navigation_status,
    ) {}

    public static function fromSentence(NmeaSentence $sentence): static
    {
        $f = new NmeaFields($sentence);
        $variation = $f->float(9);

        return new static(
            $sentence->talker(),
            $f->time(0),
            $f->letter(1, 'AV') === 'A',
            $f->latitude(2),
            $f->longitude(4),
            $f->float(6),
            $f->float(7),
            $f->date(8),
            is_null($variation) ? null : ($f->letter(10, 'EW') === 'W' ? -$variation : $variation),
            PositioningMode::tryFrom($f->text(11) ?? ''),
            $f->text(12),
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
