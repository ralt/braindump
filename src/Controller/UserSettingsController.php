<?php

namespace App\Controller;

use App\Database\AuthSessions;
use App\Database\Connections;
use App\Model\User;
use App\Service\ApiKeyEncryptorInterface;
use Doctrine\DBAL\Exception\DriverException;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

class UserSettingsController extends AbstractController
{
    public function __construct(
        private AuthSessions $sessions,
        private Connections $connections,
        private ApiKeyEncryptorInterface $encryptor,
    ) {}

    #[Route('/settings', name: 'app_user_settings')]
    public function settings(Request $request): Response
    {
        /** @var User $user */
        $user = $this->getUser();
        if ($request->isMethod('POST')) {
            if (!$this->isCsrfTokenValid('user_settings', $request->request->getString('_token'))) {
                throw $this->createAccessDeniedException('Invalid CSRF token.');
            }
            // Vault runs before the short database transaction, never while holding user locks.
            $changeKey = $request->request->has('ai_api_key') || $request->request->has('ai_provider');
            $ciphertext = null;
            if ($changeKey) {
                if ($request->request->has('ai_api_key')) {
                    $key = $request->request->getString('ai_api_key');
                    $ciphertext = $key === '' ? null : $this->encryptor->encrypt($key);
                } else {
                    $ciphertext = $this->sessions->credentials()['ciphertext'];
                }
            }
            $newPassword = $request->request->getString('new_password');
            try {
                $this->connections->get()->transactional(function () use ($request, $changeKey, $ciphertext, $user, $newPassword): void {
                    if ($request->request->has('display_name')) {
                        $this->sessions->profile($request->request->getString('display_name'));
                    }
                    if ($changeKey) {
                        $provider = $request->request->getString('ai_provider') ?: ($user->aiProvider ?? 'anthropic');
                        $this->sessions->storeCredentials($provider, $ciphertext);
                    }
                    if ($newPassword !== '') {
                        $this->sessions->changePassword($request->request->getString('current_password'), $newPassword);
                    }
                });
            } catch (DriverException $e) {
                if (!in_array($e->getSQLState(), ['22023', '28000'], true)) {
                    throw $e;
                }
                $this->addFlash('error', $e->getSQLState() === '28000' ? 'Current password is incorrect or the session has expired.' : 'Check the submitted profile, provider and password (8–72 bytes).');
                return $this->redirectToRoute('app_user_settings');
            }
            if ($newPassword !== '') {
                $response = $this->redirectToRoute('app_login');
                $response->headers->clearCookie(AuthSessions::COOKIE);
                return $response;
            }
            $this->addFlash('success', 'Settings saved.');
            return $this->redirectToRoute('app_user_settings');
        }
        return $this->render('user/settings.html.twig', [
            'displayName' => $user->displayName,
            'hasApiKey' => $user->hasAiKey,
            'aiProvider' => $user->aiProvider ?? 'anthropic',
        ]);
    }
}
