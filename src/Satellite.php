<?php

namespace DeptOfScrapyardRobotics\Sensors\GPS;

use DeptOfScrapyardRobotics\Sensors\GPS\Enums\Constellation;

/**
 * One satellite in view, from a GSV group. $used is whether a GSA of the same epoch lists it in the solution.
 * Elevation, azimuth and SNR are empty for a satellite the receiver expects but does not hear yet.
 */
final readonly class Satellite
{
    public function __construct(
        public int $id,
        public ?Constellation $constellation,
        public ?int $elevation_degrees,
        public ?int $azimuth_degrees,
        public ?int $snr_db,
        public ?int $signal_id = null,
        public bool $used = false,
    ) {}

    public function heard(): bool
    {
        return ! is_null($this->snr_db) && $this->snr_db > 0;
    }

    public function withUsed(bool $used): self
    {
        return new self($this->id, $this->constellation, $this->elevation_degrees, $this->azimuth_degrees, $this->snr_db, $this->signal_id, $used);
    }

    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'constellation' => $this->constellation?->value,
            'elevation_degrees' => $this->elevation_degrees,
            'azimuth_degrees' => $this->azimuth_degrees,
            'snr_db' => $this->snr_db,
            'signal_id' => $this->signal_id,
            'used' => $this->used,
        ];
    }

    public static function fromArray(array $data): self
    {
        return new self(...[...$data, 'constellation' => is_null($data['constellation']) ? null : Constellation::from($data['constellation'])]);
    }
}
