<?php

// One connection only, loopback literal only. Generated certs never leave temp storage.
[$script, $directory, $ip, $delay] = $argv;
if (! in_array($ip, ['127.0.0.1', '::1'], true)) {
    exit(1);
}
$context = stream_context_create(['ssl' => [
    'local_cert' => $directory.'/wrong.pem',
    'SNI_server_certs' => ['approved.test' => $directory.'/leaf.pem'],
    'verify_peer' => false, // Server does not require a client certificate.
]]);
$server = stream_socket_server('tcp://'.($ip === '::1' ? '[::1]' : $ip).':0', $errno, $error, STREAM_SERVER_BIND | STREAM_SERVER_LISTEN, $context);
if (! $server) {
    fwrite(STDERR, $error);
    exit(1);
}
echo stream_socket_get_name($server, false)."\n";
flush();
$client = stream_socket_accept($server, 10);
if ($client) {
    stream_set_timeout($client, 5);
    if (@stream_socket_enable_crypto($client, true, STREAM_CRYPTO_METHOD_TLS_SERVER)) {
        $request = '';
        while (($line = fgets($client)) !== false && trim($line) !== '') {
            $request .= $line;
        }
        file_put_contents($directory.'/request', $request);
        if ((int) $delay > 0) {
            sleep((int) $delay);
        }
        $response = file_get_contents($directory.'/response');
        if ($response === '') {
            $response = "HTTP/1.1 200 OK\r\nContent-Type: text/html; charset=utf-8\r\nContent-Length: 2\r\nConnection: close\r\n\r\nOK";
        }
        // Blocking writes may be partial, especially for the 2 MiB boundary.
        while ($response !== '') {
            $written = @fwrite($client, substr($response, 0, 16384));
            if ($written === false || $written === 0) {
                break;
            }
            $response = substr($response, $written);
        }
    }
    fclose($client);
}
fclose($server);
