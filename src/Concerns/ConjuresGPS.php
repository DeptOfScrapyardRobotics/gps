<?php

namespace DeptOfScrapyardRobotics\Sensors\GPS\Concerns;

use DeptOfScrapyardRobotics\Sensors\GPS\GPSException;
use DeptOfScrapyardRobotics\Sensors\GPS\GPSTransport;
use GeneralPurposeIO\Contracts\Digital\DigitalInTransport;
use GeneralPurposeIO\Contracts\UART\UARTTransport;
use GeneralPurposeIO\UART\UARTTransport as PortBase;
use Voyager\Vessel\ControlPanel;

/**
 * The uart() factory the circuit catalog calls. Its parameters are the keys of a config/circuits/gps.php entry, so
 * app('circuit')->conjure('gps') builds a wired, booted receiver from the app's config alone. A port the app already
 * opened is shared at the rate it was opened at; otherwise it is opened at $baud. Either way the GPS can reopen it
 * at another rate, through the same driver.
 */
trait ConjuresGPS
{
    /**
     * @param  string  $device  the port: /dev/serial0 on a Pi, the bridge's serial number or index on an FT232H
     * @param  int  $baud  the rate the receiver talks at; 9600 for most MediaTek modules out of the box
     * @param  array{enabled?: bool, driver?: string, device?: string|int, pin?: int}  $fix_pin
     */
    public static function uart(
        string $driver,
        string $device,
        int $baud = 9_600,
        array $fix_pin = [],
        bool $boot_now = true,
    ): static {
        return new static(static::port($driver, $device, $baud), static::fixPinLine($fix_pin), $boot_now);
    }

    protected static function port(string $driver, string $device, int $baud): GPSTransport
    {
        $ports = ControlPanel::getInstance()->make('gpio.uart')->driver($driver);
        $open = function (int $rate) use ($ports, $driver, $device): UARTTransport {
            $ports->disconnect($device);
            $ports->connectTo($device)->baud($rate)->register();

            return $ports->device($device) ?? throw GPSException::notConnected('UART', $driver, $device);
        };

        $shared = $ports->device($device);

        return is_null($shared)
            ? new GPSTransport($open($baud), $baud, $open)
            : new GPSTransport($shared, $shared instanceof PortBase ? $shared->baud : $baud, $open);
    }

    /**
     * The fix pin, or null when its config is not enabled. The module drives it both ways, so it takes no bias.
     *
     * @param  array{enabled?: bool, driver?: string, device?: string|int, pin?: int}  $line
     */
    protected static function fixPinLine(array $line): ?DigitalInTransport
    {
        if (! ($line['enabled'] ?? false)) {
            return null;
        }

        $pins = ControlPanel::getInstance()->make('gpio.digital')->driver($line['driver']);
        $pin = $pins->input($line['device'], $line['pin'])
            ?? $pins->connectTo($line['device'])->register()->input($line['device'], $line['pin']);

        return $pin ?? throw GPSException::notConnected('DigitalIO', $line['driver'], $line['device']);
    }
}
