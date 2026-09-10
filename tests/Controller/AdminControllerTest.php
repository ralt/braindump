<?php

namespace App\Tests\Controller;

use App\Model\Recording;
use App\Model\User;
use App\Enum\RecordingStatus;
use App\Tests\DatabaseTestCase;

class AdminControllerTest extends DatabaseTestCase
{
    private function createAdminUser(string $email = 'admin-test@example.com'): User
    {
        $user = $this->fixtures()->user(email: $email, name: 'Admin', admin: true);

        return $user;
    }

    public function testAdminDashboardRequiresAuth(): void
    {
        $client = static::createClient();
        $client->request('GET', '/admin');
        $this->assertResponseRedirects();
    }

    public function testAdminDashboardRedirectsToCrud(): void
    {
        $client = static::createClient();
        $user = $this->createAdminUser('admin-dashboard@example.com');

        $client->loginUser($user);
        $client->request('GET', '/admin');
        $this->assertResponseRedirects();
        $client->followRedirect();
        $this->assertResponseIsSuccessful();
    }

    public function testAdminRecordingListRendersForAdmin(): void
    {
        $client = static::createClient();
        $user = $this->createAdminUser('admin-recordings@example.com');

        $recording = $this->fixtures()->recording($user, ['transcription' => 'Hello world']);
        $filename = $recording->audioFilePath;

        $audioDir = static::getContainer()->getParameter('app.audio_storage_path');
        if (!is_dir($audioDir)) {
            mkdir($audioDir, 0777, true);
        }
        touch($audioDir . '/' . $filename);


        $client->loginUser($user);
        $client->request('GET', '/admin/recording');
        $this->assertResponseIsSuccessful();
        $this->assertSelectorTextContains('body', 'Test Recording');
    }

    public function testAdminDeniedForNonAdmin(): void
    {
        $client = static::createClient();

        $user = $this->fixtures()->user(email: 'regular-admin-test@example.com', name: 'Regular');

        $client->loginUser($user);
        $client->request('GET', '/admin');
        $this->assertResponseStatusCodeSame(403);
    }
}
