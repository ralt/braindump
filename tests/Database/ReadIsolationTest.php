<?php

declare(strict_types=1);

namespace App\Tests\Database;

use App\Tests\DatabaseTestCase;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Exception\DriverException;
use Doctrine\DBAL\Tools\DsnParser;

final class ReadIsolationTest extends DatabaseTestCase
{
    private function connect(string $variable): Connection
    {
        $connection = DriverManager::getConnection((new DsnParser(['postgresql' => 'pdo_pgsql']))->parse(getenv($variable)));
        $connection->executeStatement("SET lock_timeout='100ms'");
        $connection->executeStatement("SET statement_timeout='2s'");
        return $connection;
    }

    public function testReadsDoNotWaitForWritersAndNextStatementObservesRevocation(): void
    {
        $owner = $this->connect('DATABASE_URL');
        $reader = $this->connect('DATABASE_WEB_URL');
        $writer = $this->connect('DATABASE_WEB_URL');
        $provider = $this->connect('DATABASE_PROVIDER_URL');
        $user = '55555555-5555-4555-8555-555555555555';
        $recording = '66666666-6666-4666-8666-666666666666';
        try {
            $owner->executeQuery('SELECT braindump.provision_user(?,?,?,?,true)', [$user, 'read-isolation@example.test', 'benchmark-password', 'Read isolation']);
            $token = $owner->fetchOne("SELECT auth_token FROM braindump.issue_session(?,'password')", [$user]);
            $owner->executeStatement("INSERT INTO public.recording(id,owner_id,title,audio_file_path,mime_type,file_size_bytes,status,created_at,updated_at) VALUES(?,?,'Visible title',?,'audio/webm',40000,'completed',now(),now())", [$recording, $user, $recording.'.webm']);
            $owner->beginTransaction();
            $owner->executeStatement('UPDATE public."user" SET display_name=? WHERE id=?', ['Uncommitted name', $user]);
            $owner->executeStatement('UPDATE public.recording SET title=? WHERE id=?', ['Uncommitted title', $recording]);
            $reader->beginTransaction();
            $reader->executeStatement('SET TRANSACTION READ ONLY');
            self::assertSame('Read isolation', $reader->fetchOne('SELECT display_name FROM braindump.resolve_session(?)', [$token]));
            self::assertSame('Visible title', $reader->fetchOne('SELECT title FROM braindump.get_recording(?,?)', [$token, $recording]));
            self::assertSame('Visible title', $reader->fetchOne("SELECT title FROM braindump.list_recordings(?,'',20,0)", [$token]));
            self::assertSame(86400, (int) $reader->fetchOne('SELECT braindump.recording_quota_remaining(?)', [$token]));
            self::assertCount(1, $reader->fetchAllAssociative('SELECT * FROM braindump.list_sessions(?)', [$token]));
            self::assertSame([], $reader->fetchAllAssociative('SELECT * FROM braindump.list_skills(?)', [$token]));
            self::assertSame([], $reader->fetchAllAssociative('SELECT * FROM braindump.get_recording_chat(?,?)', [$token, $recording]));
            self::assertCount(1, $reader->fetchAllAssociative('SELECT * FROM braindump.admin_list_users(?)', [$token]));
            self::assertCount(1, $reader->fetchAllAssociative('SELECT * FROM braindump.admin_list_recordings(?)', [$token]));
            $provider->beginTransaction();
            $provider->executeStatement('SET TRANSACTION READ ONLY');
            self::assertCount(1, $provider->fetchAllAssociative('SELECT * FROM braindump.get_ai_credentials(?)', [$token]));
            $provider->commit();
            try {
                $writer->executeQuery('SELECT braindump.update_user_profile(?,?)', [$token, 'Must wait']);
                self::fail('A mutation bypassed the existing writer lock.');
            } catch (DriverException $e) {
                self::assertSame('55P03', $e->getSQLState(), 'Mutations still serialize behind the writer.');
            }
            $owner->rollBack();
            // Reader transaction remains open: ordinary READ COMMITTED reads must not retain stale authority.
            $writer->executeQuery('SELECT braindump.revoke_session(?)', [$token]);
            try {
                $reader->fetchAllAssociative("SELECT * FROM braindump.list_recordings(?,'',20,0)", [$token]);
                self::fail('A committed revocation was not observed by the next statement.');
            } catch (DriverException $e) {
                self::assertSame('28000', $e->getSQLState());
            }
        } finally {
            foreach ([$owner, $reader, $writer, $provider] as $connection) {
                if ($connection->isTransactionActive()) { $connection->rollBack(); }
                $connection->close();
            }
        }
    }
}
