<?php

declare(strict_types=1);

// Invoked by bin/db-benchmark with isolated code snapshots and disposable databases.
use App\Database\AuthSessions;
use App\Database\Connections;
use App\Database\RecordingCommands;
use App\Entity\Recording;
use App\Entity\User;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;

[$script, $root, $variant, $action] = $argv;
$loader = require $root.'/vendor/autoload.php';
$loader->setPsr4('App\\', $root.'/src');
// Override optimized Composer mappings too: the baseline must never load modified App code.
foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root.'/src')) as $file) {
    if ($file->isFile() && $file->getExtension() === 'php') {
        $relative = substr($file->getPathname(), strlen($root.'/src/'), -4);
        $loader->addClassMap(['App\\'.str_replace('/', '\\', $relative) => $file->getPathname()]);
    }
}
(new Symfony\Component\Dotenv\Dotenv())->bootEnv($root.'/.env');
$kernel = new App\Kernel('benchmark', false);
$kernel->boot();
$registry = $kernel->getContainer()->get('doctrine');
$owner = $registry->getConnection($variant === 'after' ? 'migration' : null);
if ($owner->fetchOne('SELECT purpose FROM test_guard.identity') !== 'braindump-disposable-tests'
    || !preg_match('/^braindump_bench_[0-9]+_(before|after)$/', $owner->fetchOne('SELECT current_database()'))) {
    throw new RuntimeException('Refusing to benchmark an unmarked or non-benchmark database.');
}
if ($action === 'migrate') {
    $app = new Symfony\Bundle\FrameworkBundle\Console\Application($kernel);
    $app->setAutoExit(false);
    exit($app->run(new Symfony\Component\Console\Input\ArrayInput([
        'command' => 'doctrine:migrations:migrate', '--no-interaction' => true,
    ])));
}
$userNumber = (int) (getenv('BENCHMARK_USER') ?: 1);
$fixtureId = static function (string $name): string {
    $hash = md5($name);
    return substr($hash, 0, 8).'-'.substr($hash, 8, 4).'-'.substr($hash, 12, 4).'-'.substr($hash, 16, 4).'-'.substr($hash, 20);
};
$userId = $fixtureId('user'.$userNumber);
$recordingId = $fixtureId('recording'.$userNumber.':1');
$em = $variant === 'before' ? $registry->getManager() : null;
if ($variant === 'after') {
    $connections = new Connections(...array_map(fn ($role) => getenv('DATABASE_'.strtoupper($role).'_URL'), ['web', 'oidc', 'provider', 'worker', 'provision']));
    $token = $owner->fetchOne("SELECT auth_token FROM braindump.issue_session(?, 'password')", [$userId]);
    $requests = new RequestStack();
    $requests->push(new Request(cookies: [AuthSessions::COOKIE => $token]));
    $sessions = new AuthSessions($connections, $requests);
    $recordings = new RecordingCommands($connections, $sessions);
    $operations = [
        'list' => function () use ($sessions, $token, $recordings) { $sessions->resolve($token); $page = $recordings->listing(); return [$page->total, array_map(fn ($r) => (string) $r->id, $page->items)]; },
        'detail' => function () use ($sessions, $token, $recordings, $recordingId) { $sessions->resolve($token); return $recordings->get($recordingId)->transcription; },
        'quota' => function () use ($sessions, $token, $recordings) { $sessions->resolve($token); return $recordings->remaining(); },
        'search' => function () use ($sessions, $token, $recordings) { $sessions->resolve($token); $ids = array_map(fn ($r) => (string) $r->id, $recordings->listing(1, 'needle')->items); sort($ids); return $ids; },
    ];
} else {
    $repository = $em->getRepository(Recording::class);
    $search = new App\Search\PostgresSearchProvider($em);
    $actor = fn () => $em->find(User::class, $userId);
    $operations = [
        'list' => function () use ($actor, $repository) { $page = $repository->paginatedForUser($actor()); return [$page->total, array_map(fn ($r) => (string) $r->getId(), $page->items)]; },
        'detail' => function () use ($actor, $em, $recordingId) { $user = $actor(); $r = $em->find(Recording::class, $recordingId); if (!$r->getOwner()->getId()->equals($user->getId())) { throw new RuntimeException('Foreign recording'); } return $r->getTranscription(); },
        'quota' => fn () => max(0, 86400 - $repository->recordedSecondsSince($actor(), new DateTimeImmutable('-24 hours'), 40000)),
        'search' => function () use ($actor, $search) { $ids = array_map(fn ($r) => (string) $r->getId(), $search->search('needle', $actor())); sort($ids); return $ids; },
    ];
}
if ($action === 'password') {
    // Same bcrypt work factor on both sides; separately measure the original Symfony auto default.
    $hasher = new Symfony\Component\PasswordHasher\Hasher\NativePasswordHasher(cost: 12);
    $hash = $variant === 'after' ? $owner->fetchOne('SELECT braindump.hash_password(?)', ['benchmark-password']) : $hasher->hash('benchmark-password');
    $auto = (new Symfony\Component\PasswordHasher\Hasher\PasswordHasherFactory(['baseline' => ['algorithm' => 'auto']]))->getPasswordHasher('baseline');
    $autoHash = $auto->hash('benchmark-password');
    $owner->executeStatement('UPDATE public."user" SET password=? WHERE id=?', [$hash, $userId]);
    $operations = $variant === 'after' ? [
        'bcrypt12' => fn () => !empty($sessions->authenticate('bench1@example.test', 'benchmark-password')['auth_token']),
    ] : [
        'bcrypt12' => function () use ($em, $userId, $hasher) { return $hasher->verify($em->find(User::class, $userId)->getPassword(), 'benchmark-password'); },
        'symfony_auto' => fn () => $auto->verify($autoHash, 'benchmark-password'),
    ];
}
$iterations = (int) $argv[4];
if (isset($argv[5])) { $operations = [$argv[5] => $operations[$argv[5]]]; }
$result = [];
foreach ($operations as $name => $operation) {
    $samples = [];
    $expected = null;
    for ($i = -($action === 'password' ? 2 : 20); $i < $iterations; ++$i) {
        if ($i === 0 && ($barrier = getenv('BENCHMARK_START_FILE'))) {
            touch($barrier.'.'.getmypid().'.ready');
            $deadline = microtime(true) + 60;
            while (!file_exists($barrier)) {
                if (microtime(true) > $deadline) { throw new RuntimeException('Benchmark barrier timed out'); }
                usleep(1000);
            }
        }
        $em?->clear(); // No Doctrine identity-map reuse across simulated requests.
        $start = hrtime(true);
        $value = $operation();
        $elapsed = (hrtime(true) - $start) / 1e6;
        $fingerprint = hash('sha256', json_encode($value, JSON_THROW_ON_ERROR));
        if ($expected !== null && $expected !== $fingerprint) { throw new RuntimeException('Unstable benchmark outcome: '.$name); }
        $expected = $fingerprint;
        if ($i >= 0) { $samples[] = $elapsed; }
    }
    $result[$name] = ['samples_ms' => $samples, 'result_hash' => $expected];
}
echo json_encode(['operations' => $result, 'php' => PHP_VERSION, 'postgres' => $owner->fetchOne('SHOW server_version'), 'peak_php_bytes' => memory_get_peak_usage(true), 'auto_hash_info' => isset($autoHash) ? password_get_info($autoHash) : null], JSON_THROW_ON_ERROR)."\n";
$kernel->shutdown();
