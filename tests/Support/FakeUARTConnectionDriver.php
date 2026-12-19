<?php

namespace DeptOfScrapyardRobotics\Sensors\GPS\Tests\Support;

use GeneralPurposeIO\UART\UARTConnectionDriver;
use GeneralPurposeIO\UART\UARTConnectionFactory;
use GeneralPurposeIO\UART\UARTTransport;

/** Opens FakeSerialPorts and plugs $receiver into each; a device named 'ftdi' is sampled. */
final class FakeUARTConnectionDriver extends UARTConnectionDriver
{
    public ?FakeReceiver $receiver = null;

    /** @var list<array{string, int}> every device and rate opened, in order */
    public array $opened = [];

    public function rate(string $device, int $baud): void
    {
        $this->opened[] = [$device, $baud];
    }

    protected function newConnection(string $device): UARTConnectionFactory
    {
        return new FakeUARTConnectionFactory($device, $this);
    }

    protected function getTransport(string $device): UARTTransport
    {
        $port = new FakeSerialPort($device, $this->connections->get($device), $device === 'ftdi');
        $this->receiver?->plug($port);

        return $port;
    }

    protected function closeConnection(mixed $handle): void {}
}
