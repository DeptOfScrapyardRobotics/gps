<?php

namespace DeptOfScrapyardRobotics\Sensors\GPS;

use DateTimeImmutable;
use DateTimeZone;
use DeptOfScrapyardRobotics\Sensors\GPS\Enums\Constellation;
use DeptOfScrapyardRobotics\Sensors\GPS\Enums\FixQuality;
use DeptOfScrapyardRobotics\Sensors\GPS\Enums\FixType;
use DeptOfScrapyardRobotics\Sensors\GPS\Enums\PositioningMode;
use DeptOfScrapyardRobotics\Sensors\GPS\Sentences\GGA;
use DeptOfScrapyardRobotics\Sensors\GPS\Sentences\GLL;
use DeptOfScrapyardRobotics\Sensors\GPS\Sentences\GPSSentence;
use DeptOfScrapyardRobotics\Sensors\GPS\Sentences\GSA;
use DeptOfScrapyardRobotics\Sensors\GPS\Sentences\GSV;
use DeptOfScrapyardRobotics\Sensors\GPS\Sentences\RMC;
use DeptOfScrapyardRobotics\Sensors\GPS\Sentences\VTG;
use DeptOfScrapyardRobotics\Sensors\GPS\Sentences\ZDA;

/**
 * Everything one epoch's sentences said, as one value: where, when, how well, how fast, and which satellites. Each
 * field comes from the sentence that carries it best (GGA for position and height, RMC for date, speed and course,
 * GSA for the fix type and DOP, GSV for the sky) and falls back to another that carries it too. A field no sentence
 * of the epoch carried is null: a receiver told to send only RMC has no height.
 */
final readonly class Fix
{
    /**
     * @param  list<Satellite>  $satellites  in view, marked used when a GSA listed them
     * @param  list<string>  $sentences  the addresses the epoch was made of, in the order they came
     */
    public function __construct(
        public ?UtcTime $time,
        public ?UtcDate $date,
        public ?float $latitude,
        public ?float $longitude,
        public ?float $altitude_m,
        public ?float $geoid_separation_m,
        public ?FixQuality $quality,
        public ?FixType $fix_type,
        public ?PositioningMode $mode,
        public ?bool $valid,
        public ?int $satellites_used,
        public ?float $pdop,
        public ?float $hdop,
        public ?float $vdop,
        public ?float $speed_knots,
        public ?float $course_degrees,
        public ?float $magnetic_variation_degrees,
        public array $satellites,
        public array $sentences,
        public int $bytes,
    ) {}

    /**
     * One epoch's sentences, oldest first.
     *
     * @param  list<array{string, GPSSentence}>  $sentences  address and sentence
     */
    public static function fromSentences(array $sentences, int $bytes): self
    {
        [$gga, $rmc, $gll, $vtg, $zda] = [null, null, null, null, null];
        $gsas = [];
        $sky = [];

        foreach ($sentences as [, $sentence]) {
            if ($sentence instanceof GSA) {
                $gsas[] = $sentence;
            } elseif ($sentence instanceof GSV) {
                foreach ($sentence->satellites as $satellite) {
                    $sky["{$satellite->constellation?->value}:{$satellite->id}:{$satellite->signal_id}"] = $satellite;
                }
            } elseif ($sentence instanceof GGA) {
                $gga ??= $sentence;
            } elseif ($sentence instanceof RMC) {
                $rmc ??= $sentence;
            } elseif ($sentence instanceof GLL) {
                $gll ??= $sentence;
            } elseif ($sentence instanceof VTG) {
                $vtg ??= $sentence;
            } elseif ($sentence instanceof ZDA) {
                $zda ??= $sentence;
            }
        }

        $used = [];

        foreach ($gsas as $gsa) {
            foreach ($gsa->satellite_ids as $id) {
                $used["{$gsa->constellationOf($id)?->value}:{$id}"] = true;
            }
        }

        $satellites = array_values(array_map(
            fn (Satellite $satellite): Satellite => $satellite->withUsed(isset($used["{$satellite->constellation?->value}:{$satellite->id}"])),
            $sky,
        ));
        $gsa = $gsas[0] ?? null;

        return new self(
            time: $gga?->time ?? $rmc?->time ?? $gll?->time ?? $zda?->time,
            date: $zda?->date ?? $rmc?->date,
            latitude: $gga?->latitude ?? $rmc?->latitude ?? $gll?->latitude,
            longitude: $gga?->longitude ?? $rmc?->longitude ?? $gll?->longitude,
            altitude_m: $gga?->altitude_m,
            geoid_separation_m: $gga?->geoid_separation_m,
            quality: $gga?->quality,
            fix_type: $gsa?->fix_type,
            mode: $rmc?->mode ?? $gll?->mode ?? $vtg?->mode,
            valid: $rmc?->valid ?? $gll?->valid,
            satellites_used: $gga?->satellites_used ?? ($gsas === [] ? null : count($used)),
            pdop: $gsa?->pdop,
            hdop: $gga?->hdop ?? $gsa?->hdop,
            vdop: $gsa?->vdop,
            speed_knots: $rmc?->speed_knots ?? $vtg?->speed_knots,
            course_degrees: $rmc?->course_degrees ?? $vtg?->course_true_degrees,
            magnetic_variation_degrees: $rmc?->magnetic_variation_degrees,
            satellites: $satellites,
            sentences: array_map(fn (array $pair): string => $pair[0], $sentences),
            bytes: $bytes,
        );
    }

    /**
     * Whether the epoch holds a position the receiver worked out: a latitude and longitude, a GGA quality that is a
     * fix (or, with no GGA, an RMC or GLL status of A), and no GSA saying there is none.
     */
    public function hasFix(): bool
    {
        if (is_null($this->latitude) || is_null($this->longitude) || $this->fix_type === FixType::NO_FIX) {
            return false;
        }

        return $this->quality?->hasFix() ?? $this->valid ?? false;
    }

    /** The UTC instant, when the epoch carried both a time and a date. */
    public function at(): ?DateTimeImmutable
    {
        if (is_null($this->time) || is_null($this->date)) {
            return null;
        }

        $whole = (int) floor($this->time->second);
        $micro = (int) round(($this->time->second - $whole) * 1_000_000);

        return (new DateTimeImmutable('now', new DateTimeZone('UTC')))
            ->setDate($this->date->year, $this->date->month, $this->date->day)
            ->setTime($this->time->hour, $this->time->minute, $whole, $micro);
    }

    public function speedMetersPerSecond(): ?float
    {
        return is_null($this->speed_knots) ? null : $this->speed_knots * 1852 / 3600;
    }

    public function speedKmh(): ?float
    {
        return is_null($this->speed_knots) ? null : $this->speed_knots * 1.852;
    }

    /** @return list<Satellite> the satellites in view, of one system when given */
    public function satellitesOf(?Constellation $constellation = null, bool $used_only = false): array
    {
        return array_values(array_filter(
            $this->satellites,
            fn (Satellite $satellite): bool => (is_null($constellation) || $satellite->constellation === $constellation) && (! $used_only || $satellite->used),
        ));
    }

    public function toArray(): array
    {
        return [
            'time' => is_null($this->time) ? null : [$this->time->hour, $this->time->minute, $this->time->second],
            'date' => is_null($this->date) ? null : [$this->date->year, $this->date->month, $this->date->day],
            'latitude' => $this->latitude,
            'longitude' => $this->longitude,
            'altitude_m' => $this->altitude_m,
            'geoid_separation_m' => $this->geoid_separation_m,
            'quality' => $this->quality?->value,
            'fix_type' => $this->fix_type?->value,
            'mode' => $this->mode?->value,
            'valid' => $this->valid,
            'satellites_used' => $this->satellites_used,
            'pdop' => $this->pdop,
            'hdop' => $this->hdop,
            'vdop' => $this->vdop,
            'speed_knots' => $this->speed_knots,
            'course_degrees' => $this->course_degrees,
            'magnetic_variation_degrees' => $this->magnetic_variation_degrees,
            'satellites' => array_map(fn (Satellite $satellite): array => $satellite->toArray(), $this->satellites),
            'sentences' => $this->sentences,
            'bytes' => $this->bytes,
        ];
    }

    public static function fromArray(array $data): self
    {
        return new self(...[
            ...$data,
            'time' => is_null($data['time']) ? null : new UtcTime(...$data['time']),
            'date' => is_null($data['date']) ? null : new UtcDate(...$data['date']),
            'quality' => is_null($data['quality']) ? null : FixQuality::from($data['quality']),
            'fix_type' => is_null($data['fix_type']) ? null : FixType::from($data['fix_type']),
            'mode' => is_null($data['mode']) ? null : PositioningMode::from($data['mode']),
            'satellites' => array_map(Satellite::fromArray(...), $data['satellites']),
        ]);
    }
}
