<?php

namespace DeptOfScrapyardRobotics\Sensors\GPS\Enums;

use DeptOfScrapyardRobotics\Sensors\GPS\Sentences\GGA;
use DeptOfScrapyardRobotics\Sensors\GPS\Sentences\GLL;
use DeptOfScrapyardRobotics\Sensors\GPS\Sentences\GPSSentence;
use DeptOfScrapyardRobotics\Sensors\GPS\Sentences\GSA;
use DeptOfScrapyardRobotics\Sensors\GPS\Sentences\GSV;
use DeptOfScrapyardRobotics\Sensors\GPS\Sentences\RMC;
use DeptOfScrapyardRobotics\Sensors\GPS\Sentences\VTG;
use DeptOfScrapyardRobotics\Sensors\GPS\Sentences\ZDA;

/** The standard sentences a fix is made of, by the three letters after the talker. */
enum SentenceType: string
{
    case GGA = 'GGA';
    case GLL = 'GLL';
    case GSA = 'GSA';
    case GSV = 'GSV';
    case RMC = 'RMC';
    case VTG = 'VTG';
    case ZDA = 'ZDA';

    /** @return class-string<GPSSentence> */
    public function class(): string
    {
        return match ($this) {
            self::GGA => GGA::class,
            self::GLL => GLL::class,
            self::GSA => GSA::class,
            self::GSV => GSV::class,
            self::RMC => RMC::class,
            self::VTG => VTG::class,
            self::ZDA => ZDA::class,
        };
    }
}
