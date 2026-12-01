<?php

declare(strict_types=1);

use App\Network\FixtureTransport;
use Illuminate\Foundation\Application;

require __DIR__.'/../../vendor/autoload.php';

$app = new Application(dirname(__DIR__, 2));
$app->detectEnvironment(fn () => 'testing');

function check(bool $condition, string $message): void
{
    if (! $condition) {
        throw new RuntimeException($message);
    }
}

$transport = new FixtureTransport('127.0.0.1', 19876, '/normal', 16, 1, 2);
foreach (['http://127.0.0.2:19876/normal', 'http://localhost:19876/normal', 'http://127.0.0.1:19877/normal', 'http://127.0.0.1:19876/path', 'http://127.0.0.1:19876/normal?x=1', 'http://127.0.0.1:19876/normal#x', 'http://127.0.0.1:19876/%6eormal', 'http://user@127.0.0.1:19876/normal', 'https://127.0.0.1:19876/normal', 'http://example.com/'] as $url) {
    try {
        $transport->fetch('fixture', $url, 'regular_user');
        throw new RuntimeException('URL should be rejected: '.$url);
    } catch (InvalidArgumentException $e) {
        check($e->getMessage() !== '', 'Missing rejection reason');
    }
}
try {
    $transport->fetch('public', 'http://127.0.0.1:19876/normal', 'regular_user');
    throw new RuntimeException('Public mode should be blocked');
} catch (InvalidArgumentException $e) {
    check($e->getMessage() !== '', 'Missing public-mode rejection');
}
foreach ([['127.0.0.2', 19876], ['localhost', 19876], ['10.0.0.1', 19876], ['127.0.0.1', 0]] as [$host, $port]) {
    try {
        new FixtureTransport($host, $port, '/normal');
        throw new RuntimeException('Invalid endpoint accepted');
    } catch (InvalidArgumentException $e) {
        check($e->getMessage() !== '', 'Missing endpoint rejection');
    }
}
foreach ([null, '', '//normal', '/normal?x=1', '/normal#x', '/%2e%2e', '/../normal', '/normal/'] as $path) {
    try {
        new FixtureTransport('127.0.0.1', 19876, $path);
        throw new RuntimeException('Invalid path accepted');
    } catch (InvalidArgumentException $e) {
        check($e->getMessage() !== '', 'Missing path rejection');
    }
}
try {
    $transport->fetch('fixture', 'http://127.0.0.1:19876/normal', 'Googlebot arbitrary');
    throw new RuntimeException('Invalid identity accepted');
} catch (InvalidArgumentException $e) {
    check($e->getMessage() !== '', 'Missing identity rejection');
}

echo "Policy checks passed\n";

$serverCode = <<<'PHP'
$server = stream_socket_server('tcp://127.0.0.1:0', $errno, $error);
if (! $server) { fwrite(STDERR, $error); exit(1); }
echo stream_socket_get_name($server, false)."\n";
flush();
foreach (['normal', 'redirect', 'sensitive-redirect', 'timeout', 'large'] as $case) {
    $client = stream_socket_accept($server, 10);
    if (! $client) { exit(2); }
    while (($line = fgets($client)) !== false && trim($line) !== '') {}
    if ($case === 'normal') { fwrite($client, "HTTP/1.1 100 Continue\r\nLocation: /interim-secret\r\n\r\nHTTP/1.1 200 OK\r\nContent-Length: 2\r\nConnection: close\r\n\r\nOK"); }
    if ($case === 'redirect') { fwrite($client, "HTTP/1.1 302 Found\r\nLocation: http://127.0.0.1:".$argv[1]."/target?token=secret\r\nContent-Length: 0\r\nConnection: close\r\n\r\n"); }
    if ($case === 'sensitive-redirect') { fwrite($client, "HTTP/1.1 302 Found\r\nlOcAtIoN: http://user:password@127.0.0.1:".$argv[1]."/secret?token=secret#fragment\r\nContent-Length: 0\r\nConnection: close\r\n\r\n"); }
    if ($case === 'large') { fwrite($client, "HTTP/1.1 200 OK\r\nContent-Length: 100000\r\nConnection: close\r\n\r\n".str_repeat('x', 1024)); fflush($client); sleep(4); @fwrite($client, str_repeat('x', 98976)); }
    if ($case === 'timeout') { sleep(3); }
    fclose($client);
}
fclose($server);
PHP;
$listener = stream_socket_server('tcp://127.0.0.1:0', $errno, $error);
check(is_resource($listener), 'Could not start redirect listener');
$listenerPort = (int) substr(strrchr(stream_socket_get_name($listener, false), ':'), 1);
$process = proc_open([PHP_BINARY, '-r', $serverCode, (string) $listenerPort], [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
check(is_resource($process), 'Could not start loopback server');
try {
    $address = trim((string) fgets($pipes[1]));
    check((bool) preg_match('/^127\.0\.0\.1:(\d+)$/', $address, $matches), 'Invalid server address: '.$address);
    $port = (int) $matches[1];
    $url = 'http://127.0.0.1:'.$port.'/';
    $transport = new FixtureTransport('127.0.0.1', $port, '/', 16, 1, 2);
    putenv('http_proxy=http://127.0.0.1:1');
    putenv('HTTP_PROXY=http://127.0.0.1:1');
    putenv('ALL_PROXY=http://127.0.0.1:1');
    putenv('NO_PROXY=');
    putenv('no_proxy=');
    $normal = $transport->fetch('fixture', $url, 'regular_user');
    check($normal['status'] === 200 && $normal['body'] === 'OK' && ! $normal['truncated'] && $normal['error'] === null && $normal['location'] === null, 'Normal response, interim headers or proxy bypass failed');
    $locations = [];
    foreach (['redirect' => '/target', 'sensitive redirect' => '/secret'] as $case => $path) {
        $redirect = $transport->fetch('fixture', $url, 'regular_user');
        check($redirect['status'] === 302 && $redirect['error'] === null, $case.' response failed');
        $locations[$case] = [$redirect['location'], 'http://127.0.0.1:'.$listenerPort.$path];
        $read = [$listener];
        $write = null;
        $except = null;
        check(stream_select($read, $write, $except, 0, 200000) === 0, $case.' opened a second connection');
    }
    $start = microtime(true);
    $timeout = $transport->fetch('fixture', $url, 'regular_user');
    check($timeout['error'] === 'curl_'.CURLE_OPERATION_TIMEDOUT && microtime(true) - $start < 3, 'Total timeout failed');
    usleep(1500000);
    $transport = new FixtureTransport('127.0.0.1', $port, '/', 16, 1, 5);
    $start = microtime(true);
    $large = $transport->fetch('fixture', $url, 'regular_user');
    check($large['status'] === 200 && $large['body'] === str_repeat('x', 16) && $large['truncated'] && $large['error'] === 'body_limit' && microtime(true) - $start < 3, 'Streaming limit failed to stop before the delayed remainder');
    echo "Loopback checks passed: normal, proxy bypass, redirect, streaming limit, timeout\n";
    foreach ($locations as $case => [$actual, $expected]) {
        check($actual === $expected, $case.' was not safely recorded');
    }
} finally {
    foreach ($pipes as $pipe) {
        fclose($pipe);
    }
    proc_terminate($process);
    proc_close($process);
    fclose($listener);
}
