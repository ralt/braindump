<?php

declare(strict_types=1);

namespace App\Security;

use App\Database\AuthSessions;
use Doctrine\DBAL\Exception\DriverException;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Exception\AuthenticationException;
use Symfony\Component\Security\Core\Exception\CustomUserMessageAuthenticationException;
use Symfony\Component\Security\Csrf\CsrfToken;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;
use Symfony\Component\Security\Http\Authenticator\AbstractAuthenticator;
use Symfony\Component\Security\Http\Authenticator\Passport\Badge\UserBadge;
use Symfony\Component\Security\Http\Authenticator\Passport\Passport;
use Symfony\Component\Security\Http\Authenticator\Passport\SelfValidatingPassport;
use Symfony\Component\Security\Http\EntryPoint\AuthenticationEntryPointInterface;
use Symfony\Component\Security\Http\SecurityRequestAttributes;

final class DatabaseAuthenticator extends AbstractAuthenticator implements AuthenticationEntryPointInterface
{
    public function __construct(private AuthSessions $sessions, private CsrfTokenManagerInterface $csrf) {}

    public function supports(Request $request): bool
    {
        return ($request->getPathInfo() === '/login' && $request->isMethod('POST'))
            || ($request->getPathInfo() !== '/oidc/callback' && $request->cookies->has(AuthSessions::COOKIE));
    }

    public function authenticate(Request $request): Passport
    {
        try {
            $token = $request->cookies->getString(AuthSessions::COOKIE);
            if ($request->getPathInfo() === '/login' && $request->isMethod('POST')) {
                if (!$this->csrf->isTokenValid(new CsrfToken('authenticate', $request->request->getString('_csrf_token')))) {
                    throw new CustomUserMessageAuthenticationException('Invalid CSRF token.');
                }
                $email = $request->request->getString('_username');
                $request->getSession()->set(SecurityRequestAttributes::LAST_USERNAME, $email);
                $login = $this->sessions->authenticate($email, $request->request->getString('_password'));
                $token = $login['auth_token'];
                $request->attributes->set('_database_login', $login);
            }
            $request->attributes->set('_database_auth_token', $token);
            $user = $this->sessions->resolve($token);
            return new SelfValidatingPassport(new UserBadge($user->getUserIdentifier(), static fn () => $user));
        } catch (DriverException $e) {
            if ($e->getSQLState() !== '28000') {
                throw $e;
            }
            throw new CustomUserMessageAuthenticationException('Invalid credentials or expired session.');
        }
    }

    public function onAuthenticationSuccess(Request $request, TokenInterface $token, string $firewallName): ?Response
    {
        return $request->attributes->has('_database_login') ? new RedirectResponse('/') : null;
    }

    public function onAuthenticationFailure(Request $request, AuthenticationException $exception): ?Response
    {
        if ($request->getPathInfo() === '/login' && $request->isMethod('POST')) {
            $request->getSession()->set(SecurityRequestAttributes::AUTHENTICATION_ERROR, $exception);
        }
        $response = new RedirectResponse('/login');
        $response->headers->clearCookie(AuthSessions::COOKIE);
        return $response;
    }

    public function start(Request $request, ?AuthenticationException $authException = null): Response
    {
        return new RedirectResponse('/login');
    }
}
