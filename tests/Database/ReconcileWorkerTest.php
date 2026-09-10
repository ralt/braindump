<?php

namespace App\Tests\Database;

use App\Message\TranscribeRecordingMessage;
use App\Tests\DatabaseTestCase;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Messenger\Worker;
use Symfony\Component\Process\Process;

final class ReconcileWorkerTest extends DatabaseTestCase
{
    public function testStartupRecoversAnExpiredClaimWithoutANotification(): void
    {
        $fixture = $this->fixtures();
        $recording = $fixture->recording($fixture->user(), ['status' => 'pending', 'next_dispatch_at' => '2000-01-01']);
        $old = $fixture->db->fetchAssociative('SELECT * FROM braindump.claim_recording(?)', [(string) $recording->id]);
        $fixture->db->executeStatement("UPDATE recording SET attempt_deadline=clock_timestamp()-interval '1 second' WHERE id=?", [(string) $recording->id]);
        $this->consumeOne((string) $recording->id);
        self::assertFalse($fixture->db->fetchOne('SELECT braindump.complete_recording(?,?,?,?)', [(string) $recording->id, $old['attempt_token'], 'stale', 'stale']));
        self::assertSame('Recovered', $fixture->recordingById($recording->id)->transcription);
    }

    public function testIdleWorkerWakesForDatabaseWorkWithoutAQueuedMessage(): void
    {
        $fixture = $this->fixtures();
        $recording = $fixture->recording($fixture->user(), ['status' => 'pending', 'next_dispatch_at' => '2099-01-01']);
        $script = <<<'CODE'
            require 'vendor/autoload.php';
            $db = Doctrine\DBAL\DriverManager::getConnection((new Doctrine\DBAL\Tools\DsnParser(['postgresql'=>'pdo_pgsql']))->parse(getenv('DATABASE_URL')));
            if ($db->fetchOne('SELECT purpose FROM test_guard.identity') !== 'braindump-disposable-tests') { exit(1); }
            usleep(1000000);
            $db->executeStatement('UPDATE recording SET next_dispatch_at=clock_timestamp() WHERE id=?', [$argv[1]]);
            $db->executeQuery("SELECT pg_notify('braindump_work','')");
            CODE;
        $producer = new Process([PHP_BINARY, '-r', $script, (string) $recording->id], dirname(__DIR__, 2));
        $producer->start();
        try {
            $start = microtime(true);
            $this->consumeOne((string) $recording->id);
            self::assertLessThan(5, microtime(true) - $start, 'Work notification wakes the idle worker without the 60-second fallback.');
            self::assertSame(0, $producer->wait(), $producer->getErrorOutput());
        } finally { $producer->stop(); }
    }

    private function consumeOne(string $id): void
    {
        $container = static::getContainer();
        $db = $container->get('doctrine.dbal.migration_connection');
        $db->executeStatement('DELETE FROM messenger_messages');
        $transport = $container->get('messenger.transport.async');
        $handled = 0;
        $worker = null;
        $bus = $this->createMock(MessageBusInterface::class);
        $bus->expects(self::once())->method('dispatch')->willReturnCallback(function ($envelope) use ($db, $id, &$worker, &$handled): Envelope {
            self::assertInstanceOf(TranscribeRecordingMessage::class, $envelope->getMessage());
            self::assertSame($id, (string) $envelope->getMessage()->recordingId);
            $claim = $db->fetchAssociative('SELECT * FROM braindump.claim_recording(?)', [$id]);
            self::assertIsArray($claim);
            self::assertTrue($db->fetchOne('SELECT braindump.complete_recording(?,?,?,?)', [$id, $claim['attempt_token'], 'Recovered', 'Recovered']));
            ++$handled;
            $worker->stop();
            return $envelope;
        });
        $worker = new Worker(['async' => $transport], $bus, $container->get('event_dispatcher'));
        $worker->run(['sleep' => 0, 'time_limit' => 5]);
        self::assertSame(1, $handled);
    }
}
