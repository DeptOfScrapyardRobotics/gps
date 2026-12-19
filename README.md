# gps

[![Latest Version on Packagist](https://img.shields.io/packagist/v/dept-of-scrapyard-robotics/gps.svg)](https://packagist.org/packages/dept-of-scrapyard-robotics/gps)
[![License](https://img.shields.io/packagist/l/dept-of-scrapyard-robotics/gps.svg)](LICENSE)

Read GPS receivers from PHP over a serial port, using the ScrapyardIO GPIO framework.

Describe the wiring in a config file, ask the circuit catalog for the receiver, and call `measure()`. Every line is checked against its checksum, the standard NMEA 0183 sentences are read into typed fields, and the sentences a receiver sends for one fix are grouped into one `Fix`. MediaTek receivers (MT3318, MT3329, MT3339, MT3333 and the many modules built on them, such as Adafruit's Ultimate GPS) can also be set up with PMTK commands, each of which waits for the receiver's answer. On the event loop, a serial port wakes the loop when bytes arrive, and each fix arrives as mail.

## Requirements

- PHP 8.4, 8.5 or 8.6, thread-safe or not (8.4.27 or 8.5.12 at least, the framework's floor)
- A Venusian 0.12 application with the `scrapyard-io/framework` 0.12 components (`gpio/uart`, `gpio/digital` for the fix pin, `gpio/integrated-circuits`)
- An adapter for your hardware:
  - `microscrap/scrapyard-linux` (driver `native`) for a serial port on a Raspberry Pi or other Linux board
  - `microscrap/scrapyard-ftdi` (driver `ftdi`) for the UART on an FT232H and its kin
- `venusian-voyager/io-pools` 0.12 to put the receiver on the event loop

## Installation

```bash
composer require dept-of-scrapyard-robotics/gps
php computer vendor:publish --tag=gps-config
```

The service provider is discovered automatically. It merges a wiring config for each receiver under `circuits.gps` and `circuits.mtk-gps`, and registers both with the circuit catalog. Publishing writes `config/circuits/gps.php` and `mtk-gps.php`, each with `driver => 'none'` until you fill in your bench.

| Slug | Class | For |
|---|---|---|
| `gps` | `GPS` | any receiver that sends NMEA 0183; it only listens |
| `mtk-gps` | `MTKGPS` | MediaTek receivers: everything `GPS` does, plus PMTK commands |

## Quick start

An Adafruit Ultimate GPS on a Raspberry Pi's serial port, with its FIX pin on GPIO16:

```php
// config/circuits/mtk-gps.php
return [
    'default_config' => 'uart',
    'configs' => [
        'uart' => [
            'driver' => 'native',
            'device' => '/dev/serial0',
            'baud' => 9_600,
            'fix_pin' => ['enabled' => true, 'driver' => 'native', 'device' => 0, 'pin' => 16],
            'fix_interval_ms' => null,
            'sentences' => null,
        ],
    ],
];
```

```php
$gps = app('circuit')->conjure('mtk-gps');   // heard, and known to be MediaTek's

$fix = $gps->measure();          // the next fix to complete
$fix->hasFix();                  // false until the receiver has worked out a position
$fix->latitude;                  // degrees, south negative
$fix->longitude;                 // degrees, west negative
$fix->altitude_m;                // above mean sea level
$fix->satellites_used;
$fix->at();                      // a DateTimeImmutable in UTC, when the fix carried a date

$fix = $gps->awaitFix(120_000);  // the first fix with a position; a cold start takes a minute or more
```

On a Raspberry Pi, `/dev/serial0` needs `enable_uart=1` in `config.txt`, no login console on the port, and the user in the `dialout` group.

## Configuration

| Key | Meaning |
|---|---|
| `driver` | `native` on Linux, `ftdi` on an FT232H |
| `device` | the port: `/dev/serial0` on a Pi, the bridge's serial number or index on an FT232H |
| `baud` | the rate the receiver talks at: 9600 for most MediaTek modules. On `mtk-gps` it is also the rate the receiver goes back to after standby or a full cold start |
| `fix_pin` | the module's fix pin: `enabled`, `driver`, `device` (the GPIO chip) and `pin`; read only when enabled |
| `fix_interval_ms` | `mtk-gps` only: set at boot when not null, 100 to 10,000 |
| `sentences` | `mtk-gps` only: set at boot when not null, any of `GGA`, `GLL`, `GSA`, `GSV`, `RMC` and `VTG`, each sent once a fix |

If the app already opened the port, the receiver shares it at the rate it was opened at.

## Reading

```php
$gps->poll();          // the fixes completed since the last call, oldest first; never waits
$gps->measure();       // the next fix to complete, waiting up to 3 s
$gps->latest();        // the last fix completed, whoever read it
$gps->statistics();    // sentences, checksum failures, malformed, unread, dropped bytes and fixes, bytes
```

Whoever reads the port, whether `poll()`, `measure()`, a command waiting on its answer or the event loop, feeds the same intake, so nothing one takes is lost to another.

A `Fix` holds time and date, latitude, longitude, altitude and geoid separation, `FixQuality` and `FixType`, satellites used, PDOP, HDOP and VDOP, speed and course, magnetic variation, every satellite in view with its elevation, azimuth, signal strength, constellation and whether it was used, and the sentences it came from:

```php
$fix->speedKmh();
$fix->satellitesOf(Constellation::GLONASS, used_only: true);
```

The sentences read are GGA, GLL, GSA, GSV, RMC, VTG and ZDA from any talker (GPS, GLONASS, Galileo, BeiDou, QZSS, NavIC, combined), NMEA 4.10's system and signal ids included. A receiver sends several sentences per fix and NMEA marks no end, so the driver finds where each fix ends the way gpsd does: by the time changing, by a sentence repeating, and after the first fix, by the sentence that ended the last one.

`gps` and `mtk-gps` both refuse at boot when the port is silent, or when bytes arrive that never make a sentence, which is nearly always a wrong baud rate.

### The fix pin

A MediaTek module blinks its fix pin, a second on and a second off, while it searches. What it does once fixed depends on the firmware, so the pin only says one thing for sure:

```php
$gps->fixPinBlinking();   // true while searching; null with no pin wired
```

## MediaTek settings

```php
$gps->release();                                       // firmware release and build id
$gps->setOutput(MTKNmeaOutput::only('RMC', 'GGA'));    // only these, once a fix
$gps->setFixInterval(200);                             // 5 fixes a second
$gps->setBaudRate(MTKBaudRate::BAUD_115200);           // the port follows
$gps->setSbas(true);
$gps->setNavigationThreshold(0.4);                     // m/s; below it the position holds still
$gps->restart(MTKRestart::COLD);
$gps->standby();
$gps->wake();
```

`output()` reads as many fields as the firmware sends (nineteen on an MT3339, twenty-two on an MT3333) and `setOutput()` writes back the same number, so only the sentence you changed changes.

Each setting waits for the receiver's acknowledgement and throws with its answer if it refuses. A query such as `output()`, `sbas()` or `datum()` waits for the receiver's reply. `setFixInterval()` measures what one fix sends now and refuses an interval the baud rate cannot carry. After `setBaudRate()` the port reopens at the new rate and listens there; if nothing is heard it goes back to the old rate and throws. Any other packet goes through `command()`, `query()` or `send()`.

Settings last until power is removed, unless the module has a backup battery: MediaTek's firmware keeps none across a power cycle.

## On the event loop

```php
$gps->attach(app('event-loop'), 'gps');
```

A Linux serial port wakes the loop when bytes arrive; a port that cannot, such as an FT232H's, is read by a timer every 50 ms. Each completed fix is mailed as a `GPSFixEvent` named `gps.fix`. A wired fix pin that starts or stops blinking is mailed as a `GPSFixPinEvent` named `gps.fix_pin`. `detach()` takes the receiver off the loop.

## Errors

Everything throws `GPSException`, which descends from `GeneralPurposeIO\Contracts\IntegratedCircuits\CircuitException`:

- a silent port, or bytes that never make a sentence: check power, ground, that the receiver's TX goes to the port's RX, and the baud rate
- no fix, or no completed epoch, in time
- a command with no answer, or one the receiver refused, with its answer
- a setting out of range, or a fix interval the baud rate cannot carry
- a change of baud rate on a port the GPS cannot reopen, because it was handed the port rather than conjured

A line that fails its checksum or does not read is counted in `statistics()`, not thrown.

## Testing

```bash
composer install
vendor/bin/pest
```

The suite runs against a scripted MediaTek receiver on a fake serial port, fake fix pins, and a real event loop, so it needs no hardware. Its sentence tests use gpsd's and MediaTek's own printed examples. The driver was also run on an Adafruit Ultimate GPS (MT3333) on a Raspberry Pi Zero 2 W: boot, `ping()` and fixes through `measure()`.

## Security

See [SECURITY.md](SECURITY.md) for the support policy and how to report a vulnerability.

## License

MIT. See [LICENSE](LICENSE).
