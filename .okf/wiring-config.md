---
type: Concept
title: Wiring config
description: circuits.gps and circuits.mtk-gps keys, the uart() factories they are the parameters of, a port the app already opened, the fix pin, and the service provider.
tags: [config, conjure, uart, provider, fix-pin]
status: draft
generated: { by: claude-opus/5.5, at: 2026-12-15T18:00:00Z }
sources:
  - id: conjure
    resource: src/Concerns/ConjuresGPS.php
    title: ConjuresGPS
  - id: mtk
    resource: src/MTKGPS.php
    title: MTKGPS::uart()
  - id: provider
    resource: src/Providers/GPSServiceProvider.php
    title: GPSServiceProvider
  - id: gps-config
    resource: config/gps.php
    title: config/gps.php
  - id: mtk-config
    resource: config/mtk-gps.php
    title: config/mtk-gps.php
---

# Factories are the config shape

`app('circuit')->conjure('gps')` calls `GPS::uart()` with the keys of the default `circuits.gps.configs.*` entry; `conjure('mtk-gps')` calls `MTKGPS::uart()`[^conjure]. A new key is a new factory parameter, and the reverse.

| Key | `gps` | `mtk-gps` | Meaning |
|---|---|---|---|
| `driver` | ✓ | ✓ | the UART driver: `native` on Linux, `ftdi` on an FT232H |
| `device` | ✓ | ✓ | the port: `/dev/serial0` on a Pi, the bridge's serial number or index on an FT232H |
| `baud` | ✓ | ✓ | the rate the receiver talks at; 9600 for most MediaTek modules. On `mtk-gps` it is also the default rate the receiver returns to |
| `fix_pin` | ✓ | ✓ | `enabled`, `driver`, `device` (the GPIO chip), `pin`; read only when enabled |
| `boot_now` | ✓ | ✓ | factory parameter, default true |
| `fix_interval_ms` | | ✓ | set at boot when not null, 100–10,000 |
| `sentences` | | ✓ | set at boot when not null: any of `GGA`, `GLL`, `GSA`, `GSV`, `RMC`, `VTG`, each once a fix |

Package defaults are `driver => 'none'` and the fix pin off.

# A shared port

When the UART driver already has the device open, the GPS shares it at the rate it was opened at. Otherwise it opens it at `baud`. Either way it can reopen it at another rate through the same driver, which [MediaTek](/mediatek.md#the-baud-rate) needs.

# The fix pin

The fix pin is an input with no bias, since the module drives it both ways. It is taken from the digital driver's open device, or the device is opened for it[^conjure].

# Provider

`GPSServiceProvider` merges `config/gps.php` under `circuits.gps` and `config/mtk-gps.php` under `circuits.mtk-gps`, keeping what the app set. Publish tag `gps-config` writes both to `config/circuits/`. With the circuit catalog bound, it adds both receivers to it[^provider].

# Related

* [receiving](/receiving.md) · [MediaTek](/mediatek.md)

[^conjure]: ConjuresGPS
[^mtk]: MTKGPS::uart()
[^provider]: GPSServiceProvider
