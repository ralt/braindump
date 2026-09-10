<?php

declare(strict_types=1);

namespace App\Security;

use App\Database\AuthSessions;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Cookie;
use Symfony\Component\Security\Http\Event\LoginSuccessEvent;

#[AsEventListener(event: LoginSuccessEvent::class)]
final class LoginSessionCookie
{
    public function __construct(private AuthSessions $sessions) {}

    public function __invoke(LoginSuccessEvent $event): void
    {
        $request = $event->getRequest();
        if (!($login = $request->attributes->get('_database_login'))) {
            return;
        }
        if ($old = $request->cookies->getString(AuthSessions::COOKIE)) {
            $this->sessions->revoke($old);
        }
        $request->getSession()->migrate(true);
        $response = $event->getResponse() ?? new RedirectResponse('/');
        $response->headers->setCookie(Cookie::create(AuthSessions::COOKIE, $login['auth_token'])
            ->withExpires(new \DateTimeImmutable($login['expires_at']))
            ->withSecure($request->isSecure())->withHttpOnly(true)->withSameSite(Cookie::SAMESITE_LAX)->withPath('/'));
        $event->setResponse($response);
    }
}
