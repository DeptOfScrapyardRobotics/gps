<?php

namespace DeptOfScrapyardRobotics\Sensors\GPS\Tests\Support;

use GeneralPurposeIO\UART\UARTConnectionFactory;

/** The handle is the rate: all a fake port needs. */
final class FakeUARTConnectionFactory extends UARTConnectionFactory
{
    protected function device(): string
    {
        return $this->device;
    }

    protected function getHandle(): int
    {
        $this->driver->rate($this->device, $this->baud_rate);

        return $this->baud_rate;
    }
}
