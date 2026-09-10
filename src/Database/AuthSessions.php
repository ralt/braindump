<?php

declare(strict_types=1);

namespace App\Database;

use App\Model\User;
use Symfony\Component\HttpFoundation\RequestStack;

final class AuthSessions
{
    public const COOKIE = 'braindump_session';

    public function __construct(private Connections $connections, private RequestStack $requests) {}

    public function token(): string
    {
        $request = $this->requests->getCurrentRequest();
        return (string) ($request?->attributes->get('_database_auth_token') ?? $request?->cookies->get(self::COOKIE, ''));
    }

    public function authenticate(string $email, string $password): array
    {
        return $this->connections->get()->fetchAssociative('SELECT * FROM braindump.authenticate_password(?, ?)', [$email, $password]);
    }

    public function resolve(string $token): User
    {
        $row = $this->connections->get()->fetchAssociative('SELECT * FROM braindump.resolve_session(?)', [$token]);
        return User::fromDatabase($row);
    }

    public function revoke(string $token): void
    {
        $this->connections->get()->executeQuery('SELECT braindump.revoke_session(?)', [$token]);
    }

    public function profile(string $name): void
    {
        $this->connections->get()->executeQuery('SELECT braindump.update_user_profile(?, ?)', [$this->token(), $name]);
    }

    public function changePassword(string $current, string $new): void
    {
        $this->connections->get()->executeQuery('SELECT braindump.change_password(?, ?, ?)', [$this->token(), $current, $new]);
    }

    public function credentials(): array
    {
        return $this->connections->get('provider')->fetchAssociative('SELECT * FROM braindump.get_ai_credentials(?)', [$this->token()]);
    }

    public function storeCredentials(string $provider, ?string $ciphertext): void
    {
        $this->connections->get()->executeQuery('SELECT braindump.set_ai_credentials(?, ?, ?)', [$this->token(), $provider, $ciphertext]);
    }
}
