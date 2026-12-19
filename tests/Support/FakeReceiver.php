<?php

namespace DeptOfScrapyardRobotics\Sensors\GPS\Tests\Support;

use DeptOfScrapyardRobotics\Sensors\GPS\NmeaSentence;

/**
 * A MediaTek receiver as the PMTK command reference describes it, on a FakeSerialPort. Each idle turn of the port
 * sends one epoch (GGA, GLL, GSA, GSV, RMC, VTG, as its output allows) and moves its clock on by the fix interval.
 * It answers commands as the reference says: PMTK001 for a setting, the data packet for a query. A port opened at
 * another rate than the receiver talks at gets bytes that never make a line, as on a real wire.
 */
final class FakeReceiver
{
    public int $baud = 9_600;

    public int $default_baud = 9_600;

    /** False plays a receiver of another make: NMEA only, no answer to PMTK. */
    public bool $mtk = true;

    /** False plays a receiver with no power: nothing at all. */
    public bool $powered = true;

    /** Whether idle turns send epochs. */
    public bool $streaming = true;

    public bool $standby = false;

    public bool $has_fix = true;

    /** Epochs sent before the fix comes, as a receiver searching after a cold start. */
    public int $fix_after = 0;

    /** Plays a receiver that does not know the time yet: every time field empty. */
    public bool $empty_times = false;

    /** Plays an MT3339; false an MT3318 or MT3329, which know PMTK397 and not 386. */
    public bool $knows_386 = true;

    /** @var list<int> the PMTK314 fields: GLL off, RMC, VTG, GGA, GSA, GSV on, the channel status off */
    public array $output = [0, 1, 1, 1, 1, 1, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0];

    /** @var list<int> what PMTK314,-1 and a full cold start bring back; its length is how many fields PMTK314 takes */
    public array $default_output = [0, 1, 1, 1, 1, 1, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0];

    public int $interval_ms = 1_000;

    public bool $sbas = true;

    public int $sbas_mode = 1;

    public int $dgps = 2;

    public int $datum = 0;

    public string $threshold = '0.00';

    public bool $easy = true;

    public bool $aic = true;

    /** @var array<int, int> packet type => the flag to acknowledge it with instead */
    public array $refuse = [];

    /** @var list<string> every PMTK command heard, without $ and checksum */
    public array $heard = [];

    /** @var list<array{string, int}> the last 64 lines sent: the line, and the rate it went out at */
    public array $said = [];

    /** Idle turns closer together than this send nothing, so a long wait is not a flood of epochs. */
    public float $pace_ms = 5.0;

    private int|float $last_epoch_ns = 0;

    public int $epochs = 0;

    public ?FakeSerialPort $port = null;

    /** @var list<string> lines sent on the next idle turn, before its epoch: what a restart says once it is up */
    private array $pending = [];

    private float $clock = 43_200.0;

    public function plug(FakeSerialPort $port): void
    {
        $this->port = $port;
        $port->receiver = $this;
    }

    /** The port is waiting: the receiver sends its next epoch. */
    public function idle(): void
    {
        if (! $this->powered || $this->standby) {
            return;
        }

        [$pending, $this->pending] = [$this->pending, []];
        array_map($this->say(...), $pending);

        if ($this->streaming && (hrtime(true) - $this->last_epoch_ns) / 1e6 >= $this->pace_ms) {
            $this->last_epoch_ns = hrtime(true);
            $this->epoch();
        }
    }

    public function epoch(): void
    {
        foreach ($this->epochLines() as $line) {
            $this->say($line);
        }

        $this->epochs++;
        $this->clock += $this->interval_ms / 1000;
    }

    /** @return list<string> */
    public function epochLines(): array
    {
        $time = $this->empty_times ? '' : sprintf('%02d%02d%06.3f', intdiv((int) $this->clock, 3600), intdiv((int) $this->clock % 3600, 60), fmod($this->clock, 60));
        $date = $this->empty_times ? '' : '151226';
        [$gll, $rmc, $vtg, $gga, $gsa, $gsv] = $this->output;
        $lines = [];

        if ($this->has_fix && $this->epochs >= $this->fix_after) {
            $gga && $lines[] = ['GPGGA', $time, '4042.6142', 'N', '07400.4168', 'W', '1', '07', '1.02', '10.5', 'M', '-34.2', 'M', '', ''];
            $gll && $lines[] = ['GPGLL', '4042.6142', 'N', '07400.4168', 'W', $time, 'A', 'A'];
            $gsa && $lines[] = ['GPGSA', 'A', '3', '04', '09', '16', '26', '27', '29', '31', '', '', '', '', '', '1.32', '1.02', '0.84'];

            if ($gsv) {
                $lines[] = ['GPGSV', '3', '1', '10', '04', '61', '034', '42', '09', '23', '310', '38', '16', '45', '095', '44', '26', '30', '231', '35'];
                $lines[] = ['GPGSV', '3', '2', '10', '27', '62', '182', '45', '29', '12', '048', '30', '31', '38', '278', '40', '03', '05', '160', ''];
                $lines[] = ['GPGSV', '3', '3', '10', '07', '02', '330', '', '46', '', '', ''];
            }

            $rmc && $lines[] = ['GPRMC', $time, 'A', '4042.6142', 'N', '07400.4168', 'W', '0.10', '87.35', $date, '', '', 'A'];
            $vtg && $lines[] = ['GPVTG', '87.35', 'T', '', 'M', '0.10', 'N', '0.19', 'K', 'A'];
        } else {
            $gga && $lines[] = ['GPGGA', $time, '', '', '', '', '0', '0', '', '', 'M', '', 'M', '', ''];
            $gll && $lines[] = ['GPGLL', '', '', '', '', $time, 'V', 'N'];
            $gsa && $lines[] = ['GPGSA', 'A', '1', '', '', '', '', '', '', '', '', '', '', '', '', '', '', ''];
            $gsv && $lines[] = ['GPGSV', '1', '1', '00'];
            $rmc && $lines[] = ['GPRMC', $time, 'V', '', '', '', '', '0.00', '0.00', $date, '', '', 'N'];
            $vtg && $lines[] = ['GPVTG', '0.00', 'T', '', 'M', '0.00', 'N', '0.00', 'K', 'N'];
        }

        return array_map(fn (array $fields): string => NmeaSentence::compose(array_shift($fields), $fields), $lines);
    }

    /** Sends a line at the receiver's own rate: a port opened at another rate gets noise with no line end in it. */
    public function say(string $line): void
    {
        if (! $this->powered || is_null($this->port) || $this->port->released) {
            return;
        }

        $this->said = array_slice([...$this->said, [$line, $this->baud]], -64);
        fwrite($this->port->wire, $this->port->baud === $this->baud ? $line : str_repeat("\xF8", strlen($line)));
    }

    /** What the port sent, at the rate it sent it. */
    public function hear(string $bytes, int $port_baud): void
    {
        if (! $this->powered) {
            return;
        }

        if ($this->standby) {
            // any byte wakes it
            $this->standby = false;

            return;
        }

        if ($port_baud !== $this->baud || ! $this->mtk) {
            return;
        }

        foreach (explode("\n", $bytes) as $line) {
            if (str_starts_with($line, '$PMTK')) {
                $this->command(NmeaSentence::frame($line));
            }
        }
    }

    private function command(NmeaSentence $command): void
    {
        $type = (int) substr($command->address, 4);
        $fields = $command->fields;
        $this->heard[] = implode(',', [$command->address, ...$fields]);

        if (array_key_exists($type, $this->refuse)) {
            $this->ack($type, $this->refuse[$type]);

            return;
        }

        match ($type) {
            0, 223, 225, 351, 352 => $this->ack($type, 3),
            101, 102, 103 => $this->started(),
            104 => $this->factory(),
            161 => $this->sleep(),
            220 => $this->setting($type, fn () => $this->interval_ms = (int) $fields[0], (int) $fields[0] >= 100 && (int) $fields[0] <= 10_000),
            251 => $this->baud = (int) $fields[0] === 0 ? $this->default_baud : (int) $fields[0],
            286 => $this->setting($type, fn () => $this->aic = $fields[0] === '1'),
            301 => $this->setting($type, fn () => $this->dgps = (int) $fields[0]),
            313 => $this->setting($type, fn () => $this->sbas = $fields[0] === '1'),
            314 => $this->setting($type, fn () => $this->output = $fields === ['-1'] ? $this->default_output : array_map(intval(...), $fields), $fields === ['-1'] || count($fields) === count($this->default_output)),
            319 => $this->setting($type, fn () => $this->sbas_mode = (int) $fields[0]),
            330 => $this->setting($type, fn () => $this->datum = (int) $fields[0]),
            386 => $this->knows_386 ? $this->setting($type, fn () => $this->threshold = sprintf('%.2f', $fields[0])) : $this->ack($type, 1),
            397 => $this->knows_386 ? $this->ack($type, 1) : $this->setting($type, fn () => $this->threshold = sprintf('%.2f', $fields[0])),
            401 => $this->answer('PMTK501', [$this->dgps]),
            413 => $this->answer('PMTK513', [(int) $this->sbas]),
            414 => $this->answer('PMTK514', $this->output),
            419 => $this->answer('PMTK519', [$this->sbas_mode]),
            430 => $this->answer('PMTK530', [$this->datum]),
            447 => $this->answer('PMTK527', [$this->threshold]),
            605 => $this->answer('PMTK705', ['AXN_2.31_3339_13101700', '5632', 'PA6H', '1.0']),
            869 => $fields[0] === '0' ? $this->answer('PMTK869', [2, (int) $this->easy]) : $this->setting($type, fn () => $this->easy = $fields[1] === '1'),
            default => $this->ack($type, 1),
        };
    }

    private function setting(int $type, \Closure $apply, bool $valid = true): void
    {
        if ($valid) {
            $apply();
        }

        $this->ack($type, $valid ? 3 : 0);
    }

    private function ack(int $type, int $flag): void
    {
        $this->answer('PMTK001', [sprintf('%03d', $type), $flag]);
    }

    private function answer(string $address, array $fields): void
    {
        $this->say(NmeaSentence::compose($address, $fields));
    }

    private function started(): void
    {
        $this->pending[] = NmeaSentence::compose('PMTK010', ['001']);
        $this->pending[] = NmeaSentence::compose('PMTK011', ['MTKGPS']);
    }

    private function factory(): void
    {
        [$this->baud, $this->interval_ms, $this->output] = [$this->default_baud, 1_000, $this->default_output];
        $this->started();
    }

    private function sleep(): void
    {
        $this->ack(161, 3);
        [$this->standby, $this->baud] = [true, $this->default_baud];
    }
}
