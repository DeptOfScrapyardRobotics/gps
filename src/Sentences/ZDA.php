<?php

namespace DeptOfScrapyardRobotics\Sensors\GPS\Sentences;

use DeptOfScrapyardRobotics\Sensors\GPS\Enums\Talker;
use DeptOfScrapyardRobotics\Sensors\GPS\GPSException;
use DeptOfScrapyardRobotics\Sensors\GPS\NmeaFields;
use DeptOfScrapyardRobotics\Sensors\GPS\NmeaSentence;
use DeptOfScrapyardRobotics\Sensors\GPS\UtcDate;
use DeptOfScrapyardRobotics\Sensors\GPS\UtcTime;

/**
 * Time and date with a four-digit year, and the local zone as hours and minutes of the same sign.
 *
 * $--ZDA,hhmmss.ss,dd,mm,yyyy,zh,zm*hh
 */
final readonly class ZDA implements GPSSentence
{
    public function __construct(
        public ?Talker $talker,
        public ?UtcTime $time,
        public ?UtcDate $date,
        public ?int $zone_hours,
        public ?int $zone_minutes,
    ) {}

    public static function fromSentence(NmeaSentence $sentence): static
    {
        $f = new NmeaFields($sentence);
        [$day, $month, $year] = [$f->int(1), $f->int(2), $f->int(3)];
        $date = null;

        if (! is_null($day) && ! is_null($month) && ! is_null($year)) {
            $date = checkdate($month, $day, $year) ? new UtcDate($year, $month, $day) : throw GPSException::malformed($sentence->line(), 'has no such date');
        }

        return new static($sentence->talker(), $f->time(0), $date, $f->int(4), $f->int(5));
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
