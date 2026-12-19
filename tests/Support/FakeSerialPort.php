<?php

namespace DeptOfScrapyardRobotics\Sensors\GPS\Tests\Support;

use GeneralPurposeIO\UART\UARTTransport;

/**
 * A port whose far end is the other half of a socket pair, with a FakeReceiver on it. What the port sends goes to
 * the receiver at once; whenever the port waits for bytes the receiver gets a turn to send, as time passing would
 * give it. A sampled port has no stream, as on an FT232H.
 */
final class FakeSerialPort extends UARTTransport
{
    /** @var resource */
    public $port;

    /** @var resource the receiver's end */
    public $wire;

    public ?FakeReceiver $receiver = null;

    public bool $released = false;

    public function __construct(
        string $device,
        int $baud,
        public readonly bool $sampled = false,
    ) {
        parent::__construct($device, $baud);

        [$this->port, $this->wire] = stream_socket_pair(STREAM_PF_UNIX, STREAM_SOCK_STREAM, STREAM_IPPROTO_IP);
        stream_set_blocking($this->port, false);
    }

    public function handle(): string
    {
        return $this->device;
    }

    public function path(): string
    {
        return "fake:{$this->device}";
    }

    public function dtr(bool $asserted): void {}

    public function rts(bool $asserted): void {}

    protected function drainBytes(): string
    {
        $bytes = fread($this->port, 262_144);

        return $bytes === false ? '' : $bytes;
    }

    protected function awaitBytes(int $timeout_ms): void
    {
        $this->receiver?->idle();

        $read = [$this->port];
        $write = $except = null;
        $timeout_ms < 0
            ? stream_select($read, $write, $except, null)
            : stream_select($read, $write, $except, intdiv($timeout_ms, 1000), ($timeout_ms % 1000) * 1000);
    }

    protected function roomNow(): bool
    {
        return true;
    }

    protected function awaitRoom(int $timeout_ms): void {}

    protected function transmit(string $bytes): int
    {
        $this->receiver?->hear($bytes, $this->baud);

        return strlen($bytes);
    }

    protected function purge(): void
    {
        while (! in_array(fread($this->port, 4096), ['', false], true));
    }

    protected function release(): void
    {
        fclose($this->port);
        fclose($this->wire);
        $this->released = true;
    }

    protected function intakeStreams(): array
    {
        return $this->sampled ? [] : [$this->port];
    }

    protected function samplingInterval(): ?float
    {
        return $this->sampled ? 0.005 : null;
    }
}
