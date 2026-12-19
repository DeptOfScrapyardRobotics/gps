<?php

namespace DeptOfScrapyardRobotics\Sensors\GPS\MTK;

use DeptOfScrapyardRobotics\Sensors\GPS\Enums\MTKAckFlag;
use DeptOfScrapyardRobotics\Sensors\GPS\GPSException;
use DeptOfScrapyardRobotics\Sensors\GPS\NmeaSentence;

/** PMTK001: the packet type it answers, and what became of it. */
final readonly class MTKAck
{
    public function __construct(
        public int $packet,
        public MTKAckFlag $flag,
    ) {}

    public static function fromSentence(NmeaSentence $sentence): self
    {
        $flag = MTKAckFlag::tryFrom((int) $sentence->field(1));

        if (! ctype_digit($sentence->field(0)) || ! ctype_digit($sentence->field(1)) || is_null($flag)) {
            throw GPSException::malformed($sentence->line(), 'is not an acknowledgement');
        }

        return new self((int) $sentence->field(0), $flag);
    }

    public function succeeded(): bool
    {
        return $this->flag === MTKAckFlag::SUCCEEDED;
    }
}
