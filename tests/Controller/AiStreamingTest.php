<?php

namespace App\Tests\Controller;

use App\Service\AiChatClient\AiChatClientFactory;
use App\Service\ApiKeyEncryptorInterface;
use App\Database\AuthSessions;
use App\Tests\DatabaseTestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Component\Mercure\HubInterface;
use Symfony\Component\Mercure\Update;
use Symfony\Component\Uid\Uuid;

final class AiStreamingTest extends DatabaseTestCase
{
    public function testSnapshotsAndCompletionContainTheWholeResponse(): void
    {
        $client = static::createClient();
        $client->disableReboot();
        $user = $this->fixtures()->user(ciphertext: 'test-only');
        $recording = $this->fixtures()->recording($user);
        $client->loginUser($user);
        $updates = [];
        $hub = $this->createStub(HubInterface::class);
        $hub->method('getFactory')->willReturn(new \Symfony\Component\Mercure\Jwt\LcobucciFactory(str_repeat('test', 16)));
        $hub->method('getPublicUrl')->willReturn('http://localhost/.well-known/mercure');
        $hub->method('publish')->willReturnCallback(function (Update $update) use (&$updates): string {
            $updates[] = json_decode($update->getData(), true);
            return 'test';
        });
        $encryptor = $this->createStub(ApiKeyEncryptorInterface::class);
        $encryptor->method('decrypt')->willReturn('fake-key');
        $body = (function () {
            foreach (['Earlier words', ' and later words', '.'] as $i => $text) {
                yield 'data: '.json_encode(['type'=>'content_block_delta', 'delta'=>['type'=>'text_delta', 'text'=>$text]])."\n\n";
            }
        })();
        $container = static::getContainer();
        $container->set(HubInterface::class, $hub);
        $container->set(AiChatClientFactory::class, new AiChatClientFactory(new MockHttpClient(new MockResponse($body)), $encryptor, $container->get(AuthSessions::class)));
        $client->jsonRequest('POST', '/api/recordings/'.$recording->id.'/ai-chat/start', ['skillIds' => []]);
        self::assertResponseIsSuccessful();
        $id = json_decode($client->getResponse()->getContent(), true)['sessionId'];
        $client->jsonRequest('POST', '/api/ai-sessions/'.$id.'/messages', ['content'=>'Rewrite', 'requestId'=>(string) Uuid::v7()]);
        self::assertResponseIsSuccessful();
        $snapshots = array_values(array_filter($updates, fn ($u) => $u['type'] === 'snapshot'));
        self::assertCount(1, $snapshots, 'Rapid provider deltas are coalesced.');
        self::assertSame('Earlier words', $snapshots[0]['content']);
        self::assertSame('done', end($updates)['type']);
        self::assertSame('Earlier words and later words.', end($updates)['content']);
        $client->request('GET', '/recordings/'.$recording->id);
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('.chat-bubble.assistant', 'Earlier words and later words.');
    }
}
