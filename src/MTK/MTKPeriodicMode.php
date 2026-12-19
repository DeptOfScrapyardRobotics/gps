<?php

namespace DeptOfScrapyardRobotics\Sensors\GPS\MTK;

use DeptOfScrapyardRobotics\Sensors\GPS\Enums\MTKPeriodicType;
use DeptOfScrapyardRobotics\Sensors\GPS\GPSException;

/**
 * PMTK225 as one value: the mode, and for the two periodic modes how long to run and to sleep, with an optional
 * second pair the receiver uses while it still gathers ephemeris after a cold start. A time is 0 (off) or 1,000 to
 * 518,400,000 ms, and a second run time is longer than the first.
 */
final readonly class MTKPeriodicMode
{
    public function __construct(
        public MTKPeriodicType $type,
        public int $run_ms = 0,
        public int $sleep_ms = 0,
        public int $second_run_ms = 0,
        public int $second_sleep_ms = 0,
    ) {
        foreach (['run_ms' => $run_ms, 'sleep_ms' => $sleep_ms, 'second_run_ms' => $second_run_ms, 'second_sleep_ms' => $second_sleep_ms] as $name => $ms) {
            if ($ms !== 0 && ($ms < 1_000 || $ms > 518_400_000)) {
                throw GPSException::settingOutOfRange("PMTK225 {$name}", $ms, 1_000, 518_400_000);
            }
        }

        if ($type->periodic() && ($run_ms === 0 || $sleep_ms === 0)) {
            throw GPSException::malformed('PMTK225', 'needs a run time and a sleep time in a periodic mode');
        }

        if ($second_run_ms !== 0 && $second_run_ms <= $run_ms) {
            throw GPSException::malformed('PMTK225', "needs a second run time longer than the first ({$run_ms} ms)");
        }
    }

    public static function normal(): self
    {
        return new self(MTKPeriodicType::NORMAL);
    }

    /** @return list<int> */
    public function fields(): array
    {
        return $this->type->periodic()
            ? [$this->type->value, $this->run_ms, $this->sleep_ms, $this->second_run_ms, $this->second_sleep_ms]
            : [$this->type->value];
    }
}
