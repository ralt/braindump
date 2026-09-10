<?php

namespace App\Tests\Command;

use App\Command\PrepareCiDatabaseCommand;
use Doctrine\DBAL\Connection;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;

final class CiDatabaseGuardTest extends TestCase
{
    public function testProductionAndOrdinaryPreviewsNeverInspectOrMarkTheDatabase(): void
    {
        $oldType = getenv('PLATFORM_ENVIRONMENT_TYPE');
        $oldBranch = getenv('PLATFORM_BRANCH');
        try {
            foreach ([['production','ci-test-2026-09-10-123456'],['development','sp-cutover-2026-09-10']] as [$type,$branch]) {
                putenv('PLATFORM_ENVIRONMENT_TYPE='.$type);
                putenv('PLATFORM_BRANCH='.$branch);
                $db = $this->createMock(Connection::class);
                $db->expects(self::never())->method('fetchOne');
                $db->expects(self::never())->method('executeStatement');
                self::assertSame(1, (new PrepareCiDatabaseCommand($db))->run(new ArrayInput([]), new BufferedOutput()));
            }
        } finally {
            putenv($oldType === false ? 'PLATFORM_ENVIRONMENT_TYPE' : 'PLATFORM_ENVIRONMENT_TYPE='.$oldType);
            putenv($oldBranch === false ? 'PLATFORM_BRANCH' : 'PLATFORM_BRANCH='.$oldBranch);
        }
    }
}
