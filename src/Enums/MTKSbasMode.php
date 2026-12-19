<?php

namespace DeptOfScrapyardRobotics\Sensors\GPS\Enums;

/** Whether SBAS satellites in test mode are used. */
enum MTKSbasMode: int
{
    case TESTING = 0;
    case INTEGRITY = 1;
}
