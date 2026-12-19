<?php

namespace DeptOfScrapyardRobotics\Sensors\GPS\Enums;

/** GGA's quality indicator. Values above 2 came with NMEA 2.3. */
enum FixQuality: int
{
    case NO_FIX = 0;
    case GPS = 1;
    case DGPS = 2;
    case PPS = 3;
    case RTK = 4;
    case FLOAT_RTK = 5;
    case ESTIMATED = 6;
    case MANUAL = 7;
    case SIMULATION = 8;

    /** Whether the receiver reports a position it worked out: not none, not typed in, not simulated. */
    public function hasFix(): bool
    {
        return ! in_array($this, [self::NO_FIX, self::MANUAL, self::SIMULATION], true);
    }
}
