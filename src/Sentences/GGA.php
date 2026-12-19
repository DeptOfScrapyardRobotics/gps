<?php

namespace DeptOfScrapyardRobotics\Sensors\GPS\Sentences;

use DeptOfScrapyardRobotics\Sensors\GPS\Enums\FixQuality;
use DeptOfScrapyardRobotics\Sensors\GPS\Enums\Talker;
use DeptOfScrapyardRobotics\Sensors\GPS\GPSException;
use DeptOfScrapyardRobotics\Sensors\GPS\NmeaFields;
use DeptOfScrapyardRobotics\Sensors\GPS\NmeaSentence;
use DeptOfScrapyardRobotics\Sensors\GPS\UtcTime;

/**
 * Fix data: time, position, quality, satellites used, HDOP, height above mean sea level and the geoid's separation
 * from the ellipsoid, and the age and station of DGPS corrections.
 *
 * $--GGA,hhmmss.ss,llll.ll,a,yyyyy.yy,a,q,nn,h.h,a.a,M,g.g,M,d.d,ssss*hh
 */
final readonly class GGA implements GPSSentence
{
    public function __construct(
        public ?Talker $talker,
        public ?UtcTime $time,
        public ?float $latitude,
        public ?float $longitude,
        public FixQuality $quality,
        public ?int $satellites_used,
        public ?float $hdop,
        public ?float $altitude_m,
        public ?float $geoid_separation_m,
        public ?float $dgps_age_s,
        public ?int $dgps_station,
    ) {}

    public static function fromSentence(NmeaSentence $sentence): static
    {
        $f = new NmeaFields($sentence);
        $quality = FixQuality::tryFrom($f->int(5) ?? 0) ?? throw GPSException::malformed($sentence->line(), 'has a quality indicator outside 0 to 8');

        return new static(
            $sentence->talker(),
            $f->time(0),
            $f->latitude(1),
            $f->longitude(3),
            $quality,
            $f->int(6),
            $f->float(7),
            $f->float(8),
            $f->float(10),
            $f->float(12),
            $f->int(13),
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
