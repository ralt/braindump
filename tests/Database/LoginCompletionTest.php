<?php

namespace App\Tests\Database;

use App\Database\AuthSessions;
use App\Security\LoginSessionCookie;
use App\Tests\DatabaseTestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Symfony\Component\Security\Http\Authenticator\AuthenticatorInterface;
use Symfony\Component\Security\Http\Authenticator\Passport\Badge\UserBadge;
use Symfony\Component\Security\Http\Authenticator\Passport\SelfValidatingPassport;
use Symfony\Component\Security\Http\Event\LoginSuccessEvent;

final class LoginCompletionTest extends DatabaseTestCase
{
    public function testValidatedOidcLoginRotatesSessionAndPreservesRedirect(): void
    {
        $user = $this->fixtures()->user();
        $db = $this->fixtures()->db;
        $previous = $db->fetchOne("SELECT auth_token FROM braindump.issue_session(?, 'password')", [(string) $user->id]);
        $login = $db->fetchAssociative("SELECT * FROM braindump.issue_session(?, 'oidc')", [(string) $user->id]);
        $request = Request::create('https://localhost/oidc/callback', cookies: [AuthSessions::COOKIE => $previous]);
        $request->setSession(new Session(new MockArraySessionStorage()));
        $request->getSession()->start();
        $oldId = $request->getSession()->getId();
        // Drenso's validated callback sets this attribute; ordinary session reads do not.
        $request->attributes->set('_database_login', $login);
        $response = new RedirectResponse('/recordings/new');
        $event = new LoginSuccessEvent(
            $this->createStub(AuthenticatorInterface::class),
            new SelfValidatingPassport(new UserBadge($user->email, static fn () => $user)),
            new UsernamePasswordToken($user, 'main', $user->getRoles()),
            $request, $response, 'main',
        );
        static::getContainer()->get(LoginSessionCookie::class)($event);
        $this->assertSame($response, $event->getResponse());
        $cookie = $response->headers->getCookies()[0];
        $this->assertSame($login['auth_token'], $cookie->getValue());
        $this->assertTrue($cookie->isSecure());
        $this->assertTrue($cookie->isHttpOnly());
        $this->assertNotSame($oldId, $request->getSession()->getId());
        $this->assertTrue((bool) $db->fetchOne("SELECT revoked_at IS NOT NULL FROM braindump.auth_session WHERE token_digest=public.digest(?, 'sha256')", [$previous]));
        $this->assertSame((string) $user->id, $db->fetchOne('SELECT id FROM braindump.resolve_session(?)', [$login['auth_token']]));
    }
}
