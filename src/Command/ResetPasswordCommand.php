<?php

declare(strict_types=1);

namespace App\Command;

use App\Database\Connections;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(name: 'app:reset-password', description: 'Reset an account password and revoke all existing login sessions')]
final class ResetPasswordCommand extends Command
{
    public function __construct(private Connections $connections) { parent::__construct(); }

    protected function configure(): void
    {
        $this->addArgument('user-id', InputArgument::REQUIRED, 'Account UUID');
        $this->addOption('password-stdin', null, InputOption::VALUE_NONE, 'Read the password from standard input instead of a hidden prompt');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $password = $input->getOption('password-stdin') ? rtrim(stream_get_contents(STDIN), "\r\n") : $io->askHidden('New password');
        $this->connections->get('provision')->executeQuery('SELECT braindump.reset_user_password(?,?)', [$input->getArgument('user-id'), $password]);
        $io->success('Password reset; existing login sessions revoked.');
        return Command::SUCCESS;
    }
}
