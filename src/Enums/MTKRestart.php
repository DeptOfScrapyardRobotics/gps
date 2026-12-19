<?php

namespace DeptOfScrapyardRobotics\Sensors\GPS\Enums;

/** How much a restart forgets. */
enum MTKRestart: int
{
    /** Uses everything kept in the NV store. */
    case HOT = 101;

    /** Forgets the ephemeris. */
    case WARM = 102;

    /** Forgets time, position, almanacs and ephemeris. */
    case COLD = 103;

    /** A cold restart that also clears every setting: the receiver as it left the factory, baud rate included. */
    case FULL_COLD = 104;

    public function packet(): MTKPacket
    {
        return MTKPacket::from($this->value);
    }
}
