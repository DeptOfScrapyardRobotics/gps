<?php

namespace DeptOfScrapyardRobotics\Sensors\GPS\Enums;

use DeptOfScrapyardRobotics\Sensors\GPS\GPS;
use DeptOfScrapyardRobotics\Sensors\GPS\MTKGPS;

/** The receivers this package conjures, by circuit slug: config/<slug>.php, app('circuit')->conjure('<slug>'). */
enum GPSReceiver: string
{
    /** Any receiver that speaks NMEA 0183: read only. */
    case NMEA = 'gps';

    /** A MediaTek MT3318, MT3329 or MT3339 receiver: NMEA, and PMTK commands to set it up. */
    case MTK = 'mtk-gps';

    /** @return class-string<GPS> */
    public function class(): string
    {
        return match ($this) {
            self::NMEA => GPS::class,
            self::MTK => MTKGPS::class,
        };
    }
}
