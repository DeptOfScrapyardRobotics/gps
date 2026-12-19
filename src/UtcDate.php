<?php

namespace DeptOfScrapyardRobotics\Sensors\GPS;

/**
 * A UTC date. RMC sends the year in two digits, read here as 20yy: NMEA names no century, and a receiver this
 * package can talk to was built after 2000. ZDA sends all four.
 */
final readonly class UtcDate
{
    public function __construct(
        public int $year,
        public int $month,
        public int $day,
    ) {}

    public function format(): string
    {
        return sprintf('%04d-%02d-%02d', $this->year, $this->month, $this->day);
    }
}
