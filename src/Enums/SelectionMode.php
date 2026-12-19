<?php

namespace DeptOfScrapyardRobotics\Sensors\GPS\Enums;

/** GSA's selection mode: whether the receiver chooses 2D or 3D itself. */
enum SelectionMode: string
{
    case MANUAL = 'M';
    case AUTOMATIC = 'A';
}
