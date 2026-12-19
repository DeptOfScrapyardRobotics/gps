<?php

namespace DeptOfScrapyardRobotics\Sensors\GPS;

use Voyager\Contracts\Signals\NamedSignal;

/** One completed epoch, mailed as <source>.fix: gps.fix. $timestamp_ns is when its last sentence was read. */
final readonly class GPSFixEvent implements NamedSignal
{
    public function __construct(
        public string $source,
        public Fix $fix,
        public int|float $timestamp_ns,
    ) {}

    public function name(): string
    {
        return "{$this->source}.fix";
    }

    public function uuid(): string
    {
        $timestamp = is_float($this->timestamp_ns) ? sprintf('%.0f', $this->timestamp_ns) : $this->timestamp_ns;

        return "{$this->name()}.{$timestamp}";
    }

    public function toData(): array
    {
        return ['source' => $this->source, 'fix' => $this->fix->toArray(), 'timestamp_ns' => $this->timestamp_ns];
    }

    public static function fromData(array $data): static
    {
        return new static($data['source'], Fix::fromArray($data['fix']), $data['timestamp_ns']);
    }
}
