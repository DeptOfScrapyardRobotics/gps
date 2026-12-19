<?php

namespace DeptOfScrapyardRobotics\Sensors\GPS\Enums;

/** The datums the reference names. A receiver knows 222, by number; setDatum() takes any of them as an int. */
enum MTKDatum: int
{
    case WGS84 = 0;
    case TOKYO_M = 1;
    case TOKYO_A = 2;
}
