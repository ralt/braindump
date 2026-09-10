<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Database\AuthSessions;
use App\Database\Connections;
use App\Model\Recording;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class RecordingCrudController extends AbstractController
{
    public function __construct(private Connections $connections, private AuthSessions $sessions) {}

    #[Route('/admin/recording', name: 'admin_recordings', methods: ['GET', 'POST'])]
    public function recordings(Request $request): Response
    {
        $this->denyAccessUnlessGranted('ROLE_ADMIN');
        $db = $this->connections->get();
        if ($request->isMethod('POST')) {
            if (!$this->isCsrfTokenValid('admin-recordings', $request->request->getString('_token'))) {
                throw $this->createAccessDeniedException('Invalid CSRF token.');
            }
            $db->executeQuery('SELECT braindump.admin_update_recording(?, ?, ?, ?)', [$this->sessions->token(), $request->request->getString('id'), $request->request->getString('title'), $request->request->getString('transcription')]);
            return $this->redirectToRoute('admin_recordings');
        }
        $rows = $db->fetchAllAssociative('SELECT * FROM braindump.admin_list_recordings(?)', [$this->sessions->token()]);
        return $this->render('admin/recordings.html.twig', ['recordings' => array_map(Recording::fromDatabase(...), $rows)]);
    }
}
