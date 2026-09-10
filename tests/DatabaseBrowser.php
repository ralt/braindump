<?php

declare(strict_types=1);

namespace App\Tests;

use App\Database\AuthSessions;
use App\Model\User;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Component\BrowserKit\Cookie;

/** Test fixture issuance uses the isolated database owner, never the runtime connection. */
final class DatabaseBrowser extends KernelBrowser
{
    public function loginUser(object $user, string $firewallContext = 'main', array $tokenAttributes = []): static
    {
        if (!$user instanceof User) {
            throw new \InvalidArgumentException('Expected a user fixture.');
        }
        $db = $this->getContainer()->get('doctrine.dbal.migration_connection');
        if ($db->fetchOne('SELECT purpose FROM test_guard.identity') !== 'braindump-disposable-tests') {
            throw new \RuntimeException('Refusing test session issuance outside an isolated database.');
        }
        $token = $db->fetchOne('SELECT auth_token FROM braindump.issue_session(?, ?)', [(string) $user->id, 'password']);
        $this->getCookieJar()->set(new Cookie(AuthSessions::COOKIE, $token, null, '/', 'localhost', false, true));
        return $this;
    }
}
