<?php

namespace DeptOfScrapyardRobotics\Sensors\GPS\Enums;

/**
 * The FAA mode indicator NMEA 2.3 appended to RMC, VTG and GLL. It decides the status field: only AUTONOMOUS and
 * DIFFERENTIAL make it A. CAUTION and UNSAFE are Quectel's; PRECISE came with NMEA 4.00.
 */
enum PositioningMode: string
{
    case AUTONOMOUS = 'A';
    case CAUTION = 'C';
    case DIFFERENTIAL = 'D';
    case ESTIMATED = 'E';
    case RTK_FLOAT = 'F';
    case MANUAL = 'M';
    case NOT_VALID = 'N';
    case PRECISE = 'P';
    case RTK_INTEGER = 'R';
    case SIMULATED = 'S';
    case UNSAFE = 'U';
}
