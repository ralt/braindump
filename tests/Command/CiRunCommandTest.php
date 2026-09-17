<?php

namespace App\Tests\Command;

use App\Command\CiRunCommand;
use GuzzleHttp\Client;
use GuzzleHttp\Promise\Create;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Platformsh\Client\Connection\Connector;
use Psr\Http\Message\RequestInterface;
use Psr\Log\NullLogger;
use Symfony\AI\Platform\PlatformInterface;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;
use Symfony\Component\Mailer\Transport\TransportInterface;

final class CiRunCommandTest extends TestCase
{
    public static function outcomes(): iterable
    {
        yield 'initial deployment fails' => ['branch-failure', 1];
        yield 'source operation throws' => ['exception', 1];
        yield 'tests pass' => ['success', 0];
        yield 'cleanup fails' => ['cleanup-failure', 1];
        yield 'already inactive' => ['inactive', 1];
        yield 'paused environment' => ['paused', 1];
    }

    #[DataProvider('outcomes')]
    public function testCiInheritsResourcesAndReleasesContainersWithoutDeletingCode(string $scenario, int $expected): void
    {
        $requests = [];
        $branch = null;
        $status = match ($scenario) {
            'inactive' => 'inactive',
            'paused' => 'paused',
            default => 'active',
        };
        $activity = static fn (string $id, string $result = 'success', int $percent = 100): array => [
            'id' => $id, 'result' => $result, 'completion_percent' => $percent,
            'log' => $id === 'deploy' ? 'BRAINDUMP_TESTS_PASSED' : '',
            '_links' => ['self' => ['href' => 'https://ci.test/activities/'.$id]],
        ];
        $handler = function (RequestInterface $request) use (&$requests, &$branch, &$status, $scenario, $activity) {
            $path = $request->getUri()->getPath();
            $method = $request->getMethod();
            $body = json_decode((string) $request->getBody(), true);
            $requests[] = [$method, $path, $body];
            if ($path === '/me') {
                $data = ['projects' => [[
                    'id' => 'project', 'endpoint' => 'https://ci.test/projects/project',
                    '_links' => ['environments' => ['href' => 'https://ci.test/environments']],
                ]]];
            } elseif ($path === '/environments') {
                $data = [];
            } elseif ($path === '/environments/main/branch') {
                $branch = $body['name'];
                $data = ['_embedded' => ['activities' => [$activity('branch')]]];
            } elseif ($path === '/activities/branch') {
                $data = $activity('branch', in_array($scenario, ['success', 'cleanup-failure', 'exception'], true) ? 'success' : 'failure');
            } elseif ($path === '/environments/'.$branch.'/source-operation') {
                if ($scenario === 'exception') {
                    throw new \RuntimeException('Source operation unavailable');
                }
                $data = ['_embedded' => ['activities' => [$activity('source')]]];
            } elseif ($path === '/activities/source') {
                $data = $activity('source');
            } elseif ($path === '/environments/'.$branch.'/activities') {
                $data = [$activity('deploy', 'success', 99)];
            } elseif ($path === '/activities/deploy') {
                $data = $activity('deploy');
            } elseif ($path === '/environments/'.$branch.'/deactivate') {
                if ($scenario !== 'cleanup-failure') {
                    $status = 'inactive';
                }
                $data = ['_embedded' => ['activities' => [$activity('deactivate')]]];
            } elseif ($path === '/activities/deactivate') {
                $data = $activity('deactivate', $scenario === 'cleanup-failure' ? 'failure' : 'success');
            } elseif ($path === '/environments/main' || ($branch !== null && $path === '/environments/'.$branch)) {
                $name = basename($path);
                $data = ['id' => $name, 'name' => $name, 'status' => $name === 'main' ? 'active' : $status, '_links' => [
                    'self' => ['href' => 'https://ci.test'.$path],
                    '#branch' => ['href' => 'https://ci.test'.$path.'/branch'],
                    '#source-operation' => ['href' => 'https://ci.test'.$path.'/source-operation'],
                    '#deactivate' => ['href' => 'https://ci.test'.$path.'/deactivate'],
                ]];
            } else {
                throw new \RuntimeException('Unexpected request: '.$method.' '.$path);
            }
            return Create::promiseFor(new Response(200, ['Content-Type' => 'application/json'], json_encode($data, JSON_THROW_ON_ERROR)));
        };
        $connector = $this->createStub(Connector::class);
        $connector->method('getClient')->willReturn(new Client(['handler' => $handler]));
        $connector->method('getApiUrl')->willReturn('https://ci.test');
        $platform = $this->createStub(PlatformInterface::class);
        $platform->method('invoke')->willThrowException(new \RuntimeException('No external AI calls in tests'));
        $command = $this->getMockBuilder(CiRunCommand::class)
            ->setConstructorArgs([new NullLogger(), $this->createStub(TransportInterface::class), $platform, 'test-token', '', ''])
            ->onlyMethods(['createConnector'])->getMock();
        $command->expects(self::once())->method('createConnector')->willReturn($connector);
        $oldProject = $_ENV['PLATFORM_PROJECT'] ?? null;
        $_ENV['PLATFORM_PROJECT'] = 'project';
        $output = new BufferedOutput();
        try {
            self::assertSame($expected, $command->run(new ArrayInput([]), $output), $output->fetch());
        } finally {
            if ($oldProject === null) {
                unset($_ENV['PLATFORM_PROJECT']);
            } else {
                $_ENV['PLATFORM_PROJECT'] = $oldProject;
            }
        }
        $branchRequests = array_values(array_filter($requests, static fn ($r) => $r[1] === '/environments/main/branch'));
        self::assertCount(1, $branchRequests);
        self::assertSame('parent', $branchRequests[0][2]['resources']['init']);
        self::assertFalse($branchRequests[0][2]['clone_parent']);
        self::assertSame('development', $branchRequests[0][2]['type']);
        $deactivations = array_filter($requests, static fn ($r) => $r[0] === 'POST' && str_ends_with($r[1], '/deactivate'));
        self::assertCount($scenario === 'inactive' ? 0 : 1, $deactivations);
        foreach ($deactivations as $request) {
            self::assertSame('/environments/'.$branch.'/deactivate', $request[1]);
        }
        self::assertSame([], array_values(array_filter($requests, static fn ($r) => $r[0] === 'DELETE')));
        self::assertSame($scenario === 'cleanup-failure' ? 'active' : 'inactive', $status);
    }
}
