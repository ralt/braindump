<?php

declare(strict_types=1);

namespace App\Controller;

use App\Database\AiSessionCommands;
use App\Database\RecordingCommands;
use App\Database\SkillCommands;
use App\Model\AiSession;
use App\Service\AiChatClient\AiChatClientFactory;
use Psr\Log\LoggerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Mercure\HubInterface;
use Symfony\Component\Mercure\Update;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Uid\Uuid;

final class AiSessionController extends AbstractController
{
    private const SYSTEM_PROMPT = <<<'PROMPT'
        You are a writing assistant. The user has recorded speech that has been transcribed. They will ask you to rewrite, edit, restructure, summarize, reformat, or otherwise transform the text. Your only job is to produce rewritten text. Do not answer questions outside the writing task, do not browse the web, do not execute code, and do not perform research. If the user asks for something outside rewriting/editing, briefly redirect them back to the writing task.
        PROMPT;

    public function __construct(
        private HubInterface $hub,
        private AiChatClientFactory $chatClientFactory,
        private AiSessionCommands $sessions,
        private RecordingCommands $recordings,
        private SkillCommands $skills,
        private LoggerInterface $logger,
    ) {}

    #[Route('/api/recordings/{id}/ai-chat/start', name: 'api_ai_chat_start', methods: ['POST'])]
    public function startChat(string $id, Request $request): JsonResponse
    {
        $data = $request->toArray();
        $recording = $this->recordings->get($id);
        $session = $this->sessions->start($id, (array) ($data['skillIds'] ?? []));
        $html = $this->renderView('recording/_chat_card.html.twig', [
            'aiSession' => $session,
            'messages' => $session->messages,
            'autoFirstMessage' => $session->messages === [] ? ($recording->transcription ?? '') : '',
            'skills' => $this->skills->all(),
            'activeSkillIds' => $this->activeSkillIds($session),
        ]);
        return $this->json(['sessionId' => (string) $session->id, 'html' => $html]);
    }

    #[Route('/api/ai-sessions/{id}/messages', name: 'api_ai_session_message', methods: ['POST'])]
    public function postMessage(string $id, Request $request): Response
    {
        $data = $request->toArray();
        $content = trim((string) ($data['content'] ?? ''));
        $requestId = (string) ($data['requestId'] ?? '');
        if (!Uuid::isValid($requestId)) { return $this->json(['error' => 'A valid message request ID is required'], 400); }
        // Fetch/decrypt the key before accepting the turn. No database lock spans Vault I/O.
        [$client, $apiKey] = $this->chatClientFactory->forUser($this->getUser());
        $turn = $this->sessions->begin($id, $requestId, $content);
        if ($turn['completion_token'] === null) { return new Response(null, 204); }
        ignore_user_abort(true);
        $topic = 'ai-session/'.$id;
        $this->publish($topic, ['type' => 'user', 'turnId' => $turn['id'], 'messageId' => $turn['user_message_id'], 'content' => $content]);
        $parts = [self::SYSTEM_PROMPT];
        foreach ($turn['skills'] as $skill) { $parts[] = sprintf("\n## Skill: %s\n\n%s", $skill['name'], $skill['instructions']); }
        $buffer = '';
        $lastPublished = 0;
        try {
            foreach ($client->streamCompletion($apiKey, implode("\n", $parts), $turn['history']) as $delta) {
                $buffer .= $delta;
                // Each update repairs a late/reconnected subscriber's entire response.
                // Bound full-text traffic instead of publishing on every provider token.
                if (hrtime(true) - $lastPublished >= 250_000_000) {
                    $this->publish($topic, ['type' => 'snapshot', 'messageId' => $turn['assistant_message_id'], 'content' => $buffer]);
                    $lastPublished = hrtime(true);
                }
            }
        } catch (\Throwable $e) {
            $this->sessions->fail($turn['id'], $turn['completion_token']);
            $this->logger->error('AI provider request failed', ['turn' => $turn['id'], 'exception' => $e]);
            $this->publish($topic, ['type' => 'error', 'message' => 'AI provider request failed.']);
            return new Response(null, 204);
        }
        // Completion authority is the bounded turn capability, independent of login expiry.
        // A failed/uncertain database commit is never translated into a provider failure.
        if ($this->sessions->finish($turn['id'], $turn['completion_token'], $buffer)) {
            $this->publish($topic, ['type' => 'done', 'messageId' => $turn['assistant_message_id'], 'content' => $buffer]);
        }
        return new Response(null, 204);
    }

    #[Route('/api/ai-turns/{id}/cancel', name: 'api_ai_turn_cancel', methods: ['POST'])]
    public function cancel(string $id): JsonResponse
    {
        $this->sessions->cancel($id);
        return $this->json(['ok' => true]);
    }

    #[Route('/api/ai-sessions/{id}/clear', name: 'api_ai_session_clear', methods: ['POST'])]
    public function clear(string $id): JsonResponse
    {
        $this->sessions->clear($id);
        return $this->json(['ok' => true]);
    }

    #[Route('/api/ai-sessions/{id}/skills', name: 'api_ai_session_skills', methods: ['POST'])]
    public function setActiveSkills(string $id, Request $request): JsonResponse
    {
        return $this->json(['activeSkillIds' => $this->sessions->setSkills($id, (array) ($request->toArray()['skillIds'] ?? []))]);
    }

    private function activeSkillIds(AiSession $session): array
    {
        return array_map(static fn ($skill) => (string) $skill->id, $session->activeSkills);
    }

    private function publish(string $topic, array $payload): void
    {
        try { $this->hub->publish(new Update($topic, json_encode($payload, JSON_THROW_ON_ERROR))); }
        catch (\Throwable $e) { $this->logger->warning('Chat notification failed', ['topic' => $topic, 'exception' => $e]); }
    }
}
