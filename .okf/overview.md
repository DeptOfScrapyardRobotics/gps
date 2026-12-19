---
type: Module
title: Package
description: NMEA 0183 GPS driver for scrapyard-io/framework 0.12 — identity, requires, classes, the two receivers, boot, errors.
resource: src/
tags: [overview, sensor, gps, gnss, nmea, mediatek, uart]
status: draft
generated: { by: claude-fable/5.2, at: 2026-12-19T17:30:00Z }
sources:
  - id: gps
    resource: src/GPS.php
    title: GPS
  - id: mtk
    resource: src/MTKGPS.php
    title: MTKGPS
  - id: receiver
    resource: src/Enums/GPSReceiver.php
    title: GPSReceiver
  - id: exception
    resource: src/GPSException.php
    title: GPSException
---

# Identity

`dept-of-scrapyard-robotics/gps` 0.12.0, namespace `DeptOfScrapyardRobotics\Sensors\GPS\`. Requires `gpio/contracts`, `gpio/integrated-circuits`, `gpio/nuts-and-bolts` ^0.12.0 and `venusian-voyager/contracts`, `venusian-voyager/nuts-and-bolts`, `venusian-voyager/vessel` ^0.12.0. `gpio/uart` (the port), `gpio/digital` (the fix pin), `venusian-voyager/io-pools` (the loop) and the adapters are `suggest`.

New in 0.12.0; no earlier release.

# Two receivers

| Slug | Class | For |
|---|---|---|
| `gps` | `GPS` | any receiver that sends NMEA 0183: listens, never writes[^gps] |
| `mtk-gps` | `MTKGPS` | MediaTek's MT3318, MT3329, MT3339, MT3333 and modules built on them, Adafruit's Ultimate GPS among them: `GPS` plus PMTK commands[^mtk] |

`GPSReceiver` names both: catalog slug and class[^receiver].

# Classes

| Class | Role |
|---|---|
| `GPS` | `Bootable` + `Sensor`: the intake, `poll()`, `measure()`, `awaitFix()`, `latest()`, `statistics()`, the fix pin, `attach()` |
| `MTKGPS` | PMTK commands and queries, baud rate, output, restarts, standby: [MediaTek](/mediatek.md) |
| `GPSTransport` | the port, its rate, `await()`, `wakes()`, and reopening it at another rate |
| `NmeaSentence` | one framed line: address, fields, `frame()`, `checksum()`, `compose()` |
| `NmeaFields` | typed reads of a sentence's fields: text, numbers, a letter from a set, latitude, longitude, time, date |
| `Sentences\GGA`, `GLL`, `GSA`, `GSV`, `RMC`, `VTG`, `ZDA` | the sentences read: [sentences](/sentences.md) |
| `FixAssembler` | groups sentences into epochs |
| `Fix` | one epoch: position, altitude, quality, dilution, speed, course, the satellites, the sentences it came from |
| `Satellite`, `UtcTime`, `UtcDate` | values |
| `FixPin` | the module's fix pin: blinking means searching |
| `GPSWatch` | a GPS on the event loop |
| `GPSFixEvent`, `GPSFixPinEvent` | mail: `<name>.fix`, `<name>.fix_pin` |
| `GPSStatistics` | counts: sentences, checksum failures, malformed, unread, dropped bytes and fixes, bytes |
| `MTK\*` | `MTKAck`, `MTKRelease`, `MTKNmeaOutput`, `MTKPeriodicMode`, `MTKEphemerisExtension` |

# Boot

`GPS` boot listens up to `BOOT_LISTEN_MS` (3 s) for one good sentence. It throws `silent()` when no byte came, and `noSentences()` when bytes came but none framed, which is nearly always a wrong baud rate. `MTKGPS` boot then asks for the firmware release (PMTK605); a receiver that does not answer is not MediaTek's, and the error says to conjure `gps` instead. Then it sets the configured output and fix interval, in that order.

`close()` releases nothing: the port and the fix pin belong to their drivers.

# Errors

`GPSException` descends from `GeneralPurposeIO\Contracts\IntegratedCircuits\CircuitException`[^exception]. A line that fails to frame carries its `LineFault` (`NO_START`, `TOO_LONG`, `NO_CHECKSUM`, `BAD_CHECKSUM`, `BAD_ADDRESS`); the intake counts those rather than throwing. Commands throw `noAnswer()` with what they waited for, and `refused()` with the receiver's `MTKAckFlag`.

# Related

* [sentences](/sentences.md) · [receiving](/receiving.md) · [MediaTek](/mediatek.md) · [wiring config](/wiring-config.md)

[^gps]: GPS
[^mtk]: MTKGPS
[^receiver]: GPSReceiver
[^exception]: GPSException
