---
type: Concept
title: Sentences
description: How a line becomes a checked NmeaSentence, the seven standard sentences read into typed fields, talkers and constellations, and how sentences are grouped into one Fix per epoch.
tags: [nmea, sentences, checksum, epoch, gnss]
status: draft
generated: { by: claude-opus/5.5, at: 2026-12-15T18:00:00Z }
sources:
  - id: sentence
    resource: src/NmeaSentence.php
    title: NmeaSentence
  - id: fields
    resource: src/NmeaFields.php
    title: NmeaFields
  - id: assembler
    resource: src/FixAssembler.php
    title: FixAssembler
  - id: fix
    resource: src/Fix.php
    title: Fix
  - id: constellation
    resource: src/Enums/Constellation.php
    title: Constellation
---

# Framing

A line is `$` (or `!`), an address, comma-separated fields, `*`, two hex digits and CR LF. The checksum is the XOR of every byte between the start and the `*`. `NmeaSentence::frame()` reads from the line's last `$` or `!`, so noise before it is ignored, and refuses with a `LineFault`[^sentence]:

| Fault | When |
|---|---|
| `NO_START` | no `$` or `!` |
| `TOO_LONG` | longer than `LINE_BYTES`, 255: MediaTek's packet limit. NMEA's own 82 is passed by many receivers, so it is not enforced |
| `NO_CHECKSUM` | no `*` followed by two hex digits |
| `BAD_CHECKSUM` | the XOR differs; case is ignored |
| `BAD_ADDRESS` | the address is not a letter and two or more letters or digits |

An address starting with `P` is proprietary (`PMTK001`, `PGTOP`). Otherwise its first two letters are the talker and the rest the sentence type: `GNRMC` is talker `GN`, type `RMC`. `compose()` builds a line from an address and fields, checksum and CR LF included; that is how PMTK commands are written.

# Fields

`NmeaFields` reads a field by index and returns null for an empty one[^fields]. `latitude()` and `longitude()` read `ddmm.mmmm` / `dddmm.mmmm` with the hemisphere after it, south and west negative; the minutes are the two digits left of the point, so a receiver that drops leading zeros on the degrees still reads right. `time()` reads `hhmmss` with any decimals into `UtcTime`; `date()` reads `ddmmyy` into `UtcDate`. A field that is present but malformed throws, and the intake counts the sentence as malformed.

# The seven sentences

| Type | Gives |
|---|---|
| `GGA` | time, position, `FixQuality`, satellites used, HDOP, altitude above mean sea level, geoid separation, DGPS age and station |
| `RMC` | time, valid, position, speed in knots, course, date, magnetic variation, `PositioningMode`, navigation status (NMEA 4.10) |
| `GSA` | `SelectionMode`, `FixType` (none, 2D, 3D), the satellite ids used, PDOP, HDOP, VDOP, the system id (NMEA 4.10) |
| `GSV` | one part of the satellites in view: elevation, azimuth, SNR per satellite; the signal id (NMEA 4.10) |
| `GLL` | position, time, valid, mode |
| `VTG` | course true and magnetic, speed in knots and km/h, mode; both the NMEA 2.3 form and the older one with no unit letters |
| `ZDA` | time, full date, local zone |

Each is built by `SentenceType::class()::fromSentence()`. Other types are counted as `unread` and kept nowhere.

# Talkers and constellations

`Talker`: `GP` GPS, `GL` GLONASS, `GA` Galileo, `GB` and `BD` BeiDou, `GQ` QZSS, `GI` NavIC, `GN` combined. `Constellation::ofSatellite()` gives a satellite's system: a single-system talker names it, except that GPS receivers number SBAS 33–64 on `GP`; on `GP` and `GN` the id ranges decide (1–32 GPS, 33–64 SBAS, 65–96 GLONASS, 193–200 QZSS, 201–235 and 401–437 BeiDou, 301–336 Galileo), as in gpsd's NMEA table[^constellation]. A `GSA` with a system id names its system outright.

# Epochs

A receiver sends a burst of sentences per fix, an epoch, and NMEA marks no end. `FixAssembler` finds it the way gpsd does[^assembler]:

1. A sentence whose UTC time differs from the epoch's starts the next one.
2. A sentence the epoch already holds starts the next one. This works before the receiver knows the time and sends its times empty. A `GSV` part counts by its number; a `GSA` counts by its system, so a receiver solving with two systems sends two per epoch.
3. The sentence that ended the last epoch is learned, and ends this one as soon as it arrives: after the first epoch a fix is out the moment its last sentence lands, not when the next epoch begins. The last part of a `GSV` group is one end whatever the group's length.

The epoch the stream was joined in is dropped, since its start was missed. A restart or a reopened port resets the assembler; a change to what the receiver sends unlearns the end.

# The fix

`Fix::fromSentences()` keeps the first sentence of each type in the epoch and takes each field from the first that carries it[^fix]: position and time from `GGA`, then `RMC`, then `GLL` (time also from `ZDA`); the date from `ZDA`, then `RMC`; speed and course from `RMC`, then `VTG`; HDOP from `GGA`, then `GSA`; altitude, geoid separation and quality from `GGA` only; fix type, PDOP and VDOP from the first `GSA`. A satellite is used when any `GSA` in the epoch lists it. `hasFix()` is true when a position is present, `GSA` does not say no fix, and `GGA`'s quality says fixed, or with no `GGA`, `RMC`'s or `GLL`'s status is `A`. `at()` gives the UTC instant when the epoch carried a date. `satellitesOf()` filters the sky by constellation and by whether each was used, which `GSA` decides. `bytes` is what the epoch took on the wire, which `MTKGPS::setFixInterval()` uses. `toArray()` and `fromArray()` carry a fix through mail.

# Related

* [receiving](/receiving.md) · [MediaTek](/mediatek.md)

[^sentence]: NmeaSentence
[^fields]: NmeaFields
[^assembler]: FixAssembler
[^fix]: Fix
[^constellation]: Constellation
