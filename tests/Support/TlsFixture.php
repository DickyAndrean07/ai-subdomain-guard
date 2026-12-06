<?php

namespace Tests\Support;

use RuntimeException;

final class TlsFixture
{
    public string $directory;

    public string $caFile;

    public int $port;

    public mixed $process;

    public array $pipes = [];

    public function __construct(public string $ip = '127.0.0.1', string $response = '', int $delay = 0, bool $expired = false, int $validDays = 1)
    {
        $this->directory = sys_get_temp_dir().'/guard-tls-'.bin2hex(random_bytes(8));
        mkdir($this->directory);
        $config = $this->directory.'/openssl.cnf';
        file_put_contents($config, "[req]\ndistinguished_name=dn\n[dn]\n[ca]\nbasicConstraints=critical,CA:TRUE\nkeyUsage=critical,keyCertSign,cRLSign\n[leaf]\nbasicConstraints=critical,CA:FALSE\nkeyUsage=critical,digitalSignature,keyEncipherment\nextendedKeyUsage=serverAuth\nsubjectAltName=DNS:approved.test\n[wrong]\nbasicConstraints=critical,CA:FALSE\nsubjectAltName=DNS:wrong.test\n");
        $options = ['config' => $config, 'private_key_bits' => 2048, 'digest_alg' => 'sha256'];
        $caKey = openssl_pkey_new($options);
        $caCsr = openssl_csr_new(['commonName' => 'Guard temporary test CA'], $caKey, $options);
        $caDays = max(1, $validDays + 1);
        $ca = openssl_csr_sign($caCsr, null, $caKey, $caDays, $options + ['x509_extensions' => 'ca'], 1);
        openssl_x509_export($ca, $caPem);
        $this->caFile = $this->directory.'/ca.pem';
        file_put_contents($this->caFile, $caPem);
        foreach (['leaf', 'wrong'] as $extension) {
            $key = openssl_pkey_new($options);
            $csr = openssl_csr_new(['commonName' => $extension === 'leaf' ? 'approved.test' : 'wrong.test'], $key, $options);
            $cert = openssl_csr_sign($csr, $ca, $caKey, $expired ? 0 : max(1, $validDays), $options + ['x509_extensions' => $extension], $extension === 'leaf' ? 2 : 3);
            openssl_x509_export($cert, $pem);
            openssl_pkey_export($key, $private, null, $options);
            file_put_contents($this->directory.'/'.$extension.'.pem', $pem.$private);
        }
        file_put_contents($this->directory.'/response', $response);
        if ($expired) {
            sleep(1);
        }
        $this->process = proc_open([PHP_BINARY, __DIR__.'/tls-server.php', $this->directory, $ip, (string) $delay],
            [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $this->pipes);
        if (! is_resource($this->process)) {
            throw new RuntimeException('TLS fixture could not start.');
        }
        $address = trim((string) fgets($this->pipes[1]));
        if (! preg_match('/:(\\d+)$/', $address, $matches)) {
            throw new RuntimeException('TLS fixture not listening: '.stream_get_contents($this->pipes[2]));
        }
        $this->port = (int) $matches[1];
    }

    public function received(): string
    {
        return is_file($this->directory.'/request') ? file_get_contents($this->directory.'/request') : '';
    }

    public function close(): void
    {
        if (is_resource($this->process)) {
            proc_terminate($this->process);
            foreach ($this->pipes as $pipe) {
                fclose($pipe);
            }
            proc_close($this->process);
        }
        foreach (glob($this->directory.'/*') as $file) {
            unlink($file);
        }
        rmdir($this->directory);
    }
}
