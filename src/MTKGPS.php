<?php

namespace DeptOfScrapyardRobotics\Sensors\GPS;

use DeptOfScrapyardRobotics\Sensors\GPS\Enums\GPSReceiver;
use DeptOfScrapyardRobotics\Sensors\GPS\Enums\GPSTiming;
use DeptOfScrapyardRobotics\Sensors\GPS\Enums\MTKAckFlag;
use DeptOfScrapyardRobotics\Sensors\GPS\Enums\MTKBaudRate;
use DeptOfScrapyardRobotics\Sensors\GPS\Enums\MTKDatum;
use DeptOfScrapyardRobotics\Sensors\GPS\Enums\MTKDgpsSource;
use DeptOfScrapyardRobotics\Sensors\GPS\Enums\MTKPacket;
use DeptOfScrapyardRobotics\Sensors\GPS\Enums\MTKRestart;
use DeptOfScrapyardRobotics\Sensors\GPS\Enums\MTKSbasMode;
use DeptOfScrapyardRobotics\Sensors\GPS\Enums\MTKSystemMessage;
use DeptOfScrapyardRobotics\Sensors\GPS\MTK\MTKAck;
use DeptOfScrapyardRobotics\Sensors\GPS\MTK\MTKEphemerisExtension;
use DeptOfScrapyardRobotics\Sensors\GPS\MTK\MTKNmeaOutput;
use DeptOfScrapyardRobotics\Sensors\GPS\MTK\MTKPeriodicMode;
use DeptOfScrapyardRobotics\Sensors\GPS\MTK\MTKRelease;
use GeneralPurposeIO\Contracts\Digital\DigitalInTransport;

/**
 * A MediaTek receiver (MT3318, MT3329, MT3339, and modules built on them): NMEA, and PMTK commands to set it up.
 *
 * A setting is sent and its PMTK001 waited for; anything but "succeeded" throws with the receiver's answer. A query
 * waits for its data packet. Sentences that arrive during a wait still complete epochs. Changes last until power is
 * removed, unless the module has a backup supply: MediaTek's firmware keeps no setting across a power cycle.
 *
 * Boot listens for a sentence and then asks for the firmware release, so a receiver that is not MediaTek's fails
 * there, with the advice to conjure 'gps' instead.
 */
class MTKGPS extends GPS
{
    private ?MTKRelease $release = null;

    /** The completed-epoch count when what the receiver sends last changed: an epoch's size means nothing before it. */
    private int $output_changed_at = -1;

    /**
     * @param  int  $default_baud  the rate the receiver comes back at after standby or a full cold start
     * @param  int|null  $boot_fix_interval_ms  set at boot when given
     * @param  MTKNmeaOutput|null  $boot_output  set at boot when given, before the interval
     */
    public function __construct(
        GPSTransport $transport,
        ?DigitalInTransport $fix_pin = null,
        bool $boot_now = false,
        public readonly int $default_baud = 9_600,
        private readonly ?int $boot_fix_interval_ms = null,
        private readonly ?MTKNmeaOutput $boot_output = null,
    ) {
        parent::__construct($transport, $fix_pin, $boot_now);
    }

    /**
     * As GPS::uart(), and what to set at boot: a fix interval in ms, and the sentences to send once a fix each
     * (['RMC', 'GGA', 'GSA', 'GSV']). Null leaves the receiver as it is.
     *
     * @param  array{enabled?: bool, driver?: string, device?: string|int, pin?: int}  $fix_pin
     * @param  list<string>|null  $sentences
     */
    public static function uart(
        string $driver,
        string $device,
        int $baud = 9_600,
        array $fix_pin = [],
        bool $boot_now = true,
        ?int $fix_interval_ms = null,
        ?array $sentences = null,
    ): static {
        return new static(
            static::port($driver, $device, $baud),
            static::fixPinLine($fix_pin),
            $boot_now,
            $baud,
            $fix_interval_ms,
            is_null($sentences) ? null : MTKNmeaOutput::only(...$sentences),
        );
    }

    public function receiver(): GPSReceiver
    {
        return GPSReceiver::MTK;
    }

    /** PMTK000: whether the command channel works. */
    public function ping(): MTKAck
    {
        return $this->command(MTKPacket::TEST);
    }

    /** PMTK605, answered with PMTK705; asked once, then kept. */
    public function release(): MTKRelease
    {
        return $this->release ??= MTKRelease::fromSentence($this->query(MTKPacket::QUERY_RELEASE, MTKPacket::RELEASE));
    }

    /**
     * PMTK101 to 104, then waits for the start-up message. A full cold start brings the default baud rate back, and the
     * port follows it.
     *
     * @throws GPSException when no start-up message comes in $timeout_ms
     */
    public function restart(MTKRestart $restart = MTKRestart::HOT, ?int $timeout_ms = null): void
    {
        $timeout_ms ??= GPSTiming::RESTART_WAIT_MS->value();

        if ($restart === MTKRestart::FULL_COLD) {
            $this->ensureCanFollow($this->default_baud);
        }

        $this->forgetAnswers();
        $this->send($restart->packet());

        if ($restart === MTKRestart::FULL_COLD) {
            $this->followBaud($this->default_baud, strlen(NmeaSentence::compose($restart->packet()->address())));
            $this->output_changed_at = $this->completedCount();
        }

        $this->rejoin();
        $started = $this->awaitAnswer(
            fn (NmeaSentence $answer): bool => $answer->address === MTKPacket::SYSTEM_MESSAGE->address() && (int) $answer->field(0) === MTKSystemMessage::STARTUP->value,
            $timeout_ms,
        );

        if (is_null($started)) {
            throw GPSException::noAnswer($restart->packet()->address(), MTKPacket::SYSTEM_MESSAGE->address().',001', $timeout_ms);
        }
    }

    /**
     * PMTK220: a fix every $interval_ms, 100 to 10,000. MediaTek warns to check the baud rate first, so this measures
     * what one epoch sends now and refuses an interval the rate cannot carry.
     */
    public function setFixInterval(int $interval_ms): void
    {
        if ($interval_ms < 100 || $interval_ms > 10_000) {
            throw GPSException::settingOutOfRange('The fix interval', $interval_ms, 100, 10_000);
        }

        $bytes = $this->epochBytes();

        if ($bytes * 10 * 1000 / $interval_ms > $this->transport->baud()) {
            throw GPSException::baudTooSlow($interval_ms, $bytes, $this->transport->baud());
        }

        $this->command(MTKPacket::FIX_INTERVAL, [$interval_ms]);
    }

    /**
     * PMTK251, then the port follows to the new rate and listens for a sentence there. If none comes, the port goes
     * back to the old rate and this throws.
     */
    public function setBaudRate(MTKBaudRate $rate): void
    {
        $this->changeBaud([$rate->value], $rate->value);
    }

    /** PMTK251,0: the firmware's own rate, which this GPS was told is $default_baud. */
    public function restoreDefaultBaudRate(): void
    {
        $this->changeBaud([0], $this->default_baud);
    }

    public function setOutput(MTKNmeaOutput $output): void
    {
        $this->command(MTKPacket::SET_NMEA_OUTPUT, $output->fields());
        $this->outputChanged();
    }

    public function output(): MTKNmeaOutput
    {
        return MTKNmeaOutput::fromFields($this->query(MTKPacket::QUERY_NMEA_OUTPUT, MTKPacket::NMEA_OUTPUT)->fields);
    }

    /** PMTK314,-1: the firmware's own choice of sentences. */
    public function restoreDefaultOutput(): void
    {
        $this->command(MTKPacket::SET_NMEA_OUTPUT, [-1]);
        $this->outputChanged();
    }

    /** Whether SBAS satellites are searched for. MediaTek notes it works only at a 1 Hz fix rate. */
    public function setSbas(bool $enabled): void
    {
        $this->command(MTKPacket::SET_SBAS, [(int) $enabled]);
    }

    public function sbas(): bool
    {
        return $this->query(MTKPacket::QUERY_SBAS, MTKPacket::SBAS)->field(0) === '1';
    }

    public function setSbasMode(MTKSbasMode $mode): void
    {
        $this->command(MTKPacket::SET_SBAS_MODE, [$mode->value]);
    }

    public function sbasMode(): MTKSbasMode
    {
        return MTKSbasMode::from((int) $this->query(MTKPacket::QUERY_SBAS_MODE, MTKPacket::SBAS_MODE)->field(0));
    }

    public function setDgpsSource(MTKDgpsSource $source): void
    {
        $this->command(MTKPacket::SET_DGPS_SOURCE, [$source->value]);
    }

    public function dgpsSource(): MTKDgpsSource
    {
        return MTKDgpsSource::from((int) $this->query(MTKPacket::QUERY_DGPS_SOURCE, MTKPacket::DGPS_SOURCE)->field(0));
    }

    /**
     * Below this speed the position holds still. The reference gives two commands: PMTK386 on an MT3339, PMTK397 on
     * the MT3318 and MT3329. This sends 386, and 397 when the receiver does not know 386.
     *
     * @param  float  $meters_per_second  0 (off), 0.2, 0.4, 0.6, 0.8, 1.0, 1.5 or 2.0
     */
    public function setNavigationThreshold(float $meters_per_second): void
    {
        $allowed = [0.0, 0.2, 0.4, 0.6, 0.8, 1.0, 1.5, 2.0];

        if (! in_array(round($meters_per_second, 1), $allowed, true)) {
            throw GPSException::notOneOf('The navigation threshold', $meters_per_second, $allowed);
        }

        $field = sprintf('%.1f', $meters_per_second);
        $ack = $this->acknowledge(MTKPacket::NAVIGATION_THRESHOLD, [$field]);

        if (in_array($ack->flag, [MTKAckFlag::INVALID, MTKAckFlag::UNSUPPORTED], true)) {
            $ack = $this->acknowledge(MTKPacket::NAVIGATION_THRESHOLD_LEGACY, [$field]);
        }

        if (! $ack->succeeded()) {
            throw GPSException::refused(MTKPacket::NAVIGATION_THRESHOLD->address(), $ack);
        }
    }

    public function navigationThreshold(): float
    {
        return (float) $this->query(MTKPacket::QUERY_NAVIGATION_THRESHOLD, MTKPacket::NAVIGATION_THRESHOLD_SETTING)->field(0);
    }

    /** @param  MTKDatum|int  $datum  one of the 222 the receiver knows, by number */
    public function setDatum(MTKDatum|int $datum): void
    {
        $number = $datum instanceof MTKDatum ? $datum->value : $datum;

        if ($number < 0 || $number > 221) {
            throw GPSException::settingOutOfRange('The datum', $number, 0, 221);
        }

        $this->command(MTKPacket::SET_DATUM, [$number]);
    }

    public function datum(): int
    {
        return (int) $this->query(MTKPacket::QUERY_DATUM, MTKPacket::DATUM)->field(0);
    }

    /** Active interference cancellation, on by default (MT3339). */
    public function setAic(bool $enabled): void
    {
        $this->command(MTKPacket::AIC, [(int) $enabled]);
    }

    /** EASY, which predicts ephemeris; on by default, needs the backup supply and a 1 Hz fix rate (MT3339). */
    public function setEasy(bool $enabled): void
    {
        $this->command(MTKPacket::EASY, [1, (int) $enabled]);
    }

    public function easy(): bool
    {
        $this->forgetAnswers();
        $this->send(MTKPacket::EASY, [0]);
        $answer = $this->awaitAnswer(
            fn (NmeaSentence $answer): bool => $answer->address === MTKPacket::EASY->address() && $answer->field(0) === '2',
            GPSTiming::COMMAND_WAIT_MS->value(),
        ) ?? throw GPSException::noAnswer(MTKPacket::EASY->address().',0', MTKPacket::EASY->address().',2', GPSTiming::COMMAND_WAIT_MS->value());

        return $answer->field(1) === '1';
    }

    /** QZSS sentences in the NMEA 3.1 format; off by default (MT3339). */
    public function setQzssNmea(bool $enabled): void
    {
        $this->command(MTKPacket::QZSS_NMEA, [(int) $enabled]);
    }

    /** Whether QZSS is searched for; on by default (MT3339). PMTK352 takes 0 for on. */
    public function setQzss(bool $enabled): void
    {
        $this->command(MTKPacket::STOP_QZSS, [$enabled ? 0 : 1]);
    }

    public function setPeriodicMode(MTKPeriodicMode $mode): void
    {
        $this->command(MTKPacket::PERIODIC_MODE, $mode->fields());
    }

    public function setEphemerisExtension(MTKEphemerisExtension $extension): void
    {
        $this->command(MTKPacket::EPHEMERIS_EXTENSION, $extension->fields());
    }

    /**
     * PMTK161,0: sleeps until a byte arrives. Entering standby brings the default baud rate back, so the port follows
     * once the receiver has acknowledged.
     */
    public function standby(): void
    {
        $this->ensureCanFollow($this->default_baud);
        $this->command(MTKPacket::STANDBY, [0]);
        $this->followBaud($this->default_baud, 0);
    }

    /** Sends one byte, which wakes the receiver, then listens for a sentence. */
    public function wake(?int $timeout_ms = null): void
    {
        $timeout_ms ??= GPSTiming::BOOT_LISTEN_MS->value();
        $this->transport->send("\r\n", GPSTiming::COMMAND_WAIT_MS->value());
        $this->rejoin();
        $this->listen($timeout_ms);
    }

    /**
     * Sends a PMTK packet and waits for its PMTK001.
     *
     * @param  list<int|float|string>  $fields
     *
     * @throws GPSException when no answer comes, or the receiver refuses
     */
    public function command(MTKPacket|int $packet, array $fields = [], ?int $timeout_ms = null): MTKAck
    {
        $timeout_ms ??= GPSTiming::COMMAND_WAIT_MS->value();
        $ack = $this->acknowledge($packet, $fields, $timeout_ms);

        if (! $ack->succeeded()) {
            throw GPSException::refused($this->named($packet, $fields), $ack);
        }

        return $ack;
    }

    /**
     * Sends a PMTK query and waits for its data packet. A receiver that refuses the query answers with PMTK001
     * instead, which throws.
     *
     * @param  list<int|float|string>  $fields
     */
    public function query(MTKPacket|int $packet, MTKPacket|int $answer, array $fields = [], ?int $timeout_ms = null): NmeaSentence
    {
        $timeout_ms ??= GPSTiming::COMMAND_WAIT_MS->value();
        [$type, $address] = [$this->type($packet), $this->address($answer)];
        $this->forgetAnswers();
        $this->send($packet, $fields);

        $found = $this->awaitAnswer(
            fn (NmeaSentence $sentence): bool => $sentence->address === $address || $this->acknowledges($sentence, $type),
            $timeout_ms,
        ) ?? throw GPSException::noAnswer($this->named($packet, $fields), $address, $timeout_ms);

        if ($found->address !== $address) {
            throw GPSException::refused($this->named($packet, $fields), MTKAck::fromSentence($found));
        }

        return $found;
    }

    /**
     * Writes a PMTK packet and waits for nothing.
     *
     * @param  list<int|float|string>  $fields
     */
    public function send(MTKPacket|int $packet, array $fields = []): void
    {
        $this->transport->send(NmeaSentence::compose($this->address($packet), $fields), GPSTiming::COMMAND_WAIT_MS->value());
    }

    protected function _boot(): void
    {
        parent::_boot();

        try {
            $this->release();
        } catch (GPSException $e) {
            throw new GPSException("{$e->getMessage()} A receiver that is not MediaTek's has no PMTK: conjure 'gps' for it instead.", previous: $e);
        }

        if (! is_null($this->boot_output)) {
            $this->setOutput($this->boot_output);
        }

        if (! is_null($this->boot_fix_interval_ms)) {
            $this->setFixInterval($this->boot_fix_interval_ms);
        }
    }

    /** @param  list<int|float|string>  $fields */
    private function acknowledge(MTKPacket|int $packet, array $fields = [], ?int $timeout_ms = null): MTKAck
    {
        $timeout_ms ??= GPSTiming::COMMAND_WAIT_MS->value();
        $type = $this->type($packet);
        $this->forgetAnswers();
        $this->send($packet, $fields);

        $ack = $this->awaitAnswer(fn (NmeaSentence $sentence): bool => $this->acknowledges($sentence, $type), $timeout_ms)
            ?? throw GPSException::noAnswer($this->named($packet, $fields), MTKPacket::ACK->address().','.sprintf('%03d', $type), $timeout_ms);

        return MTKAck::fromSentence($ack);
    }

    private function acknowledges(NmeaSentence $sentence, int $type): bool
    {
        return $sentence->address === MTKPacket::ACK->address() && ctype_digit($sentence->field(0)) && (int) $sentence->field(0) === $type;
    }

    /** @param  list<int>  $fields */
    private function changeBaud(array $fields, int $baud): void
    {
        $this->ensureCanFollow($baud);
        $old = $this->transport->baud();
        $this->send(MTKPacket::BAUD_RATE, $fields);
        $this->followBaud($baud, strlen(NmeaSentence::compose(MTKPacket::BAUD_RATE->address(), $fields)));

        try {
            $this->listen(GPSTiming::BOOT_LISTEN_MS->value());
        } catch (GPSException $e) {
            $this->followBaud($old, 0);

            throw new GPSException("The receiver was told to talk at {$baud} baud, but was not heard there; the port is back at {$old}. {$e->getMessage()}", previous: $e);
        }
    }

    /** Refuses before anything is sent, when the receiver would move to a rate the port cannot follow it to. */
    private function ensureCanFollow(int $baud): void
    {
        if ($baud !== $this->transport->baud() && ! $this->transport->canReopen()) {
            throw GPSException::cannotReopen($this->transport->path());
        }
    }

    /** Waits for $sent_bytes to leave at the old rate, then reopens the port at $baud when that differs. */
    private function followBaud(int $baud, int $sent_bytes): void
    {
        if ($baud === $this->transport->baud()) {
            return;
        }

        usleep($this->transport->airtimeMicroseconds($sent_bytes) + 20_000);
        $this->transport->reopen($baud);
        $this->rejoin();
    }

    /** The bytes one epoch sends now: measured on an epoch that began after the last change to the output. */
    private function epochBytes(): int
    {
        $fix = $this->latest();

        while (is_null($fix) || $this->completedCount() <= $this->output_changed_at + 1) {
            $fix = $this->measure();
        }

        return $fix->bytes;
    }

    private function outputChanged(): void
    {
        $this->output_changed_at = $this->completedCount();
        $this->forgetEpochEnd();
    }

    private function type(MTKPacket|int $packet): int
    {
        return $packet instanceof MTKPacket ? $packet->value : $packet;
    }

    private function address(MTKPacket|int $packet): string
    {
        return sprintf('PMTK%03d', $this->type($packet));
    }

    /** @param  list<int|float|string>  $fields */
    private function named(MTKPacket|int $packet, array $fields): string
    {
        return implode(',', [$this->address($packet), ...$fields]);
    }
}
