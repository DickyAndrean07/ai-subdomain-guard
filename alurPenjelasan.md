# Alur Penjelasan Proposal Magang — Diskominfo Gresik

---

## 1. Pembukaan (Perkenalan & Berkas)

> "Nama saya **Dicky**, dan ini rekan saya **Bagus**. Kami mahasiswa Universitas Muhammadiyah Gresik, jurusan Teknik Informatika semester 7.
>
> Tujuan kami mengajukan **magang selama 1 bulan** di sini, untuk kebutuhan mata kuliah **Tugas Khusus**.
>
> Kemarin kami sudah mengisi data di **web SEPEKAN**. Pas mau diajukan ada sedikit kendala sistem, tapi kami sudah koordinasi dengan **admin Bappeda via WA**. Jadi hari ini kami membawa **berkas fisiknya langsung** untuk Ibu lihat."

---

## 2. Jika Ditanya Tujuan & Luaran Magang

> "Luaran wajib dari kampus kami adalah membuat **satu sistem perangkat lunak berjalan**, minimal memiliki **fitur CRUD** dan **proses kerja yang jelas** sesuai kebutuhan di dinas ini, Bu. Ditambah laporan akhir dalam bentuk **artikel ilmiah individu**."

---

## 3. Opsi A — Web Dashboard Triage Lapor GUS *(Usulan Pertama)*

### A. Pertanyaan Pembuka
1. **Konfirmasi Pengelola:**
   > "Izin tanya sedikit ya Bu, untuk konfirmasi informasi yang saya dapat dari internet. Apakah benar layanan aduan warga **Lapor GUS** itu admin dari Diskominfo yang menangani, mulai dari memilah pesan WhatsApp warga hingga menginputnya ke portal **Service Desk**?"

2. **Jika dijawab "Iya" — Konfirmasi Proses Manual:**
   > "Jika iya, apakah pesan aduan yang masuk via WA masih **dibaca dan diketik ulang manual** ke portal Service Desk, Bu?"

### B. Penjelasan Sistem
> "Menarik sekali Bu. Saat riset kemarin saya sempat coba kirim chat ke Lapor GUS. Di sana sudah ada bot balasan otomatis yang meminta warga mengirim ulang pesan sesuai format template.
>
> Dari situ kami punya ide prototipe di opsi pertama proposal: **Web Dashboard Triage Lapor GUS**.
>
> Cara kerjanya, ketika warga kirim aduan dengan bahasa bebas atau curhat panjang, **AI langsung membaca isi chat aslinya** tanpa memaksa warga mengetik ulang format:
> 1. **Info belum lengkap** (misal nama atau lokasi kejadian kurang) → asisten WA otomatis menanyakan **bagian yang kurang saja**.
> 2. **Info sudah lengkap** → data otomatis dirapikan jadi kolom terstruktur (**nama, lokasi, kategori OPD, inti masalah**) dan masuk ke Web Dashboard kami.
> 3. **Di dashboard** → admin tetap punya **kendali penuh** cek datanya, lalu tinggal klik tombol **Salin per Kolom (*One-Click Copy*)** untuk dipaste cepat ke form portal Service Desk, Bu."

---

## 4. Opsi B — AI Subdomain Guard *(Usulan Kedua)*

### A. Pertanyaan Pembuka
> "Izin bertanya sedikit agar kami tidak salah arah ya, Bu.
>
> Kemarin saat riset, kami menemukan informasi bahwa domain dan subdomain Pemkab Gresik pengelolaannya berada di bawah Diskominfo. Pertanyaan kami, jika ada website milik dinas lain yang mengalami kendala atau disusupi peretas, bagaimana alur penanganannya ya Bu? **Apakah dinas terkait yang melapor ke Diskominfo untuk diperbaiki, atau ditangani sendiri oleh admin dinas masing-masing?**"

### B. Penjelasan Sistem
> "Pas sekali Bu. Berarti itu selaras dengan usulan kedua di proposal kami, yaitu sistem **AI Subdomain Guard**.
>
> Sistem ini memantau kesehatan **70 lebih subdomain Pemkab Gresik** secara otomatis—mencakup **web mati (*down*)**, **error server**, **sertifikat SSL kedaluwarsa**, hingga **penyusupan peretas**—lewat dua tahap:
> 1. **Tahap Pertama (Cek Kesehatan & Teks Ganda):** Sistem mengecek status respon web, lalu membuka halaman dengan dua identitas: **pengunjung biasa** dan **Googlebot**. Tujuannya menangkap teknik ***cloaking***—di browser biasa tampilannya normal, tapi saat diakses Googlebot muncul konten susupan.
> 2. **Tahap Kedua (Verifikasi AI & Notifikasi):** Jika web error, berubah tampilannya, atau ada perbedaan teks mencurigakan, sistem mengambil **tangkapan layar** lalu diverifikasi oleh **AI**. Gunanya membedakan gangguan biasa dengan ***deface*** atau penyusupan **judi online**—termasuk kata yang disamarkan angka seperti `'jud1'`, `'jud0l'`, atau `'gac0r'`.
>
> Jika terkonfirmasi ada kerusakan atau penyusupan, sistem langsung mencatat **riwayat insiden di web dashboard** dan mengirim peringatan beserta **foto buktinya ke Telegram teknisi** yang bertugas, Bu."

### C. Contekan Singkat (Kalau Ditanya Detail Teknis)
* **Ringkasan 4 Kondisi Web:**
  - **Mati:** Server tidak nyahut.
  - **Error server:** Server nyahut, tapi aplikasinya rusak (error 500).
  - **SSL expired:** Web normal, tapi gembok HTTPS mati, browser kasih *warning* merah.
  - **Disusupi peretas (*deface / cloaking*):** Web normal (status 200), tapi kontennya diubah atau disisipi link judol.

* **Bedanya *Deface* vs *Cloaking*:**
  > "Kalau ***deface*** itu **terang-terangan** Bu, tampilan depannya langsung berubah jadi web orang lain. Kalau ***cloaking*** itu **bermuka dua**: pas kita buka normal seperti biasa, tapi pas Googlebot yang akses, yang dikasih lihat malah iklan judol. Makanya admin sering tidak sadar kalau webnya sudah kena."

---

## 5. Penutup (Fleksibilitas)

> "Dua opsi ini baru usulan awal kami, Bu. Jika di Diskominfo sedang ada **kebutuhan sistem internal yang lebih prioritas**, kami siap ikut arahan Ibu."
