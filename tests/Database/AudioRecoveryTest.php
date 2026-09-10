<?php

namespace App\Tests\Database;

use App\Database\Connections;
use App\Service\AudioLock;
use App\Service\WorkReconciler;
use App\Tests\DatabaseTestCase;
use Symfony\Component\Uid\Uuid;

final class AudioRecoveryTest extends DatabaseTestCase
{
    public function testCleanupExcludesActiveUploadsAndKeepsReferencedAndRecentFiles(): void
    {
        $fixture = $this->fixtures();
        $recording = $fixture->recording($fixture->user());
        $path = sys_get_temp_dir().'/braindump-audio-test-'.Uuid::v7();
        if (!is_dir($path)) { mkdir($path, 0770, true); }
        $files = [$recording->audioFilePath, Uuid::v7().'.webm', Uuid::v7().'.webm', Uuid::v7().'.webm'];
        foreach ($files as $i => $file) { file_put_contents($path.'/'.$file, 'audio'); touch($path.'/'.$file, time() - ($i === 3 ? 0 : 1200)); }
        $connections = static::getContainer()->get(Connections::class);
        $web = $connections->get();
        $worker = $connections->get('worker');
        $reconciler = new WorkReconciler($connections, static::getContainer()->get('messenger.default_bus'), static::getContainer()->get(\App\Search\SearchProviderInterface::class), new \Psr\Log\NullLogger(), $path);
        try {
            self::assertTrue(AudioLock::acquire($web, $files[1]));
            self::assertFalse(AudioLock::acquire($worker, $files[1]));
            $reconciler->removeOrphans();
            self::assertFileExists($path.'/'.$files[0]);
            self::assertFileExists($path.'/'.$files[1]);
            self::assertFileDoesNotExist($path.'/'.$files[2]);
            self::assertFileExists($path.'/'.$files[3]);
            AudioLock::release($web, $files[1]);
            $reconciler->removeOrphans();
            self::assertFileDoesNotExist($path.'/'.$files[1]);
            // Cleanup after a process dies can acquire the lock released with its connection.
            self::assertTrue(AudioLock::acquire($web, $files[2]));
            $web->close();
            self::assertTrue(AudioLock::acquire($worker, $files[2]));
            AudioLock::release($worker, $files[2]);
        } finally {
            $web->close();
            foreach ($files as $file) { if (is_file($path.'/'.$file)) { unlink($path.'/'.$file); } }
            rmdir($path);
        }
    }
}
