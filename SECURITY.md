# Security Policy

## Supported versions

gps is pre-1.0. No 0.x release receives security fixes or advisories; fixes land in the
next release line. Security support starts with 1.0.

| Version | Security fixes |
|---------|----------------|
| < 1.0   | No             |

## Reporting a vulnerability

Please don't open a public issue for a security problem.

Report it privately through GitHub: the **Report a vulnerability** button on this repository's
**Security** tab. If that isn't available, email **info@projectsaturnstudios.com**.

Include what you found, the affected version, the adapter and hardware in use, and steps to
reproduce. Reports are read and weighed for the release line in development; before 1.0 there is
no response-time commitment.

## Security model

gps is plain PHP. It reads NMEA sentences and writes MediaTek PMTK commands through the serial port
and pin transports `scrapyard-io/framework` hands it, and holds no native code of its own. What a
PHP process may touch is decided below it: the adapter (`microscrap/scrapyard-linux` over ext-posi,
`microscrap/scrapyard-ftdi` over ext-ftdi) and the operating system's permissions on the tty, GPIO
or USB device. Grant those through the `dialout` group or udev rules scoped to the hardware, not by
running PHP as root.

- **Configuration is trusted input.** `conjure()` opens whatever port, baud rate and fix pin the
  `circuits.gps` / `circuits.mtk-gps` config names. Keep that config under the app's control.
- **What the receiver sends is untrusted input.** Every sentence's checksum is checked, a line is
  dropped past 255 bytes, a field that does not parse drops its sentence, and a receiver that
  never stops talking cannot hold a call past its timeout.
- **Commands are checked.** Each PMTK setting refuses values outside the ranges MediaTek's command
  reference gives, and a refused command throws with the receiver's answer.

A report is in scope when this package sends a command it was not asked to, or lets a
well-formed call change the receiver's configuration in a way it did not ask for. Weaknesses in an
adapter or extension belong to that package's own policy.
