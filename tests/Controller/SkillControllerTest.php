<?php

namespace App\Tests\Controller;

use App\Tests\DatabaseTestCase;

final class SkillControllerTest extends DatabaseTestCase
{
    public function testCreateEditAndChatRendering(): void
    {
        $client = static::createClient();
        $user = $this->fixtures()->user(ciphertext: 'encrypted-key');
        $recording = $this->fixtures()->recording($user);
        $client->loginUser($user);
        $crawler = $client->request('GET', '/skills/new');
        $this->assertResponseIsSuccessful();
        $client->submit($crawler->selectButton('Create skill')->form(['name' => 'Concise', 'instructions' => 'Use short sentences.']));
        $this->assertResponseRedirects('/skills');
        $id = $this->fixtures()->db->fetchOne('SELECT id FROM skill WHERE user_id=?', [(string) $user->id]);
        $crawler = $client->request('GET', '/skills/'.$id.'/edit');
        $this->assertResponseIsSuccessful();
        $client->submit($crawler->selectButton('Save changes')->form(['name' => 'Brief', 'instructions' => 'Keep the meaning.']));
        $this->assertResponseRedirects('/skills');
        $crawler = $client->request('GET', '/skills/'.$id.'/edit');
        $this->assertSame('Brief', $crawler->filter('#skill-name')->attr('value'));
        $client->submit($crawler->selectButton('Save changes')->form(['name' => ' ', 'instructions' => 'Keep the meaning.']));
        $this->assertResponseStatusCodeSame(422);
        $this->assertSelectorTextContains('textarea', 'Keep the meaning.');
        $client->jsonRequest('POST', '/api/recordings/'.$recording->id.'/ai-chat/start', ['skillIds' => [$id]]);
        $this->assertResponseIsSuccessful();
        $data = json_decode($client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR);
        $this->assertStringContainsString('Brief', $data['html']);
        $client->request('GET', '/recordings/'.$recording->id);
        $this->assertResponseIsSuccessful();
        $this->assertSelectorTextContains('body', 'Brief');
    }
}
