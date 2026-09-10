<?php

namespace App\Controller;

use App\Model\Recording;
use App\Database\Connections;
use App\Service\AudioLock;
use App\Model\User;
use App\Enum\RecordingStatus;
use App\Database\AiSessionCommands;
use App\Database\RecordingCommands;
use Doctrine\DBAL\Exception\DriverException;
use App\Database\SkillCommands;
use App\Search\SearchProviderInterface;
use Symfony\AI\Platform\Message\Content\Audio;
use Symfony\AI\Platform\PlatformInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Mercure\Authorization;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Uid\Uuid;

class RecordingController extends AbstractController
{
    private const int MAX_AUDIO_BYTES = 24 * 1024 * 1024;

    /** A day, well above what the size cap physically allows — this only rejects garbage. */
    private const int MAX_PLAUSIBLE_DURATION_SECONDS = 86400;

    public function __construct(
        private RecordingCommands $recordings,
        private Connections $connections,
        private SearchProviderInterface $searchProvider,
        private AiSessionCommands $aiSessionRepository,
        private SkillCommands $skillRepository,
        private Authorization $mercureAuthorization,
        private PlatformInterface $aiPlatform,
        private string $audioStoragePath,
    ) {}

    #[Route('/', name: 'app_recording_index')]
    public function index(Request $request): Response
    {
        /** @var User $user */
        $user = $this->getUser();
        $query = $request->query->getString('q');
        $page = max(1, $request->query->getInt('page', 1));

        $pager = $query === '' ? $this->recordings->listing($page) : null;
        $recordings = $query === '' ? $pager->items : $this->searchProvider->search($query, $user);

        return $this->render('recording/index.html.twig', [
            'recordings' => $recordings,
            'query' => $query,
            'pager' => $pager,
        ]);
    }

    #[Route('/recordings/new', name: 'app_recording_new')]
    public function new(): Response
    {
        /** @var User $user */
        $user = $this->getUser();

        return $this->render('recording/new.html.twig', [
            // Only surfaced when it's nearly gone. A permanent readout of a budget nobody can
            // reach by talking would be noise on the one page that should be about recording.
            'dailyRemainingSeconds' => $this->recordings->remaining(),
        ]);
    }

    #[Route('/recordings/{id}', name: 'app_recording_show')]
    public function show(string $id, Request $request): Response
    {
        $recording = $this->recordings->get($id);

        // Set Mercure authorization cookie for real-time transcription + chat updates
        $this->mercureAuthorization->setCookie($request, ['*']);

        return $this->render('recording/show.html.twig', $this->statusContext($recording));
    }

    #[Route('/recordings/{id}/status-content', name: 'app_recording_status_content', methods: ['GET'])]
    public function statusContent(string $id): Response
    {
        $recording = $this->recordings->get($id);

        return $this->render('recording/_status_content.html.twig', $this->statusContext($recording));
    }

    /** @return array<string, mixed> */
    private function statusContext(Recording $recording): array
    {
        /** @var User|null $user */
        $user = $this->getUser();

        $aiAvailable = $user !== null
            && $user->hasAiKey
            && $recording->status === RecordingStatus::Completed;

        $aiSession = $aiAvailable
            ? $this->aiSessionRepository->forRecording((string) $recording->id)
            : null;

        // An empty session only exists right after the user clicked "Start AI chat" —
        // hand the transcript to the JS controller so it auto-fires the first turn.
        $autoFirstMessage = ($aiSession !== null && $aiSession->messages === [])
            ? ($recording->transcription ?? '')
            : '';

        $activeSkillIds = [];
        if ($aiSession !== null) {
            foreach ($aiSession->activeSkills as $skill) {
                $activeSkillIds[] = (string) $skill->id;
            }
        }

        return [
            'recording' => $recording,
            // The file is the source of truth rather than a column: the transcription worker
            // deletes it on success, and nothing writes back to say so.
            'audioAvailable' => is_file($this->audioStoragePath . '/' . $recording->audioFilePath),
            'aiAvailable' => $aiAvailable,
            'aiSession' => $aiSession,
            'autoFirstMessage' => $autoFirstMessage,
            'skills' => $user !== null ? $this->skillRepository->all() : [],
            'activeSkillIds' => $activeSkillIds,
        ];
    }

    #[Route('/api/recordings', name: 'api_recording_upload', methods: ['POST'])]
    public function upload(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $this->getUser();

        /** @var UploadedFile|null $audioFile */
        $audioFile = $request->files->get('audio');
        // Empty title is preserved as "" — the transcription handler may auto-title
        // post-Whisper, and templates render "Untitled" as a fallback for display.
        $title = trim($request->request->getString('title', ''));

        if ($audioFile === null) {
            return $this->json(['error' => 'No audio file provided'], Response::HTTP_BAD_REQUEST);
        }

        // OpenAI's transcription endpoint rejects requests over 25 MB. Cap a MiB below that
        // so the multipart envelope we wrap the file in can't push a just-under-the-line
        // upload over the limit at transcription time, hours after the user hit stop.
        if ($audioFile->getSize() > self::MAX_AUDIO_BYTES) {
            return $this->json(['error' => 'File too large (max 24MB)'], Response::HTTP_BAD_REQUEST);
        }

        // Client-reported, so treat it as a hint: keep it only when it's plausible rather
        // than rendering a nonsense length. Left null when absent or out of range.
        $duration = $request->request->getInt('duration');
        $reportedDuration = ($duration > 0 && $duration <= self::MAX_PLAUSIBLE_DURATION_SECONDS) ? $duration : null;

        $id = $request->headers->get('Idempotency-Key') ?: (string) Uuid::v7();
        if (!Uuid::isValid($id)) {
            return $this->json(['error' => 'Invalid upload request ID'], 400);
        }
        $id = (string) Uuid::fromString($id);
        $filename = $id.'.webm';
        if (!is_dir($this->audioStoragePath) && !mkdir($this->audioStoragePath, 0770, true) && !is_dir($this->audioStoragePath)) {
            throw new \RuntimeException('Cannot create audio storage.');
        }
        $path = $this->audioStoragePath.'/'.$filename;
        $db = $this->connections->get();
        if (!AudioLock::acquire($db, $filename)) {
            return $this->json(['error' => 'Upload is in progress; retry with the same request ID'], 409);
        }
        $handle = false;
        $staged = false;
        try {
            $handle = @fopen($path, 'x+b');
            $staged = $handle !== false;
            if (!$staged) {
                // Accepted retries may reuse bytes, but never overwrite another upload.
                try { $this->recordings->get($id); }
                catch (\Symfony\Component\HttpKernel\Exception\NotFoundHttpException) {
                    return $this->json(['error' => 'Upload staging exists; retry later'], 409);
                }
            }
            if ($staged) {
                $source = fopen($audioFile->getPathname(), 'rb');
                if ($source === false) { throw new \RuntimeException('Cannot read upload.'); }
                try {
                    if (stream_copy_to_stream($source, $handle) !== $audioFile->getSize() || !fflush($handle)) {
                        throw new \RuntimeException('Cannot persist complete upload.');
                    }
                } finally { fclose($source); }
            }
            $result = $this->recordings->create($id, $title, $filename, $audioFile->getMimeType() ?? 'audio/webm', $audioFile->getSize(), $reportedDuration, hash_file('sha256', $audioFile->getPathname()));
            if (!$result['created'] && $staged) { unlink($path); }
        } catch (DriverException $e) {
            // Definite domain rejection can remove this staged file. An ambiguous connection
            // failure keeps it for reconciliation; it might have committed successfully.
            if (in_array($e->getSQLState(), ['P0001', '22023', '23505'], true)) {
                if ($staged) { unlink($path); }
                return $this->json(['error' => $e->getSQLState() === 'P0001' ? 'Daily recording limit reached — 24 hours of audio in the last 24 hours.' : 'Invalid or conflicting upload request'], $e->getSQLState() === 'P0001' ? 429 : 409);
            }
            throw $e;
        } finally {
            if (is_resource($handle)) { fclose($handle); }
            AudioLock::release($db, $filename);
        }
        // The reconciler finds the pending database row even if this HTTP process dies now.
        return $this->json([
            'id' => $id,
            'status' => $result['status'],
            'redirect' => $this->generateUrl('app_recording_show', ['id' => $id]),
        ], $result['created'] ? 201 : 200);
    }

    /**
     * Audio is deleted as soon as a transcription succeeds, so this only resolves while a
     * recording is still pending, transcribing, or failed — which is exactly when you'd
     * want the file back to process it elsewhere.
     */
    #[Route('/recordings/{id}/audio', name: 'app_recording_audio', methods: ['GET'])]
    public function audio(string $id): Response
    {
        $recording = $this->recordings->get($id);

        $audioPath = $this->audioStoragePath . '/' . $recording->audioFilePath;
        if (!is_file($audioPath)) {
            throw $this->createNotFoundException('The audio for this recording is no longer stored.');
        }

        $title = $recording->title !== '' ? $recording->title : 'recording';
        $downloadName = preg_replace('/[^A-Za-z0-9 _-]+/', '', $title) . '.webm';

        return $this->file($audioPath, $downloadName);
    }

    #[Route('/api/recordings/{id}/retry', name: 'api_recording_retry', methods: ['POST'])]
    public function retry(string $id, Request $request): Response
    {
        $recording = $this->recordings->get($id);

        if (!$this->isCsrfTokenValid('retry', $request->request->getString('_token'))) {
            throw $this->createAccessDeniedException();
        }

        if ($recording->status !== RecordingStatus::Failed) {
            $this->addFlash('error', 'Only failed recordings can be retried.');
            return $this->redirectToRoute('app_recording_show', ['id' => $recording->id]);
        }

        $this->recordings->retry($id);

        $this->addFlash('success', 'Transcription retry queued.');
        return $this->redirectToRoute('app_recording_show', ['id' => $recording->id]);
    }

    #[Route('/api/recordings/{id}/delete', name: 'api_recording_delete', methods: ['POST'])]
    public function delete(string $id, Request $request): Response
    {
        $recording = $this->recordings->get($id);

        if (!$this->isCsrfTokenValid('delete-recording', $request->request->getString('_token'))) {
            throw $this->createAccessDeniedException();
        }

        $this->recordings->delete($id);

        $this->addFlash('success', 'Recording deleted.');
        return $this->redirectToRoute('app_recording_index');
    }

    #[Route('/api/recordings/{id}/status', name: 'api_recording_status', methods: ['GET'])]
    public function status(string $id): JsonResponse
    {
        $recording = $this->recordings->get($id);

        return $this->json([
            'status' => $recording->status->value,
            'transcription' => $recording->transcription,
            'errorMessage' => $recording->errorMessage,
            'title' => $recording->title,
        ]);
    }

    #[Route('/api/transcribe', name: 'api_transcribe', methods: ['POST'])]
    public function transcribe(Request $request): JsonResponse
    {
        /** @var UploadedFile|null $audioFile */
        $audioFile = $request->files->get('audio');
        if ($audioFile === null) {
            return $this->json(['error' => 'No audio file provided'], Response::HTTP_BAD_REQUEST);
        }

        if ($audioFile->getSize() > 5 * 1024 * 1024) {
            return $this->json(['error' => 'Voice clip too large (max 5MB)'], Response::HTTP_BAD_REQUEST);
        }

        // Whisper resolves the audio format from the file extension; the raw upload tmp path has none.
        $ext = $audioFile->guessExtension() ?: 'webm';
        $tmpDir = sys_get_temp_dir();
        $tmpName = 'transcribe_' . uniqid('', true) . '.' . $ext;
        $audioFile->move($tmpDir, $tmpName);
        $tmpPath = $tmpDir . '/' . $tmpName;

        try {
            $audio = Audio::fromFile($tmpPath);
            $result = $this->aiPlatform->invoke('whisper-1', $audio);
            $text = $result->asText();
        } catch (\Throwable $e) {
            @unlink($tmpPath);
            return $this->json(['error' => 'Transcription failed: ' . $e->getMessage()], Response::HTTP_BAD_GATEWAY);
        }

        @unlink($tmpPath);
        return $this->json(['text' => $text]);
    }
}
