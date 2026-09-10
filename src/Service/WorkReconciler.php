<?php

declare(strict_types=1);

namespace App\Service;

use App\Database\Connections;
use App\Model\Recording;
use App\Message\TranscribeRecordingMessage;
use App\Search\SearchProviderInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Uid\Uuid;

final class WorkReconciler
{
    public function __construct(
        private Connections $connections,
        private MessageBusInterface $bus,
        private SearchProviderInterface $search,
        private LoggerInterface $logger,
        #[Autowire('%app.audio_storage_path%')] private string $audioStoragePath,
        #[Autowire(env: 'SEARCH_PROVIDER')] private string $searchProvider = 'postgres',
    ) {}

    public function reconcile(): void
    {
        $db = $this->connections->get('worker');
        $db->executeQuery('SELECT braindump.configure_search(?)', [$this->searchProvider === 'opensearch' ? 'true' : 'false']);
        foreach ($db->fetchFirstColumn('SELECT id FROM braindump.due_recordings()') as $id) {
            try {
                $this->bus->dispatch(new TranscribeRecordingMessage(Uuid::fromString($id)));
                $db->executeQuery('SELECT braindump.record_dispatched(?)', [$id]);
            } catch (\Throwable $e) {
                $this->logger->error('Recording dispatch failed', ['recording' => $id, 'exception' => $e]);
            }
        }
        $db->executeQuery('SELECT braindump.abandon_ai_turns()');
        $this->reconcileEffects();
        $this->removeOrphans();
        $db->executeQuery('SELECT braindump.purge_auth_sessions()');
    }

    public function reconcileEffects(): void
    {
        $db = $this->connections->get('worker');
        for ($i = 0; $i < 50; ++$i) {
            $work = $db->fetchAssociative('SELECT * FROM braindump.claim_external_work()');
            if (!$work) { break; }
            $error = null;
            $locked = false;
            try {
                // Session lock also excludes an old effect whose lease expired during I/O.
                $locked = (bool) $db->fetchOne('SELECT pg_try_advisory_lock(hashtextextended(?, 918328))', [$work['kind'].':'.$work['target']]);
                if (!$locked) { throw new \RuntimeException('Target is still being processed.'); }
                if ($work['kind'] === 'delete_audio') {
                    $this->removeAudio($work['target']);
                } else {
                    $row = $db->fetchAssociative('SELECT * FROM braindump.worker_get_recording(?)', [$work['target']]);
                    if ($row) { $this->search->index(Recording::fromDatabase($row)); }
                    else { $this->search->remove($work['target']); }
                }
            } catch (\Throwable $e) {
                $error = $e->getMessage();
                $this->logger->error('External effect failed', ['work' => $work['id'], 'kind' => $work['kind'], 'exception' => $e]);
            } finally {
                if ($locked) {
                    $db->executeQuery('SELECT pg_advisory_unlock(hashtextextended(?, 918328))', [$work['kind'].':'.$work['target']]);
                }
            }
            $db->executeQuery('SELECT braindump.finish_external_work(?, ?, ?, ?)', [$work['id'], $work['claim_token'], $work['generation'], $error]);
        }
    }

    private function removeAudio(string $relativePath): void
    {
        if (!preg_match('/^[a-f0-9-]{36}\.webm$/D', $relativePath)) {
            throw new \RuntimeException('Unexpected audio storage path.');
        }
        $db = $this->connections->get('worker');
        if (!AudioLock::acquire($db, $relativePath)) { throw new \RuntimeException('Audio upload still holds its database lock.'); }
        try {
            $path = $this->audioStoragePath.'/'.$relativePath;
            if (is_file($path) && !unlink($path)) { throw new \RuntimeException('Cannot remove audio.'); }
        } finally { AudioLock::release($db, $relativePath); }
    }

    public function removeOrphans(): void
    {
        if (!is_dir($this->audioStoragePath)) { return; }
        $db = $this->connections->get('worker');
        $checked = 0;
        foreach (new \DirectoryIterator($this->audioStoragePath) as $file) {
            $name = $file->getFilename();
            if (!preg_match('/^[a-f0-9-]{36}\.webm$/D', $name) || $file->isLink() || !$file->isFile() || $file->getMTime() > time() - 600) { continue; }
            if ($checked >= 50) { break; }
            if (!AudioLock::acquire($db, $name)) { continue; }
            try {
                // Recheck after locking: an upload may have committed while we waited.
                clearstatcache(true, $file->getPathname());
                if (is_file($file->getPathname()) && filemtime($file->getPathname()) <= time() - 600
                    && !$db->fetchOne('SELECT braindump.audio_is_referenced(?)', [$name])) {
                    ++$checked;
                    if (!unlink($file->getPathname())) { throw new \RuntimeException('Cannot remove orphan audio.'); }
                }
            } catch (\Throwable $e) {
                $this->logger->error('Orphan cleanup failed', ['exception' => $e]);
            } finally { AudioLock::release($db, $name); }
        }
    }
}
