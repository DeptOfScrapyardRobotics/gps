<?php

namespace DeptOfScrapyardRobotics\Sensors\GPS;

/** What the driver has made of the line since it was built. */
final readonly class GPSStatistics
{
    public function __construct(
        /** Lines that framed as sentences with a good checksum. */
        public int $sentences,
        /** Lines whose checksum did not match: noise on the wire, or bytes lost. */
        public int $checksum_failures,
        /** Lines with no start, no checksum or no address, and sentences whose fields did not read. */
        public int $malformed,
        /** Good sentences this package does not read: TXT, a maker's own, a talker it does not know. */
        public int $unread,
        /** Bytes dropped because no line ended within 255 of them: a wrong baud rate shows here. */
        public int $dropped_bytes,
        /** Completed fixes dropped because nothing took them before 32 more completed. */
        public int $dropped_fixes,
        /** Every byte the port handed over. */
        public int $bytes,
    ) {}
}
