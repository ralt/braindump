<?php

namespace App\Tests\Controller;

use App\Model\Recording;
use App\Model\User;
use App\Enum\RecordingStatus;
use App\Tests\DatabaseTestCase;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\Uid\Uuid;

class RecordingControllerTest extends DatabaseTestCase
{
    private function createUser(string $email = 'test@example.com'): User
    {
        return $this->fixtures()->user(email: $email);
    }

    private function createRecording(User $owner, RecordingStatus $status = RecordingStatus::Completed, ?int $duration = null): Recording
    {
        $recording = $this->fixtures()->recording($owner, ['status' => $status->value, 'duration_seconds' => $duration]);
        $audioDir = static::getContainer()->getParameter('app.audio_storage_path');
        if (!is_dir($audioDir)) { mkdir($audioDir, 0777, true); }
        touch($audioDir.'/'.$recording->audioFilePath);
        return $recording;
    }

    public function testIndexRequiresAuth(): void
    {
        $client = static::createClient();
        $client->request('GET', '/');
        $this->assertResponseRedirects('/login');
    }

    public function testIndexReturnsOkForAuthenticatedUser(): void
    {
        $client = static::createClient();
        $user = $this->createUser();

        $client->loginUser($user);
        $client->request('GET', '/');
        $this->assertResponseIsSuccessful();
    }

    public function testSearchReturnsOnlyOwnedMatchesWithoutListingPagination(): void
    {
        $client = static::createClient();
        $user = $this->createUser();
        $this->fixtures()->recording($user, ['title' => 'Needle owned']);
        $this->fixtures()->recording($this->createUser('other@example.com'), ['title' => 'Needle foreign']);
        $client->loginUser($user);
        // Search has no page selector: an unrelated listing page must not run a second query.
        $client->request('GET', '/?q=needle&page=100000000');
        $this->assertResponseIsSuccessful();
        $this->assertSelectorTextContains('body', 'Needle owned');
        $this->assertSelectorTextNotContains('body', 'Needle foreign');
    }

    public function testUploadCreatesRecording(): void
    {
        $client = static::createClient();
        $user = $this->createUser();
        $client->loginUser($user);

        $audioFile = new UploadedFile(
            tempnam(sys_get_temp_dir(), 'test_audio'),
            'test.webm',
            'audio/webm',
            null,
            true
        );

        $client->request('POST', '/api/recordings', [
            'title' => 'My Test Recording',
            'duration' => '754',
        ], [
            'audio' => $audioFile,
        ]);

        $this->assertResponseStatusCodeSame(201);
        $data = json_decode($client->getResponse()->getContent(), true);
        $this->assertArrayHasKey('id', $data);
        $this->assertEquals('pending', $data['status']);

        // Only the browser ever knows the length, so losing it on upload loses it for good.
        $stored = $this->fixtures()->recordingById(Uuid::fromString($data['id']));
        $this->assertSame(754, $stored->durationSeconds);
        $this->assertSame('12m 34s', $stored->getDurationLabel());
    }

    public function testUploadIgnoresImplausibleDuration(): void
    {
        $client = static::createClient();
        $user = $this->createUser();
        $client->loginUser($user);

        $audioFile = new UploadedFile(
            tempnam(sys_get_temp_dir(), 'test_audio'),
            'test.webm',
            'audio/webm',
            null,
            true
        );

        $client->request('POST', '/api/recordings', [
            'duration' => '999999999',
        ], [
            'audio' => $audioFile,
        ]);

        $this->assertResponseStatusCodeSame(201);
        $data = json_decode($client->getResponse()->getContent(), true);
        $stored = $this->fixtures()->recordingById(Uuid::fromString($data['id']));
        $this->assertNull($stored->durationSeconds);
        $this->assertSame('', $stored->getDurationLabel());
    }

    /**
     * The quota exists to stop the upload endpoint being driven programmatically, so it has to
     * hold against a client that simply lies about how long its audio is.
     */
    public function testUploadIsRefusedOnceTheDailyLimitIsSpent(): void
    {
        $client = static::createClient();
        $user = $this->createUser();
        $this->createRecording($user, duration: 24 * 3600);

        $client->loginUser($user);
        $client->request('POST', '/api/recordings', ['duration' => '1'], ['audio' => $this->uploadedAudio()]);

        $this->assertResponseStatusCodeSame(429);
        $this->assertStringContainsString('Daily recording limit', $client->getResponse()->getContent());
        // Refused before the file is moved into place — nothing is stored for a rejected upload.
        $this->assertSame(1, (int) $this->fixtures()->db->fetchOne('SELECT count(*) FROM recording WHERE owner_id=?', [(string) $user->id]));
    }

    /**
     * A recording is charged at least what its byte count could possibly represent, so
     * understating the duration cannot buy extra budget.
     */
    public function testAnUnderstatedDurationIsChargedByFileSize(): void
    {
        $client = static::createClient();
        $user = $this->createUser();

        // One second short of the limit, so anything charged above a second is refused.
        $this->createRecording($user, duration: 24 * 3600 - 1);

        $client->loginUser($user);
        $client->request('POST', '/api/recordings', ['duration' => '1'], [
            // 400 KB claiming to be one second: at any believable bitrate that's minutes.
            'audio' => $this->uploadedAudio(400 * 1024),
        ]);

        $this->assertResponseStatusCodeSame(429);
    }

    public function testUploadIsAllowedWhileUnderTheDailyLimit(): void
    {
        $client = static::createClient();
        $user = $this->createUser();
        $this->createRecording($user, duration: 3600);

        $client->loginUser($user);
        $client->request('POST', '/api/recordings', ['duration' => '600'], ['audio' => $this->uploadedAudio()]);

        $this->assertResponseStatusCodeSame(201);
    }

    /** Another user's uploads are not this user's budget. */
    public function testTheDailyLimitIsPerUser(): void
    {
        $client = static::createClient();
        $heavy = $this->createUser('heavy@example.com');
        $this->createRecording($heavy, duration: 24 * 3600);

        $client->loginUser($this->createUser('light@example.com'));
        $client->request('POST', '/api/recordings', ['duration' => '600'], ['audio' => $this->uploadedAudio()]);

        $this->assertResponseStatusCodeSame(201);
    }

    private function uploadedAudio(int $sizeBytes = 0): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'test_audio');
        if ($sizeBytes > 0) {
            file_put_contents($path, str_repeat('0', $sizeBytes));
        }

        return new UploadedFile($path, 'test.webm', 'audio/webm', null, true);
    }

    public function testStatusEndpoint(): void
    {
        $client = static::createClient();
        $user = $this->createUser();
        $recording = $this->createRecording($user);

        $client->loginUser($user);
        $client->request('GET', '/api/recordings/' . $recording->id . '/status');

        $this->assertResponseIsSuccessful();
        $data = json_decode($client->getResponse()->getContent(), true);
        $this->assertEquals('completed', $data['status']);
        $this->assertEquals('Test transcription text', $data['transcription']);
    }

    /**
     * The delete form must stay behind a confirmation. It sits inside a <dialog> that only
     * scripting can open, so the guard is gone the moment the form escapes that element.
     */
    public function testDeleteIsConfirmedByADialog(): void
    {
        $client = static::createClient();
        $user = $this->createUser();
        $recording = $this->createRecording($user);

        $client->loginUser($user);
        $crawler = $client->request('GET', '/recordings/' . $recording->id);

        $this->assertResponseIsSuccessful();
        $insideDialog = $crawler->filter('dialog form[action*="delete"]')->count();
        $this->assertSame(1, $insideDialog);
        $this->assertSame($insideDialog, $crawler->filter('form[action*="delete"]')->count());
    }

    /**
     * Anything that only makes sense while the audio exists sits outside the region the status
     * controller re-renders, so it must be tagged for the controller to hide when a
     * transcription finishes in an open tab. Untagged, it lingers as a dead link or a size for
     * a file that's already deleted.
     */
    public function testAudioDependentFieldsAreTaggedForLiveRemoval(): void
    {
        $client = static::createClient();
        $user = $this->createUser();
        $recording = $this->createRecording($user, RecordingStatus::Pending);

        $client->loginUser($user);
        $crawler = $client->request('GET', '/recordings/' . $recording->id);

        $this->assertResponseIsSuccessful();
        $tagged = $crawler->filter('[data-recording-status-target="audioOnly"]')
            ->each(fn ($node) => $node->text());
        $this->assertStringContainsString('MB', implode(' ', $tagged));
        $this->assertCount(1, $crawler->filter('a[data-recording-status-target="audioOnly"][href*="/audio"]'));
    }

    /**
     * The copy button is useless if it and the transcript aren't wired to the same controller
     * instance, and that mistake renders identically to a working one.
     */
    public function testTranscriptExposesACopyButton(): void
    {
        $client = static::createClient();
        $user = $this->createUser();
        $recording = $this->createRecording($user, RecordingStatus::Completed);

        $client->loginUser($user);
        $crawler = $client->request('GET', '/recordings/' . $recording->id);

        $this->assertResponseIsSuccessful();
        $card = $crawler->filter('[data-controller~="clipboard"]');
        $this->assertCount(1, $card);
        $this->assertCount(1, $card->filter('[data-clipboard-target="button"]'));
        $this->assertSame(
            'Test transcription text',
            trim($card->filter('[data-clipboard-target="source"]')->text()),
        );
    }

    public function testRetryOnFailedRecording(): void
    {
        $client = static::createClient();
        $user = $this->createUser();
        $recording = $this->createRecording($user, RecordingStatus::Failed);
        $recordingId = $recording->id;
        $this->fixtures()->db->update('recording', ['error_message' => 'API error'], ['id' => (string) $recording->id]);

        $client->loginUser($user);

        // Load the show page to get the CSRF token from the retry form
        $crawler = $client->request('GET', '/recordings/' . $recordingId);
        $csrfToken = $crawler->filter('form[action*="retry"] input[name="_token"]')->first()->attr('value');
        $client->request('POST', '/api/recordings/' . $recordingId . '/retry', [
            '_token' => $csrfToken,
        ]);

        $this->assertResponseRedirects();
        // Re-fetch entity from fresh EM since the request resets the container
        $recording = $this->fixtures()->recordingById($recordingId);
        $this->assertEquals(RecordingStatus::Pending, $recording->status);
    }

    public function testRetryRejectsNonFailedRecording(): void
    {
        $client = static::createClient();
        $user = $this->createUser();
        // Create as Failed so the show page renders the retry form with CSRF token
        $recording = $this->createRecording($user, RecordingStatus::Failed);
        $recordingId = $recording->id;
        $this->fixtures()->db->update('recording', ['error_message' => 'Test error'], ['id' => (string) $recording->id]);

        $client->loginUser($user);

        // Get CSRF token from the retry form on the show page
        $crawler = $client->request('GET', '/recordings/' . $recordingId);
        $csrfToken = $crawler->filter('form[action*="retry"] input[name="_token"]')->first()->attr('value');

        // Now change status to Completed before posting retry
        $recording = $this->fixtures()->recordingById($recordingId);
        $this->fixtures()->db->update('recording', ['status' => 'completed'], ['id' => (string) $recording->id]);

        $client->request('POST', '/api/recordings/' . $recordingId . '/retry', [
            '_token' => $csrfToken,
        ]);

        $this->assertResponseRedirects();
        $recording = $this->fixtures()->recordingById($recordingId);
        $this->assertEquals(RecordingStatus::Completed, $recording->status);
    }

    public function testAccessControlPreventsOtherUsersAccess(): void
    {
        $client = static::createClient();
        $owner = $this->createUser('owner@example.com');
        $other = $this->createUser('other@example.com');
        $recording = $this->createRecording($owner);

        $client->loginUser($other);
        $client->request('GET', '/recordings/' . $recording->id);
        $this->assertResponseStatusCodeSame(404);
    }
}
