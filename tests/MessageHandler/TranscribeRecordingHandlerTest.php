<?php

namespace App\Tests\MessageHandler;

use App\Model\Recording;
use App\Model\User;
use App\Enum\RecordingStatus;
use App\Message\TranscribeRecordingMessage;
use App\MessageHandler\TranscribeRecordingHandler;
use App\Search\SearchProviderInterface;
use App\Tests\DatabaseTestCase;
use App\Database\Connections;
use App\Service\WorkReconciler;
use Symfony\Component\Messenger\MessageBusInterface;
use App\Transcription\TranscriberInterface;
use Psr\Log\NullLogger;
use Symfony\AI\Platform\PlatformInterface;
use Symfony\Component\Mercure\HubInterface;

/**
 * Deleting the audio is irreversible, so these pin down exactly which outcomes are allowed
 * to do it: a real transcript, and nothing else.
 */
class TranscribeRecordingHandlerTest extends DatabaseTestCase
{
    private string $storagePath;

    protected function setUp(): void
    {
        parent::setUp();

        $this->storagePath = sys_get_temp_dir() . '/braindump-audio-test-' . uniqid('', true);
        mkdir($this->storagePath, 0777, true);
    }

    protected function tearDown(): void
    {
        foreach (glob($this->storagePath . '/*') ?: [] as $file) {
            unlink($file);
        }
        @rmdir($this->storagePath);

        parent::tearDown();
    }

    public function testAudioIsDeletedOnceTranscribed(): void
    {
        $recording = $this->handle('the quick brown fox');

        self::assertSame(RecordingStatus::Completed, $recording->status);
        self::assertSame('the quick brown fox', $recording->transcription);
        self::assertFileDoesNotExist($this->audioPathFor($recording));
    }

    public function testAudioIsKeptWhenTranscriptionFails(): void
    {
        $recording = $this->handle(new \RuntimeException('whisper exploded'));

        self::assertSame(RecordingStatus::Failed, $recording->status);
        self::assertFileExists($this->audioPathFor($recording));
    }

    /**
     * An empty transcript is a success status hiding a failure — ten minutes of talking
     * turned into nothing — so the audio has to survive for the retry to mean anything.
     */
    public function testAudioIsKeptWhenTranscriptIsEmpty(): void
    {
        $recording = $this->handle('   ');

        self::assertFileExists($this->audioPathFor($recording));
    }

    private function handle(string|\Throwable $transcriberResult): Recording
    {
        $recording = $this->createRecording();

        $transcriber = $this->createStub(TranscriberInterface::class);
        $expectation = $transcriber->method('transcribe');
        $transcriberResult instanceof \Throwable
            ? $expectation->willThrowException($transcriberResult)
            : $expectation->willReturn($transcriberResult);

        $platform = $this->createStub(PlatformInterface::class);
        // No LLM in tests — the handler falls back to a heuristic title.
        $platform->method('invoke')->willThrowException(new \RuntimeException('no platform'));

        $handler = new TranscribeRecordingHandler(
            static::getContainer()->get(Connections::class),
            $transcriber,
            $platform,
            $this->createStub(HubInterface::class),
            new NullLogger(),
            $this->storagePath,
        );

        $handler(new TranscribeRecordingMessage($recording->id));

        $reconciler = new WorkReconciler(
            static::getContainer()->get(Connections::class),
            $this->createStub(MessageBusInterface::class),
            $this->createStub(SearchProviderInterface::class),
            new NullLogger(),
            $this->storagePath,
        );
        $reconciler->reconcileEffects();
        $recording = $this->fixtures()->recordingById($recording->id);

        return $recording;
    }

    private function createRecording(): Recording
    {
        $user = $this->fixtures()->user(email: 'handler@example.com', name: 'Handler Test');
        $recording = $this->fixtures()->recording($user, ['title' => '', 'status' => 'pending', 'file_size_bytes' => 1234, 'transcription' => null]);
        file_put_contents($this->audioPathFor($recording), 'not really audio');
        return $recording;
    }

    private function audioPathFor(Recording $recording): string
    {
        return $this->storagePath . '/' . $recording->audioFilePath;
    }
}
