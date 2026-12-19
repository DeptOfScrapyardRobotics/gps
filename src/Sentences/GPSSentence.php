<?php

namespace DeptOfScrapyardRobotics\Sensors\GPS\Sentences;

use DeptOfScrapyardRobotics\Sensors\GPS\Enums\Talker;
use DeptOfScrapyardRobotics\Sensors\GPS\GPSException;
use DeptOfScrapyardRobotics\Sensors\GPS\NmeaSentence;
use DeptOfScrapyardRobotics\Sensors\GPS\UtcTime;

/** A standard sentence read into typed fields. */
interface GPSSentence
{
    /** @throws GPSException when a field holds something it cannot be */
    public static function fromSentence(NmeaSentence $sentence): static;

    public function talker(): ?Talker;

    /** The UTC time the sentence carries; null for one that carries none, or an empty one. */
    public function utc(): ?UtcTime;
}
