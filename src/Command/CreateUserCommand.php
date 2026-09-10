<?php

namespace App\Command;

use App\Database\Connections;
use Symfony\Component\Uid\Uuid;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(
    name: 'app:create-user',
    description: 'Create a new user account',
)]
class CreateUserCommand extends Command
{
    public function __construct(
        private Connections $connections,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addArgument('email', InputArgument::REQUIRED, 'Email address')
            ->addArgument('password', InputArgument::REQUIRED, 'Password')
            ->addArgument('display-name', InputArgument::REQUIRED, 'Display name')
            ->addOption('admin', null, InputOption::VALUE_NONE, 'Grant ROLE_ADMIN');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        $this->connections->get('provision')->executeQuery(
            'SELECT braindump.provision_user(?, ?, ?, ?, ?)',
            [(string) Uuid::v7(), $input->getArgument('email'), $input->getArgument('password'), $input->getArgument('display-name'), $input->getOption('admin') ? 'true' : 'false'],
        );
        $io->success(sprintf('User "%s" created%s.', $input->getArgument('email'), $input->getOption('admin') ? ' with ROLE_ADMIN' : ''));

        return Command::SUCCESS;
    }
}
