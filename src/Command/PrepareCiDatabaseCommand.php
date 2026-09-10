<?php

declare(strict_types=1);

namespace App\Command;

use Doctrine\DBAL\Connection;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

#[AsCommand(name: 'app:database:prepare-ci', description: 'Mark only empty automated CI databases for destructive tests')]
final class PrepareCiDatabaseCommand extends Command
{
    public function __construct(#[Autowire(service: 'doctrine.dbal.migration_connection')] private Connection $db) { parent::__construct(); }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        if (getenv('PLATFORM_ENVIRONMENT_TYPE') !== 'development' || !preg_match('/^ci-test-\d{4}-\d{2}-\d{2}-\d{6}$/D', getenv('PLATFORM_BRANCH') ?: '')) { return Command::FAILURE; }
        if ($this->db->fetchOne("SELECT to_regclass('test_guard.identity')") !== null) {
            return $this->db->fetchOne('SELECT purpose FROM test_guard.identity') === 'braindump-disposable-tests' ? Command::SUCCESS : Command::FAILURE;
        }
        return $this->db->transactional(function (): int {
            $this->db->executeStatement('LOCK TABLE public."user", public.recording, public.ai_session, public.ai_message, public.skill IN ACCESS EXCLUSIVE MODE');
            if ($this->db->fetchOne('SELECT EXISTS(SELECT FROM public."user") OR EXISTS(SELECT FROM public.recording) OR EXISTS(SELECT FROM public.ai_session) OR EXISTS(SELECT FROM public.ai_message) OR EXISTS(SELECT FROM public.skill)')) { return Command::FAILURE; }
            $this->db->executeStatement('CREATE SCHEMA test_guard');
            $this->db->executeStatement('REVOKE ALL ON SCHEMA test_guard FROM PUBLIC');
            $this->db->executeStatement('CREATE TABLE test_guard.identity(purpose text PRIMARY KEY)');
            $this->db->executeStatement("INSERT INTO test_guard.identity VALUES('braindump-disposable-tests')");
            return Command::SUCCESS;
        });
    }
}
