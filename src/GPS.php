<?php

namespace DeptOfScrapyardRobotics\Sensors\GPS;

use Closure;
use DeptOfScrapyardRobotics\Sensors\GPS\Concerns\ConjuresGPS;
use DeptOfScrapyardRobotics\Sensors\GPS\Enums\GPSReceiver;
use DeptOfScrapyardRobotics\Sensors\GPS\Enums\GPSTiming;
use DeptOfScrapyardRobotics\Sensors\GPS\Enums\LineFault;
use GeneralPurposeIO\Contracts\Digital\DigitalInTransport;
use GeneralPurposeIO\Contracts\IntegratedCircuits\Sensor;
use GeneralPurposeIO\IntegratedCircuits\Bootable;
use Voyager\Contracts\IOPools\Loop as LoopInterface;

/**
 * A GPS receiver that speaks NMEA 0183 over a serial port.
 *
 * Every byte the port hands over goes through one intake: it is cut into lines, each line is framed and checked,
 * standard sentences are read into typed fields and grouped into epochs, and proprietary sentences are kept for a
 * command waiting on its answer. Whoever reads the port (poll(), measure(), a command's wait, the loop) feeds the
 * same intake, so nothing one takes is lost to another.
 *
 * Completed epochs are kept, 32 at most, for poll() and the loop's mail. measure() and latest() look at them without
 * taking them.
 */
class GPS extends Bootable implements Sensor
{
    use ConjuresGPS;

    private string $partial = '';

    private readonly FixAssembler $assembler;

    /** @var list<Fix> completed and not yet taken by poll() */
    private array $fixes = [];

    private int $completed = 0;

    private ?Fix $latest = null;

    /** @var list<NmeaSentence> proprietary sentences, kept for a command's answer */
    private array $answers = [];

    /** @var array<string, int> */
    private array $counts = ['sentences' => 0, 'checksum_failures' => 0, 'malformed' => 0, 'unread' => 0, 'dropped_bytes' => 0, 'dropped_fixes' => 0, 'bytes' => 0];

    private readonly ?FixPin $fix_pin;

    private ?GPSWatch $watch = null;

    public function __construct(
        protected readonly GPSTransport $transport,
        ?DigitalInTransport $fix_pin = null,
        bool $boot_now = false,
    ) {
        $this->assembler = new FixAssembler;
        $this->fix_pin = is_null($fix_pin) ? null : new FixPin($fix_pin);

        parent::__construct($boot_now);
    }

    public function receiver(): GPSReceiver
    {
        return GPSReceiver::NMEA;
    }

    public function transport(): GPSTransport
    {
        return $this->transport;
    }

    /**
     * What has arrived since the last call, read; never waits.
     *
     * @return list<Fix> the epochs completed and not yet taken, oldest first
     */
    public function poll(): array
    {
        $this->intake($this->transport->bytes());
        [$fixes, $this->fixes] = [$this->fixes, []];

        return $fixes;
    }

    /**
     * The next epoch to complete after this call. What arrived before it is read first, so the epoch is fresh. It is
     * also left for poll() and the loop.
     *
     * @throws GPSException when none completes in $timeout_ms
     */
    public function measure(?int $timeout_ms = null): Fix
    {
        $timeout_ms ??= GPSTiming::EPOCH_WAIT_MS->value();
        $this->intake($this->transport->bytes());
        $before = $this->completed;

        if (! $this->waitFor(fn (): bool => $this->completed > $before, $timeout_ms)) {
            throw GPSException::noEpoch($this->transport->path(), $timeout_ms);
        }

        return $this->latest;
    }

    /**
     * The first epoch from now on that holds a position. A cold start takes a minute or more under open sky.
     *
     * @throws GPSException when none does in $timeout_ms
     */
    public function awaitFix(int $timeout_ms): Fix
    {
        $deadline = hrtime(true) + $timeout_ms * 1_000_000;
        $before = $this->completed;
        $found = fn (): bool => $this->completed > $before && $this->latest->hasFix();

        while (! $this->waitFor($found, (int) max(0, ceil(($deadline - hrtime(true)) / 1_000_000)))) {
            if (hrtime(true) >= $deadline) {
                throw GPSException::noFix($this->transport->path(), $timeout_ms);
            }
        }

        return $this->latest;
    }

    /** How many epochs have completed since the GPS was built. */
    public function completedCount(): int
    {
        return $this->completed;
    }

    /** The last epoch completed, whoever read it. */
    public function latest(): ?Fix
    {
        return $this->latest;
    }

    public function statistics(): GPSStatistics
    {
        return new GPSStatistics(...$this->counts);
    }

    public function fixPin(): ?DigitalInTransport
    {
        return $this->fix_pin?->pin;
    }

    /** Whether the fix pin blinks, which means searching; null with no pin wired. */
    public function fixPinBlinking(): ?bool
    {
        return $this->fix_pin?->blinking();
    }

    /**
     * Puts the receiver on $loop under $name. A port that can wake the loop does; a sampled one is read by a timer
     * every $interval_s. Each completed epoch is mailed as <name>.fix, and a wired fix pin that starts or stops
     * blinking as <name>.fix_pin.
     */
    public function attach(LoopInterface $loop, string $name = 'gps', float $interval_s = 0.05): GPSWatch
    {
        $this->detach();

        return $this->watch = (new GPSWatch($this, $name, $loop, $interval_s))->start();
    }

    public function detach(): void
    {
        $this->watch?->stop();
        $this->watch = null;
    }

    /** Boot listens for a first good sentence, so a silent port or a wrong baud rate is found here. */
    protected function _boot(): void
    {
        $this->listen(GPSTiming::BOOT_LISTEN_MS->value());
    }

    /**
     * Waits for one good sentence.
     *
     * @throws GPSException saying whether nothing came, or only bytes that never framed
     */
    protected function listen(int $timeout_ms): void
    {
        [$sentences, $bytes] = [$this->counts['sentences'], $this->counts['bytes']];

        if (! $this->waitFor(fn (): bool => $this->counts['sentences'] > $sentences, $timeout_ms)) {
            $heard = $this->counts['bytes'] - $bytes;

            throw $heard === 0
                ? GPSException::silent($this->transport->path(), $this->transport->baud(), $timeout_ms)
                : GPSException::noSentences($this->transport->path(), $this->transport->baud(), $heard, $timeout_ms);
        }
    }

    /**
     * Feeds the intake until $done holds or $timeout_ms passes, looking at least every 20 ms: the loop may take the
     * bytes this waits on and feed the same intake, which only a look at $done notices.
     */
    protected function waitFor(Closure $done, int $timeout_ms): bool
    {
        $deadline = hrtime(true) + $timeout_ms * 1_000_000;
        $this->intake($this->transport->bytes());

        while (! $done()) {
            $remaining_ms = (int) ceil(($deadline - hrtime(true)) / 1_000_000);

            if ($remaining_ms <= 0) {
                return false;
            }

            $this->intake($this->transport->await(min($remaining_ms, GPSTiming::WAIT_SLICE_MS->value())));
        }

        return true;
    }

    /** The first kept proprietary sentence $match accepts, taken out of the queue. */
    protected function takeAnswer(Closure $match): ?NmeaSentence
    {
        foreach ($this->answers as $at => $answer) {
            if ($match($answer)) {
                array_splice($this->answers, $at, 1);

                return $answer;
            }
        }

        return null;
    }

    /** Waits for a proprietary sentence $match accepts, and takes it. */
    protected function awaitAnswer(Closure $match, int $timeout_ms): ?NmeaSentence
    {
        $found = null;
        $this->waitFor(function () use ($match, &$found): bool {
            return ! is_null($found = $this->takeAnswer($match));
        }, $timeout_ms);

        return $found;
    }

    /** Drops the answers kept so far, so a command's wait only sees what came after it was sent. */
    protected function forgetAnswers(): void
    {
        $this->intake($this->transport->bytes());
        $this->answers = [];
    }

    /** Called with each proprietary sentence before it is kept. */
    protected function heard(NmeaSentence $sentence): void {}

    /** After the port reopens, or the receiver restarts: half a line and half an epoch mean nothing now. */
    protected function rejoin(): void
    {
        $this->partial = '';
        $this->assembler->reset();
    }

    /** After a change to what the receiver sends: the learned epoch end may be gone. */
    protected function forgetEpochEnd(): void
    {
        $this->assembler->forgetEnd();
    }

    protected function intake(string $bytes): void
    {
        if ($bytes === '') {
            return;
        }

        $this->counts['bytes'] += strlen($bytes);
        $this->partial .= $bytes;

        while (($end = strpos($this->partial, "\n")) !== false) {
            $line = substr($this->partial, 0, $end);
            $this->partial = substr($this->partial, $end + 1);
            $this->read($line);
        }

        // a line that never ends is noise or a wrong baud rate: keep from its last $ when that could still be a line
        if (strlen($this->partial) > GPSTiming::LINE_BYTES->value()) {
            $start = strrpos($this->partial, '$');
            $keep = $start === false || strlen($this->partial) - $start > GPSTiming::LINE_BYTES->value() ? '' : substr($this->partial, $start);
            $this->counts['dropped_bytes'] += strlen($this->partial) - strlen($keep);
            $this->partial = $keep;
        }
    }

    private function read(string $line): void
    {
        if (trim($line) === '') {
            return;
        }

        try {
            $sentence = NmeaSentence::frame($line);
        } catch (GPSException $e) {
            $this->counts[$e->fault === LineFault::BAD_CHECKSUM ? 'checksum_failures' : 'malformed']++;

            return;
        }

        $this->counts['sentences']++;

        if ($sentence->isProprietary()) {
            $this->heard($sentence);
            $this->answers[] = $sentence;
            $this->answers = array_slice($this->answers, -GPSTiming::ANSWER_QUEUE->value());

            return;
        }

        $type = $sentence->sentenceType();

        if (is_null($type)) {
            $this->counts['unread']++;

            return;
        }

        try {
            $typed = $type->class()::fromSentence($sentence);
        } catch (GPSException) {
            $this->counts['malformed']++;

            return;
        }

        foreach ($this->assembler->feed($sentence->address, $typed, strlen($line) + 1) as $fix) {
            $this->complete($fix);
        }
    }

    private function complete(Fix $fix): void
    {
        [$this->latest, $this->completed] = [$fix, $this->completed + 1];
        $this->fixes[] = $fix;

        if (count($this->fixes) > GPSTiming::FIX_QUEUE->value()) {
            array_shift($this->fixes);
            $this->counts['dropped_fixes']++;
        }
    }
}
