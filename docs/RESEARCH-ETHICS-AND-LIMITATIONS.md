# Etika Penelitian, Otorisasi Pemindaian, dan Batas Generalisasi — Subdomain Guard

Dokumen ini mendefinisikan batas etika, tata kelola otorisasi, perlindungan privasi, *responsible disclosure*, serta keterbatasan metodologis untuk penelitian *Subdomain Guard* pada studi kasus Diskominfo Kabupaten Gresik.

## 1. Ruang Lingkup Otorisasi Pemindaian

- **Prinsip Default-Deny:** Seluruh koneksi ke host publik dinonaktifkan secara default (`config/public-network.php`: `enabled=false`, `transport_verified=false`, `approval=null`).
- **Otorisasi Tertulis:** Pemindaian operasional hanya boleh dijalankan terhadap host yang termasuk dalam ruang lingkup izin tertulis instansi pemilik domain (`Diskominfo Kabupaten Gresik`), yang dimuat saat runtime dari berkas konfigurasi privat di luar Git (`PUBLIC_NETWORK_CONFIG_FILE`).
- **Sesi Berbatas Waktu:** Pemindaian manual maupun terjadwal memerlukan gerbang kesiapan `PublicPilotGate` yang memverifikasi kecocokan host, *path* terdaftar, masa berlaku izin, serta status aktif target sebelum soket dibuka.
- **Larangan Discovery Massal:** Sistem tidak melakukan *subdomain enumeration*, *port scanning*, *crawling* rekursif, maupun akses ke domain di luar *allowlist*.

## 2. Target yang Diizinkan dan Teknik Sampling

- Studi kasus operasional dilakukan menggunakan **Purposive / Authorized Operational Sampling** terhadap **20 subdomain resmi** di bawah `*.gresikkab.go.id` (19 aktif dan 1 dinonaktifkan/diarsipkan setelah kegagalan pra-HTTP) yang disetujui untuk evaluasi operasional terbatas.
- Seluruh pengujian otomatis (`php artisan test`) dan eksperimen evaluasi korpus (`php artisan research:evaluate`) dijalankan **100% secara lokal** menggunakan *mock resolver* dan server *fixture loopback* (`127.0.0.1` / `::1`) tanpa menyentuh infrastruktur eksternal.

## 3. Pembatasan Laju (*Rate Limiting*) dan Dampak Layanan

- **Konkurensi Tunggal:** Satu file *mutex* global (`storage/app/private/network-request.lock`) dan reservasi SQLite (`ReservationGate`) membatasi permintaan jaringan agar berjalan serial (`concurrency = 1`).
- **Jeda Antar-Permintaan:** Jeda minimal **2 detik** (`RequestMutex` menolak konfigurasi `< 2` detik) diterapkan di antara permintaan untuk mencegah beban berlebih pada server OPD.
- **Kebijakan Berhenti (*Stop Policy*):** Tidak ada *retry storm*. Status `HTTP 403`/`429`, *redirect*, *timeout*, atau galat koneksi segera menghentikan sisa permintaan pada target tersebut.

## 4. Batas Pengambilan Data dan Privasi

- **Batas Streaming:** Ukuran *body* dibatasi ketat maksimal **2 MiB** (`2.097.152` byte), *header* maksimal **64 KiB** (`65.536` byte), *connect timeout* maksimal **5 detik**, dan total *timeout* maksimal **15 detik**.
- **Minimalisasi Penyimpanan:** Aplikasi **tidak menyimpan HTML mentah** di basis data. Hanya metadata telemetri (`raw_body_bytes`, `body_sha256`, `raw_content_type`, `parse_skip_reason`, `analyzed_char_count`), judul tersanitasi (≤200 karakter), dan cuplikan teks bersih (≤1.000 karakter) yang disimpan.
- **Tanpa Kredensial/Cookie:** Setiap permintaan memakai *cURL handle* baru tanpa *cookie engine*, *header* autentikasi, atau *proxy* eksternal.
- **Pemisahan Dataset & Retensi:** Dataset publik disimpan pada file SQLite terpisah di direktori privat (`storage/app/private/`) yang diabaikan Git. Token bot Telegram dan berkas izin tidak pernah disimpan di repositori maupun direktori *evidence* laporan.

## 5. Penanganan Konten Terindikasi Ilegal

- **Non-Vonis:** Status `suspicious_content` adalah **indikasi awal untuk tinjauan manusia**, bukan vonis hukum atau klaim insiden terkonfirmasi.
- **Redirect-Off & Non-Eksekusi:** Crawler tidak pernah mengikuti *redirect* ke tautan judi eksternal (`CURLOPT_FOLLOWLOCATION=false`), tidak menjalankan JavaScript, tidak mengunduh gambar/aset eksternal, dan selalu melakukan *HTML escaping* saat menampilkan cuplikan bukti pada UI dan PDF.

## 6. *Responsible Disclosure*

- Seluruh anomali operasional yang ditemukan selama uji coba terbatas di lingkungan Diskominfo Kabupaten Gresik (misalnya perilaku respons berbeda pada `geodatabase.gresikkab.go.id` dan galat `HTTP 502` pada `goputar.gresikkab.go.id`) dilaporkan secara langsung kepada pembimbing lapangan / tim teknis Diskominfo tanpa eksploitasi lebih lanjut dan tanpa publikasi detail sensitif infrastruktur.

## 7. Batas Generalisasi dan Kejujuran Bukti

1. **Batas Generalisasi Sampel (20 Subdomain):** Hasil observasi pada 20 subdomain Kabupaten Gresik bersifat **studi kasus eksploratif** dan **tidak mewakili** seluruh subdomain `.go.id` di Indonesia.
2. **Prevalensi Positif Lapangan = 0:** Pada 20 subdomain operasional tersebut tercatat `0` temuan judol aktif (`findings = 0`, `review_events = 0`), sehingga *Recall* lapangan tidak dapat diklaim dari data operasional tersebut.
3. **Sifat Korpus Evaluasi 120 Fixture:** Evaluasi kuantitatif *Precision/Recall/F1* dilakukan pada **korpus sintetis berlabel (120 fixture)** yang diberi label eksplisit `origin = synthetic`.
4. **Cohen's Kappa (`BELUM_TERPENUHI`):** Hingga tanggal laporan ini, pelabelan korpus baru dilakukan oleh tim penyusun tanpa anotator independen kedua, sehingga nilai *inter-annotator agreement* (Cohen's Kappa) **belum dihitung dan tidak dikarang**.
5. **Batas *UA Differential Probing*:** Header `bot_simulated` adalah pengujian diferensial *User-Agent* dan **bukan** verifikasi Googlebot asli (tidak memiliki IP/reverse-DNS Google AS15169). Verifikasi ulang *raw body* `geodatabase.gresikkab.go.id` dengan telemetri v2.0 ditandai **`BELUM_DIVERIFIKASI`** karena belum dilakukan pemindaian publik baru tanpa izin ulang.
6. **Isolasi Egress Tingkat OS (`T05-publik = BLOCKED`):** Pertahanan SSRF terverifikasi pada lapisan aplikasi PHP/cURL; isolasi *firewall*/jaringan tingkat OS atau container belum diterapkan pada laptop pengembangan lokal (lihat [docs/OS-EGRESS-ISOLATION.md](OS-EGRESS-ISOLATION.md)).
