<?php

namespace App\Controller;

use Symfony\Component\Uid\Uuid;
use App\Database\SkillCommands;
use Doctrine\DBAL\Exception\DriverException;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

class SkillController extends AbstractController
{
    public function __construct(
        private SkillCommands $skills,
    ) {}

    #[Route('/skills', name: 'app_skill_index', methods: ['GET'])]
    public function index(Request $request): Response
    {
        $page = max(1, $request->query->getInt('page', 1));
        $pager = $this->skills->paginated($page);

        return $this->render('skill/index.html.twig', [
            'skills' => $pager->items,
            'pager' => $pager,
        ]);
    }

    #[Route('/skills/new', name: 'app_skill_new', methods: ['GET', 'POST'])]
    public function new(Request $request): Response
    {

        if ($request->isMethod('POST')) {
            return $this->save($request, (string) Uuid::v7(), 'skill_new', 'Skill created.');
        }

        return $this->render('skill/form.html.twig', [
            'skill' => ['name' => '', 'instructions' => ''],
            'mode' => 'new',
            'csrf_id' => 'skill_new',
            'action' => $this->generateUrl('app_skill_new'),
        ]);
    }

    #[Route('/skills/{id}/edit', name: 'app_skill_edit', methods: ['GET', 'POST'], requirements: ['id' => '[0-9a-f-]{36}'])]
    public function edit(string $id, Request $request): Response
    {
        $skill = $this->skills->get($id);

        if ($request->isMethod('POST')) {
            return $this->save($request, $id, 'skill_edit_' . $skill->id, 'Skill updated.');
        }

        return $this->render('skill/form.html.twig', [
            'skill' => $skill,
            'mode' => 'edit',
            'csrf_id' => 'skill_edit_' . $skill->id,
            'action' => $this->generateUrl('app_skill_edit', ['id' => $skill->id]),
        ]);
    }

    #[Route('/skills/{id}/delete', name: 'app_skill_delete', methods: ['POST'], requirements: ['id' => '[0-9a-f-]{36}'])]
    public function delete(string $id, Request $request): RedirectResponse
    {
        $skill = $this->skills->get($id);

        if (!$this->isCsrfTokenValid('skill_delete_' . $skill->id, $request->request->getString('_token'))) {
            throw $this->createAccessDeniedException('Invalid CSRF token.');
        }

        $this->skills->delete($id);

        $this->addFlash('success', 'Skill deleted.');
        return $this->redirectToRoute('app_skill_index');
    }

    private function save(Request $request, string $id, string $csrfId, string $successFlash): Response
    {
        if (!$this->isCsrfTokenValid($csrfId, $request->request->getString('_token'))) {
            throw $this->createAccessDeniedException('Invalid CSRF token.');
        }

        $name = trim($request->request->getString('name'));
        $instructions = trim($request->request->getString('instructions'));

        $creating = $csrfId === 'skill_new';
        try {
            $this->skills->save($id, $name, $instructions, $creating);
        } catch (DriverException $e) {
            if (!in_array($e->getSQLState(), ['22023', '23505'], true)) { throw $e; }
            return $this->render('skill/form.html.twig', [
                'skill' => ['name' => $name, 'instructions' => $instructions],
                'mode' => $creating ? 'new' : 'edit',
                'csrf_id' => $csrfId,
                'action' => $request->getRequestUri(),
                'errors' => [$e->getSQLState() === '23505' ? 'You already have a skill with that name.' : 'A name of 1–100 characters and nonblank instructions are required.'],
            ], new Response('', Response::HTTP_UNPROCESSABLE_ENTITY));
        }

        $this->addFlash('success', $successFlash);
        return $this->redirectToRoute('app_skill_index');
    }

}
