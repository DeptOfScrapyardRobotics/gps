<?php

namespace DeptOfScrapyardRobotics\Sensors\GPS;

/**
 * Reads one sentence's fields as values. An empty field is null: NMEA leaves a field empty when the receiver has
 * nothing for it. A field that holds something it cannot be throws, so the sentence is dropped whole rather than
 * read half right.
 */
final readonly class NmeaFields
{
    public function __construct(
        public NmeaSentence $sentence,
    ) {}

    public function count(): int
    {
        return count($this->sentence->fields);
    }

    public function text(int $index): ?string
    {
        $value = $this->sentence->field($index);

        return $value === '' ? null : $value;
    }

    public function float(int $index): ?float
    {
        $value = $this->text($index);

        if (is_null($value)) {
            return null;
        }

        return is_numeric($value) ? (float) $value : throw $this->bad($index, 'a number');
    }

    public function int(int $index): ?int
    {
        $value = $this->text($index);

        if (is_null($value)) {
            return null;
        }

        return preg_match('/^[+-]?\d+$/', $value) ? (int) $value : throw $this->bad($index, 'a whole number');
    }

    /** One of $letters, or null when empty. */
    public function letter(int $index, string $letters): ?string
    {
        $value = $this->text($index);

        if (is_null($value)) {
            return null;
        }

        return strlen($value) === 1 && str_contains($letters, $value) ? $value : throw $this->bad($index, "one of {$letters}");
    }

    /** ddmm.mmmm at $index and N or S after it, in degrees, south negative. */
    public function latitude(int $index): ?float
    {
        return $this->angle($index, 2, 'NS', 90.0);
    }

    /** dddmm.mmmm at $index and E or W after it, in degrees, west negative. */
    public function longitude(int $index): ?float
    {
        return $this->angle($index, 3, 'EW', 180.0);
    }

    /** hhmmss with any decimals. */
    public function time(int $index): ?UtcTime
    {
        $value = $this->text($index);

        if (is_null($value)) {
            return null;
        }

        if (! preg_match('/^(\d{2})(\d{2})(\d{2}(?:\.\d+)?)$/', $value, $m) || (int) $m[1] > 23 || (int) $m[2] > 59 || (float) $m[3] >= 61) {
            throw $this->bad($index, 'a time, hhmmss');
        }

        return new UtcTime((int) $m[1], (int) $m[2], (float) $m[3]);
    }

    /** ddmmyy, read as 20yy. */
    public function date(int $index): ?UtcDate
    {
        $value = $this->text($index);

        if (is_null($value)) {
            return null;
        }

        if (! preg_match('/^(\d{2})(\d{2})(\d{2})$/', $value, $m) || ! checkdate((int) $m[2], (int) $m[1], 2000 + (int) $m[3])) {
            throw $this->bad($index, 'a date, ddmmyy');
        }

        return new UtcDate(2000 + (int) $m[3], (int) $m[2], (int) $m[1]);
    }

    /**
     * Degrees and minutes: the two digits left of the point and everything after it are minutes, the digits before
     * them degrees, so a receiver that drops leading zeros still reads. Split as text, so no float error creeps into
     * the degrees.
     */
    private function angle(int $index, int $degree_digits, string $hemispheres, float $limit): ?float
    {
        $value = $this->text($index);
        $hemisphere = $this->letter($index + 1, $hemispheres);

        if (is_null($value) || is_null($hemisphere)) {
            return null;
        }

        if (! preg_match('/^(\d{1,'.$degree_digits.'})(\d{2}(?:\.\d+)?)$/', $value, $m) || (float) $m[2] >= 60) {
            throw $this->bad($index, str_repeat('d', $degree_digits).'mm.mmmm');
        }

        $degrees = (int) $m[1] + (float) $m[2] / 60;

        if ($degrees > $limit) {
            throw $this->bad($index, "at most {$limit} degrees");
        }

        return $hemisphere === $hemispheres[1] ? -$degrees : $degrees;
    }

    private function bad(int $index, string $expected): GPSException
    {
        return GPSException::malformed($this->sentence->line(), "has '{$this->sentence->field($index)}' in field ".($index + 1).", where {$expected} goes");
    }
}
