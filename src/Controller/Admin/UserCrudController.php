<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Database\AuthSessions;
use App\Database\Connections;
use Doctrine\DBAL\Exception\DriverException;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Uid\Uuid;

final class UserCrudController extends AbstractController
{
    public function __construct(private Connections $connections, private AuthSessions $sessions) {}

    #[Route('/admin/user', name: 'admin_users', methods: ['GET', 'POST'])]
    public function users(Request $request): Response
    {
        $this->denyAccessUnlessGranted('ROLE_ADMIN');
        $db = $this->connections->get();
        if ($request->isMethod('POST')) {
            if (!$this->isCsrfTokenValid('admin-users', $request->request->getString('_token'))) {
                throw $this->createAccessDeniedException('Invalid CSRF token.');
            }
            $token = $this->sessions->token();
            $id = $request->request->getString('id');
            try {
                if ($request->request->getString('action') === 'reset') {
                    $db->executeQuery('SELECT braindump.admin_reset_password(?, ?, ?)', [$token, $id, $request->request->getString('password')]);
                } elseif ($id === '') {
                    $db->executeQuery('SELECT braindump.admin_create_user(?, ?, ?, ?, ?, ?)', [$token, (string) Uuid::v7(), $request->request->getString('email'), $request->request->getString('password'), $request->request->getString('display_name'), $request->request->getBoolean('admin') ? 'true' : 'false']);
                } else {
                    $db->executeQuery('SELECT braindump.admin_update_user(?, ?, ?, ?, ?, ?)', [$token, $id, $request->request->getString('email'), $request->request->getString('display_name'), $request->request->getBoolean('admin') ? 'true' : 'false', $request->request->getBoolean('enabled') ? 'true' : 'false']);
                }
            } catch (DriverException $e) {
                if (!in_array($e->getSQLState(), ['22023', '23505'], true)) { throw $e; }
                $this->addFlash('error', 'Check the account fields and password; email addresses must be unique.');
            }
            return $this->redirectToRoute('admin_users');
        }
        $users = $db->fetchAllAssociative('SELECT * FROM braindump.admin_list_users(?)', [$this->sessions->token()]);
        foreach ($users as &$user) {
            $user['admin'] = in_array('ROLE_ADMIN', json_decode($user['roles'], true, flags: JSON_THROW_ON_ERROR), true);
        }
        return $this->render('admin/users.html.twig', ['users' => $users]);
    }
}
