---
okf_version: "0.2"
---

# dept-of-scrapyard-robotics/gps

NMEA 0183 GPS receiver driver for `scrapyard-io/framework` 0.12, over a serial port. Every line is framed and its checksum checked, standard sentences are read into typed fields, sentences are grouped into one `Fix` per epoch the way gpsd finds where an epoch ends, and MediaTek receivers (MT3318, MT3329, MT3339, MT3333) are set up with PMTK commands that wait for their answer. A port that can wake the event loop does; each fix, and a fix pin that starts or stops blinking, arrives as mail.

Read this index first, open only the concepts the task needs. Every concept `status: draft` until a human verifies it.

# Concepts

* [Package](overview.md) - identity, requires, classes, the two receivers, boot, errors.
* [Sentences](sentences.md) - framing and checksums, the seven sentences read, talkers and constellations, how epochs end.
* [Receiving](receiving.md) - one intake, poll(), measure(), awaitFix(), latest(), statistics, the fix pin, the event loop and mail.
* [MediaTek](mediatek.md) - PMTK commands and queries, acknowledgements, baud rate and the port following it, standby, restarts, boot settings.
* [Wiring config](wiring-config.md) - circuits.gps and circuits.mtk-gps keys, the uart() factories, a shared port, the fix pin, provider.

# Runbooks

* [Testing](runbooks/testing.md) - a scripted receiver, a fake port and pins, a real event loop; Pest on PHP 8.4 to 8.6, NTS and ZTS, and the CI workflow.
* [Hardware smoke](runbooks/hardware-smoke.md) - the Adafruit Ultimate GPS (MT3333) on the Pi Zero 2 W's mini UART, the fix pin on GPIO16.

# Log

* [log.md](log.md)
