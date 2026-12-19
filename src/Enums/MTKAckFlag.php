<?php

namespace DeptOfScrapyardRobotics\Sensors\GPS\Enums;

/** The second field of PMTK001: what became of the command it answers. */
enum MTKAckFlag: int
{
    case INVALID = 0;
    case UNSUPPORTED = 1;
    case FAILED = 2;
    case SUCCEEDED = 3;

    public function describe(): string
    {
        return match ($this) {
            self::INVALID => 'it is not a valid command or packet type',
            self::UNSUPPORTED => 'it does not support that command or packet type',
            self::FAILED => 'the command was valid, but the action failed',
            self::SUCCEEDED => 'the command was valid and the action succeeded',
        };
    }
}
