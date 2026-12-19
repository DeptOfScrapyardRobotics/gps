<?php

namespace DeptOfScrapyardRobotics\Sensors\GPS;

use DeptOfScrapyardRobotics\Sensors\GPS\Enums\GPSTiming;
use GeneralPurposeIO\Contracts\Digital\DigitalInTransport;

/**
 * The receiver's fix pin. A MediaTek module blinks it, a second high and a second low, while it searches; what it
 * does once it has a fix depends on the module's firmware (held low, or a short pulse now and then). So the pin
 * says one thing for sure: blinking means searching. Its edges are kept here, three at most.
 */
final class FixPin
{
    /** @var list<int|float> CLOCK_MONOTONIC ns */
    private array $edges = [];

    public function __construct(
        public readonly DigitalInTransport $pin,
    ) {}

    /** Takes the pin's waiting edges. */
    public function collect(): void
    {
        foreach ($this->pin->pollEdges(true, true) as $edge) {
            $this->edges[] = $edge->timestamp;
        }

        $this->edges = array_slice($this->edges, -3);
    }

    /** Whether the last two edges were a blink's distance apart and the last is recent. */
    public function blinking(): bool
    {
        $this->collect();

        if (count($this->edges) < 2) {
            return false;
        }

        [$before, $last] = array_slice($this->edges, -2);
        $gap_ms = ($last - $before) / 1e6;
        $quiet_ms = (hrtime(true) - $last) / 1e6;

        return $gap_ms >= GPSTiming::BLINK_MIN_MS->value()
            && $gap_ms <= GPSTiming::BLINK_MAX_MS->value()
            && $quiet_ms <= GPSTiming::BLINK_QUIET_MS->value();
    }

    public function level(): bool
    {
        return $this->pin->read();
    }
}
