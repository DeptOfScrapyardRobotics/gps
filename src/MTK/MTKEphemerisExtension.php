<?php

namespace DeptOfScrapyardRobotics\Sensors\GPS\MTK;

use DeptOfScrapyardRobotics\Sensors\GPS\GPSException;

/**
 * PMTK223 as one value: when the receiver stays awake longer to gather ephemeris, which MediaTek pairs with PMTK225.
 * It extends once this many satellites lack ephemeris (1 to 4) and one is heard above this SNR (25 to 30 dB), by
 * up to extension_ms (40,000 to 180,000), at most once every gap_ms (0 to 3,600,000). The defaults are MediaTek's.
 */
final readonly class MTKEphemerisExtension
{
    public function __construct(
        public int $satellites = 1,
        public int $snr_db = 30,
        public int $extension_ms = 180_000,
        public int $gap_ms = 60_000,
    ) {
        foreach ([['satellites', $satellites, 1, 4], ['snr_db', $snr_db, 25, 30], ['extension_ms', $extension_ms, 40_000, 180_000], ['gap_ms', $gap_ms, 0, 3_600_000]] as [$name, $value, $least, $most]) {
            if ($value < $least || $value > $most) {
                throw GPSException::settingOutOfRange("PMTK223 {$name}", $value, $least, $most);
            }
        }
    }

    /** @return list<int> */
    public function fields(): array
    {
        return [$this->satellites, $this->snr_db, $this->extension_ms, $this->gap_ms];
    }
}
