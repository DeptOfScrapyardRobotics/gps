<?php

namespace DeptOfScrapyardRobotics\Sensors\GPS\Enums;

/** Where DGPS corrections come from. RTCM needs the RTCM port's rate set first, which this package does not do. */
enum MTKDgpsSource: int
{
    case NONE = 0;
    case RTCM = 1;
    case WAAS = 2;
}
