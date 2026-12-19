<?php

namespace DeptOfScrapyardRobotics\Sensors\GPS\Enums;

/**
 * The PMTK packet types this package sends or reads, from GlobalTop's PMTK command packet reference, rev. A11 (2012),
 * which covers the MT3318, MT3329 and MT3339. A set command is acknowledged with ACK; a query (4xx) is answered with
 * its data packet (5xx), or PMTK605 with PMTK705.
 */
enum MTKPacket: int
{
    case TEST = 0;
    case ACK = 1;
    case SYSTEM_MESSAGE = 10;
    case TEXT_MESSAGE = 11;
    case HOT_START = 101;
    case WARM_START = 102;
    case COLD_START = 103;
    case FULL_COLD_START = 104;
    case STANDBY = 161;
    case FIX_INTERVAL = 220;
    case EPHEMERIS_EXTENSION = 223;
    case PERIODIC_MODE = 225;
    case BAUD_RATE = 251;
    case AIC = 286;
    case SET_DGPS_SOURCE = 301;
    case SET_SBAS = 313;
    case SET_NMEA_OUTPUT = 314;
    case SET_SBAS_MODE = 319;
    case SET_DATUM = 330;
    case QZSS_NMEA = 351;
    case STOP_QZSS = 352;
    case NAVIGATION_THRESHOLD = 386;
    case NAVIGATION_THRESHOLD_LEGACY = 397;
    case QUERY_DGPS_SOURCE = 401;
    case QUERY_SBAS = 413;
    case QUERY_NMEA_OUTPUT = 414;
    case QUERY_SBAS_MODE = 419;
    case QUERY_DATUM = 430;
    case QUERY_NAVIGATION_THRESHOLD = 447;
    case DGPS_SOURCE = 501;
    case SBAS = 513;
    case NMEA_OUTPUT = 514;
    case SBAS_MODE = 519;
    case NAVIGATION_THRESHOLD_SETTING = 527;
    case DATUM = 530;
    case QUERY_RELEASE = 605;
    case RELEASE = 705;
    case EASY = 869;

    /** The sentence address: PMTK and the type in three digits. */
    public function address(): string
    {
        return sprintf('PMTK%03d', $this->value);
    }
}
