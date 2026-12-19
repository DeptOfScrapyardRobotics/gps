<?php

namespace DeptOfScrapyardRobotics\Sensors\GPS\Enums;

/** A satellite system. SBAS satellites correct GPS and carry no system ID of their own. */
enum Constellation: string
{
    case GPS = 'gps';
    case GLONASS = 'glonass';
    case GALILEO = 'galileo';
    case BEIDOU = 'beidou';
    case QZSS = 'qzss';
    case NAVIC = 'navic';
    case SBAS = 'sbas';

    /** The NMEA 4.11 system ID, which GSA carries last; null for SBAS. */
    public function systemId(): ?int
    {
        return match ($this) {
            self::GPS => 1,
            self::GLONASS => 2,
            self::GALILEO => 3,
            self::BEIDOU => 4,
            self::QZSS => 5,
            self::NAVIC => 6,
            self::SBAS => null,
        };
    }

    public static function fromSystemId(int $id): ?self
    {
        foreach (self::cases() as $case) {
            if ($case->systemId() === $id) {
                return $case;
            }
        }

        return null;
    }

    /**
     * The system satellite $id belongs to. A single-system talker names it, except that GPS receivers number SBAS
     * 33 to 64 on GP. GP and GN number the systems apart: 1-32 GPS, 33-64 SBAS, 65-96 GLONASS, 193-200 QZSS, 201-235
     * and 401-437 BeiDou, 301-336 Galileo; outside those, null. The ranges are gpsd's NMEA 0183 table.
     */
    public static function ofSatellite(?Talker $talker, int $id): ?self
    {
        $named = $talker?->constellation();

        if (! is_null($named) && $named !== self::GPS) {
            return $named;
        }

        return match (true) {
            $id >= 1 && $id <= 32 => self::GPS,
            $id >= 33 && $id <= 64 => self::SBAS,
            $id >= 65 && $id <= 96 => self::GLONASS,
            $id >= 193 && $id <= 200 => self::QZSS,
            $id >= 201 && $id <= 235, $id >= 401 && $id <= 437 => self::BEIDOU,
            $id >= 301 && $id <= 336 => self::GALILEO,
            default => null,
        };
    }
}
