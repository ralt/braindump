<?php

declare(strict_types=1);

// Run over SSH on the disposable benchmark preview only. Output is a secret state file,
// never a benchmark artifact: it contains newly issued preview cookies, not user content.
if (getenv('PLATFORM_BRANCH') !== 'sp-cutover-2026-09-10' || getenv('PLATFORM_ENVIRONMENT_TYPE') !== 'development') {
    throw new RuntimeException('Refusing credentials outside the benchmark preview.');
}
require '/app/vendor/autoload.php';
$variant = $argv[1] ?? '';
if (!in_array($variant, ['before', 'after'], true)) { throw new RuntimeException('Expected before or after.'); }
$db = Doctrine\DBAL\DriverManager::getConnection((new Doctrine\DBAL\Tools\DsnParser(['postgresql'=>'pdo_pgsql']))->parse(getenv('DATABASE_URL')));
$user = $db->fetchAssociative('SELECT id,email FROM public."user" ORDER BY created_at LIMIT 1');
if (!$user) { throw new RuntimeException('Expected a copied account.'); }
$password = bin2hex(random_bytes(24));
if ($variant === 'before') {
    $db->executeStatement('UPDATE public."user" SET password=? WHERE id=?', [password_hash($password, PASSWORD_BCRYPT, ['cost'=>13]), $user['id']]);
} else {
    $db->executeQuery('SELECT braindump.reset_user_password(?,?)', [$user['id'], $password]);
}
$base = 'https://sp-cutover-2026-09-10-n2hxmbq-wjav2k32azejk.eu-5.platformsh.site';
$client = Symfony\Component\HttpClient\HttpClient::create(['max_redirects'=>0]);
$cookies = [];
$request = function(string $method, string $path, array $body = []) use ($client, $base, &$cookies) {
    $options = ['headers'=>['Cookie'=>implode('; ', array_map(fn($k,$v)=>$k.'='.$v,array_keys($cookies),$cookies)), 'Origin'=>$base]];
    if ($body) { $options['body'] = $body; }
    $response = $client->request($method, $base.$path, $options);
    foreach ($response->getHeaders(false)['set-cookie'] ?? [] as $cookie) {
        [$key,$value] = explode('=', explode(';',$cookie,2)[0], 2);
        $cookies[$key] = $value;
    }
    return $response;
};
$page = $request('GET','/login');
preg_match('/name="_csrf_token" value="([^"]+)"/', $page->getContent(), $match);
$login = $request('POST','/login', ['_username'=>$user['email'],'_password'=>$password,'_csrf_token'=>html_entity_decode($match[1] ?? '')]);
if ($login->getStatusCode() !== 302 || $request('GET','/')->getStatusCode() !== 200) { throw new RuntimeException('Real password login failed.'); }
$recording = $db->fetchOne('SELECT id FROM recording WHERE owner_id=? ORDER BY created_at DESC LIMIT 1', [$user['id']]);
if (!$recording) { throw new RuntimeException('Expected a copied recording.'); }
$inventory = $db->fetchAssociative("SELECT count(*) AS count,md5(string_agg(md5(jsonb_build_array(id,owner_id,title,transcription,audio_file_path,created_at)::text),'' ORDER BY id)) AS digest FROM recording");
echo json_encode(['base_url'=>$base,'variant'=>$variant,'cookies'=>$cookies,'recording_id'=>$recording,'inventory'=>$inventory], JSON_THROW_ON_ERROR)."\n";
