<?php

namespace DeptOfScrapyardRobotics\Sensors\GPS\Enums;

/** GSA's mode: whether the fix has a height. */
enum FixType: int
{
    case NO_FIX = 1;
    case FIX_2D = 2;
    case FIX_3D = 3;
}
