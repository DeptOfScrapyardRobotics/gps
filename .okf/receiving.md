---
type: Concept
title: Receiving
description: The one intake every read feeds, poll(), measure(), awaitFix(), latest() and statistics(), the fix pin, and a GPS on the event loop with its mail.
tags: [receiving, intake, event-loop, mail, fix-pin]
status: draft
generated: { by: claude-opus/5.5, at: 2026-12-15T18:00:00Z }
sources:
  - id: gps
    resource: src/GPS.php
    title: GPS
  - id: transport
    resource: src/GPSTransport.php
    title: GPSTransport
  - id: pin
    resource: src/FixPin.php
    title: FixPin
  - id: watch
    resource: src/GPSWatch.php
    title: GPSWatch
  - id: timing
    resource: src/Enums/GPSTiming.php
    title: GPSTiming
---

# One intake

Every byte the port hands over goes through one intake: cut into lines, framed and checked, standard sentences typed and grouped into epochs, proprietary sentences kept for a command waiting on its answer[^gps]. Whoever reads the port (`poll()`, `measure()`, a command's wait, the loop) feeds the same intake, so nothing one takes is lost to another.

A line with no end past `LINE_BYTES` is noise or a wrong baud rate: the intake keeps from its last `$` when that could still be a line and counts the rest as dropped bytes.

# Reading

| Call | Waits | Gives |
|---|---|---|
| `poll()` | never | the epochs completed and not yet taken, oldest first |
| `measure(?timeout_ms)` | up to `EPOCH_WAIT_MS`, 3 s | the next epoch to complete after the call; it is also left for `poll()` |
| `awaitFix(timeout_ms)` | as told | the first epoch from now that `hasFix()`; a cold start takes a minute or more under open sky |
| `latest()` | never | the last epoch completed, whoever read it |
| `completedCount()` | never | epochs completed since the GPS was built |

Completed epochs are kept for `poll()` and the loop, `FIX_QUEUE` (32) at most; past it the oldest go and `dropped_fixes` counts them. A wait looks at what has arrived at least every `WAIT_SLICE_MS` (20 ms), so it sees bytes the loop took and fed to the intake meanwhile.

`GPSTransport::await()` blocks on the port's `read(1, timeout)` for the first byte, then takes what else waits with `pollBytes()`[^transport].

# Statistics

`statistics()` gives a `GPSStatistics`: `sentences` framed, `checksum_failures`, `malformed` (framing faults other than the checksum, and fields that would not read), `unread` (standard types not read), `dropped_bytes`, `dropped_fixes`, `bytes`. A climbing `checksum_failures` with `sentences` still rising is a noisy line; `bytes` rising with no `sentences` is a wrong baud rate.

# The fix pin

A MediaTek module blinks its fix pin a second high and a second low while it searches. What it does once fixed depends on the firmware: held low, or a short pulse now and then. So the pin says one thing for sure: blinking means searching[^pin]. `FixPin` keeps the last three edges; the pin is blinking when the last two were 600–1600 ms apart (`BLINK_MIN_MS`, `BLINK_MAX_MS`) and the last was within `BLINK_QUIET_MS` (2.5 s). `fixPinBlinking()` is null with no pin wired.

# On the event loop

`attach($loop, $name = 'gps', $interval_s = 0.05)` puts the receiver on the loop as a `GPSWatch` and returns it; `detach()` takes it off[^watch].

* A port whose transport `WakesOnBytes` (a tty on Linux) wakes the loop when bytes arrive. A port that cannot say how (an FT232H's) is read by a `<name>.sampler` timer every `$interval_s`.
* A wired fix pin wakes the loop on its edges when its driver `WakesOnEdges`, and a `<name>.fix_pin` timer looks at it every `FIX_PIN_CHECK_MS` (250 ms) as well, since a blink that stops makes no edge.
* Each completed epoch is mailed as a `GPSFixEvent` named `<name>.fix`, carrying the `Fix`. A fix pin that starts or stops blinking is mailed as a `GPSFixPinEvent` named `<name>.fix_pin`, carrying `blinking` and the pin's `level`. Both carry `CLOCK_MONOTONIC` nanoseconds.

# Related

* [sentences](/sentences.md) · [MediaTek](/mediatek.md) · [wiring config](/wiring-config.md)

[^gps]: GPS
[^transport]: GPSTransport
[^pin]: FixPin
[^watch]: GPSWatch
