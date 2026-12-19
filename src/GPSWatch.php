<?php

namespace DeptOfScrapyardRobotics\Sensors\GPS;

use DeptOfScrapyardRobotics\Sensors\GPS\Enums\GPSTiming;
use GeneralPurposeIO\Contracts\Digital\WakesOnEdges;
use Voyager\Contracts\IOPools\Loop as LoopInterface;
use Voyager\Contracts\IOPools\LoopResources\Timer;
use Voyager\Contracts\IOPools\LoopResources\Wakeable;
use Voyager\Contracts\IOPools\Pumpable;

/**
 * A GPS on a loop. The port's bytes wake the loop when its driver can say how (a tty can, an FT232H cannot); a timer
 * reads a port that cannot. Each wake feeds the GPS's intake and mails what completed. A wired fix pin wakes the
 * loop on its edges, and a timer looks at it too, since a blink that stops makes no edge.
 */
final class GPSWatch implements Pumpable, Wakeable
{
    /** @var list<GPSFixEvent|GPSFixPinEvent> */
    private array $mail = [];

    private ?Timer $sampler = null;

    private ?Timer $pin_check = null;

    private ?bool $blinking = null;

    public function __construct(
        private readonly GPS $gps,
        public readonly string $name,
        private readonly LoopInterface $loop,
        private readonly float $interval_s = 0.05,
    ) {}

    public function start(): static
    {
        $this->loop->resource($this->name, $this);

        if ($this->gps->transport()->wakes() === []) {
            $this->sampler = $this->loop->every($this->interval_s, fn () => $this->collect(), "{$this->name}.sampler");
        }

        if (! is_null($this->gps->fixPin())) {
            $this->pin_check = $this->loop->every(GPSTiming::FIX_PIN_CHECK_MS->value() / 1000, fn () => $this->checkPin(), "{$this->name}.fix_pin");
        }

        $this->collect();
        $this->checkPin();

        return $this;
    }

    public function stop(): void
    {
        $this->sampler?->cancel();
        $this->pin_check?->cancel();
        $this->loop->forget("{$this->name}.sampler");
        $this->loop->forget("{$this->name}.fix_pin");
        $this->loop->forget($this->name);
        [$this->sampler, $this->pin_check] = [null, null];
    }

    public function wakes(): array
    {
        $pin = $this->gps->fixPin();

        return [...$this->gps->transport()->wakes(), ...($pin instanceof WakesOnEdges ? $pin->wakes() : [])];
    }

    public function woke(array $fired): void
    {
        $this->collect();
        $this->checkPin();
    }

    public function pump(): array
    {
        [$mail, $this->mail] = [$this->mail, []];

        return $mail;
    }

    private function collect(): void
    {
        foreach ($this->gps->poll() as $fix) {
            $this->mail[] = new GPSFixEvent($this->name, $fix, hrtime(true));
        }
    }

    private function checkPin(): void
    {
        $blinking = $this->gps->fixPinBlinking();

        if (is_null($blinking) || $blinking === $this->blinking) {
            return;
        }

        $this->blinking = $blinking;
        $this->mail[] = new GPSFixPinEvent($this->name, $blinking, $this->gps->fixPin()->read(), hrtime(true));
    }
}
