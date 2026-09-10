<?php

namespace App\Controller;

use Drenso\OidcBundle\OidcClientInterface;
use App\Database\AuthSessions;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Authentication\AuthenticationUtils;

class SecurityController extends AbstractController
{
    #[Route('/login', name: 'app_login')]
    public function login(AuthenticationUtils $authenticationUtils): Response
    {
        if ($this->getUser()) {
            return $this->redirectToRoute('app_recording_index');
        }

        return $this->render('security/login.html.twig', [
            'last_username' => $authenticationUtils->getLastUsername(),
            'error' => $authenticationUtils->getLastAuthenticationError(),
            'oidc_enabled' => $this->getParameter('app.oidc_enabled'),
        ]);
    }

    #[Route('/login/oidc', name: 'app_login_oidc')]
    public function loginOidc(OidcClientInterface $oidcClient): Response
    {
        if (!$this->getParameter('app.oidc_enabled')) {
            throw $this->createNotFoundException();
        }

        return $oidcClient->generateAuthorizationRedirect();
    }

    #[Route('/logout', name: 'app_logout')]
    public function logout(Request $request, AuthSessions $sessions): Response
    {
        if (!$this->isCsrfTokenValid('logout', $request->query->getString('_token'))) {
            throw $this->createAccessDeniedException('Invalid CSRF token.');
        }
        $sessions->revoke($sessions->token());
        $request->getSession()->invalidate();
        $response = $this->redirectToRoute('app_login');
        $response->headers->clearCookie(AuthSessions::COOKIE);
        return $response;
    }
}
