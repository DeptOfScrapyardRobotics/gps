<?php

namespace DeptOfScrapyardRobotics\Sensors\GPS\Enums;

/** Why a line from the receiver is not a sentence. */
enum LineFault: string
{
    case NO_START = 'no_start';
    case TOO_LONG = 'too_long';
    case NO_CHECKSUM = 'no_checksum';
    case BAD_CHECKSUM = 'bad_checksum';
    case BAD_ADDRESS = 'bad_address';

    public function describe(): string
    {
        return match ($this) {
            self::NO_START => 'has no $ or ! to start it',
            self::TOO_LONG => 'is longer than '.GPSTiming::LINE_BYTES->value().' bytes',
            self::NO_CHECKSUM => 'has no *hh checksum',
            self::BAD_CHECKSUM => 'fails its checksum',
            self::BAD_ADDRESS => 'has no address a sentence starts with',
        };
    }
}
