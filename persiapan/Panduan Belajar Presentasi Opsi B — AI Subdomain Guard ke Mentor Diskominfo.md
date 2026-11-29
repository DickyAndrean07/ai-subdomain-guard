# Panduan Belajar: Presentasi Opsi B — AI Subdomain Guard ke Mentor Diskominfo

## 1. Pembuka: Pertanyaan Pembuka ke Mentor

Mulai dengan pertanyaan konfirmasi sebelum masuk ke penjelasan sistem. Tujuannya agar tidak salah sasaran dan menunjukkan kamu sudah riset.

**Pertanyaan pertama:**

> *"Sebelum saya menjelaskan proposal kami, izinkan saya bertanya agar tidak salah. Kemarin pas saya riset, saya menemukan informasi kalau domain dan subdomain dari Pemkab Gresik itu di bawah naungan Diskominfo — apakah benar?"*

**Kalau mentor mengonfirmasi → lanjut:**

> *"Oke baik, dan apakah kalau ada web dari dinas yang terkait mengalami kerusakan atau di-hack — misalnya di-inject konten judol untuk menaikkan traffic — itu pihak terkait lapor ke Diskominfo dan yang memperbaikinya juga Diskominfo?"*

**Kalau mentor mengonfirmasi lagi → baru masuk penjelasan sistem.**

Logika pendekatan ini: kamu memastikan dulu bahwa masalah yang ingin kamu selesaikan memang nyata di instansi ini, bukan langsung "jualan" sistem.

## 2. Penjelasan Sistem: Dua Lapis Monitoring

Setelah mentor mengonfirmasi bahwa injeksi judol memang jadi masalah nyata, masuk ke penjelasan sistemmu.

**Kalimat pembuka yang bisa dipakai:**

> *"Wah cocok sekali, karena di proposal kami ada sistem bernama AI Subdomain Guard. Singkatnya, kami membuat sistem untuk memonitoring otomatis seluruh subdomain Pemkab Gresik."*

---

### Lapis 1 — Crawler Otomatis (Deteksi Cloaking)

Sistem melakukan request ke seluruh subdomain dengan **dua identitas berbeda**:

- Sebagai **user biasa** (browser normal)
- Sebagai **Googlebot** (crawler milik Google)

Kedua respons lalu dibandingkan. Teknik ini untuk mendeteksi **cloaking** — metode yang sering dipakai pelaku injeksi judol, di mana konten berbahaya hanya ditampilkan ke Googlebot tapi disembunyikan dari pengunjung biasa. Kalau ada perbedaan mencurigakan → masuk ke Lapis 2.

### Lapis 2 — AI Vision + Alert

Sistem melakukan **screenshot** halaman yang anomali, lalu AI memverifikasi secara visual apakah memang ada indikasi konten judol. Kalau terkonfirmasi → **notifikasi dikirim ke Telegram** agar tim bisa segera menindaklanjuti.

Selain injeksi judol, sistem juga mendeteksi:

- Website **mati / tidak merespons** (uptime monitoring)
- **SSL/TLS expired** atau tidak valid

## 3. Manajemen Daftar Subdomain (Jawaban Pertanyaan 1)

Ini adalah jawaban untuk pertanyaan pertama yang kemungkinan besar akan ditanya mentor: *"Subdomain gresikkab.go.id itu jumlahnya tidak sedikit — bagaimana kamu merencanakan manajemen daftarnya?"*

Jawabannya menggunakan **pendekatan hybrid** — dua cara sekaligus:

**1. Dashboard CRUD Admin (Manual)**

Ada form input di web dashboard di mana tim Diskominfo bisa:

- Tambah subdomain baru
- Edit data subdomain yang ada
- Toggle aktif/nonaktif (prioritaskan OPD mana yang dipantau)

**2. Discovery Otomatis via Certificate Transparency Log**

Sistem melakukan query otomatis ke **crt.sh** (layanan publik gratis yang mencatat semua sertifikat SSL yang pernah diterbitkan) dengan pola `%.gresikkab.go.id`. Kalau ada subdomain baru yang terbit sertifikatnya, sistem otomatis memasukkannya ke database dengan status **"draft"** — belum aktif, menunggu verifikasi dari admin.

**Kenapa ini penting untuk dijelaskan ke mentor:**

- Menunjukkan kamu paham bahwa data subdomain tidak statis
- Mekanisme draft sebelum aktif menunjukkan kamu memikirkan sisi keamanan data
- crt.sh adalah sumber data valid dan gratis — tidak butuh biaya tambahan

## 4. Jadwal Scanning (Jawaban Pertanyaan 2)

Pertanyaan kedua yang kemungkinan ditanya: *"Seberapa sering sistem melakukan scanning?"*

**Jawaban:**

> *"Kami rencana jadwalkan scanning otomatis sekali sehari, di subuh atau di jam sepi traffic. Tujuannya agar tidak membebani server OPD saat jam kerja aktif. Tapi kalau ada kebutuhan mendesak, tim bisa langsung pencet tombol scan manual di dashboard — tidak perlu nunggu jadwal otomatis."*

**Dua mode scanning:**

| Mode | Kapan | Cara Aktifkan |
| --- | --- | --- |
| Otomatis terjadwal | Subuh / jam sepi (bisa dikonfigurasi) | Berjalan sendiri via scheduler |
| Manual on-demand | Kapan saja saat dibutuhkan | Tombol di dashboard |

**Kenapa ini poin plus:**

- Hemat resource server OPD
- Tim tetap punya kontrol penuh tanpa harus tunggu jadwal

## 5. Pertanyaan Lanjutan yang Perlu Disiapkan

Dari sesi latihan tadi, ada dua pertanyaan lanjutan yang belum sempat kamu jawab. Siapkan jawaban untuk ini sebelum besok.

**Pertanyaan A — Manajemen Notifikasi Telegram:**

> *"Notifikasi Telegram itu dikirim ke siapa? Apakah ada manajemen penerima notifikasinya di dashboard?"*

Siapkan jawaban tentang:

- Apakah bisa setting siapa saja yang menerima alert (satu channel / beberapa penerima)
- Apakah admin bisa tambah/hapus penerima dari dashboard

**Pertanyaan B — Riwayat Insiden:**

> *"Setelah notifikasi dikirim, apakah di dashboard ada pencatatan riwayat insiden? Jadi tim bisa lihat histori subdomain mana yang pernah bermasalah, kapan, dan statusnya sudah ditangani atau belum?"*

Siapkan jawaban tentang:

- Ada tidaknya log/riwayat insiden di dashboard
- Status insiden: open → in progress → resolved
- Siapa yang bisa update status (hanya admin atau semua operator)

**Catatan:** Dua pertanyaan ini sangat relevan karena menyentuh sisi operasional nyata — mentor ingin tahu apakah sistem kamu siap dipakai tim, bukan sekadar prototipe.

## 6. Tips Presentasi

**1. Mulai dari masalah, bukan dari solusi** Jangan langsung "kami punya sistem ini". Konfirmasi dulu bahwa masalahnya nyata, baru jelaskan sistemmu sebagai jawabannya.

**2. Gunakan bahasa yang dipakai mentor** Kalau mentor bilang "website di-inject judol", gunakan kata itu. Jangan maksa pakai istilah teknis kalau lawan bicara sudah punya istilah sendiri.

**3. Jelaskan Human-in-the-Loop** Sistem AI kamu bukan pengambil keputusan — manusia tetap yang memutuskan. Ini penting disampaikan ke instansi pemerintah agar mereka tidak khawatir soal akurasi AI.

**4. Jujur kalau belum tahu** Kalau ada pertanyaan yang belum kamu siapkan jawabnya, lebih baik bilang: *"Untuk itu kami perlu diskusi lebih lanjut dengan tim, nanti bisa kami konfirmasi"* daripada mengarang jawaban.

**5. Tunjukkan fleksibilitas** Akhiri presentasi dengan menyampaikan bahwa kamu terbuka untuk dialihkan ke kebutuhan lain yang lebih prioritas di Diskominfo — ini sudah ada di proposal, tinggal diucapkan langsung.

Sebelum besok: pastikan kamu sudah siapkan jawaban untuk bagian 5 — dua pertanyaan yang belum sempat dijawab hari ini.
