<?php

namespace DeptOfScrapyardRobotics\Sensors\GPS\Enums;

/** How long the driver waits, and the limits it holds a line to. Two waits share a length, so value() gives it. */
enum GPSTiming
{
    /** Boot listens this long for a first sentence: a 1 Hz receiver sends one within about a second. */
    case BOOT_LISTEN_MS;

    /** measure() waits this long for an epoch to complete, unless told otherwise. */
    case EPOCH_WAIT_MS;

    /** A PMTK command waits this long for its answer, unless told otherwise. */
    case COMMAND_WAIT_MS;

    /** A restart waits this long for the receiver's start-up message. */
    case RESTART_WAIT_MS;

    /** A command wait looks at what has arrived at least this often, in milliseconds. */
    case WAIT_SLICE_MS;

    /** The longest line kept: MediaTek's packet limit. NMEA's own is 82, which many receivers pass. */
    case LINE_BYTES;

    /** Completed fixes kept for poll() and the loop; past it the oldest go. */
    case FIX_QUEUE;

    /** Proprietary sentences kept for a command to find its answer in; past it the oldest go. */
    case ANSWER_QUEUE;

    /** A fix pin edging this soon after the one before, and no sooner than BLINK_MIN_MS, is blinking. */
    case BLINK_MAX_MS;

    case BLINK_MIN_MS;

    /** A blinking pin with no edge for this long has stopped blinking. */
    case BLINK_QUIET_MS;

    /** How often the loop looks at a fix pin for blinking that stopped, in milliseconds. */
    case FIX_PIN_CHECK_MS;

    public function value(): int
    {
        return match ($this) {
            self::BOOT_LISTEN_MS => 3_000,
            self::EPOCH_WAIT_MS => 3_000,
            self::COMMAND_WAIT_MS => 1_000,
            self::RESTART_WAIT_MS => 5_000,
            self::WAIT_SLICE_MS => 20,
            self::LINE_BYTES => 255,
            self::FIX_QUEUE => 32,
            self::ANSWER_QUEUE => 16,
            self::BLINK_MAX_MS => 1_600,
            self::BLINK_MIN_MS => 600,
            self::BLINK_QUIET_MS => 2_500,
            self::FIX_PIN_CHECK_MS => 250,
        };
    }
}
