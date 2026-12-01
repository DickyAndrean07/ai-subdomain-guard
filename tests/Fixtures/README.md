# Synthetic loopback fixtures

Start a standalone server from the repository root, choosing a dedicated unused port:

```powershell
php -S 127.0.0.1:18987 tests/Fixtures/router.php
```

Stop it with Ctrl+C. Never bind to `0.0.0.0` or a public interface: the router rejects non-loopback clients but cannot enforce the listener's binding. Use the literal address, not `localhost`. This is a development fixture, not a public server or transport security policy. The built-in server is single-threaded, so `/timeout` delays other requests for three seconds.

Set `FIXTURE_TRANSPORT_HOST=127.0.0.1`, `FIXTURE_TRANSPORT_PORT=18987`, and one listed path such as `FIXTURE_TRANSPORT_PATH=/normal` in the local `.env`. Keep `QUEUE_CONNECTION=database`, then process queued scans in a separate terminal:

```powershell
php artisan queue:work database --queue=scans --tries=1 --timeout=50
```

The web server, fixture server, and queue worker must all remain running during the demo. Stop each process with Ctrl+C. A queued scan does not run while the worker or laptop is stopped. The worker performs only the configured loopback fixture requests; public transport remains blocked.

## Scheduler fixture opt-in

Scheduler tidak aktif secara default dan tidak memilih semua target aktif. Untuk demo lokal, isi `.env` dengan target fixture yang dipilih dan interval eksplisit:

```dotenv
FIXTURE_SCHEDULER_ENABLED=true
FIXTURE_SCHEDULER_TARGET_ID=123
FIXTURE_SCHEDULER_INTERVAL=everyMinute
```

Ganti `123` dengan ID target fixture yang memang dipilih. Periksa jadwal dengan `php artisan schedule:list`, lalu jalankan proses foreground berikut di terminal terpisah:

```powershell
php artisan schedule:work
php artisan queue:work database --queue=scans --tries=1 --timeout=50
```

`schedule:work` hanya memasukkan scan fixture terjadwal ke database queue; worker tetap wajib hidup untuk memprosesnya. Untuk satu tick yang due, `php artisan schedule:run` dapat dipakai sebagai smoke test. Hentikan scheduler dan worker dengan Ctrl+C; jangan memasang cron sistem untuk demo ini. Target nonaktif atau target yang sudah memiliki scan `queued/running` ditolak oleh dispatcher dan invariant database.

All responses are synthetic. A User-Agent containing `Googlebot` selects the simulated bot; every other User-Agent selects the regular visitor. No fixture contains active gambling links or external assets.

| Path | Expected content or behavior |
|---|---|
| `/normal` | Identical ordinary content for both identities |
| `/variation` | Benign identity-dependent variation |
| `/signal-bot` | Promotional signals only for simulated bot |
| `/signal-user` | Promotional signals only for regular visitor |
| `/signal-both` | Identical promotional signals for both |
| `/education` | Educational news mentioning gambling, not promotion |
| `/timeout` | Responds after three seconds |
| `/error` | HTTP 500 |
| `/redirect` | HTTP 302 to relative `/normal` |
| `/oversize` | More than 8 MiB of synthetic HTML emitted in chunks, without a Content-Length header |

Run `php artisan test tests/Feature/FixtureServerTest.php` to exercise an independent server on an ephemeral loopback port. Tests use direct local sockets without a proxy or redirect following and stop their server afterward. The server is started with an 8 MiB PHP memory limit to check that the larger response does not require buffering the whole body. PHP or intermediate network buffers can still coalesce writes; chunk boundaries and timing are not guaranteed. Port allocation has a small race between releasing the reservation and starting PHP, so an unrelated local process could claim the port before startup; the fixture marker is not authentication.
