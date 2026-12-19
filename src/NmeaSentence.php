<?php

namespace DeptOfScrapyardRobotics\Sensors\GPS;

use DeptOfScrapyardRobotics\Sensors\GPS\Enums\GPSTiming;
use DeptOfScrapyardRobotics\Sensors\GPS\Enums\LineFault;
use DeptOfScrapyardRobotics\Sensors\GPS\Enums\SentenceType;
use DeptOfScrapyardRobotics\Sensors\GPS\Enums\Talker;

/**
 * One line from the receiver, framed and checked: $ or !, an address, comma-separated fields, * and two hex digits
 * that XOR every byte between the start and the star. Nothing about what the fields mean: that is the sentence
 * classes' job. A standard address is a two-letter talker and a three-letter type (GPGGA); a proprietary one starts
 * with P and a maker's code (PMTK001).
 */
final readonly class NmeaSentence
{
    /** @param  list<string>  $fields  every field after the address, empty ones as '' */
    public function __construct(
        public string $address,
        public array $fields,
    ) {}

    /**
     * Frames $line. Anything before the last $ or ! is dropped, so a sentence that follows noise (a receiver waking,
     * a port opened mid-line) still reads; neither byte can appear inside a sentence. The checksum is mandatory, in
     * either case of hex.
     *
     * @throws GPSException with the LineFault in $fault
     */
    public static function frame(string $line): self
    {
        $line = rtrim($line, "\r\n");
        $starts = array_filter([strrpos($line, '$'), strrpos($line, '!')], is_int(...));

        if ($starts === []) {
            throw GPSException::badLine($line, LineFault::NO_START);
        }

        $line = substr($line, max($starts));

        if (strlen($line) + 2 > GPSTiming::LINE_BYTES->value()) {
            throw GPSException::badLine(substr($line, 0, 32).'…', LineFault::TOO_LONG);
        }

        $star = strrpos($line, '*');

        if ($star === false || ! preg_match('/^[0-9A-Fa-f]{2}$/', substr($line, $star + 1))) {
            throw GPSException::badLine($line, LineFault::NO_CHECKSUM);
        }

        $body = substr($line, 1, $star - 1);

        if (strcasecmp(self::checksum($body), substr($line, $star + 1)) !== 0) {
            throw GPSException::badLine($line, LineFault::BAD_CHECKSUM);
        }

        $parts = explode(',', $body);
        $address = array_shift($parts);

        if (! preg_match('/^[A-Z][A-Z0-9]{2,}$/', $address)) {
            throw GPSException::badLine($line, LineFault::BAD_ADDRESS);
        }

        return new self($address, $parts);
    }

    /** The two hex digits that close a sentence whose body (between the start and the star) is $body. */
    public static function checksum(string $body): string
    {
        $sum = 0;

        foreach (str_split($body) as $byte) {
            $sum ^= ord($byte);
        }

        return sprintf('%02X', $sum);
    }

    /** The line that sends $address and $fields, CR LF included. */
    public static function compose(string $address, array $fields = []): string
    {
        $body = implode(',', [$address, ...array_map(strval(...), $fields)]);

        return '$'.$body.'*'.self::checksum($body)."\r\n";
    }

    public function isProprietary(): bool
    {
        return $this->address[0] === 'P';
    }

    /** The talker of a standard sentence; null for a proprietary one or a talker this package does not know. */
    public function talker(): ?Talker
    {
        return $this->isProprietary() ? null : Talker::tryFrom(substr($this->address, 0, 2));
    }

    /** The three letters after the talker, or what follows the P of a proprietary address (MTK001). */
    public function type(): string
    {
        return $this->isProprietary() ? substr($this->address, 1) : substr($this->address, 2);
    }

    /** The standard sentence this is, when this package reads it. */
    public function sentenceType(): ?SentenceType
    {
        return $this->isProprietary() ? null : SentenceType::tryFrom($this->type());
    }

    /** Field $index, counting from 0 after the address; '' when the sentence is shorter. */
    public function field(int $index): string
    {
        return $this->fields[$index] ?? '';
    }

    public function line(): string
    {
        return rtrim(self::compose($this->address, $this->fields), "\r\n");
    }
}
