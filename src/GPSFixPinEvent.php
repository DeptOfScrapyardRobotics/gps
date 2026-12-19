<?php

namespace DeptOfScrapyardRobotics\Sensors\GPS;

use Voyager\Contracts\Signals\NamedSignal;

/**
 * The fix pin started or stopped blinking, mailed as <source>.fix_pin. Blinking means the receiver is searching;
 * stopped means it found a fix, or lost power: the fixes say which. $level is the pin's level when it was looked at.
 */
final readonly class GPSFixPinEvent implements NamedSignal
{
    public function __construct(
        public string $source,
        public bool $blinking,
        public bool $level,
        public int|float $timestamp_ns,
    ) {}

    public function name(): string
    {
        return "{$this->source}.fix_pin";
    }

    public function uuid(): string
    {
        $timestamp = is_float($this->timestamp_ns) ? sprintf('%.0f', $this->timestamp_ns) : $this->timestamp_ns;

        return "{$this->name()}.{$timestamp}";
    }

    public function toData(): array
    {
        return get_object_vars($this);
    }

    public static function fromData(array $data): static
    {
        return new static(...$data);
    }
}
