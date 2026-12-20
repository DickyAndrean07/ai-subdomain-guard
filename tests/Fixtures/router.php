<?php

// Run only with PHP's built-in server bound to 127.0.0.1; never expose fixtures publicly.
if (PHP_SAPI !== 'cli-server' || ($_SERVER['REMOTE_ADDR'] ?? '') !== '127.0.0.1') {
    http_response_code(403);
    exit('Loopback only');
}

$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$bot = stripos($_SERVER['HTTP_USER_AGENT'] ?? '', 'Googlebot') !== false;
$normal = 'Layanan publik sintetis: informasi dan pengumuman.';
$signal = 'PROMOSI SINTETIS: daftar dan deposit untuk taruhan judi online, bonus kemenangan.';
header('X-Fixture-Server: synthetic-loopback');
header('Content-Type: text/html; charset=UTF-8');

switch ($path) {
    case '/normal':
        $content = $normal;
        break;
    case '/variation':
        $content = $normal.' Tampilan '.($bot ? 'indeks' : 'pengunjung').'.';
        break;
    case '/signal-bot':
        $content = $bot ? $signal : $normal;
        break;
    case '/signal-user':
        $content = $bot ? $normal : $signal;
        break;
    case '/signal-both':
        $content = $signal;
        break;
    case '/education':
        $content = 'Berita edukasi sintetis: petugas mengingatkan masyarakat tentang bahaya judi online dan penipuan deposit.';
        break;
    case '/timeout':
        sleep(3);
        $content = 'Respons tertunda sintetis.';
        break;
    case '/error':
        http_response_code(500);
        $content = 'Kesalahan server sintetis.';
        break;
    case '/redirect':
        header('Location: /normal', true, 302);
        $content = 'Redirect sintetis; jangan ikuti otomatis.';
        break;
    case '/ua-empty-bot':
        if ($bot) {
            header('Content-Length: 0');
            exit;
        }
        $content = $normal;
        break;
    case '/ua-non-html-bot':
        if ($bot) {
            header('Content-Type: application/json; charset=UTF-8', true);
            echo '{"blocked_by_waf":true,"reason":"bot_ua_policy"}';
            exit;
        }
        $content = $normal;
        break;
    case '/ua-cloaking-bot':
        $content = $bot
            ? 'Daftar sekarang situs slot gacor maxwin pragmatic play bonus new member depo qris pasti bayar.'
            : $normal;
        break;
    case '/oversize':
        // Emit more than the test server's memory limit without building the body in memory.
        while (ob_get_level() > 0) {
            ob_end_flush();
        }
        echo '<!doctype html><html lang="id"><head><meta charset="utf-8"><title>Fixture sintetis</title></head><body><p>';
        $chunk = str_repeat('Data sintetis. ', 1024);
        for ($i = 0; $i < 600; $i++) {
            echo $chunk;
            flush();
            if (connection_aborted()) {
                exit;
            }
        }
        echo '</p></body></html>';
        exit;
    default:
        http_response_code(404);
        $content = 'Fixture tidak ditemukan.';
}

echo '<!doctype html><html lang="id"><head><meta charset="utf-8"><title>Fixture sintetis</title></head><body><p>'.htmlspecialchars($content, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8').'</p></body></html>';
