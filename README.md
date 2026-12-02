# AI Subdomain Guard — demo fixture lokal

Demo M1 ini hanya menggunakan fixture sintetis loopback. Simulasi User-Agent bukan Googlebot asli, dan hasil fixture bukan klaim akurasi dunia nyata. Mode crawl publik tetap diblokir dan tidak dijalankan oleh panduan ini.

## Menyiapkan aplikasi lokal

Jalankan dari root repo setelah dependency tersedia:

```powershell
php artisan migrate
php artisan serve --host=127.0.0.1 --port=8027
```

Migrasi berlaku pada database yang dipilih oleh `.env`. Untuk gate dan tes otomatis, gunakan database SQLite terisolasi; jangan menjalankan migrasi destruktif atau pengujian terhadap database demo.

## Fixture, worker, dan scheduler

Terminal fixture:

```powershell
php -S 127.0.0.1:18987 tests/Fixtures/router.php
```

Konfigurasi `.env` lokal untuk transport fixture:

```dotenv
QUEUE_CONNECTION=database
FIXTURE_TRANSPORT_HOST=127.0.0.1
FIXTURE_TRANSPORT_PORT=18987
FIXTURE_TRANSPORT_PATH=/normal
```

Terminal worker:

```powershell
php artisan queue:work database --queue=scans --tries=1 --timeout=50
```

Scheduler tetap nonaktif sampai target fixture dipilih eksplisit:

```dotenv
FIXTURE_SCHEDULER_ENABLED=true
FIXTURE_SCHEDULER_TARGET_ID=123
FIXTURE_SCHEDULER_INTERVAL=everyMinute
```

Ganti `123` dengan ID target fixture yang dipilih. Periksa jadwal dan jalankan scheduler di terminal terpisah:

```powershell
php artisan schedule:list
php artisan schedule:work
```

Scheduler hanya memasukkan scan terjadwal ke database queue. Worker tetap harus hidup. Untuk satu tick yang due, gunakan `php artisan schedule:run` sebagai smoke test. Hentikan web server, fixture server, scheduler, dan worker dengan `Ctrl+C`. Tidak ada cron sistem pada demo ini.

## Verifikasi

Tes otomatis memakai SQLite terisolasi dan fixture lokal:

```powershell
php artisan test --compact
vendor\bin\pint --test
vendor\bin\phpstan analyse --memory-limit=512M --error-format=table
npm run build
git diff --check
```

Halaman riwayat dan detail hanya tersedia bagi operator terautentikasi. Evidence remote ditampilkan sebagai teks escaped; dashboard tidak memuat iframe atau aset host target.

## Laporan PDF fixture

Setelah login operator, buka `/reports`. Filter tanggal menggunakan WIB; query laporan mengubahnya ke UTC dengan batas akhir eksklusif. Kategori dan status review hanya memfilter finding, occurrence, dan evidence; total scan tetap dihitung terpisah dari scan yang memiliki finding cocok.

Tautan `Unduh PDF` menghasilkan laporan privat tanpa resource remote. PDF menggunakan data fixture lokal, bukan hasil crawl publik. Evidence tanpa relasi `finding_occurrences.observation_id` tidak dipasangkan secara tebakan.

Batas dataset laporan masih provisional: 31 hari, 1.000 findings, dan 5.000 occurrences. Batas renderer yang terbukti saat ini terpisah: 20 findings, 25 occurrences, dan 25 evidence. Rendering di atas batas ditolak sebelum pemotongan atau hydration besar; persempit filter bila pesan batas muncul. Benchmark terisolasi dijalankan dengan:

```powershell
php artisan test --compact tests/Feature/ReportBenchmarkTest.php
```

PDF menampilkan lifecycle scan, finding, occurrence, ringkasan status review saat ini, dan evidence yang benar-benar terhubung lewat `observation_id`. Occurrence tanpa observation tetap dihitung pada tabel occurrence dan ditandai `Tidak terhubung`; tidak ada riwayat `review_event` individual yang diklaim di PDF ini. Validasi PDF aktual pada gate memakai `pdfinfo` yang sudah tersedia secara lokal; Chrome accessibility text dan print preview lokal juga diperiksa. `pdftotext`/qpdf tidak tersedia dan tidak ada alat PDF tambahan yang dipasang.

## Mencoba versi Ruang Operator

Pada checkout perbandingan ini, buka http://127.0.0.1:8046/dashboard dan masuk dengan akun operator demo. SQLite berada di folder database checkout ini. Riwayat awal berasal dari salinan demo lokal. Halaman Ringkasan menampilkan scan yang dimulai sejak tengah malam WIB, target terdaftar, antrean temuan, serta aktivitas scan dan tinjauan. Dari kartu target buka detail, lalu gunakan tombol antrekan scan fixture. Periksa hasilnya di Riwayat scan. PDF dapat diunduh dari Laporan sesudah menerapkan filter.

Untuk menjalankan ulang versi ini, buka tiga terminal PowerShell di worktree yang sama, satu proses per terminal:

~~~powershell
php artisan serve --host=127.0.0.1 --port=8046
php -S 127.0.0.1:18989 tests/Fixtures/router.php
php artisan queue:work database --queue=scans --sleep=1 --tries=1 --timeout=50
~~~

Atur port fixture lokal ke 18989 dan biarkan scheduler nonaktif saat membandingkan dua versi. Hentikan tiap proses terminal dengan Ctrl+C. Khusus pratinjau yang dijalankan otomatis pada laptop ini, jalankan skrip lokal dari direktori worktree untuk menghentikan proses miliknya:

~~~powershell
& .\storage\app\private\verification\stop-preview.ps1
~~~
