<?php

namespace DeptOfScrapyardRobotics\Sensors\GPS\MTK;

use DeptOfScrapyardRobotics\Sensors\GPS\NmeaSentence;

/**
 * PMTK705: the firmware's release name and version, its build ID, and what MediaTek keeps for itself. The reference
 * gives Mcore_x.x for an MT3318 and AXN_x.x for an MT3329; the name is kept as sent, not read for a chip.
 */
final readonly class MTKRelease
{
    /** @param  list<string>  $internal */
    public function __construct(
        public string $release,
        public string $build_id,
        public array $internal,
    ) {}

    public static function fromSentence(NmeaSentence $sentence): self
    {
        return new self($sentence->field(0), $sentence->field(1), array_values(array_filter(array_slice($sentence->fields, 2), fn (string $field): bool => $field !== '')));
    }
}
