<?php

declare(strict_types=1);

namespace App\Command;

use App\Database\Connections;
use Doctrine\DBAL\Connection;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

#[AsCommand(name: 'app:database:check-access', description: 'Verify that runtime connections cannot bypass the stored API')]
final class DatabaseAccessCommand extends Command
{
    public function __construct(private Connections $connections, #[Autowire(service: 'doctrine.dbal.migration_connection')] private Connection $migration) { parent::__construct(); }

    protected function configure(): void { $this->addOption('configure', null, InputOption::VALUE_NONE, 'Reapply endpoint ACLs using migration credentials before checking'); }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        if ($input->getOption('configure')) {
            $this->migration->executeQuery('SELECT braindump.configure_runtime_grants()');
        }
        $required = [
            'web' => 'braindump.resolve_session(text)',
            'oidc' => 'braindump.authenticate_oidc(text,text,text,text)',
            'provider' => 'braindump.finish_ai_turn(uuid,text,text)',
            'worker' => 'braindump.claim_recording(uuid)',
            'provision' => 'braindump.provision_user(uuid,text,text,text,boolean)',
        ];
        foreach ($required as $role => $signature) {
            $db = $this->connections->get($role);
            $bypass = $db->fetchOne(<<<'SQL'
                SELECT bool_or(has_table_privilege(current_user,t,'SELECT') OR has_table_privilege(current_user,t,'INSERT')
                    OR has_table_privilege(current_user,t,'UPDATE') OR has_table_privilege(current_user,t,'DELETE')
                    OR has_table_privilege(current_user,t,'TRUNCATE'))
                FROM unnest(ARRAY['public."user"','public.recording','public.ai_session','public.ai_message','public.skill',
                    'public.ai_session_skill','braindump.auth_session','braindump.recording_usage','braindump.ai_turn','braindump.external_work']) t
                SQL);
            $ddl = $db->fetchOne("SELECT has_schema_privilege(current_user,'public','CREATE') OR has_schema_privilege(current_user,'braindump','CREATE') OR has_database_privilege(current_user,current_database(),'CREATE')");
            $crossRole = false;
            foreach ($required as $other => $function) {
                if ($other !== $role && $db->fetchOne("SELECT has_function_privilege(current_user,?,'EXECUTE')", [$function])) { $crossRole = true; }
            }
            if ($bypass || $ddl || $crossRole || !$db->fetchOne('SELECT has_function_privilege(current_user,?,\'EXECUTE\')', [$signature])
                || $db->fetchOne('SELECT has_function_privilege(current_user,\'braindump.issue_session(uuid,text)\',\'EXECUTE\')')) {
                $output->writeln(sprintf('<error>%s endpoint does not enforce its required database boundary.</error>', $role));
                return Command::FAILURE;
            }
        }
        $output->writeln('All runtime endpoints enforce the stored API boundary.');
        return Command::SUCCESS;
    }
}
