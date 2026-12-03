# PRD: AI Subdomain Guard

Versi dokumen: 0.1 | Tanggal: 2026-11-30 | Status: baseline kebutuhan untuk implementasi, bukan bukti aplikasi selesai.

## 1. Cara membaca dan sumber kebenaran

- PRD ini mendefinisikan kebutuhan produk; [TASKS.md](TASKS.md) mencatat pekerjaan dan bukti; [VERSIONS.md](VERSIONS.md) membedakan rencana versi dari rilis nyata; [AGENTS.md](AGENTS.md) mengatur cara kerja agent.
- **Disepakati/dilaporkan**: keputusan Dicky atau arahan Mas Aris yang disampaikan Dicky. Bukan transkrip rapat atau persetujuan institusi yang diverifikasi independen.
- **Usulan implementasi**: rekomendasi teknis dalam dokumen ini, boleh dipilih setelah pemeriksaan repo/laptop; bukan permintaan eksplisit mentor. Perubahan besar dibahas dahulu.
- **Terbuka**: belum diketahui; jangan menebak, mengaktifkan integrasi, atau menandainya selesai.
- `alurPenjelasan.md`, `persiapan/`, dan PDF proposal adalah referensi historis. Cakupan luas seperti seluruh subdomain, AI vision, Telegram, dan discovery otomatis di sana bukan kewajiban demo pertama. PRD ini merangkum arahan sesudah proposal; jangan menghapus sumber lama.
- Repo pada baseline `4850d45` hanya memuat dokumen proposal/persiapan, belum `composer.json`, `artisan`, aplikasi, atau pengujian. Keadaan laptop dapat berbeda; periksa sebelum menyalin atau membuat scaffold.

## 2. Masalah, tujuan, dan pengguna

### Masalah

Menurut diskusi magang, pemeriksaan manual dapat melewatkan konten judi online/SEO spam yang berubah atau berbeda antar-klien. Hasil pencarian yang mencurigakan menjadi alasan investigasi, bukan bukti otomatis kondisi live atau cloaking.

### Tujuan produk

Membantu petugas mengelola target, memeriksa beranda secara terkendali, membandingkan respons dua identitas, menyimpan bukti, meninjau indikasi, dan menyusun laporan. Sistem membantu investigasi; tidak memperbaiki situs atau memvonis kompromi.

### Pengguna dan tim

- Operator demo: Dicky dan Bagus. Pengguna operasional yang diharapkan: petugas keamanan Diskominfo; adopsi permanen belum dipastikan.
- Mentor: Mas Aris, pemberi arahan progres.
- Dicky dan Bagus mengerjakan sistem bersama. Jangan menetapkan pembagian modul individual yang belum disepakati.
- Masing-masing wajib satu artikel. Fokus dua artikel dibahas sesudah sistem selesai; simpan bukti kerja/pengujian sejak awal, jangan mengarang kontribusi atau hasil.

## 3. Keputusan dan batas pengiriman

### Arahan yang dilaporkan

- Laravel 13 dan PHP terbaru; pengembangan/demo lokal di laptop, bukan kewajiban deploy ke dinas.
- Minimal lima subdomain publik untuk pilot, mulai dari beranda.
- Konsep dua identitas: pengunjung biasa dan **simulasi User-Agent Googlebot**, bukan Googlebot asli.
- Jumat **4 Desember 2026**: proyek Laravel, CRUD, dan crawler yang dapat dijalankan.
- Hasil akhir: demo + source code. Laporan PDF dengan filter hari/minggu/bulan/jenis masalah merupakan kebutuhan proyek, tidak disebut wajib selesai pada checkpoint Jumat.
- Fokus awal judol; web down/error dan SSL/TLS hanya bila waktu memungkinkan. Fondasi wajib mudah diperluas ke sana.

### Tujuan internal tim

Dicky ingin versi pertama seutuh mungkin selesai Jumat agar waktu berikutnya untuk penyempurnaan dan artikel. Ini target usaha, bukan janji semua fitur selesai. Jika PDF atau AI belum dibuat, sebut pekerjaan tersisa, bukan sekadar optimasi.

### Tahapan produk

- **M1 / kandidat v0.1.0**: CRUD target, pengambilan dua respons beranda, bukti dan riwayat, penyaringan awal, pemicu manual, demo scheduler lokal, pengamanan dan uji inti. Ini rincian engineering yang diusulkan untuk memenuhi checkpoint mentor.
- **M2 / kandidat v0.2.0**: peninjauan temuan, filter dan PDF terverifikasi, evaluasi pilot publik berizin. Boleh dipercepat bila M1 stabil, tidak mengorbankan uji keselamatan.
- **M3 / kandidat v1.0.0**: penerimaan akhir magang, dokumentasi menjalankan, evaluasi nyata dan serah terima source. Jangan rilis hanya karena tanggal tiba.
- **Opsional, tanpa janji tanggal**: AI eksternal, screenshot, Telegram, web down/SSL, halaman internal. Penundaan screenshot/Telegram dari proposal perlu dikomunikasikan, bukan dianggap sudah disetujui mentor.

## 4. Di luar cakupan awal

Tidak ada pemindaian kerentanan, brute force, fuzzing, login ke target, bypass proteksi, auto-remediation, discovery seluruh domain, crawling seluruh halaman, eksekusi JavaScript remote, atau mengikuti link judi. Tidak menjamin subdomain bersih. Angka 70+ pada proposal bukan inventaris terverifikasi atau izin memeriksa semua host. Fitur AI tidak boleh dilabeli aktif bila hanya aturan/perbandingan.

## 5. Alur utama

1. Operator mendaftarkan **host**, bukan daftar halaman; contoh fiktif `layanan.example.org`.
2. Sistem memvalidasi host, mencegah duplikat, dan menyimpan target tidak aktif terlebih dahulu.
3. Target hanya dapat diperiksa setelah persetujuan scope dan batas pemeriksaan tersedia. Mode fixture lokal terpisah dari mode publik.
4. Pemicu manual atau scheduler membuat satu scan per target dengan konfigurasi yang dicatat.
5. Crawler meminta beranda yang sama dengan dua User-Agent, parameter lain sebanding; tiap respons punya waktu dan bukti sendiri.
6. Sistem membandingkan elemen relevan dan menilai sinyal konten masing-masing respons, bukan hanya selisihnya.
7. Riwayat menampilkan berhasil/parsial/gagal serta penilaian konten. Temuan dibuat jika ada alasan yang dapat dibaca.
8. Petugas meninjau, mencatat keputusan dan alasan. Laporan menampilkan hasil sesuai filter yang sama dengan PDF.

## 6. Kebutuhan fungsional dan acceptance criteria

### FR-01 Akses operator (M1, usulan)

Gunakan autentikasi sesi untuk aksi tambah/ubah/nonaktifkan/scan dan akses bukti. Tidak ada registrasi publik atau password default dalam Git. Satu tingkat operator cukup; RBAC kompleks ditunda. Account provisioning lokal didokumentasikan tanpa menyimpan kredensial. AC: pengguna tanpa sesi tidak dapat memicu scan atau membaca bukti; CSRF pada aksi perubahan diuji.

### FR-02 CRUD target (M1)

Field minimal: ID, host kanonis, nama opsional, catatan, aktif/nonaktif, dasar scope/approval, waktu pembuatan/perubahan. Input utama host; tolak path, query, kredensial, wildcard, IP literal, port bebas, atau skema aneh. Tampilkan error yang bisa diperbaiki, bukan normalisasi diam-diam atas input berbahaya. Host harus unik secara case-insensitive. Usulan hapus: arsip/nonaktifkan, bukan menghapus riwayat. Mengubah host menghasilkan identitas target baru agar histori tidak tercampur; mengubah nama/catatan boleh. AC: tambah, validasi, lihat, edit metadata, arsip, dan cegah scan target tidak aktif terbukti.

### FR-03 Pemicu dan lifecycle scan (M1)

Manual melalui aksi POST terotorisasi; jadwal memakai proses yang sama, bukan duplikasi kode crawler. Scan memiliki `queued/running/completed/partial/failed/cancelled`. Dua respons sukses tetapi berbeda tetap `completed`; `partial` bila hanya satu respons layak dianalisis. HTTP error adalah observasi, bukan otomatis situs down atau judol. Tidak boleh ada scan target sama tumpang tindih dari tombol dan jadwal. Simpan alasan gagal, pemicu, awal/akhir, konfigurasi, dan versi aturan. AC: double-click dan benturan jadwal tidak menggandakan pekerjaan; target yang dinonaktifkan sebelum job berjalan dilewati; retry tidak menggandakan bukti/temuan.

### FR-04 Pengambilan dua identitas (M1)

Bangun `https://<host>/` di mode publik. Fetch HTTP bounded, bukan browser headless sebagai default. Simpan User-Agent yang benar-benar dipakai. Kredensial/cookie operator tidak diteruskan; state antar-klien dipisahkan. Jangan fallback ke HTTP atau mematikan validasi TLS secara diam-diam. Default awal tidak mengikuti redirect; simpan status dan Location yang sudah disanitasi. Dukungan redirect tervalidasi menjadi pekerjaan terpisah bila pilot memerlukannya. AC: kedua identitas, HTTP error, timeout, DNS/TLS failure, non-HTML, dan body berlebih ditangani tanpa crash atau klaim aman palsu.

### FR-05 Penyaringan dan interpretasi (M1)

Pisahkan observasi jaringan, hasil perbandingan, dan indikasi konten. Usulan nilai penilaian: `no_signal`, `response_difference`, `suspected_content`, `inconclusive`. Keduanya dapat memiliki sinyal konten meski identik. Simpan alasan dan cuplikan, bukan angka confidence tanpa kalibrasi. Normalisasi whitespace dan bagian yang memang tidak relevan; jangan menghapus teks tersembunyi/metadata yang berpotensi bukti tanpa menyimpan konteks. Satu kata umum seperti 'slot', 'judi', atau berita pemberantasan judol tidak cukup sebagai vonis. Rule awal dan ambangnya ditentukan melalui fixture berlabel dan dicatat versi serta keterbatasannya. AC: kasus konten berbeda wajar tidak otomatis disebut judol; konten mencurigakan identik pada dua identitas tetap terdeteksi oleh aturan yang diuji. Label UI: 'tidak ditemukan sinyal pada beranda yang diperiksa', bukan 'website aman' (dan pertegas bahwa pemeriksaan beranda tidak berarti seluruh subdomain bersih karena injeksi sering berada di path dalam). Perbandingan antar-identitas (`regular_user` vs `bot_simulated`) ditampilkan sebagai atribut non-vonis di detail scan tanpa mengubah kategori atau fingerprint finding yang ada.

### FR-06 Riwayat, bukti, dan temuan (M1 inti; review M2)

Setiap scan menyimpan observasi walaupun tidak ada temuan. Bukti minimal: URL diminta, waktu UTC, identitas, status, tujuan redirect bila ada, judul, cuplikan teks/sinyal, durasi, jenis error, indikator truncation, versi pemeriksa. Jangan menyimpan cookie/header otorisasi atau seluruh data pribadi halaman tanpa kebutuhan. Escape semua teks remote; jangan render HTML target atau memuat asset-nya di dashboard.

Pisahkan temuan dari kemunculan ulang. Usulan fingerprint: target + tipe pemeriksa + kategori + sinyal ternormalisasi. Bukti dari scan baru terhubung ke temuan yang sama bila relevan; tampilkan pertama/terakhir terlihat dan jumlah kemunculan. Scan ulang tanpa sinyal tidak otomatis menyelesaikan temuan. Transisi review M2: `needs_review → confirmed / dismissed`, lalu `confirmed → resolved`; re-open dengan alasan. `confirmed` berarti petugas mengonfirmasi konten sesuai bukti, bukan membuktikan mekanisme peretasan. AC: jejak reviewer/waktu/alasan tidak hilang dan satu kasus berulang tidak menggembungkan hitungan temuan baru.

### FR-07 Scheduler (M1 demo lokal)

Jadwal otomatis tetap nonaktif sampai konfigurasi valid. Usulan pilot sekali sehari pada jam yang disepakati, bukan jam yang diasumsikan sepi. Zona tampilan/jadwal `Asia/Jakarta`; waktu bukti UTC. Mode demo memakai fixture dan interval singkat yang eksplisit, tidak bocor ke target publik. Proses lokal harus hidup untuk menjalankan jadwal; tidak menjanjikan pemeriksaan saat laptop mati/sleep. AC: minimal satu eksekusi terjadwal nyata pada fixture tercatat; shutdown, restart, lock, dan due-target diuji. Jadwal ditentukan lewat konfigurasi dahulu; editor jadwal kompleks tidak wajib M1.

### FR-08 Filter, dashboard, dan PDF (M2)

Daftar target, riwayat scan, daftar temuan, dan detail bukti lebih penting daripada chart dekoratif. Ringkasan hanya dihitung dari database. Filter waktu, target, kategori, dan review status. Usulan definisi: 'temuan baru' berdasarkan `first_seen_at`; 'pemeriksaan' berdasarkan `started_at`; kemunculan ulang dihitung terpisah. UI/PDF menamai metrik dengan jelas. Rentang tanggal lokal diterjemahkan ke UTC dengan batas akhir eksklusif hari berikutnya. PDF memakai filter/query yang sama, memuat periode, zona waktu, waktu cetak, jumlah, detail bukti relevan, dan batasan beranda. Tidak memuat resource remote. AC: jumlah layar/PDF sama, batas hari dan dataset kosong benar, PDF dapat dibuka dan dicetak. Pemilihan library menunggu kompatibilitas PHP/runtime dan izin dependency.

### FR-09 Ekstensi kesehatan dan sertifikat (fondasi M1, fitur ditunda)

CRUD target, scan, bukti, temuan, review dan laporan dipakai bersama. Pemeriksa konten dipisah dari fetcher dan persistensi. Penambahan `availability` dan `certificate` nanti tidak memerlukan menulis ulang semuanya. Simpan fakta HTTP/koneksi sekarang, jangan mengaktifkan alert down atau memaknai timeout sekali sebagai down. Sertifikat memerlukan pemeriksaan identitas, validitas, waktu, dan hasil tersendiri; keberhasilan HTTP bukan pemeriksaan masa berlaku. Tidak membangun marketplace/plugin framework atau UI tombol palsu.

### FR-10 AI dan notifikasi (opsional, gated)

AI hanya menganalisis bukti dalam scope, bukan memilih target bebas atau mengendalikan crawler. Penyedia, izin data, biaya, redaksi, skema output, fallback, serta evaluasi harus disetujui dahulu. Konten remote dianggap data tidak tepercaya, bukan instruksi. Telegram/screenshot memerlukan izin bukti dan penerima; tanpa integrasi nyata tampilkan tidak aktif, bukan hasil simulasi yang menyerupai hasil asli.

## 7. Keamanan dan kebutuhan nonfungsional

Seluruh angka berikut **usulan batas konservatif awal**, bukan izin jaringan atau SLA; uji pada fixture dan sepakati sebelum pilot.

- Publik: HTTPS port 443, path root, host allowlist eksplisit; jangan mengandalkan suffix domain saja. Validasi seluruh hasil DNS IPv4/IPv6, tolak loopback/private/link-local/reserved/metadata, dan pastikan koneksi memakai IP tervalidasi sambil mempertahankan Host/SNI dan verifikasi TLS. Bila transport belum bisa menjamin ini, mode publik tetap diblokir. Default redirect off.
- Fixture: mode development/testing terpisah dengan endpoint loopback tertentu yang dikonfigurasi developer; tidak dapat diaktifkan dari form target publik. Tidak ada opsi global 'allow all internal IP'.
- Usulan batas: satu worker, dua request per target (satu tiap identitas), tanpa retry otomatis awal, jeda minimal dua detik antar-request, connect timeout lima detik, total timeout lima belas detik/request, body maksimal dua MiB yang ditegakkan saat transfer. Kegagalan batas menghasilkan `inconclusive`, bukan aman.
- Terapkan validasi tepat sebelum koneksi, bukan hanya saat membuat target. Tidak ada shell interpolation dari input host. Jangan bypass WAF/CAPTCHA atau rate limit; 403/429 dicatat, bukan dicoba terus.
- Semua operasi perubahan terlindungi sesi, otorisasi dan CSRF; evidence hanya melalui akses terotorisasi, bukan folder publik.
- Secret di `.env` lokal yang diabaikan Git; `.env.example` tanpa nilai rahasia. Jangan commit database, screenshot/bukti situs, dump, log sensitif, `vendor`, atau `node_modules`.
- Retensi bukti, izin publikasi domain/screenshot untuk artikel, dan backup final masih terbuka. Jangan auto-delete data sebelum kebijakan disetujui.
- UI berbahasa Indonesia, label status jelas, keyboard dan state kosong/loading/error tersedia. Ini kebutuhan fungsional, bukan keputusan tema visual; desain rinci dibahas sebelum styling besar.
- Tidak menyatakan SLA, akurasi, uptime, atau peningkatan efisiensi tanpa pengukuran. Bedakan hasil fixture, pilot nyata, dan penilaian petugas.

## 8. Usulan arsitektur minimal dan data

### Stack

Disepakati: Laravel 13 (`laravel/framework` v13.44.1); laptop Windows/Herd; PHP 8.6.0; Livewire Starter Kit resmi (`livewire/livewire` v4, `livewire/flux` v2); Tailwind CSS; database SQLite (`database/database.sqlite`); autentikasi sesi operator berbasis Fortify dengan registrasi publik dinonaktifkan.

Aplikasi berada di root repo agar dokumen PRD, TASKS, VERSIONS, dan AGENTS tetap menjadi konteks utama. Autentikasi sesi operator menggunakan seeder lokal tanpa password tersimpan di Git.

### Batas komponen (nama kelas dapat disesuaikan)

`TargetPolicy → ScanOrchestrator → SafeHomepageFetcher → ResponseAnalyzer → Scan/Observation/Finding persistence`

Controller dan command hanya memvalidasi/memicu orchestrator. Scheduler tidak menyimpan logika analisis. Analisis tidak membuat request baru. Job memiliki timeout, lock per target, penanganan gagal dan idempotensi. Lock scheduler saja tidak cukup melindungi tombol manual.

### Model data konseptual, bukan migration final

- `targets`: host unik, label, scope/approval note, active/archived, timestamps.
- `scans`: target, trigger, actor nullable, state, started/finished, configuration/checker version, failure reason. Konfigurasi tidak memuat secret.
- `observations`: scan, identity, request URL/time, status nullable, duration, redacted final URL/Location, selected text/title/signals, error type, truncated flag. Unik scan+identity untuk cek konten awal.
- `findings`: target, checker/category, fingerprint, severity bila definisinya ada, review state, first/last seen, resolution note.
- `finding_occurrences`: finding + scan/observation, alasan/bukti terhubung; constraint mencegah duplikasi saat retry.
- `review_events`: finding, actor, state sebelum/sesudah, reason, timestamp; ditambahkan saat M2 review.
- `index_signals` dan `index_signal_review_events` *(historis / inert — de-scoped dari kode dan UI)*: dua migrasi (`2026_12_03_000002`, `2026_12_03_000003`) dipertahankan sebagai riwayat skema yang sudah `Ran` tanpa route, UI, command, analisis, atau laporan; instalasi database baru tetap akan membuat kedua tabel inert tersebut.
- `users`, job/cache/session tables hanya sesuai kebutuhan Laravel yang dipilih.

Foreign key menjaga jejak; jangan cascade-delete bukti saat arsip target. Schema final dan nama field disepakati melalui task desain, tidak perlu menambah tabel fitur opsional sekarang.

## 9. Rencana pengujian dan bukti

Unit test: host/policy IP, normalisasi, rule dan fingerprint, perhitungan rentang tanggal. Feature test: auth, CRUD, scan orchestration, persistensi, review, PDF dan filter. Integrasi fixture nyata: server terpisah dari web app agar request ke fixture tidak deadlock; tidak memakai target pemerintah untuk test otomatis.

Skenario wajib M1:
- U01 input host valid/duplikat/invalid, target disabled, akses tanpa izin.
- U02 dua respons normal sama; tidak mengklaim aman seluruh situs.
- U03 perbedaan teks dinamis wajar; bukan otomatis judol.
- U04 indikasi hanya pada identitas simulasi bot dan kebalikannya.
- U05 indikasi sama di kedua respons.
- U06 artikel edukasi/berita judol; false positive diperiksa.
- U07 timeout/DNS/TLS/403/429/500/non-HTML/body melebihi limit.
- U08 redirect menuju internal/host lain tidak diikuti; DNS/IP/payload SSRF ditolak.
- U09 dua trigger bersamaan, target dinonaktifkan sebelum eksekusi, worker gagal; tidak duplikasi atau menggantung tanpa jejak.
- U10 scheduler nyata fixture dan stop/restart; scheduled request tidak menyentuh publik.
- U11 teks HTML/script berbahaya tampil escaped, bukan dieksekusi.
- U12 riwayat tetap ada setelah arsip, fixture tidak bercampur dengan dataset pilot.

Skenario M2: perubahan review berjejak; deduplikasi kemunculan; filter batas hari WIB; PDF kosong dan berisi; ringkasan sama layar/PDF; sedikitnya lima host pilot yang benar-benar telah disetujui diperiksa dengan batas yang dicatat. Lima host adalah cakupan demo, bukan jaminan kecukupan untuk klaim akurasi.

Definition of Done: code + tes relevan lulus + bukti browser/CLI nyata + review diff + tidak ada secret + TASKS diperbarui. Skipped/failure/blocker ditulis eksplisit. Dokumentasi bukan bukti implementasi.

## 10. Keputusan terbuka dan blocker terlokalisasi

- O-01 Lokasi laptop/starter kit/database: DISEPAKATI & TERIMPLEMENTASI (T02). Root repo, Laravel 13 + Livewire Starter Kit + Tailwind CSS + Flux UI + SQLite; registrasi publik dinonaktifkan (404), operator lokal Dicky & Bagus via seeder.
- O-02 Lima host pilot, metode, laju, waktu, batas redirect dan izin bukti: memblokir pilot publik, tidak memblokir fixture.
- O-03 Pengguna/review state/PDF detail: gunakan usulan PRD untuk diskusi M2; jangan klaim sudah diterima mentor.
- O-04 AI/penerima Telegram/screenshot: memblokir integrasi eksternal terkait saja.
- O-05 Tema UI: konfirmasi arah sebelum desain khusus; prototipe tanpa arah diberi label draft.
- O-06 Kriteria artikel, izin publikasi data, retensi: simpan bukti kerja privat, jangan mempublikasikan temuan mentah.

## 11. Rujukan teknis

Rujukan bukan persetujuan scope. Verifikasi dokumentasi resmi dan dependency aktual saat implementasi; jangan memindahkan API dari versi lain tanpa tes.

- Laravel 13 Installation: `https://laravel.com/docs/13.x/installation`
- Laravel 13 HTTP Client: `https://laravel.com/docs/13.x/http-client`
- Laravel 13 Task Scheduling: `https://laravel.com/framework/docs/13.x/scheduling` (proses lokal `schedule:work` memerlukan proses aktif).
- OWASP SSRF Prevention: `https://cheatsheetseries.owasp.org/cheatsheets/Server_Side_Request_Forgery_Prevention_Cheat_Sheet.html` (validasi tujuan dan redirect; prinsip keamanan, bukan lisensi untuk scan).
