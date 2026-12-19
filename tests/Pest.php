<?php

/*
| Proven against FakeReceiver, a MediaTek receiver as the PMTK command reference describes it, on a fake serial
| port. Nothing here opens a port. The live check is the receiver on the Pi Zero's /dev/serial0.
*/

use DeptOfScrapyardRobotics\Sensors\GPS\GPS;
use DeptOfScrapyardRobotics\Sensors\GPS\GPSTransport;
use DeptOfScrapyardRobotics\Sensors\GPS\MTKGPS;
use DeptOfScrapyardRobotics\Sensors\GPS\Tests\Support\ConfigPathVessel;
use DeptOfScrapyardRobotics\Sensors\GPS\Tests\Support\FakeDigitalIOConnectionDriver;
use DeptOfScrapyardRobotics\Sensors\GPS\Tests\Support\FakeFixPin;
use DeptOfScrapyardRobotics\Sensors\GPS\Tests\Support\FakeReceiver;
use DeptOfScrapyardRobotics\Sensors\GPS\Tests\Support\FakeUARTConnectionDriver;
use GeneralPurposeIO\Digital\DigitalOConnectionManager;
use GeneralPurposeIO\IntegratedCircuits\CircuitRegistry;
use GeneralPurposeIO\UART\UARTConnectionManager;
use Voyager\Config\Repository;
use Voyager\Contracts\IOPools\Loop as LoopInterface;
use Voyager\Contracts\IOPools\MailHandler;
use Voyager\IOPools\EventLoop;
use Voyager\IOPools\LoopWaiter;
use Voyager\IOPools\PromiseEngines\GuzzlePromiseEngine;
use Voyager\IOPools\ResourceRegistry;
use Voyager\IOPools\Waiter\StreamSelectWaiterBackend;
use Voyager\Vessel\ControlPanel;

/*
| A Venusian app's core defines config() over the container's config repository;
| CircuitRegistry::conjure() calls it. A package suite has no core, so this
| stands in for it the same way.
*/
if (! function_exists('config')) {
    function config(array|string|null $key = null, mixed $default = null): mixed
    {
        $config = ControlPanel::getInstance()->make('config');

        return match (true) {
            is_null($key) => $config,
            is_array($key) => $config->set($key),
            default => $config->get($key, $default),
        };
    }
}

/**
 * The shared container as an app sets it up: config, the circuit catalog, and the UART and digital managers, each
 * with a 'fake' driver. The UART driver plugs $receiver into every port it opens.
 *
 * @return array{uart: FakeUARTConnectionDriver, digital: FakeDigitalIOConnectionDriver, receiver: FakeReceiver, app: ConfigPathVessel}
 */
function fakeBench(array $config = [], ?FakeReceiver $receiver = null): array
{
    $app = new ConfigPathVessel;
    $app->registerInstance('config', new Repository($config));
    $app->registerInstance('circuit', new CircuitRegistry);
    ControlPanel::setInstance($app);

    $bench = ['uart' => new FakeUARTConnectionDriver, 'digital' => new FakeDigitalIOConnectionDriver, 'receiver' => $receiver ?? new FakeReceiver, 'app' => $app];
    $bench['uart']->receiver = $bench['receiver'];
    $app->registerInstance('gpio.uart', (new UARTConnectionManager($app))->extend('fake', fn () => $bench['uart']));
    $app->registerInstance('gpio.digital', (new DigitalOConnectionManager($app))->extend('fake', fn () => $bench['digital']));

    return $bench;
}

/**
 * A receiver on port 'serial0' of a fake bench, as the given class, booted unless told not to.
 *
 * @template T of GPS
 *
 * @param  class-string<T>  $class
 * @return array{T, FakeReceiver, FakeUARTConnectionDriver}
 */
function receiver(string $class = MTKGPS::class, ?Closure $setup = null, bool $boot = true, ?FakeFixPin $fix_pin = null, string $device = 'serial0', ?LoopInterface $loop = null): array
{
    $bench = fakeBench();
    $setup?->__invoke($bench['receiver']);
    $ports = $bench['uart'];

    if (! is_null($loop)) {
        $ports->resolvesLoopWith(fn (): LoopInterface => $loop);
    }

    $open = function (int $baud) use ($ports, $device) {
        $ports->disconnect($device);
        $ports->connectTo($device)->baud($baud)->register();

        return $ports->device($device);
    };
    $transport = new GPSTransport($open($bench['receiver']->default_baud), $bench['receiver']->default_baud, $open);
    $fix_pin?->boundTo('gpio0');

    return [new $class($transport, $fix_pin, $boot), $bench['receiver'], $ports];
}

/**
 * A loop on the select backend, the way IOPools builds one, whose mail lands in $mail. runUntil() runs it.
 *
 * @param  list<object>  $mail
 */
function testLoop(array &$mail): EventLoop
{
    $registry = new ResourceRegistry;
    $handler = new class($mail) implements MailHandler
    {
        public function __construct(private array &$mail) {}

        public function handOff(array $mail, LoopInterface $loop): void
        {
            array_push($this->mail, ...$mail);
        }
    };

    return new EventLoop($registry, new LoopWaiter($registry, new StreamSelectWaiterBackend, 1_000_000), new GuzzlePromiseEngine, $handler);
}

/**
 * Runs $loop until $done holds, or $deadline_s has passed. A test waits on what it expects rather than on a moment, so
 * a slow machine only takes longer; one that never gets there stops at the deadline and fails on what it expected.
 *
 * @param  Closure(): bool  $done
 */
function runUntil(EventLoop $loop, Closure $done, float $deadline_s = 5.0): void
{
    $deadline = hrtime(true) + $deadline_s * 1e9;
    $loop->every(0.001, function () use ($loop, $done, $deadline): void {
        if ($done() || hrtime(true) > $deadline) {
            $loop->stop();
        }
    }, 'test.run-until');

    $loop->run();
}

pest()->afterEach(function (): void {
    ControlPanel::setInstance(null);
})->in(__DIR__);
