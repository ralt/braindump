<?php

namespace App\MessageHandler;

use App\Model\Recording;
use App\Enum\RecordingStatus;
use App\Message\TranscribeRecordingMessage;
use App\Search\SearchProviderInterface;
use App\Transcription\TranscriberInterface;
use App\Database\Connections;
use Psr\Log\LoggerInterface;
use Symfony\AI\Platform\Message\Content\Text;
use Symfony\AI\Platform\Message\MessageBag;
use Symfony\AI\Platform\Message\SystemMessage;
use Symfony\AI\Platform\Message\UserMessage;
use Symfony\AI\Platform\PlatformInterface;
use Symfony\Component\Mercure\HubInterface;
use Symfony\Component\Mercure\Update;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler]
final class TranscribeRecordingHandler
{
    public function __construct(
        private Connections $connections,
        private TranscriberInterface $transcriber,
        private PlatformInterface $platform,
        private HubInterface $hub,
        private LoggerInterface $logger,
        private string $audioStoragePath,
    ) {}

    public function __invoke(TranscribeRecordingMessage $message): void
    {
        if (!function_exists('pcntl_alarm')) {
            throw new \RuntimeException('The transcription worker requires pcntl for bounded execution.');
        }
        $db = $this->connections->get('worker');
        $id = (string) $message->recordingId;
        $claim = $db->fetchAssociative('SELECT * FROM braindump.claim_recording(?)', [$id]);
        if (!$claim) { return; }
        $read = fn () => Recording::fromDatabase($db->fetchAssociative('SELECT * FROM braindump.worker_get_recording(?)', [$id]));
        $this->publishStatus($read());
        $previousHandler = pcntl_signal_get_handler(SIGALRM);
        $previousAsync = pcntl_async_signals(true);
        pcntl_signal(SIGALRM, static function (): void { throw new \RuntimeException('Transcription processing deadline exceeded.'); });
        pcntl_alarm(2280); // 38 minutes; the database claim lasts 40 minutes.
        try {
            try {
                $text = $this->transcriber->transcribe($this->audioStoragePath.'/'.$claim['audio_file_path']);
                $title = '';
                if ($claim['title'] === '' && trim($text) !== '') {
                    $title = $this->generateTitle($text) ?: $this->fallbackTitle($text);
                }
            } catch (\Throwable $e) {
                $db->executeQuery('SELECT braindump.fail_recording(?, ?, ?)', [$id, $claim['attempt_token'], $e->getMessage()]);
                $this->logger->error('Transcription failed', ['recording' => $id, 'error' => $e->getMessage()]);
                return;
            }
            // Database failures remain failures for Messenger/reconciliation. Do not translate
            // an uncertain successful commit into a transcription failure.
            $applied = $db->fetchOne('SELECT braindump.complete_recording(?, ?, ?, ?)', [$id, $claim['attempt_token'], $text, $title]);
            if ($applied) { $this->publishStatus($read()); }
        } finally {
            pcntl_alarm(0);
            pcntl_signal(SIGALRM, $previousHandler);
            pcntl_async_signals($previousAsync);
        }
    }

    private function publishStatus(Recording $recording): void
    {
        try {
            $this->hub->publish(new Update(
                'recording/' . $recording->id,
                json_encode([
                    'status' => $recording->status->value,
                    'transcription' => $recording->transcription,
                    'title' => $recording->title,
                ]),
            ));
        } catch (\Throwable) {
            // Mercure may not be available in all environments
        }
    }

    private function generateTitle(string $transcript): string
    {
        try {
            // Cap input to keep token usage low even on long recordings.
            $excerpt = mb_substr($transcript, 0, 4000);

            $messages = new MessageBag(
                new SystemMessage('Generate a short, descriptive title (5 to 10 words) for the following speech transcript. Output only the title — no quotes, no trailing punctuation, no prefix like "Title:".'),
                new UserMessage(new Text($excerpt)),
            );

            $title = trim($this->platform->invoke('gpt-4.1-mini', $messages)->asText());
            $title = trim($title, " \t\n\r\0\x0B\"'.");

            return mb_substr($title, 0, 100);
        } catch (\Throwable) {
            return '';
        }
    }

    /**
     * Derive a title from the transcript itself — used when no LLM is available. Takes the
     * opening words so the recording is at least recognizable in the list.
     */
    private function fallbackTitle(string $transcript): string
    {
        $words = preg_split('/\s+/', trim($transcript), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        if ($words === []) {
            return '';
        }

        $title = implode(' ', \array_slice($words, 0, 8));
        if (\count($words) > 8) {
            $title .= '…';
        }

        return mb_substr($title, 0, 100);
    }
}
