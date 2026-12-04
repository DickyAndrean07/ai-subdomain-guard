<?php

use App\Scanning\PrivatePathGuard;
use App\Scanning\PublicDatasetBootstrapper;
use App\Scanning\PublicNetworkConfigLoader;
use App\Scanning\PublicPilotGate;
use Symfony\Component\Process\Process;

function makePrivatePilotTestDir(string $prefix = 'guard-pilot-cfg-'): string
{
    $dir = sys_get_temp_dir().DIRECTORY_SEPARATOR.$prefix.bin2hex(random_bytes(6));
    mkdir($dir, 0700, true);
    restrictPilotTestPathToCurrentUser($dir);

    return $dir;
}

function restrictPilotTestPathToCurrentUser(string $path): void
{
    if (PHP_OS_FAMILY !== 'Windows') {
        chmod($path, is_dir($path) ? 0700 : 0600);

        return;
    }

    $script = <<<'PS1'
$ErrorActionPreference = 'Stop'
$p = $env:GUARD_TEST_ACL_PATH
$me = [System.Security.Principal.WindowsIdentity]::GetCurrent().User.Value
& icacls.exe $p /inheritance:r /grant:r "*$($me):(OI)(CI)F" "*S-1-5-18:(OI)(CI)F" "*S-1-5-32-544:(OI)(CI)F" | Out-Null
if ($LASTEXITCODE -ne 0) { exit $LASTEXITCODE }
PS1;

    $process = new Process(['powershell.exe', '-NoProfile', '-NonInteractive', '-Command', $script], null, [
        'GUARD_TEST_ACL_PATH' => $path,
    ], null, 10.0);
    $process->mustRun();
}

function grantPermissivePilotTestRead(string $path): void
{
    if (PHP_OS_FAMILY !== 'Windows') {
        chmod($path, 0644);

        return;
    }

    $flag = is_dir($path) ? '(OI)(CI)RX' : 'R';
    $script = <<<'PS1'
$ErrorActionPreference = 'Stop'
$p = $env:GUARD_TEST_ACL_PATH
$f = $env:GUARD_TEST_ACL_FLAG
& icacls.exe $p /grant "*S-1-5-32-545:$f" | Out-Null
if ($LASTEXITCODE -ne 0) { exit $LASTEXITCODE }
PS1;

    $process = new Process(['powershell.exe', '-NoProfile', '-NonInteractive', '-Command', $script], null, [
        'GUARD_TEST_ACL_PATH' => $path,
        'GUARD_TEST_ACL_FLAG' => $flag,
    ], null, 10.0);
    $process->mustRun();
}

function cleanupPilotTestDir(string $dir): void
{
    if (! is_dir($dir)) {
        return;
    }

    foreach (glob($dir.DIRECTORY_SEPARATOR.'*') ?: [] as $item) {
        if (is_file($item) || is_link($item)) {
            @unlink($item);
        }
    }
    @rmdir($dir);
}

/**
 * @return array<string, mixed>
 */
function validSyntheticPilotPayload(string $reference = 'SYNTHETIC-REF-001'): array
{
    return [
        'enabled' => true,
        'transport_verified' => true,
        'approval' => [
            'hosts' => [
                'host1.pilot-loader.test',
                'host2.pilot-loader.test',
                'host3.pilot-loader.test',
                'host4.pilot-loader.test',
                'host5.pilot-loader.test',
            ],
            'reference' => $reference,
            'starts_at' => gmdate('Y-m-d\TH:i:s\Z', time() - 300),
            'ends_at' => gmdate('Y-m-d\TH:i:s\Z', time() + 3600),
            'method' => 'GET',
            'path' => '/',
            'port' => 443,
            'delay_seconds' => 2,
            'concurrency' => 1,
            'max_requests' => 2,
            'redirects' => false,
            'private_evidence' => true,
        ],
    ];
}

test('default public network config stays false false null when no pilot file is configured', function () {
    expect(config('public-network.enabled'))->toBeFalse()
        ->and(config('public-network.transport_verified'))->toBeFalse()
        ->and(config('public-network.approval'))->toBeNull();

    $resolved = app(PublicNetworkConfigLoader::class)->resolve();

    expect($resolved)->toBe([
        'enabled' => false,
        'transport_verified' => false,
        'approval' => null,
        'config_error' => null,
    ]);
});

test('loader ignores external pilot file in testing environment or under GUARD_TEST_NETWORK', function () {
    $dir = makePrivatePilotTestDir();
    $jsonPath = $dir.DIRECTORY_SEPARATOR.'pilot-o02.local.json';
    file_put_contents($jsonPath, json_encode(validSyntheticPilotPayload(), JSON_THROW_ON_ERROR));

    $previous = getenv('PUBLIC_NETWORK_CONFIG_FILE');
    putenv('PUBLIC_NETWORK_CONFIG_FILE='.$jsonPath);
    $_ENV['PUBLIC_NETWORK_CONFIG_FILE'] = $jsonPath;
    $_SERVER['PUBLIC_NETWORK_CONFIG_FILE'] = $jsonPath;

    try {
        $resolved = app(PublicNetworkConfigLoader::class)->resolve();

        expect($resolved['enabled'])->toBeFalse()
            ->and($resolved['transport_verified'])->toBeFalse()
            ->and($resolved['approval'])->toBeNull()
            ->and($resolved['config_error'])->toBeString()->not->toContain($jsonPath);
    } finally {
        if ($previous === false) {
            putenv('PUBLIC_NETWORK_CONFIG_FILE');
            unset($_ENV['PUBLIC_NETWORK_CONFIG_FILE'], $_SERVER['PUBLIC_NETWORK_CONFIG_FILE']);
        } else {
            putenv('PUBLIC_NETWORK_CONFIG_FILE='.$previous);
            $_ENV['PUBLIC_NETWORK_CONFIG_FILE'] = $previous;
            $_SERVER['PUBLIC_NETWORK_CONFIG_FILE'] = $previous;
        }
        cleanupPilotTestDir($dir);
    }
});

test('loader validates private ACL, git-ignore status, strict schema, and never leaks secrets or paths', function () {
    $loader = new PublicNetworkConfigLoader(new PrivatePathGuard);

    // 1. Missing file: fail-closed without leaking path
    $missingPath = sys_get_temp_dir().DIRECTORY_SEPARATOR.'missing-secret-dir-999'.DIRECTORY_SEPARATOR.'pilot.json';
    $missing = $loader->loadFromFile($missingPath);
    expect($missing['enabled'])->toBeFalse()
        ->and($missing['transport_verified'])->toBeFalse()
        ->and($missing['approval'])->toBeNull()
        ->and($missing['config_error'])->toBeString()
        ->not->toContain('missing-secret-dir-999');

    // 2. Tracked / non-ignored file inside repo is rejected fail-closed
    $tracked = $loader->loadFromFile(base_path('composer.json'));
    expect($tracked['enabled'])->toBeFalse()
        ->and($tracked['transport_verified'])->toBeFalse()
        ->and($tracked['approval'])->toBeNull()
        ->and($tracked['config_error'])->toBeString()
        ->not->toContain('composer.json');

    $dir = makePrivatePilotTestDir();
    try {
        // 3. Valid private JSON succeeds
        $validPath = $dir.DIRECTORY_SEPARATOR.'valid-pilot.json';
        file_put_contents($validPath, json_encode(validSyntheticPilotPayload('SYNTHETIC-VALID-REF'), JSON_THROW_ON_ERROR));
        $valid = $loader->loadFromFile($validPath);
        expect($valid['enabled'])->toBeTrue()
            ->and($valid['transport_verified'])->toBeTrue()
            ->and($valid['approval'])->toBeArray()
            ->and($valid['approval']['reference'])->toBe('SYNTHETIC-VALID-REF')
            ->and($valid['config_error'])->toBeNull();

        // 4. Non-strict boolean ("true" / 1) is rejected fail-closed
        $looseBoolPath = $dir.DIRECTORY_SEPARATOR.'loose-bool.json';
        $loosePayload = validSyntheticPilotPayload('SYNTHETIC-LOOSE-SECRET');
        $loosePayload['enabled'] = 'true';
        $loosePayload['transport_verified'] = 1;
        file_put_contents($looseBoolPath, json_encode($loosePayload, JSON_THROW_ON_ERROR));
        $loose = $loader->loadFromFile($looseBoolPath);
        expect($loose['enabled'])->toBeFalse()
            ->and($loose['transport_verified'])->toBeFalse()
            ->and($loose['approval'])->toBeNull()
            ->and($loose['config_error'])->toBeString()
            ->not->toContain('SYNTHETIC-LOOSE-SECRET')
            ->not->toContain($looseBoolPath);

        // 5. Unknown top-level key is rejected fail-closed
        $extraKeyPath = $dir.DIRECTORY_SEPARATOR.'extra-key.json';
        $extraPayload = validSyntheticPilotPayload('SYNTHETIC-EXTRA-SECRET');
        $extraPayload['unexpected_secret_key'] = 'LEAK_ME_NOT';
        file_put_contents($extraKeyPath, json_encode($extraPayload, JSON_THROW_ON_ERROR));
        $extra = $loader->loadFromFile($extraKeyPath);
        expect($extra['enabled'])->toBeFalse()
            ->and($extra['config_error'])->toBeString()
            ->not->toContain('LEAK_ME_NOT')
            ->not->toContain($extraKeyPath);

        // 6. Malformed JSON with synthetic secret does not leak content or path
        $badJsonPath = $dir.DIRECTORY_SEPARATOR.'bad-json.json';
        file_put_contents($badJsonPath, '{"enabled":true,"reference":"SYNTHETIC_BROKEN_SECRET_8899"');
        $badJson = $loader->loadFromFile($badJsonPath);
        expect($badJson['enabled'])->toBeFalse()
            ->and($badJson['config_error'])->toBeString()
            ->not->toContain('SYNTHETIC_BROKEN_SECRET_8899')
            ->not->toContain($badJsonPath);

        // 7. Oversized (> 64 KiB) file is rejected fail-closed
        $bigPath = $dir.DIRECTORY_SEPARATOR.'oversized.json';
        file_put_contents($bigPath, str_repeat(' ', 70000));
        $big = $loader->loadFromFile($bigPath);
        expect($big['enabled'])->toBeFalse()
            ->and($big['config_error'])->toBeString()
            ->not->toContain($bigPath);

        // 8. Permissive ACL on file is rejected fail-closed
        $permissivePath = $dir.DIRECTORY_SEPARATOR.'permissive.json';
        file_put_contents($permissivePath, json_encode(validSyntheticPilotPayload('SYNTHETIC-ACL-SECRET'), JSON_THROW_ON_ERROR));
        grantPermissivePilotTestRead($permissivePath);
        $permissive = $loader->loadFromFile($permissivePath);
        expect($permissive['enabled'])->toBeFalse()
            ->and($permissive['approval'])->toBeNull()
            ->and($permissive['config_error'])->toBeString()
            ->not->toContain('SYNTHETIC-ACL-SECRET')
            ->not->toContain($permissivePath);
    } finally {
        cleanupPilotTestDir($dir);
    }
});

test('real Artisan bootstrap loads valid private pilot file offline and config:cache never serializes enabled or approval', function () {
    $relativeDir = 'storage/app/private/guard-artisan-pilot-'.bin2hex(random_bytes(5));
    $dir = base_path($relativeDir);
    mkdir($dir, 0700, true);
    restrictPilotTestPathToCurrentUser($dir);

    $jsonPath = $dir.DIRECTORY_SEPARATOR.'pilot-o02.local.json';
    $sqlitePath = $dir.DIRECTORY_SEPARATOR.'isolated-public.sqlite';
    $relativeCachePath = $relativeDir.'/isolated-cached-config.php';
    $cachedConfigPath = base_path($relativeCachePath);
    $secretRef = 'SYNTHETIC_CACHE_GUARD_REF_774411';

    expect(is_file(base_path('bootstrap/cache/config.php')))->toBeFalse();

    try {
        file_put_contents($jsonPath, json_encode(validSyntheticPilotPayload($secretRef), JSON_THROW_ON_ERROR));

        // Bootstrap an isolated temp public SQLite DB (never touching database/database.sqlite)
        (new PublicDatasetBootstrapper)->initializePublicFile($sqlitePath);

        $baseEnv = [
            'APP_ENV' => 'local',
            'APP_KEY' => 'base64:7e1NgnCKRf/RUP4MZXfg1ZGImO70PymjaxbzvuiNQMk=',
            'DB_CONNECTION' => 'sqlite',
            'DB_DATABASE' => $sqlitePath,
            'DB_URL' => '',
            'SCANNING_DATASET' => 'public',
            'SCANNING_RESERVATIONS_ENABLED' => 'true',
            'GUARD_TEST_NETWORK' => false,
            'PUBLIC_NETWORK_CONFIG_FILE' => $jsonPath,
            'APP_CONFIG_CACHE' => $relativeCachePath,
        ];

        // 1. Real Artisan preflight WITHOUT config cache passes all gates offline (zero DNS/HTTP)
        $preflightOk = new Process([PHP_BINARY, 'artisan', 'scan:public-preflight', '--no-interaction'], base_path(), $baseEnv);
        $preflightOk->setTimeout(20)->run();
        expect($preflightOk->getExitCode())->toBe(0)
            ->and($preflightOk->getOutput())->toContain('tidak melakukan DNS/HTTP');

        // 2. Real Artisan config:cache WITH PUBLIC_NETWORK_CONFIG_FILE set MUST NOT serialize enabled=true or private approval
        $cacheProc = new Process([PHP_BINARY, 'artisan', 'config:cache', '--no-interaction'], base_path(), $baseEnv);
        $cacheProc->setTimeout(20)->run();
        expect($cacheProc->getExitCode())->toBe(0)
            ->and(is_file($cachedConfigPath))->toBeTrue()
            ->and(is_file(base_path('bootstrap/cache/config.php')))->toBeFalse();

        $rawCached = file_get_contents($cachedConfigPath);
        expect($rawCached)->toBeString()
            ->not->toContain($secretRef)
            ->not->toContain('host1.pilot-loader.test')
            ->not->toContain($jsonPath);

        /** @var array<string, mixed> $loadedCache */
        $loadedCache = require $cachedConfigPath;
        expect($loadedCache['public-network']['enabled'] ?? null)->toBeFalse()
            ->and($loadedCache['public-network']['transport_verified'] ?? null)->toBeFalse()
            ->and(array_key_exists('approval', $loadedCache['public-network']))->toBeTrue()
            ->and($loadedCache['public-network']['approval'])->toBeNull();

        // 3. Real Artisan preflight WITH config cache active MUST fail closed
        $preflightCached = new Process([PHP_BINARY, 'artisan', 'scan:public-preflight', '--no-interaction'], base_path(), $baseEnv);
        $preflightCached->setTimeout(20)->run();
        expect($preflightCached->getExitCode())->toBe(1)
            ->and($preflightCached->getOutput())->toContain('config cache')
            ->not->toContain($secretRef)
            ->not->toContain($jsonPath);

        // 3b. Real Artisan scan:public WITH config cache active MUST stay blocked and create 0 scans
        $migrateProc = new Process([PHP_BINARY, 'artisan', 'migrate', '--force', '--no-interaction'], base_path(), array_merge($baseEnv, ['APP_CONFIG_CACHE' => false]));
        $migrateProc->setTimeout(30)->mustRun();
        $pdo = new PDO('sqlite:'.$sqlitePath);
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $pdo->exec("INSERT INTO targets (host, label, scope_notes, is_active, version, created_at, updated_at) VALUES ('host1.pilot-loader.test', 'Audit Target', 'Synthetic audit scope', 1, 1, '2026-12-04 00:00:00', '2026-12-04 00:00:00')");
        $pdo = null;

        $scanCached = new Process([PHP_BINARY, 'artisan', 'scan:public', '1', '--no-interaction'], base_path(), $baseEnv);
        $scanCached->setTimeout(20)->run();
        $pdoCheck = new PDO('sqlite:'.$sqlitePath);
        $scanCount = (int) $pdoCheck->query('SELECT count(*) FROM scans')->fetchColumn();
        $pdoCheck = null;
        expect($scanCached->getExitCode())->toBe(1)
            ->and($scanCount)->toBe(0);

        // 3c. Expired window in private JSON file MUST fail closed on real Artisan preflight
        @unlink($cachedConfigPath);
        $expiredPayload = validSyntheticPilotPayload('SYNTHETIC-EXPIRED-REF');
        $expiredPayload['approval']['starts_at'] = gmdate('Y-m-d\TH:i:s\Z', time() - 7200);
        $expiredPayload['approval']['ends_at'] = gmdate('Y-m-d\TH:i:s\Z', time() - 60);
        $expiredJsonPath = $dir.DIRECTORY_SEPARATOR.'expired-pilot.json';
        file_put_contents($expiredJsonPath, json_encode($expiredPayload, JSON_THROW_ON_ERROR));
        $expiredEnv = array_merge($baseEnv, ['PUBLIC_NETWORK_CONFIG_FILE' => $expiredJsonPath]);
        $preflightExpired = new Process([PHP_BINARY, 'artisan', 'scan:public-preflight', '--no-interaction'], base_path(), $expiredEnv);
        $preflightExpired->setTimeout(20)->run();
        expect($preflightExpired->getExitCode())->toBe(1)
            ->and($preflightExpired->getOutput())->toContain('jendela izin belum aktif atau telah berakhir')
            ->not->toContain('SYNTHETIC-EXPIRED-REF');

        // 4. Real Artisan preflight with broken JSON leaks neither secret nor file path
        @unlink($cachedConfigPath);
        $brokenJsonPath = $dir.DIRECTORY_SEPARATOR.'broken.json';
        file_put_contents($brokenJsonPath, '{"enabled":true,"reference":"SYNTHETIC_ARTISAN_LEAK_5566"');
        $brokenEnv = array_merge($baseEnv, ['PUBLIC_NETWORK_CONFIG_FILE' => $brokenJsonPath]);
        $preflightBroken = new Process([PHP_BINARY, 'artisan', 'scan:public-preflight', '--no-interaction'], base_path(), $brokenEnv);
        $preflightBroken->setTimeout(20)->run();
        expect($preflightBroken->getExitCode())->toBe(1)
            ->and($preflightBroken->getOutput())
            ->not->toContain('SYNTHETIC_ARTISAN_LEAK_5566')
            ->not->toContain($brokenJsonPath);

        // 5. Real Artisan preflight WITHOUT PUBLIC_NETWORK_CONFIG_FILE stays closed by default
        $defaultEnv = array_merge($baseEnv, ['PUBLIC_NETWORK_CONFIG_FILE' => false]);
        $preflightDefault = new Process([PHP_BINARY, 'artisan', 'scan:public-preflight', '--no-interaction'], base_path(), $defaultEnv);
        $preflightDefault->setTimeout(20)->run();
        expect($preflightDefault->getExitCode())->toBe(1)
            ->and($preflightDefault->getOutput())->toContain('Eksekusi publik dinonaktifkan.');
    } finally {
        cleanupPilotTestDir($dir);
    }
});

test('PublicPilotGate surfaces config_error from loader without leaking sensitive details', function () {
    config()->set('public-network.config_error', 'File konfigurasi pilot ditolak oleh validasi keamanan.');
    $issues = app(PublicPilotGate::class)->issues();

    expect($issues)->toContain('File konfigurasi pilot ditolak oleh validasi keamanan.');
});

test('loader accepts a git-ignored private file inside storage/app/private and rejects web root', function () {
    $loader = new PublicNetworkConfigLoader(new PrivatePathGuard);
    $ignoredDir = storage_path('app/private/guard-loader-ignored-'.bin2hex(random_bytes(5)));
    mkdir($ignoredDir, 0700, true);
    restrictPilotTestPathToCurrentUser($ignoredDir);
    $ignoredJson = $ignoredDir.DIRECTORY_SEPARATOR.'pilot-o02.local.json';

    $webRootJson = public_path('guard-loader-webroot-'.bin2hex(random_bytes(5)).'.json');

    try {
        file_put_contents($ignoredJson, json_encode(validSyntheticPilotPayload('SYNTHETIC-IGNORED-REF'), JSON_THROW_ON_ERROR));
        $accepted = $loader->loadFromFile($ignoredJson);
        expect($accepted['enabled'])->toBeTrue()
            ->and($accepted['transport_verified'])->toBeTrue()
            ->and($accepted['approval'])->toBeArray()
            ->and($accepted['approval']['reference'])->toBe('SYNTHETIC-IGNORED-REF')
            ->and($accepted['config_error'])->toBeNull();

        file_put_contents($webRootJson, json_encode(validSyntheticPilotPayload('SYNTHETIC-WEBROOT-SECRET'), JSON_THROW_ON_ERROR));
        $rejected = $loader->loadFromFile($webRootJson);
        expect($rejected['enabled'])->toBeFalse()
            ->and($rejected['approval'])->toBeNull()
            ->and($rejected['config_error'])->toBeString()
            ->not->toContain('SYNTHETIC-WEBROOT-SECRET')
            ->not->toContain($webRootJson);
    } finally {
        @unlink($webRootJson);
        cleanupPilotTestDir($ignoredDir);
    }
});
