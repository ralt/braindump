<?php

namespace App\Tests\Controller;

use App\Model\User;
use App\Tests\DatabaseTestCase;

class UserSettingsControllerTest extends DatabaseTestCase
{
    public function testSettingsPageRendersForAuthenticatedUser(): void
    {
        $client = static::createClient();

        $user = $this->fixtures()->user(email: 'settings@example.com', name: 'Settings User');

        $client->loginUser($user);
        $client->request('GET', '/settings');
        $this->assertResponseIsSuccessful();
    }

    public function testUserCanRenameDisplayName(): void
    {
        $client = static::createClient();

        $user = $this->fixtures()->user(email: 'rename@example.com', name: 'Old Name');

        $client->loginUser($user);
        $crawler = $client->request('GET', '/settings');

        $client->request('POST', '/settings', [
            '_token' => $crawler->filter('#display_name')->closest('form')->filter('input[name="_token"]')->attr('value'),
            'display_name' => '  New Name  ',
        ]);
        $this->assertResponseRedirects('/settings');

        $updated = $this->fixtures()->userById($user->id);
        $this->assertSame('New Name', $updated->displayName);
    }

    public function testEmptyDisplayNameIsRejected(): void
    {
        $client = static::createClient();

        $user = $this->fixtures()->user(email: 'rename-empty@example.com', name: 'Keep Me');

        $client->loginUser($user);
        $crawler = $client->request('GET', '/settings');

        $client->request('POST', '/settings', [
            '_token' => $crawler->filter('#display_name')->closest('form')->filter('input[name="_token"]')->attr('value'),
            'display_name' => '   ',
        ]);
        $this->assertResponseRedirects('/settings');

        $updated = $this->fixtures()->userById($user->id);
        $this->assertSame('Keep Me', $updated->displayName);
    }

    public function testRenamingDoesNotClearApiKey(): void
    {
        $client = static::createClient();

        $user = $this->fixtures()->user(email: 'rename-key@example.com', name: 'Key Owner', ciphertext: 'encrypted-key');

        $client->loginUser($user);
        $crawler = $client->request('GET', '/settings');

        $client->request('POST', '/settings', [
            '_token' => $crawler->filter('#display_name')->closest('form')->filter('input[name="_token"]')->attr('value'),
            'display_name' => 'Renamed',
        ]);

        $updated = $this->fixtures()->userById($user->id);
        $this->assertSame('Renamed', $updated->displayName);
        $this->assertSame('encrypted-key', $this->fixtures()->db->fetchOne('SELECT encrypted_ai_api_key FROM public."user" WHERE id=?', [(string) $user->id]));
    }

    public function testSettingsRequiresAuth(): void
    {
        $client = static::createClient();
        $client->request('GET', '/settings');
        $this->assertResponseRedirects('/login');
    }
}
