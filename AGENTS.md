# Agent guidelines — dept-of-scrapyard-robotics/gps

## Knowledge Bundle (OKF)

This package ships an Open Knowledge Format bundle at [`.okf/`](.okf/) (excluded from the Composer dist via `.gitattributes` `export-ignore`). Before changing code or advising on this package: read [`.okf/index.md`](.okf/index.md) first, open only the concepts the task needs, prefer `status: stable` over `draft`. When you learn something durable, update the affected concept(s), bump `generated.at`, and append [`.okf/log.md`](.okf/log.md); new or changed concepts stay `status: draft` until a human verifies them. The bundle documents the package, never a session.

Do **not** create `.okf` folders under `src/*` — knowledge for this package lives at the package root only. Catalog, transport, loop and adapter semantics belong to `scrapyard-io/framework`'s and Venusian's bundles; point there, do not restate them here.

## Where this package sits

`ext-chardev` / `ext-ftdi` → `microscrap/scrapyard-*` → `scrapyard-io/framework` (protocol managers, transports, the circuit catalog) → **`dept-of-scrapyard-robotics/gps`** (receiver driver) → apps.

## Package rules (quick) — 0.12.x

- Composer: `dept-of-scrapyard-robotics/gps` **0.12.0**. PHP `~8.4.27||^8.5.12`. Namespace `DeptOfScrapyardRobotics\Sensors\GPS\` → `src/`.
- **Requires split components only**: `gpio/contracts`, `gpio/integrated-circuits`, `gpio/nuts-and-bolts`, `venusian-voyager/contracts`, `venusian-voyager/nuts-and-bolts`, `venusian-voyager/vessel`. Never `scrapyard-io/framework` or `venusian/framework`. `gpio/uart`, `gpio/digital`, `venusian-voyager/io-pools` and the adapters are `suggest`.
- **Two receivers.** `GPS` reads any NMEA 0183 receiver and never writes. `MTKGPS` extends it with PMTK commands for MediaTek's MT3318, MT3329, MT3339 and MT3333. `GPSReceiver` names both; a receiver of another make gets its own subclass, never PMTK.
- **One intake.** Every byte from the port goes through `GPS::intake()`: lines, framing, typed sentences, epochs, proprietary answers. Whatever reads the port feeds it; nothing reads the port around it.
- **Framing is checked.** `NmeaSentence::frame()` refuses with a `LineFault`; the intake counts refusals in `statistics()` rather than throwing. Fields are read through `NmeaFields`, empty as null.
- **Epochs are gpsd's.** `FixAssembler` ends an epoch on a new time, a repeated sentence, or the learned last sentence; the joined epoch is dropped. A change to the output unlearns the end; a restart or reopened port resets it.
- **Commands wait for their answer.** A setting waits for its PMTK001 and throws on anything but `SUCCEEDED`; a query waits for its data packet. Packet types live on `MTKPacket`, timings on `GPSTiming`.
- **The port follows the receiver's rate.** Baud changes, standby and a full cold start reopen the port through `GPSTransport`; only a conjured GPS can, and a change it cannot follow is refused before it is sent.
- **On the loop**, a port that `WakesOnBytes` wakes it; others get a `<name>.sampler` timer. A wired fix pin wakes it on edges and is also checked by a `<name>.fix_pin` timer. Mail: `<name>.fix`, `<name>.fix_pin`.
- **Factories are the config shape.** `ConjuresGPS::uart()` and `MTKGPS::uart()` parameters are exactly a `circuits.gps.configs.*` / `circuits.mtk-gps.configs.*` entry's keys. A new config key = a new factory parameter, and the reverse.
- **Config** merges under `circuits.gps` and `circuits.mtk-gps`; publish tag `gps-config` → `config/circuits/gps.php`, `mtk-gps.php`. Package defaults are `driver => 'none'`.
- **Exceptions** descend from `GeneralPurposeIO\Contracts\IntegratedCircuits\CircuitException`.
- Enums FULLY UPPERCASE cases. No class constants. `is_null($x)` over `$x === null`.

## Verification

```bash
vendor/bin/pest            # a scripted MediaTek receiver on a socket-pair port, fake fix pins, a real EventLoop; no hardware
```

Run it as `.okf/runbooks/testing.md` describes, under NTS and ZTS PHP before every commit; CI runs it on Ubuntu and macOS, PHP 8.4 to 8.6, NTS and ZTS. Suites stay hardware-free; `.okf/runbooks/hardware-smoke.md` has the live checks.

Hardware truth: an Adafruit Ultimate GPS (MT3333, firmware `AXN_5.1.6_3333_18041700`) at 9600 baud on a Raspberry Pi Zero 2 W's `/dev/serial0`, its fix pin on GPIO16. A reading is proven only by that receiver.
