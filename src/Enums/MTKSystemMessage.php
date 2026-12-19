<?php

namespace DeptOfScrapyardRobotics\Sensors\GPS\Enums;

/** PMTK010's message. STARTUP comes after power-on and after a restart, with PMTK011,MTKGPS. */
enum MTKSystemMessage: int
{
    case UNKNOWN = 0;
    case STARTUP = 1;
    case EPO_AIDING = 2;
    case NORMAL_MODE = 3;
}
