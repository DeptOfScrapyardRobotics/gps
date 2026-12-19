---
type: Runbook
title: Testing
description: The suite on a scripted MediaTek receiver over a socket-pair port, fake fix pins and a real event loop, on the published 0.12 components; CI on Ubuntu and macOS.
tags: [testing, pest, ci]
status: draft
generated: { by: claude-fable/5.2, at: 2026-12-19T19:30:00Z }
sources:
  - id: pest
    resource: tests/Pest.php
    title: tests/Pest.php
  - id: support
    resource: tests/Support/
    title: tests/Support
  - id: composer
    resource: composer.json
    title: Package manifest
---

# Rule

No hardware. `tests/Support` holds:

* `FakeReceiver`: a MediaTek receiver as the PMTK reference describes it. Each idle turn sends one epoch (GGA, GLL, GSA, GSV, RMC, VTG, as its output allows) and moves its clock on by the fix interval; it answers a setting with PMTK001 and a query with its data packet, follows baud changes, standby and restarts. Switched to another make, it sends NMEA and ignores PMTK. A port opened at another rate than it talks at gets bytes that never frame, as on a real wire.
* `FakeSerialPort`: a `UARTTransport` whose far end is the other half of a socket pair with the receiver on it. Waiting on the port gives the receiver a turn. A port on device `ftdi` is sampled and has no stream.
* `FakeFixPin`: a Linux-style pin that wakes the loop through a stream, or a sampled one; each edge carries the time the test gives it, so a blink needs no sleeping.
* The UART and digital connection drivers and factories the `uart()` factories resolve, recording what they opened.

The sentences are tested on gpsd's and MediaTek's own printed examples, whose checksums check the framing independently.

A test on the event loop runs it through `runUntil()` in `tests/Pest.php`: until what the test expects has happened, or a five-second deadline. No test stops a loop at a fixed moment and counts what arrived by then, and none bounds elapsed time from above: a slow machine only takes longer. A test that expects nothing to arrive waits on something else that did happen, such as the epochs the receiver sent.

# Running it

The `gpio/*` and `venusian-voyager/*` 0.12 components are on Packagist, so the suite needs no path repository:

* `composer update`, then `vendor/bin/pest`, both with the PHP under test. A release covers PHP 8.4, 8.5 and 8.6, each NTS and ZTS. Composer resolves for the PHP that runs it, so update again when the series changes.
* Afterwards delete `vendor/` and `composer.lock`: the repo keeps neither. A scratch copy keeps them out of it; make the copy from the working tree (rsync or cp), not `git archive`: `.gitattributes` export-ignores `tests/`, so an archive has no suite.

# CI

`.github/workflows/tests.yml` runs the suite on every push and pull request: Ubuntu 24.04 and macOS 15, PHP 8.4, 8.5 and 8.6, NTS and ZTS. On Ubuntu the PHP comes from packages.sury.org and the thread-safe one from the php-io-extensions apt repository; on macOS from Homebrew and, thread-safe, from shivammathur/php. No extension is installed: the suite needs none.

# Related

* [hardware smoke](/runbooks/hardware-smoke.md)
