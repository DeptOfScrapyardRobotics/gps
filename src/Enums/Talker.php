<?php

namespace DeptOfScrapyardRobotics\Sensors\GPS\Enums;

/**
 * The first two letters of a standard sentence's address: which system's receiver is talking. GN is a solution from
 * several systems at once. BeiDou has two: BD from older receivers, GB from NMEA 4.11.
 */
enum Talker: string
{
    case GPS = 'GP';
    case GLONASS = 'GL';
    case GALILEO = 'GA';
    case BEIDOU = 'GB';
    case BEIDOU_LEGACY = 'BD';
    case QZSS = 'GQ';
    case NAVIC = 'GI';
    case COMBINED = 'GN';

    /** The one system this talker speaks for; null for GN. */
    public function constellation(): ?Constellation
    {
        return match ($this) {
            self::GPS => Constellation::GPS,
            self::GLONASS => Constellation::GLONASS,
            self::GALILEO => Constellation::GALILEO,
            self::BEIDOU, self::BEIDOU_LEGACY => Constellation::BEIDOU,
            self::QZSS => Constellation::QZSS,
            self::NAVIC => Constellation::NAVIC,
            self::COMBINED => null,
        };
    }
}
