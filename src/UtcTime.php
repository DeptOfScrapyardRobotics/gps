<?php

namespace DeptOfScrapyardRobotics\Sensors\GPS;

/** A UTC time of day as a sentence gives it: hhmmss with as many decimals as the receiver sends. */
final readonly class UtcTime
{
    public function __construct(
        public int $hour,
        public int $minute,
        public float $second,
    ) {}

    public function secondsOfDay(): float
    {
        return $this->hour * 3600 + $this->minute * 60 + $this->second;
    }

    public function equals(?self $other): bool
    {
        return ! is_null($other) && abs($this->secondsOfDay() - $other->secondsOfDay()) < 0.0005;
    }

    public function format(): string
    {
        return sprintf('%02d:%02d:%06.3f', $this->hour, $this->minute, $this->second);
    }
}
