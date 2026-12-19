---
type: Concept
title: MediaTek
description: MTKGPS — PMTK commands that wait for their PMTK001, queries that wait for their data packet, the baud rate and the port following it, output, restarts, standby, and what boot sets.
tags: [mediatek, pmtk, mt3339, commands, baud]
status: draft
generated: { by: claude-opus/5.5, at: 2026-12-15T21:40:00Z }
sources:
  - id: mtk
    resource: src/MTKGPS.php
    title: MTKGPS
  - id: packet
    resource: src/Enums/MTKPacket.php
    title: MTKPacket
  - id: output
    resource: src/MTK/MTKNmeaOutput.php
    title: MTKNmeaOutput
  - id: transport
    resource: src/GPSTransport.php
    title: GPSTransport
---

# Packets

A PMTK packet is a proprietary sentence: `$PMTK` and a three-digit type, then fields, then the checksum. `MTKPacket` names the types the driver uses, from MediaTek's PMTK command reference[^packet]; `address()` gives `PMTK220` and so on.

| Call | Sends | Waits for |
|---|---|---|
| `command($packet, $fields, ?timeout_ms)` | the packet | its `PMTK001`; anything but `SUCCEEDED` throws `refused()` with the flag |
| `query($packet, $answer, $fields, ?timeout_ms)` | the query | the `$answer` packet; a `PMTK001` for the query instead throws `refused()` |
| `send($packet, $fields)` | the packet | nothing |

A wait drops the proprietary sentences kept before the packet went out, so it only sees what came after. Sentences that arrive during a wait still complete epochs. The wait is `COMMAND_WAIT_MS`, 1 s, unless told otherwise. `MTKAckFlag`: `INVALID` (0), `UNSUPPORTED` (1), `FAILED` (2), `SUCCEEDED` (3)[^mtk].

Settings last until power is removed, unless the module has a backup supply: MediaTek's firmware keeps none across a power cycle.

# Settings

| Method | Packet | Notes |
|---|---|---|
| `ping()` | 000 | whether the command channel works |
| `release()` | 605 → 705 | firmware release, build id, internal fields; asked once, then kept |
| `setFixInterval(ms)` | 220 | 100 to 10,000; refused before sending when one epoch's bytes at that rate exceed the baud rate, measured on an epoch that began after the last output change |
| `setBaudRate(MTKBaudRate)`, `restoreDefaultBaudRate()` | 251 | the port follows: [below](#the-baud-rate) |
| `setOutput(MTKNmeaOutput)`, `output()`, `restoreDefaultOutput()` | 314, 414 → 514 | how often each sentence is sent; the learned epoch end is forgotten |
| `setSbas()`, `sbas()` | 313, 413 → 513 | MediaTek notes SBAS works only at a 1 Hz fix rate |
| `setSbasMode()`, `sbasMode()` | 319, 419 → 519 | `TESTING`, `INTEGRITY` |
| `setDgpsSource()`, `dgpsSource()` | 301, 401 → 501 | `NONE`, `RTCM`, `WAAS` |
| `setNavigationThreshold(m/s)`, `navigationThreshold()` | 386 or 397, 447 → 527 | 0, 0.2 … 1.0, 1.5, 2.0; sends 386 (MT3339) and 397 (MT3318, MT3329) when 386 is invalid or unsupported |
| `setDatum()`, `datum()` | 330, 430 → 530 | `MTKDatum` or a number 0–221 |
| `setAic()` | 286 | active interference cancellation (MT3339) |
| `setEasy()`, `easy()` | 869 | EASY ephemeris prediction; needs the backup supply and 1 Hz (MT3339) |
| `setQzss()`, `setQzssNmea()` | 352, 351 | QZSS search, QZSS sentences (MT3339); 352 takes 0 for on |
| `setPeriodicMode(MTKPeriodicMode)` | 225 | `NORMAL`, periodic backup or standby, perpetual backup, AlwaysLocate |
| `setEphemerisExtension(MTKEphemerisExtension)` | 223 | satellites, SNR, extension and gap in ms |

`MTKNmeaOutput::only('RMC', 'GGA')` sends each named sentence once a fix and nothing else; `with($type, $every)` changes one, 0 for never. GLL, RMC, VTG, GGA, GSA and GSV have a field; ZDA has none in the reference and is refused[^output]. The MT3339 reference gives PMTK314 and PMTK514 nineteen fields; an MT3333 (firmware `AXN_5.1.6_3333`) answers PMTK414 with twenty-two. `fromFields()` takes nineteen or more: the first six named, 6–17 `reserved`, 18 the channel status, the rest `extra`, each kept as read. `fields()` gives back as many as were read, so a read-then-write changes only what was asked. `only()` builds nineteen.

# The baud rate

`setBaudRate()` sends PMTK251, waits for the packet to leave at the old rate, reopens the port at the new rate and listens for a sentence there. If none comes in `BOOT_LISTEN_MS`, the port goes back to the old rate and the call throws, saying so. A full cold start (`restart(MTKRestart::FULL_COLD)`) and `standby()` bring the receiver's default rate back, so the port follows to `default_baud` there too.

Only a conjured GPS can reopen its port: `GPSTransport` was handed how, through the same driver and device[^transport]. A GPS built on a port it was handed refuses, before sending, any change that would move the receiver to another rate.

# Restarts and standby

`restart(MTKRestart)` sends PMTK101 (hot), 102 (warm), 103 (cold) or 104 (full cold) and waits up to `RESTART_WAIT_MS`, 5 s, for the start-up message, `PMTK010,001`; half a line and half an epoch are dropped. `standby()` sends PMTK161,0: the receiver sleeps until a byte arrives. `wake()` sends CR LF and listens for a sentence.

# Boot

`MTKGPS` boot listens for a sentence, asks for the release, then sets `sentences` and `fix_interval_ms` from config when they are not null, output first, so the interval check measures the new epoch[^mtk].

# Related

* [receiving](/receiving.md) · [wiring config](/wiring-config.md)

[^packet]: MTKPacket
[^mtk]: MTKGPS
[^output]: MTKNmeaOutput
[^transport]: GPSTransport
