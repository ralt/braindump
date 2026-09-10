<?php

declare(strict_types=1);

namespace App\EventListener;

use App\Service\WorkReconciler;
use Doctrine\DBAL\Connection;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\Messenger\Event\WorkerRunningEvent;
use Symfony\Component\Messenger\Event\WorkerStartedEvent;

/** Share Messenger's PostgreSQL wait and worker lifecycle; no second daemon. */
final class ReconcileWorker
{
    private float $lastPass = 0;

    public function __construct(
        #[Autowire(service: 'doctrine.dbal.worker_connection')] private Connection $connection,
        private WorkReconciler $reconciler,
    ) {}

    #[AsEventListener(priority: 10)]
    public function onStarted(WorkerStartedEvent $event): void
    {
        if (!$this->handlesAsync($event->getWorker()->getMetadata()->getTransportNames())) { return; }
        // Use Messenger's connection: its idle listener wakes for either channel.
        // Subscribe before scanning so a commit between the scan and wait is retained.
        $this->connection->executeStatement('LISTEN braindump_work');
        $this->run();
    }

    #[AsEventListener(priority: -10)]
    public function onRunning(WorkerRunningEvent $event): void
    {
        if (!$this->handlesAsync($event->getWorker()->getMetadata()->getTransportNames())) { return; }
        // Run after Messenger's idle NOTIFY wait (priority 0), or every minute
        // between messages when busy. Never interrupt an active transcription.
        if ($event->isWorkerIdle() || microtime(true) - $this->lastPass >= 60) {
            $this->run();
        }
    }

    private function handlesAsync(array $transports): bool { return in_array('async', $transports, true); }

    private function run(): void
    {
        $this->reconciler->reconcile();
        $this->lastPass = microtime(true);
    }
}
