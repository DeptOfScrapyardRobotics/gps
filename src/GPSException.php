<?php

namespace DeptOfScrapyardRobotics\Sensors\GPS;

use DeptOfScrapyardRobotics\Sensors\GPS\Enums\LineFault;
use DeptOfScrapyardRobotics\Sensors\GPS\MTK\MTKAck;
use GeneralPurposeIO\Contracts\IntegratedCircuits\CircuitException;

class GPSException extends CircuitException
{
    /** Why a line was not a sentence, when that is what went wrong. */
    public ?LineFault $fault = null;

    public static function badLine(string $line, LineFault $fault): static
    {
        $e = new static("NMEA line [{$line}] {$fault->describe()}.");
        $e->fault = $fault;

        return $e;
    }

    public static function silent(string $path, int $baud, int $waited_ms): static
    {
        return new static("GPS on {$path} sent nothing in {$waited_ms} ms at {$baud} baud. Check its power, its ground and that its TX goes to this port's RX.");
    }

    public static function noSentences(string $path, int $baud, int $bytes, int $waited_ms): static
    {
        return new static("GPS on {$path} sent {$bytes} bytes in {$waited_ms} ms at {$baud} baud, but no sentence with a good checksum. Is the baud rate right?");
    }

    public static function noEpoch(string $path, int $waited_ms): static
    {
        return new static("GPS on {$path} completed no fix in {$waited_ms} ms. Is it still sending?");
    }

    public static function noFix(string $path, int $waited_ms): static
    {
        return new static("GPS on {$path} found no position in {$waited_ms} ms. A cold start takes a minute or more, and needs open sky.");
    }

    public static function malformed(string $sentence, string $why): static
    {
        return new static("NMEA sentence [{$sentence}] {$why}.");
    }

    public static function noAnswer(string $command, string $expected, int $waited_ms): static
    {
        return new static("The receiver did not answer {$command} with {$expected} in {$waited_ms} ms.");
    }

    public static function refused(string $command, MTKAck $ack): static
    {
        return new static("The receiver refused {$command}: {$ack->flag->describe()}.");
    }

    public static function settingOutOfRange(string $setting, int|float $value, int|float $least, int|float $most): static
    {
        return new static("{$setting} takes {$least} to {$most}; got {$value}.");
    }

    public static function notOneOf(string $setting, int|float $value, array $allowed): static
    {
        return new static("{$setting} takes one of ".implode(', ', $allowed)."; got {$value}.");
    }

    public static function baudTooSlow(int $interval_ms, int $bytes_per_epoch, int $baud): static
    {
        return new static("A fix every {$interval_ms} ms sends {$bytes_per_epoch} bytes each time, more than {$baud} baud carries. Raise the baud rate or send fewer sentences first.");
    }

    public static function cannotReopen(string $path): static
    {
        return new static("The port {$path} cannot be opened again at a new baud rate: the GPS was given a port, not conjured. Conjure it, or open the port yourself at the new rate.");
    }

    public static function notConnected(string $protocol, string $driver, string|int $device): static
    {
        return new static("GPS could not get a {$protocol} connection from driver [{$driver}] on device [{$device}].");
    }
}
