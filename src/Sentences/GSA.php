<?php

namespace DeptOfScrapyardRobotics\Sensors\GPS\Sentences;

use DeptOfScrapyardRobotics\Sensors\GPS\Enums\Constellation;
use DeptOfScrapyardRobotics\Sensors\GPS\Enums\FixType;
use DeptOfScrapyardRobotics\Sensors\GPS\Enums\SelectionMode;
use DeptOfScrapyardRobotics\Sensors\GPS\Enums\Talker;
use DeptOfScrapyardRobotics\Sensors\GPS\GPSException;
use DeptOfScrapyardRobotics\Sensors\GPS\NmeaFields;
use DeptOfScrapyardRobotics\Sensors\GPS\NmeaSentence;
use DeptOfScrapyardRobotics\Sensors\GPS\UtcTime;

/**
 * DOP and the satellites in the solution: selection mode, fix type, twelve satellite slots, PDOP, HDOP, VDOP, and
 * from NMEA 4.11 the system ID. A receiver solving with several systems sends one GSA per system.
 *
 * $--GSA,a,x,xx,xx,xx,xx,xx,xx,xx,xx,xx,xx,xx,xx,p.p,h.h,v.v[,s]*hh
 */
final readonly class GSA implements GPSSentence
{
    /** @param  list<int>  $satellite_ids */
    public function __construct(
        public ?Talker $talker,
        public ?SelectionMode $selection,
        public FixType $fix_type,
        public array $satellite_ids,
        public ?float $pdop,
        public ?float $hdop,
        public ?float $vdop,
        public ?Constellation $system,
    ) {}

    public static function fromSentence(NmeaSentence $sentence): static
    {
        $f = new NmeaFields($sentence);

        if ($f->count() < 17) {
            throw GPSException::malformed($sentence->line(), 'has fewer than the 17 fields a GSA carries');
        }

        $type = FixType::tryFrom($f->int(1) ?? 1) ?? throw GPSException::malformed($sentence->line(), 'has a fix type outside 1 to 3');
        $ids = array_values(array_filter(array_map($f->int(...), range(2, 13)), fn (?int $id): bool => ! is_null($id)));
        $system = $f->int(17);

        return new static(
            $sentence->talker(),
            SelectionMode::tryFrom($f->text(0) ?? ''),
            $type,
            $ids,
            $f->float(14),
            $f->float(15),
            $f->float(16),
            is_null($system) ? null : Constellation::fromSystemId($system),
        );
    }

    /** The system these satellites belong to: the system ID when sent, else the talker's own. */
    public function constellationOf(int $id): ?Constellation
    {
        return $this->system ?? Constellation::ofSatellite($this->talker, $id);
    }

    public function talker(): ?Talker
    {
        return $this->talker;
    }

    public function utc(): ?UtcTime
    {
        return null;
    }
}
