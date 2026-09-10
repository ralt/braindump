<?php

declare(strict_types=1);

namespace App\Security;

use App\Database\AuthSessions;
use App\Database\Connections;
use App\Model\User;
use Drenso\OidcBundle\Exception\OidcException;
use Drenso\OidcBundle\Model\OidcTokens;
use Drenso\OidcBundle\Model\OidcUserData;
use Drenso\OidcBundle\Security\UserProvider\OidcUserProviderInterface;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Security\Core\User\UserInterface;

/** @implements OidcUserProviderInterface<User> */
final class OidcUserProvider implements OidcUserProviderInterface
{
    public function __construct(private Connections $connections, private AuthSessions $sessions, private RequestStack $requests) {}

    public function ensureUserExists(string $userIdentifier, OidcUserData $userData, OidcTokens $tokens): void
    {
        // Drenso calls this only after token signature, issuer, audience and nonce validation.
        $payload = explode('.', $tokens->getIdToken())[1] ?? '';
        $claims = json_decode(base64_decode(strtr($payload, '-_', '+/'), true) ?: '', true, flags: JSON_THROW_ON_ERROR);
        if (!isset($claims['iss'], $claims['sub']) || $claims['sub'] !== $userIdentifier) {
            throw new OidcException('Verified identity is missing its issuer or subject.');
        }
        $login = $this->connections->get('oidc')->fetchAssociative(
            'SELECT * FROM braindump.authenticate_oidc(?, ?, ?, ?)',
            [$claims['iss'], $userIdentifier, $userData->email, $userData->getFullName() ?: $userData->displayName ?: $userData->email],
        );
        $request = $this->requests->getCurrentRequest() ?? throw new OidcException('Missing authentication request.');
        $request->attributes->set('_database_login', $login);
        $request->attributes->set('_database_auth_token', $login['auth_token']);
    }

    public function loadOidcUser(string $userIdentifier): UserInterface
    {
        return $this->sessions->resolve($this->sessions->token());
    }

    public function refreshUser(UserInterface $user): UserInterface
    {
        return $this->sessions->resolve($this->sessions->token());
    }

    public function supportsClass(string $class): bool
    {
        return is_a($class, User::class, true);
    }

    public function loadUserByIdentifier(string $identifier): UserInterface
    {
        return $this->loadOidcUser($identifier);
    }
}
