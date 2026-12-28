<?php

declare(strict_types=1);

/*
 * 1.27: a real worker process of the process cache tests (ProcessCacheProcessTest). It boots a kernel of the run
 * (shared SQLite file, encryption key and filesystem pool), prints "ready", then serves one command per stdin line:
 *
 * - `read <section.field>`: one Messenger message cycle that reads the setting; prints "<value>\t<full loads so far>";
 * - `sleep <seconds>`: advances the kernel's mock clock;
 * - `quit` (or the end of stdin): shuts the kernel down; the script ends with status 0.
 */

use Nowo\InstanceSettingsBundle\EventListener\WorkerBoundaryResetListener;
use Nowo\InstanceSettingsBundle\Settings\InstanceSettings;
use Nowo\InstanceSettingsBundle\Tests\Support\ProcessCacheKernelFactory;
use Nowo\InstanceSettingsBundle\Tests\Support\QueryCounter;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Symfony\Contracts\EventDispatcher\Event;

require dirname(__DIR__, 3) . '/vendor/autoload.php';

[, $run, $index] = $argv + [null, '', '0'];
$kernel          = ProcessCacheKernelFactory::create($run, (int) $index);
$kernel->boot();
$container = $kernel->getContainer()->get('test.service_container');
if (!$container instanceof ContainerInterface) {
    throw new RuntimeException('test.service_container is missing');
}
$settings   = $container->get(InstanceSettings::class);
$counter    = $container->get(QueryCounter::class);
$clock      = $container->get('test.clock');
$dispatcher = $container->get('event_dispatcher');
if (!$settings instanceof InstanceSettings || !$counter instanceof QueryCounter || !$clock instanceof MockClock || !$dispatcher instanceof EventDispatcherInterface) {
    throw new RuntimeException('unexpected services');
}

echo "ready\n";
while (($line = fgets(\STDIN)) !== false) {
    $parts = explode(' ', trim($line), 2);
    if ($parts[0] === 'read') {
        try {
            $dispatcher->dispatch(new Event(), WorkerBoundaryResetListener::MESSENGER_RECEIVED);
            $value = (string) $settings->getString($parts[1] ?? '');
            $dispatcher->dispatch(new Event(), WorkerBoundaryResetListener::MESSENGER_HANDLED);
            echo $value . "\t" . $counter->loads . "\n";
        } catch (Throwable $e) {
            echo 'error ' . $e::class . ': ' . str_replace("\n", ' ', $e->getMessage()) . "\n";
        }
    } elseif ($parts[0] === 'sleep') {
        $clock->sleep((float) ($parts[1] ?? 0));
        echo "slept\n";
    } else {
        break;
    }
}
$kernel->shutdown();
