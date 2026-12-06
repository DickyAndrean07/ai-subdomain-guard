# Catatan Evaluasi Modul Opsional B03 (Availability) & B04 (Certificate/TLS)

Dokumen ini disiapkan sebagai bahan evaluasi teknis untuk artikel magang. Seluruh data uji di bawah berasal dari **tes otomatis dan fixture/sertifikat TLS lokal yang benar-benar dijalankan** pada `feature/beranda-dan-crawler` (tanpa mengarang data probe live ke host publik).

> [!IMPORTANT]
> **Bukan Deteksi Judol / SEO Spam.** Modul B03 dan B04 adalah modul opsional pemantauan kesehatan layanan (ketersediaan respons HTTP dan validitas sertifikat TLS). Hasil observasi keduanya disimpan pada tabel terpisah (`availability_checks` dan `certificate_checks`) dan **tidak** mengubah klasifikasi, kategori, perilaku, maupun fingerprint temuan judol/SEO spam pada tabel `findings`, `scans`, atau `observations`.

---

## 1. Tujuan Masing-Masing Modul

### B03 — Availability Checker (`App\Health\Availability*`)
- Memeriksa **hanya URL halaman exact yang telah didaftarkan operator** pada subdomain yang diizinkan (tanpa discovery otomatis dan tanpa mengikuti redirect).
- Menyimpan snapshot URL exact (`target_path`, `target_url`), kode HTTP, jumlah percobaan, log percobaan, dan alasan klasifikasi pada riwayat terpisah.
- Memisahkan empat status secara jujur agar kegagalan jaringan lokal tidak divonis sebagai situs down:
  1. `responding` (**Merespons**): HTTP `200–399` (termasuk `3xx` tanpa mengikuti redirect).
  2. `responding_with_error` (**Merespons tetapi error / akses dibatasi**):
     - HTTP `403` / `429` langsung berhenti pada percobaan pertama sesuai *stop policy* (tanpa retry/recheck).
     - HTTP `5xx` (mis. `500`, `503`) dicatat sebagai server merespons dengan error, **bukan** otomatis situs down.
     - HTTP `4xx` lainnya dicatat sebagai respons error klien.
  3. `unreachable_from_probe` (**Tidak dapat diakses dari titik pemeriksaan**): hanya ditetapkan apabila konfirmasi ulang berbatas mencapai ambang **2/2 percobaan gagal berturut-turut** (DNS/koneksi/timeout) dari titik pemeriksaan lokal, tetap tunduk pada sesi aktif, mutex, reservasi, jeda minimal 2 detik, dan batas `max_attempts = 2`. Saat ambang tercapai, sistem menampilkan **pemberitahuan di dalam aplikasi** (bukan Telegram).
  4. `inconclusive` (**Belum pasti**): kegagalan tunggal tanpa konfirmasi ulang yang tuntas (misalnya sesi publik berakhir/dicabut atau target dinonaktifkan sebelum percobaan ke-2, atau job dibatalkan sebelum request).

### B04 — Certificate / TLS Checker (`App\Network\PinnedTlsCertificateInspector`, `App\Health\Certificate*`)
- Memeriksa sertifikat TLS **pada level hostname** (`host:443`), tidak diulang untuk setiap path halaman pada subdomain yang sama.
- Mencatat waktu pemeriksaan (`checked_at`), masa berlaku (`valid_from`, `valid_to`), sisa hari (`days_remaining`), kecocokan hostname (`hostname_matches`), validitas rantai (`chain_valid`), Subject/Issuer CN, SAN, serta kode kegagalan terverifikasi.
- **Keamanan TLS ketat**: selalu mewajibkan `CURLOPT_SSL_VERIFYPEER=true`, `CURLOPT_SSL_VERIFYHOST=2`, dan IP pinning lewat `CURLOPT_RESOLVE`. Tidak pernah mematikan verifikasi TLS global, tidak memakai fallback koneksi tidak aman untuk mengintip sertifikat, dan tidak melonggarkan pengaman scanner judol.
- Memisahkan empat status dengan ambang peringatan terdokumentasi (**30 hari**):
  1. `valid` (**Valid**): handshake terverifikasi, `hostname_matches=true`, `chain_valid=true`, dan `days_remaining > 30`.
  2. `expiring_soon` (**Mendekati kedaluwarsa**): handshake terverifikasi, `hostname_matches=true`, `chain_valid=true`, dan `0 <= days_remaining <= 30`.
  3. `invalid` (**Tidak valid**): kegagalan verifikasi TLS yang terbukti secara teknis melalui kode verifikasi OpenSSL (`cert_expired` / `X509_V_ERR_CERT_HAS_EXPIRED=10`, `cert_not_yet_valid` / `9`, `hostname_mismatch` / `62`, `untrusted_chain` / `7, 18, 19, 20, 21, 24, 26, 27, 28`).
  4. `inconclusive` (**Belum pasti**): gagal DNS, timeout, koneksi terputus, IP pin mismatch, atau kegagalan handshake umum tanpa bukti cacat sertifikat spesifik. Sistem tidak pernah mengarang bahwa sertifikat pasti kedaluwarsa saat handshake gagal tanpa bukti.

---

## 2. Skenario dan Hasil Uji yang Benar-Benar Dijalankan

Seluruh pengujian dijalankan pada database SQLite terisolasi dan fixture loopback lokal dengan `GUARD_TEST_NETWORK=1` (0 request ke subdomain publik nyata):

| Kelompok Uji | Skenario Teruji | Hasil Aktual |
|---|---|---|
| Unit Classifier (`tests/Unit/Health/HealthClassifiersTest.php`) | B03: HTTP 200, 302 (tanpa follow redirect), 403/429 (stop policy), 500/503 (bukan down), 1x timeout (`inconclusive`), 2/2 timeout (`unreachable_from_probe` + in-app notice), gagal #1 lalu 200 #2 (`responding`, `recheck_performed=true`). B04: valid (60 hari), expiring_soon (15 hari), 4 kode `invalid`, 3 kode `inconclusive` (tanpa klaim kedaluwarsa). | Lulus (bagian dari 8/8 tes fokus, exit `0`) |
| Integrasi TLS Lokal Nyata (`tests/Feature/CertificateTlsProbeIntegrationTest.php`) | Koneksi HTTPS nyata ke server OpenSSL loopback (`Tests\Support\TlsFixture`) dengan CA ephemeral: sertifikat valid 90 hari (`valid`), sertifikat 10 hari (`expiring_soon`), sertifikat expired (`invalid`, `cert_expired`, 0 byte request dikirim ke server), hostname mismatch (`invalid`, `hostname_mismatch`, 0 byte request), untrusted CA/signature mismatch (`invalid`, `untrusted_chain`, 0 byte request), dan server lambat/timeout (`inconclusive`, `dns_or_connect_error`). | Lulus (bagian dari 8/8 tes fokus, exit `0`) |
| Alur Kerja, Queue, Gate & Keamanan (`tests/Feature/AvailabilityAndCertificateWorkflowTest.php`) | B03 path tak terdaftar ditolak; exact `/kontak` HTTP 200 (1 percobaan, 0 `scans`/`findings` berubah); double-click saat queued ditolak; HTTP 403 & 429 berhenti 1 percobaan; HTTP 503 (`responding_with_error`, `threshold_reached=false`); 2/2 timeout & 2/2 DNS gagal (`unreachable_from_probe` + in-app notice); sesi berakhir antara percobaan #1 & #2 berhenti (`inconclusive`, 1 percobaan); sesi dicabut saat queued dibatalkan (0 DNS/HTTP); B04 hostname-level (1 call meski target punya 2 path), DNS gagal -> `inconclusive`; auth guest -> redirect login; CSRF -> 419; dataset fixture memblokir tombol & endpoint; halaman detail target tetap HTTP 200 aman bila tabel B03/B04 belum dimigrasikan pada DB lama. | Lulus (8/8 tes fokus, 170 assertion, `4,475 ms`, exit `0`) |
| Alur Scan Terpadu (`tests/Feature/UnifiedPublicScanWorkflowTest.php`) | Satu halaman (`Scan halaman ini`): judol + reuse bukti HTTP scan untuk B03 (total 2 GET ≤ `max_requests=2`) + B04 1x per hostname; semua halaman (`Scan semua halaman terdaftar`): 3 halaman = 3 scan + 3 B03 + 1 B04 bersama; status parsial (HTTP 503 = 1 GET, 2/2 timeout = 2 GET + notifikasi dalam aplikasi, B04 mismatch); sesi berakhir di tengah antrean membatalkan sisa scan/B03/B04 dengan 0 DNS/HTTP/TLS; penolakan IP privat tidak memicu recheck B03; riwayat scan lama tetap judol-only tanpa backfill/tebakan timestamp. | Lulus (`30/30` tes fokus, `469` assertion, exit `0`) |
| Suite Penuh & Kualitas | `php artisan test --compact` (`500/500` tes lulus, `2.241` assertion, `151,77s`, exit `0`), `php vendor/bin/pint --test` (exit `0`), `php vendor/bin/phpstan analyse --memory-limit=512M --no-progress` (`0 errors`, exit `0`), `npm run build` (exit `0`). | Semua lulus tanpa regresi |
| Backup, Rehearsal & Migrasi `pilot-public.sqlite` | Backup online baru `pilot-public-backup-20261207-pre-unified-b03-b04-mig.sqlite`; rehearsal 3 migrasi additive (`2026_12_06_000005`, `000006`, `2026_12_07_000001`) pada salinan sementara (`PRAGMA database_list` menunjuk salinan, exit `0`), lalu diterapkan ke `pilot-public.sqlite` atas izin eksplisit Dicky (`integrity_check=ok`, `fk=0`, 30/30 Ran, 11 target/11 scan/18 observasi utuh, 0 backfill). Database demo `database/database.sqlite` tetap 100% tidak disentuh (`SHA256=0FE53453...3211D9`). | Lulus; siap diuji manual oleh Dicky di `127.0.0.1:8036` |

---

## 3. Cara Menghitung Keberhasilan dan Kesalahan Klasifikasi (Metodologi Evaluasi)

Karena B03 dan B04 adalah klasifikasi multi-kelas (4 kelas per modul) dengan *ground truth* yang diketahui pada skenario uji terkontrol (atau terverifikasi manual dari beberapa jaringan saat evaluasi lapangan kelak), metrik evaluasi yang tepat dan jujur adalah:

1. **Matriks Kebingungan (*Confusion Matrix*) 4×4** per modul:
   - Membandingkan label *ground truth* $y \in \mathcal{C}$ dengan label prediksi sistem $\hat{y} \in \mathcal{C}$.
   - **Akurasi keseluruhan (Overall Accuracy)**:
     $$\text{Accuracy} = \frac{\sum_{c \in \mathcal{C}} \text{TP}_c}{N}$$
2. **Metrik per kelas** (khususnya kelas kritis `unreachable_from_probe` pada B03 dan `invalid`/`expiring_soon` pada B04):
   - **Precision**: $\frac{\text{TP}_c}{\text{TP}_c + \text{FP}_c}$ — seberapa jarang sistem memberi alarm palsu (*false alarm*) untuk kelas tersebut.
   - **Recall**: $\frac{\text{TP}_c}{\text{TP}_c + \text{FN}_c}$ — seberapa lengkap sistem menangkap kondisi gangguan/sertifikat bermasalah yang sebenarnya.
   - **False Positive Rate (FPR) untuk alarm down/invalid**:
     $$\text{FPR}_{\text{alarm}} = \frac{\text{FP}_{\text{alarm}}}{\text{FP}_{\text{alarm}} + \text{TN}_{\text{alarm}}}$$
3. **Pemisahan wajib saat evaluasi lapangan (bila kelak ada data live berizin)**:
   - Pisahkan **kesalahan klasifikasi perangkat lunak** (misalnya HTTP 503 keliru dilabeli down, atau timeout TLS keliru dilabeli expired) dari **bias titik pemeriksaan tunggal** (situs sebenarnya aktif secara global tetapi diblokir/timeout dari jaringan laptop lokal).
   - Catat proporsi kasus `inconclusive` secara terpisah (*abstention / inconclusive rate* = $\frac{N_{\text{inconclusive}}}{N}$) agar perilaku fail-honest tidak disamarkan sebagai "situs sehat" maupun "situs down".

---

## 4. Keterbatasan Satu Titik Pemeriksaan & Lingkup Implementasi

1. **Bias satu titik pemeriksaan (*single vantage point*)**: Semua probe dijalankan dari satu laptop Windows lokal. Gangguan Wi-Fi/ISP lokal, resolver DNS lokal, captive portal, atau pemblokiran IP/WAF terhadap IP operator dapat menyebabkan hasil `unreachable_from_probe` atau `inconclusive` meskipun situs dapat diakses normal oleh publik. Karena itu hasil B03 tidak pernah disebut "situs pasti down secara global".
2. **Konfirmasi ulang berbatas ketat**: Maksimal 2 percobaan per pemeriksaan (dengan jeda minimal 2 detik) dirancang untuk melindungi host target dan mematuhi *rate/budget*, bukan untuk memantau *uptime* kontinu 24/7. Tidak ada scheduler probe publik otomatis yang diaktifkan.
3. **Keterbatasan metadata saat TLS gagal**: Karena B04 secara sengaja **tidak pernah** mematikan `CURLOPT_SSL_VERIFYPEER`/`CURLOPT_SSL_VERIFYHOST` dan tidak memakai fallback tidak aman, detail teks sertifikat (CN/Issuer/tanggal) tidak diambil ketika handshake ditolak OpenSSL; sistem hanya mencatat bukti cacat dari kode verifikasi OpenSSL (mis. expired, hostname mismatch, untrusted chain) atau `inconclusive` bila penyebab tidak terbukti.
4. **Cakupan & isolasi**: Tidak ada notifikasi Telegram (itu backlog B02), tidak ada perubahan pada status `T05-publik` yang tetap `BLOCKED` (isolasi egress tingkat OS belum tersedia di laptop Windows), dan migrasi pada database riil (`database.sqlite` / `pilot-public.sqlite`) belum diterapkan tanpa persetujuan terpisah.
