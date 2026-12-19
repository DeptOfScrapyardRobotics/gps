<?php

namespace DeptOfScrapyardRobotics\Sensors\GPS;

use Closure;
use GeneralPurposeIO\Contracts\UART\UARTTransport;
use GeneralPurposeIO\Contracts\UART\WakesOnBytes;

/**
 * The receiver's serial port, and how to open it again at another baud rate. A receiver changes its rate when told
 * to, and falls back to its default on standby and on a full cold start, so the port follows it. Only a conjured GPS
 * can reopen: it knows the driver and device the port came from.
 */
final class GPSTransport
{
    /** @param  Closure(int): UARTTransport|null  $reopen  closes the port and opens it again at the given rate */
    public function __construct(
        private UARTTransport $port,
        private int $baud,
        private readonly ?Closure $reopen = null,
    ) {}

    public function port(): UARTTransport
    {
        return $this->port;
    }

    public function baud(): int
    {
        return $this->baud;
    }

    public function path(): string
    {
        return $this->port->path();
    }

    /** What has arrived; never waits. */
    public function bytes(): string
    {
        return $this->port->pollBytes();
    }

    /** What has arrived, waiting up to $timeout_ms for the first byte when nothing has. */
    public function await(int $timeout_ms): string
    {
        $first = $this->port->read(1, $timeout_ms);

        return $first === [] ? '' : chr($first[0]).$this->port->pollBytes();
    }

    public function send(string $bytes, int $timeout_ms): void
    {
        $this->port->write($bytes, $timeout_ms);
    }

    /** What wakes a loop when bytes arrive; none for a sampled port, or one whose driver cannot say. */
    public function wakes(): array
    {
        return $this->port instanceof WakesOnBytes ? $this->port->wakes() : [];
    }

    public function canReopen(): bool
    {
        return ! is_null($this->reopen);
    }

    /** @throws GPSException when the GPS was handed a port rather than conjured */
    public function reopen(int $baud): void
    {
        if (is_null($this->reopen)) {
            throw GPSException::cannotReopen($this->path());
        }

        [$this->port, $this->baud] = [($this->reopen)($baud), $baud];
    }

    /** How long $bytes take on the wire at 10 bits a byte, in microseconds. */
    public function airtimeMicroseconds(int $bytes): int
    {
        return (int) ceil($bytes * 10 * 1_000_000 / $this->baud);
    }
}
