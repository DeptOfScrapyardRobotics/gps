# Log

## 2026-12-19

* **Version**: 0.12.0 with the scrapyard-io 0.12 ecosystem: `version` 0.12.0, `dev-main` → `0.12.x-dev`; `gpio/*`, `venusian-voyager/*` and the `microscrap/*` suggestions `^0.12.0`; PHP `~8.4.27||^8.5.12`, the framework's floor; Pest v5, since Pest 4 does not install on PHP 8.6. The rebuild logged below as 0.11.5 was never tagged: 0.12.0 is its first release. CI is new: Ubuntu 24.04 and macOS 15, PHP 8.4, 8.5 and 8.6, NTS and ZTS. [testing](/runbooks/testing.md): the suite installs from Packagist, with no path repository. No API change.
* **Verified**: 84 passed on PHP 8.4, 8.5 and 8.6, each NTS and ZTS, on macOS, and on Ubuntu 24.04 with PHP 8.4 NTS, 8.4 ZTS and 8.5 ZTS, on `gpio/*` 0.12.1, `venusian-voyager/*` 0.12.0 and Pest 5.4.0 from Packagist. No bench was run on 0.12.
* **Correction**: the four loop tests stopped the loop at a fixed 0.15 or 0.45 s and counted the mail by then; GitHub's macOS runners delivered one fix where four were expected. [testing](/runbooks/testing.md): they run through `runUntil()` until their outcome, with a five-second deadline, and the fix pin's blink has a second of margin. Each was checked to fail with its behavior removed, and to pass with every core busy. No source changed.

## 2026-12-15

* **Update**: an MT3333 answers PMTK414 with twenty-two fields, where the MT3339 reference gives nineteen. `MTKNmeaOutput::fromFields()` takes nineteen or more and keeps the rest in `extra`; `fields()` writes back as many as were read. [MediaTek](/mediatek.md).
* **Verified**: live on an Adafruit Ultimate GPS (MT3333, `AXN_5.1.6_3333_18041700`) on the Pi Zero 2 W's `/dev/serial0`: boot and the release query, `ping()`, three `measure()` epochs of GN, GP and GL sentences. [hardware smoke](/runbooks/hardware-smoke.md#live-reference).
* **Creation**: 0.11.5, on `gpio/*` ^0.11.5. `GPS` for any NMEA 0183 receiver and `MTKGPS` for MediaTek's, conjured as `gps` and `mtk-gps` from config. [overview](/overview.md), [sentences](/sentences.md), [receiving](/receiving.md), [MediaTek](/mediatek.md), [wiring config](/wiring-config.md), both runbooks.
* **Creation**: one intake for every read; checked framing with `LineFault`; GGA, GLL, GSA, GSV, RMC, VTG and ZDA read into typed fields, NMEA 4.10 system and signal ids included; epochs grouped as gpsd groups them; a fix pin read as blinking or not; a port that `WakesOnBytes` wakes the loop, others get a sampler; `<name>.fix` and `<name>.fix_pin` mail.
* **Creation**: PMTK commands that wait for PMTK001, queries that wait for their data packet, the baud rate with the port following it, standby, restarts, and boot settings for output and fix interval.
* **Verified**: the suite on PHP 8.4 NTS, 8.4 ZTS and 8.5. On the Pi Zero 2 W bench, conjuring through the catalog, opening `/dev/serial0` and boot's refusal of a silent port, before the receiver's ground was reseated.
