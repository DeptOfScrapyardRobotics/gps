---
type: Runbook
title: Hardware smoke
description: Proving a change on the bench — a MediaTek module on the Raspberry Pi Zero 2 W's mini UART with its fix pin on GPIO16, through a sketch in a bench app.
tags: [hardware, smoke, raspberry-pi, uart, mediatek]
status: draft
generated: { by: claude-opus/5.5, at: 2026-12-15T21:40:00Z }
sources:
  - id: mtk
    resource: src/MTKGPS.php
    title: MTKGPS
  - id: watch
    resource: src/GPSWatch.php
    title: GPSWatch
---

# Rule

The Pest suite stays hardware-free. The receiver is proven by a sketch outside this repo, never committed here.

# Bench

| Bench | Receiver | Port | Fix pin |
|---|---|---|---|
| Raspberry Pi Zero 2 W (`pi0`), driver `native` | Adafruit Ultimate GPS, MT3333, firmware `AXN_5.1.6_3333_18041700`, 9600 baud | `/dev/serial0` → `ttyS0`, the mini UART on GPIO14 and 15 | GPIO16, gpiochip0 |

`enable_uart=1` in `config.txt`, no login console on the port, the user in `dialout`. The Pi Zero also carries a hat; GPIO16 is free of it.

A healthy module sends its NMEA once a second from power-up, fix or not, and blinks its fix pin a second high and a second low while it searches. On this bench it has twice gone silent (`rx:0`, fix pin held low, no answer to PMTK000) until its ground was reseated.

`/dev/serial0` is `ttyS0`, the mini UART, on header pins 8 and 10. The PL011 is on GPIO30–33 and held by Bluetooth, so there is no `ttyAMA0`; `dtoverlay=disable-bt` would put it on the header pins instead.

Before blaming the driver, look at the wire: `sudo cat /proc/tty/driver/serial` counts the bytes the port has received (`rx:`), at any baud rate. `rx:0` after several seconds means nothing reaches the Pi's RX: power, ground or the TX wire.

# The sketch

A Venusian app with `ScrapyardIOServiceProvider`, `ScrapyardLinuxServiceProvider` and `GPSServiceProvider`, and `config/circuits/mtk-gps.php` naming `native`, device `/dev/serial0`, baud 9600, `fix_pin` enabled on `native`, device 0, pin 16. Run it with `RUNNER=rocket`. The sketch:

1. `app('circuit')->conjure('mtk-gps')`, timed; the firmware release.
2. `ping()`, timed.
3. Three `measure()` calls, timed: time, date, whether fixed, position, satellites used and in view, HDOP, bytes and the sentences in the epoch.
4. `output()`, `fixPinBlinking()`, `statistics()`, and whether the port wakes the loop.
5. `attach(app('event-loop'))`; 5 s of `<name>.fix` and `<name>.fix_pin` mail, and the gaps between fixes.

# Live reference

Adafruit Ultimate GPS, 2026-12-15, the whole sketch:

| Step | Result |
|---|---|
| conjure and boot, with the release query | 787–866 ms |
| `ping()` | 41–42 ms |
| `measure()` | 680–1342 ms each: the wait for the next epoch to end, at 1 Hz |
| `output()` | 85 ms; GGA, GSA, RMC, VTG every fix, GSV every fifth, GLL off; twenty-two fields |
| an epoch | GNGGA, GPGSA, GLGSA, GNRMC, GNVTG, 185–289 bytes; with GPGSV and GLGSV every fifth, 487–623 bytes |
| a fix | 9–10 satellites used, 18 in view and 14 heard, HDOP 0.82–1.1, from GPS and GLONASS |
| statistics after the steps | 29 sentences, no checksum failures, nothing malformed, unread or dropped |
| the loop | the port wakes it; 8 `gps.fix` letters in 5 s, the first three the epochs `measure()` had left, then one every 995 ms (median); one `gps.fix_pin`, not blinking, low |

Before the fix, the same epochs carried an empty position, and the first run's PMTK514 refused to parse until `fromFields()` took twenty-two fields.

With the module silent, step 1 refuses after `BOOT_LISTEN_MS` with `silent()`, naming the port and rate.

# Related

* [receiving](/receiving.md) · [MediaTek](/mediatek.md)
