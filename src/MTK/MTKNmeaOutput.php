<?php

namespace DeptOfScrapyardRobotics\Sensors\GPS\MTK;

use DeptOfScrapyardRobotics\Sensors\GPS\Enums\SentenceType;
use DeptOfScrapyardRobotics\Sensors\GPS\GPSException;

/**
 * PMTK314 and PMTK514: how often each sentence goes out, as 0 (never) or once every 1 to 5 fixes. The MT3339
 * reference gives nineteen fields: GLL, RMC, VTG, GGA, GSA, GSV, twelve it marks reserved or leaves out, and PMTKCHN,
 * the channel status. An MT3333 answers PMTK414 with twenty-two. The fields past the nineteenth are kept in $extra,
 * and the reserved twelve as the receiver gave them, so a read-then-write sends back as many fields as were read and
 * changes only what was asked.
 */
final readonly class MTKNmeaOutput
{
    /**
     * @param  list<int>  $reserved  fields 6 to 17
     * @param  list<int>  $extra  fields 19 on, as a firmware with more than nineteen gives them
     */
    public function __construct(
        public int $gll = 0,
        public int $rmc = 0,
        public int $vtg = 0,
        public int $gga = 0,
        public int $gsa = 0,
        public int $gsv = 0,
        public int $channel_status = 0,
        public array $reserved = [0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0],
        public array $extra = [],
    ) {
        if (count($reserved) !== 12) {
            throw GPSException::malformed('PMTK314', 'needs twelve reserved fields');
        }

        foreach ([...$this->namedFields(), ...$reserved, ...$extra] as $every) {
            if ($every < 0 || $every > 5) {
                throw GPSException::settingOutOfRange('A PMTK314 field', $every, 0, 5);
            }
        }
    }

    /** Each of $sentences once every fix, nothing else. */
    public static function only(SentenceType|string ...$sentences): self
    {
        $output = new self;

        foreach ($sentences as $sentence) {
            $output = $output->with(is_string($sentence) ? SentenceType::from(strtoupper($sentence)) : $sentence, 1);
        }

        return $output;
    }

    /** @param  list<int|string>  $fields  the fields of a PMTK514: nineteen, or more on a firmware that has more */
    public static function fromFields(array $fields): self
    {
        if (count($fields) < 19) {
            throw GPSException::malformed('PMTK514,'.implode(',', $fields), 'has '.count($fields).' fields, not 19 or more');
        }

        $fields = array_map(intval(...), $fields);

        return new self($fields[0], $fields[1], $fields[2], $fields[3], $fields[4], $fields[5], $fields[18], array_slice($fields, 6, 12), array_slice($fields, 19));
    }

    /** @return list<int> the fields of a PMTK314: nineteen, and any past them this output was read with */
    public function fields(): array
    {
        return [$this->gll, $this->rmc, $this->vtg, $this->gga, $this->gsa, $this->gsv, ...$this->reserved, $this->channel_status, ...$this->extra];
    }

    /** Sends $sentence once every $every fixes, 0 for never. GGA, GLL, GSA, GSV, RMC and VTG have a field; ZDA does not. */
    public function with(SentenceType $sentence, int $every): self
    {
        $field = match ($sentence) {
            SentenceType::GLL => 'gll',
            SentenceType::RMC => 'rmc',
            SentenceType::VTG => 'vtg',
            SentenceType::GGA => 'gga',
            SentenceType::GSA => 'gsa',
            SentenceType::GSV => 'gsv',
            SentenceType::ZDA => throw GPSException::malformed('PMTK314', 'has no ZDA field in MediaTek\'s reference'),
        };

        return new self(...[...get_object_vars($this), $field => $every]);
    }

    /** @return list<SentenceType> the sentences sent at all */
    public function sentences(): array
    {
        $on = [];

        foreach (['gll' => SentenceType::GLL, 'rmc' => SentenceType::RMC, 'vtg' => SentenceType::VTG, 'gga' => SentenceType::GGA, 'gsa' => SentenceType::GSA, 'gsv' => SentenceType::GSV] as $field => $type) {
            if ($this->{$field} > 0) {
                $on[] = $type;
            }
        }

        return $on;
    }

    /** @return list<int> */
    private function namedFields(): array
    {
        return [$this->gll, $this->rmc, $this->vtg, $this->gga, $this->gsa, $this->gsv, $this->channel_status];
    }
}
