<?php

namespace DeptOfScrapyardRobotics\Sensors\GPS\Enums;

/** The rates PMTK251 takes. A change lasts until power is removed, standby, or a full cold start. */
enum MTKBaudRate: int
{
    case BAUD_4800 = 4_800;
    case BAUD_9600 = 9_600;
    case BAUD_14400 = 14_400;
    case BAUD_19200 = 19_200;
    case BAUD_38400 = 38_400;
    case BAUD_57600 = 57_600;
    case BAUD_115200 = 115_200;
}
