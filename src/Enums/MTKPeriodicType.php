<?php

namespace DeptOfScrapyardRobotics\Sensors\GPS\Enums;

/**
 * PMTK225's operation mode. The backup modes stop the receiver until it is woken by hardware, and AlwaysLocate
 * needs the module's backup supply: MediaTek says these need circuits of their own.
 */
enum MTKPeriodicType: int
{
    case NORMAL = 0;
    case PERIODIC_BACKUP = 1;
    case PERIODIC_STANDBY = 2;
    case PERPETUAL_BACKUP = 4;
    case ALWAYS_LOCATE_STANDBY = 8;
    case ALWAYS_LOCATE_BACKUP = 9;

    /** Whether the mode takes run and sleep times. */
    public function periodic(): bool
    {
        return in_array($this, [self::PERIODIC_BACKUP, self::PERIODIC_STANDBY], true);
    }
}
