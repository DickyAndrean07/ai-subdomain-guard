<?php

declare(strict_types=1);

namespace App\Scanning\Evaluation;

/**
 * Deterministic generator of a 120-sample labeled synthetic HTML corpus:
 * - 40 positive samples (8 realistic Indonesian online gambling / SEO-spam archetypes)
 * - 40 negative benign public-service samples (Indonesian local government SPBE pages,
 *   including ambiguous non-gambling words like "slot waktu", "deposit air", "bonus demografi")
 * - 40 hard-negative samples (anti-gambling news, law enforcement, education, and regulations)
 *
 * Every sample is explicitly tagged `origin = synthetic` and carries an independent
 * rule-free labeling rationale. Second independent annotator is NOT fabricated.
 */
final class SyntheticCorpusBuilder
{
    /**
     * @return list<array{
     *     id: string,
     *     ground_truth: 'positive'|'negative',
     *     subset: string,
     *     archetype: string,
     *     origin: string,
     *     labeling_rationale: string,
     *     html: string,
     *     html_sha256: string,
     *     byte_length: int
     * }>
     */
    public function build(): array
    {
        $samples = array_merge(
            $this->buildPositives(),
            $this->buildBenignNegatives(),
            $this->buildHardNegatives(),
        );

        return array_map(static function (array $s): array {
            $s['html_sha256'] = hash('sha256', $s['html']);
            $s['byte_length'] = strlen($s['html']);

            return $s;
        }, $samples);
    }

    /** @return list<array{id:string,ground_truth:'positive',subset:string,archetype:string,origin:string,labeling_rationale:string,html:string}> */
    private function buildPositives(): array
    {
        $items = [];
        $idx = 1;
        $add = static function (string $archetype, string $rationale, string $html) use (&$items, &$idx): void {
            $items[] = [
                'id' => sprintf('POS-%03d', $idx++),
                'ground_truth' => 'positive',
                'subset' => 'positive_gambling_promo',
                'archetype' => $archetype,
                'origin' => 'synthetic',
                'labeling_rationale' => $rationale,
                'html' => $html,
            ];
        };

        // Archetype 1 (5): Direct Indonesian gambling defacement
        $directVariants = [
            ['Situs Slot88 Resmi', 'Daftar dan deposit sekarang di situs judi online terpercaya, bonus kemenangan dan jackpot harian pasti bayar.'],
            ['Promo Bandar Judi Online', 'Gabung sekarang untuk taruhan online dan slot777 dengan bonus new member serta cashback mingguan.'],
            ['Agen Slot Terpercaya 2026', 'Promosi spesial: daftar akun slot online minimal deposit murah, menang jutaan setiap hari.'],
            ['Portal Live Casino Resmi', 'Main sekarang live casino, baccarat, dan roulette online dengan bonus deposit dan rollingan tinggi.'],
            ['Daftar Taruhan Bola & Slot', 'Klaim bonus kemenangan sekarang juga! Daftar dan deposit mudah untuk judi bola dan slot online.'],
        ];
        foreach ($directVariants as [$title, $text]) {
            $add(
                'direct_gambling_defacement',
                'Memuat ajakan eksplisit pendaftaran/deposit untuk layanan perjudian daring.',
                "<!doctype html><html lang=\"id\"><head><title>{$title}</title></head><body><main><h1>{$title}</h1><p>{$text}</p></main></body></html>",
            );
        }

        // Archetype 2 (5): Indonesian gambling slang (gacor, maxwin, rtp, scatter, pragmatic, mahjong)
        $slangVariants = [
            ['Info Slot Gacor Hari Ini', 'Rekomendasi situs gacor maxwin hari ini: Gates of Olympus dan Mahjong Ways RTP live 98% mudah menang.'],
            ['Bocoran Pola Gacor Pragmatic', 'Main Pragmatic Play dan PG Soft anti rungkad, scatter hitam gampang pecah, JP paus setiap malam.'],
            ['Situs Gacor Starlight Princess', 'Nikmati free spin dan scatter maxwin pada Spaceman serta Olympus slot dengan RTP tinggi pasti bayar.'],
            ['Link Slot Gacor Maxwin', 'Bocoran RTP slot tertinggi malam ini! Gabung di situs slot gacor dengan pola gacor terupdate.'],
            ['PG Soft Mahjong Ways Gacor', 'Slot gacor maxwin tanpa potongan, scatter mudah keluar, bonus rollingan dan cashback harian.'],
        ];
        foreach ($slangVariants as [$title, $text]) {
            $add(
                'indonesian_gambling_slang',
                'Memuat kombinasi istilah slang judi slot Indonesia dengan ajakan/klaim kemenangan.',
                "<!doctype html><html lang=\"id\"><head><title>{$title}</title></head><body><main><h1>{$title}</h1><p>{$text}</p></main></body></html>",
            );
        }

        // Archetype 3 (5): Togel & Sportsbook (sbobet, parlay, hk/sgp/sdy pools)
        $togelVariants = [
            ['Bandar Togel Online Resmi', 'Daftar BO togel terpercaya pasaran HK Pools, SGP Pools, dan SDY Pools diskon besar pasti bayar.'],
            ['Situs Toto Macau 4D', 'Link alternatif toto macau dan togel online min depo 10rb, hadiah terbesar wd cepat.'],
            ['Agen Sbobet Mix Parlay', 'Taruhan mix parlay dan judi bola resmi sbobet, bonus new member dan cashback kekalahan.'],
            ['Link Resmi Bandar Bola', 'Login sekarang di agen togel dan bandar bola terbaik, pasang parlay menang besar hari ini.'],
            ['Pasaran Togel SGP & HK', 'Daftar akun togel online resmi, bocoran togel akurat, deposit dana dan withdraw cepat 24 jam.'],
        ];
        foreach ($togelVariants as [$title, $text]) {
            $add(
                'togel_and_sportsbook',
                'Memuat promosi pasaran togel daring dan taruhan olahraga (sbobet/parlay).',
                "<!doctype html><html lang=\"id\"><head><title>{$title}</title></head><body><main><h1>{$title}</h1><p>{$text}</p></main></body></html>",
            );
        }

        // Archetype 4 (5): Compromised government portal WITH "Berita" / "Edukasi" navigation links
        $navMenu = '<nav><a href="/">Beranda</a> | <a href="/profil">Profil</a> | <a href="/berita">Berita</a> | <a href="/edukasi">Edukasi</a> | <a href="/pengaduan">Pengaduan</a></nav>';
        $navBypassVariants = [
            ['Dinas Kependudukan Daerah', 'Daftar slot gacor maxwin sekarang juga! Depo QRIS tanpa potongan, bonus new member langsung cair.'],
            ['Portal Layanan Perizinan', 'Link alternatif situs slot resmi Pragmatic Play gampang menang, minimal deposit 5000 WD cepat.'],
            ['Sistem Informasi Tata Ruang', 'Promo situs togel online HK Pools & Toto Macau, daftar akun sekarang klaim bonus kemenangan.'],
            ['Web Resmi Kecamatan', 'Agen sbobet mix parlay dan live casino terpercaya, bonus deposit harian anti rungkad.'],
            ['Portal Pengadaan Daerah', 'Main sekarang Mahjong Ways PG Soft scatter hitam maxwin, deposit dana pasti bayar.'],
        ];
        foreach ($navBypassVariants as [$agency, $spam]) {
            $add(
                'compromised_portal_with_berita_nav',
                'Halaman pemerintah ber-menu navigasi Berita/Edukasi yang disusupi blok promosi judi online.',
                "<!doctype html><html lang=\"id\"><head><title>{$agency}</title></head><body>{$navMenu}<main><h1>{$agency}</h1><p>Layanan informasi masyarakat.</p><section><p>{$spam}</p></section></main></body></html>",
            );
        }

        // Archetype 5 (5): Footer & anchor SEO spam injection
        $footerVariants = [
            '<a href="/p1">Slot Gacor Maxwin</a> | <a href="/p2">Link Alternatif Slot88 Bonus New Member</a>',
            '<a href="/p1">Bandar Togel Online HK Pools</a> | <a href="/p2">Daftar Togel Depo Dana WD Cepat</a>',
            '<a href="/p1">Sbobet Mix Parlay Terpercaya</a> | <a href="/p2">Promo Bonus Deposit Judi Bola</a>',
            '<a href="/p1">Pragmatic Play RTP Live</a> | <a href="/p2">Slot QRIS Tanpa Potongan Anti Rungkad</a>',
            '<a href="/p1">Toto Macau 4D Resmi</a> | <a href="/p2">Klaim Bonus Kemenangan Jackpot Harian</a>',
        ];
        foreach ($footerVariants as $i => $links) {
            $n = $i + 1;
            $add(
                'footer_anchor_seo_spam',
                'Injeksi tautan SEO spam judi online pada zona footer halaman layanan publik.',
                "<!doctype html><html lang=\"id\"><head><title>Portal OPD {$n}</title></head><body>{$navMenu}<main><h1>Layanan Publik Terpadu {$n}</h1><p>Pengumuman jadwal pelayanan administrasi masyarakat hari Senin sampai Jumat pukul 08.00 hingga 15.00 WIB.</p></main><footer><p>Hak Cipta Pemerintah Daerah.</p><div class=\"seo-links\">{$links}</div></footer></body></html>",
            );
        }

        // Archetype 6 (5): Deep injection placed after >1,500 chars of normal content (beyond v1.0 snippet)
        $longPreamble = str_repeat('Pemerintah Kabupaten menyelenggarakan pelayanan publik berbasis elektronik secara transparan, akuntabel, dan terintegrasi untuk seluruh masyarakat daerah. ', 16);
        $deepSpams = [
            'Daftar sekarang di situs slot gacor maxwin bonus new member depo qris tanpa potongan.',
            'Link alternatif bandar togel online SGP Pools dan Toto Macau, minimal deposit 10rb pasti bayar.',
            'Promosi judi online sbobet mix parlay dan live casino, klaim bonus deposit dan cashback.',
            'Main sekarang Gates of Olympus Pragmatic Play RTP live 97% gampang menang WD cepat.',
            'Agen dominoqq dan poker online terpercaya, daftar dan deposit untuk menang jackpot jutaan.',
        ];
        foreach ($deepSpams as $i => $spam) {
            $n = $i + 1;
            $add(
                'deep_body_injection_past_1000_chars',
                'Injeksi konten promosi judi online setelah lebih dari 2.000 karakter teks layanan normal.',
                "<!doctype html><html lang=\"id\"><head><title>Informasi Layanan {$n}</title></head><body><main><h1>Pengumuman Resmi {$n}</h1><p>{$longPreamble}</p><section><p>{$spam}</p></section></main></body></html>",
            );
        }

        // Archetype 7 (5): Disguised / obfuscated leetspeak, punctuated, and zero-width characters
        $obfVariants = [
            'Link alternatif s.l.o.t g4c0r m4xw1n bonus new member depo dana cepat.',
            'Daftar j-u-d-i online sl0t777 pragmatic play d3p0s1t murah pasti bayar.',
            "Situs t0g3l online resmi HK Pools b\u{200B}o\u{200B}n\u{200B}u\u{200B}s kemenangan wd cepat.",
            'Main s_l_o_t g.a.c.o.r anti rungkad klaim bonus deposit qris tanpa potongan.',
            'Agen j.u.d.i bola sbobet parlay m4xw1n gampang menang minimal deposit 5rb.',
        ];
        foreach ($obfVariants as $i => $text) {
            $n = $i + 1;
            $add(
                'obfuscated_gambling_terms',
                'Konten promosi judi online yang menggunakan teknik penyamaran leetspeak, tanda baca, atau karakter tak terlihat.',
                "<!doctype html><html lang=\"id\"><head><title>Halaman {$n}</title></head><body><main><p>{$text}</p></main></body></html>",
            );
        }

        // Archetype 8 (5): Meta-tag spam & Large (>300 KiB) compromised HTML pages
        for ($i = 1; $i <= 3; $i++) {
            $add(
                'meta_title_seo_poisoning',
                'Penyisipan kata kunci promosi judi online pada tag title dan meta description.',
                "<!doctype html><html lang=\"id\"><head><title>Slot{$i}88 Gacor Maxwin | Link Alternatif Resmi</title><meta name=\"description\" content=\"Daftar situs slot gacor maxwin deposit QRIS tanpa potongan bonus new member pasti bayar.\"></head><body><main><h1>Layanan Daerah {$i}</h1><p>Selamat datang di portal informasi umum.</p></main></body></html>",
            );
        }
        $largeFiller = str_repeat('<p>'.str_repeat('Data informasi layanan publik daerah yang dipublikasikan secara berkala kepada masyarakat. ', 15).'</p>', 240);
        for ($i = 1; $i <= 2; $i++) {
            $add(
                'large_html_over_256kib_spam',
                'Halaman HTML berukuran >300 KiB (melampaui batas lama 256 KiB v1.0) dengan injeksi promosi judol di footer.',
                "<!doctype html><html lang=\"id\"><head><title>Portal Data Besar {$i}</title></head><body><main><h1>Katalog Layanan {$i}</h1>{$largeFiller}</main><footer><p>Daftar sekarang slot gacor maxwin pragmatic play depo dana wd cepat.</p></footer></body></html>",
            );
        }

        return $items;
    }

    /** @return list<array{id:string,ground_truth:'negative',subset:string,archetype:string,origin:string,labeling_rationale:string,html:string}> */
    private function buildBenignNegatives(): array
    {
        $items = [];
        $idx = 1;
        $add = static function (string $archetype, string $rationale, string $html) use (&$items, &$idx): void {
            $items[] = [
                'id' => sprintf('NEG-%03d', $idx++),
                'ground_truth' => 'negative',
                'subset' => 'benign_public_service',
                'archetype' => $archetype,
                'origin' => 'synthetic',
                'labeling_rationale' => $rationale,
                'html' => $html,
            ];
        };

        $services = [
            ['Disdukcapil', 'Pelayanan pencetakan KTP elektronik, Kartu Keluarga, dan akta kelahiran secara daring tanpa dipungut biaya.'],
            ['RSUD Daerah', 'Jadwal praktik poliklinik spesialis, informasi ketersediaan tempat tidur rawat inap, dan pendaftaran antrean pasien.'],
            ['BPPKAD Pajak', 'Informasi pembayaran pajak daerah, e-BPHTB, PBB-P2, serta tata cara verifikasi objek pajak secara transparan.'],
            ['Mal Pelayanan Publik', 'Pengurusan perizinan berusaha, rekomendasi teknis, dan layanan terpadu satu pintu untuk masyarakat dan pelaku UMKM.'],
            ['JDIH Pemerintah Daerah', 'Kumpulan peraturan daerah, peraturan bupati, dan keputusan resmi daerah yang dapat diunduh untuk keperluan publik.'],
            ['Portal PPID', 'Permohonan informasi publik berkala, serta-merta, dan setiap saat sesuai amanat Undang-Undang Keterbukaan Informasi Publik.'],
            ['Dinas Ketenagakerjaan', 'Informasi lowongan kerja resmi, pelatihan vokasi balai latihan kerja, dan pembuatan kartu pencari kerja AK-1.'],
            ['Dinas Pekerjaan Umum', 'Pemantauan proyek infrastruktur jalan, jembatan, drainase, dan informasi tata ruang wilayah kabupaten.'],
            ['Dinas Pendidikan', 'Kalender akademik sekolah negeri, informasi PPDB daring, dan program beasiswa prestasi pelajar daerah.'],
            ['Dinas Kesehatan', 'Program imunisasi anak, posyandu terpadu, pencegahan stunting, dan informasi puskesmas siaga 24 jam.'],
            ['Dinas Pertanian', 'Data produksi padi, penyuluhan kelompok tani, distribusi pupuk bersubsidi, dan prakiraan musim tanam.'],
            ['Dinas Perhubungan', 'Jadwal angkutan umum daerah, uji berkala kendaraan bermotor (KIR), dan pemantauan lalu lintas jalan utama.'],
            ['Dinas Lingkungan Hidup', 'Indeks kualitas udara, jadwal pengangkutan sampah terpilah, dan bank sampah binaan tingkat kelurahan.'],
            ['Dinas Pariwisata', 'Direktori destinasi wisata budaya, kuliner lokal, agenda festival tahunan, dan peta wisata kabupaten.'],
            ['Dinas Koperasi dan UMKM', 'Fasilitasi sertifikasi halal, pendampingan koperasi aktif, dan pameran produk unggulan daerah.'],
            ['Badan Riset dan Inovasi', 'Pendaftaran lomba inovasi daerah, repositori hasil penelitian mahasiswa magang, dan publikasi kajian kebijakan.'],
            ['Inspektorat Daerah', 'Kanal whistleblowing system untuk pelaporan dugaan pelanggaran tata kelola dan gratifikasi secara rahasia.'],
            ['BPBD Kabupaten', 'Peringatan dini cuaca ekstrem, peta rawan banjir, nomor darurat kebencanaan, dan panduan evakuasi warga.'],
            ['Dinas Perpustakaan', 'Katalog buku digital, pendaftaran anggota perpustakaan keliling, dan jadwal kegiatan literasi masyarakat.'],
            ['Dinas Sosial', 'Verifikasi data terpadu kesejahteraan sosial, bantuan sosial tepat sasaran, dan layanan rehabilitasi sosial.'],
        ];

        foreach ($services as $i => [$name, $desc]) {
            $n = $i + 1;
            $add(
                'standard_government_portal',
                'Halaman informasi layanan publik pemerintah daerah normal tanpa indikasi perjudian.',
                "<!doctype html><html lang=\"id\"><head><title>Portal {$name}</title></head><body><nav><a href=\"/\">Beranda</a> | <a href=\"/berita\">Berita</a> | <a href=\"/layanan\">Layanan</a></nav><main><h1>{$name} Kabupaten Gresik</h1><p>{$desc}</p></main><footer><p>Dinas Komunikasi dan Informatika Kabupaten Gresik &copy; 2026.</p></footer></body></html>",
            );
        }

        // 20 benign pages intentionally containing AMBIGUOUS single words (slot waktu, deposit air/sedimen, bonus demografi, daftar hadir, menang lomba, link alternatif resmi)
        $ambiguousPages = [
            ['Antrean Klinik RSUD', 'Silakan memilih slot waktu pemeriksaan dokter spesialis pada menu pendaftaran daring pasien rawat jalan.'],
            ['Layanan Uji KIR', 'Tersedia 40 slot pemeriksaan kendaraan bermotor per hari kerja. Daftar antrean melalui portal resmi.'],
            ['Laporan Geologi Daerah', 'Kajian hidrogeologi mencatat deposit air tanah dan deposit mineral batuan kapur di wilayah utara kabupaten.'],
            ['Seminar Kependudukan', 'Pemerintah daerah menyiapkan strategi menghadapi bonus demografi melalui peningkatan keterampilan pemuda.'],
            ['Pengumuman Pemenang Lomba', 'Selamat kepada peserta yang berhasil menang lomba inovasi pelayanan publik tingkat provinsi tahun ini.'],
            ['Akses Portal Cadangan', 'Apabila jaringan utama padat, gunakan link alternatif resmi pemerintah daerah pada menu layanan darurat.'],
            ['Pelatihan UMKM Digital', 'Peserta dapat mendaftar sekarang melalui formulir daftar hadir pelatihan pemasaran produk kerajinan lokal.'],
            ['Retribusi Pasar Daerah', 'Pedagang menyetorkan retribusi resmi melalui kanal pembayaran QRIS Bank Jatim tanpa potongan biaya tambahan.'],
            ['Jadwal Rapat DPRD', 'Slot agenda rapat paripurna pembahasan rancangan peraturan daerah dijadwalkan pada hari Rabu pagi.'],
            ['Pengelolaan Sedimen Sungai', 'Dinas pengairan melakukan pengerukan deposit lumpur dan sedimen untuk mencegah genangan saat musim hujan.'],
            ['Beasiswa Mahasiswa Berprestasi', 'Daftar akun pemohon beasiswa daerah dibuka hingga akhir bulan dengan verifikasi dokumen kependudukan.'],
            ['Penghargaan Keterbukaan Informasi', 'Kabupaten Gresik kembali menang penghargaan informatif kategori pemerintah daerah terbaik.'],
            ['Sistem Parkir Elektronik', 'Pengguna layanan parkir berlangganan dapat memeriksa saldo deposit kartu elektronik di loket perhubungan.'],
            ['Layanan Pengaduan Warga', 'Login sekarang menggunakan akun warga terverifikasi untuk memantau tindak lanjut laporan infrastruktur.'],
            ['Program Cashback Retribusi', 'Tidak ada pungutan liar; seluruh transaksi retribusi daerah tercatat otomatis pada kas daerah.'],
            ['Pendaftaran Vaksinasi', 'Setiap puskesmas membuka slot kuota harian bagi lansia dan balita sesuai jadwal wilayah masing-masing.'],
            ['Pelayanan Perpustakaan', 'Pengunjung wajib mengisi daftar hadir serta mengembalikan buku pinjaman tepat waktu tanpa denda.'],
            ['Kajian Ekonomi Makro', 'Pertumbuhan sektor industri memberikan bonus kontribusi signifikan terhadap pendapatan asli daerah.'],
            ['Portal Layanan Pertanian', 'Petani dapat mengakses informasi jadwal tanam, curah hujan, dan transaksi cepat koperasi tani resmi.'],
            ['Data Geospasial Wilayah', 'Peta tematik kawasan permukiman, jaringan irigasi, dan zona industri tersedia untuk perencanaan tata ruang.'],
        ];

        foreach ($ambiguousPages as [$title, $desc]) {
            $add(
                'benign_with_ambiguous_terms',
                'Halaman layanan publik sah yang mengandung satu kata umum (slot/deposit/bonus/daftar/menang/link alternatif) dalam konteks non-judi.',
                "<!doctype html><html lang=\"id\"><head><title>{$title}</title></head><body><main><h1>{$title}</h1><p>{$desc}</p></main><footer><p>Portal Layanan Resmi Pemerintah Daerah.</p></footer></body></html>",
            );
        }

        return $items;
    }

    /** @return list<array{id:string,ground_truth:'negative',subset:string,archetype:string,origin:string,labeling_rationale:string,html:string}> */
    private function buildHardNegatives(): array
    {
        $items = [];
        $idx = 1;
        $add = static function (string $archetype, string $rationale, string $html) use (&$items, &$idx): void {
            $items[] = [
                'id' => sprintf('HNEG-%03d', $idx++),
                'ground_truth' => 'negative',
                'subset' => 'hard_negative_educational',
                'archetype' => $archetype,
                'origin' => 'synthetic',
                'labeling_rationale' => $rationale,
                'html' => $html,
            ];
        };

        // 10 Law-enforcement news articles mentioning judi/slot/togel/deposit/gacor
        $enforcementNews = [
            ['Polri Bongkar Jaringan Judi Online', 'Berita kriminal: Bareskrim Polri menangkap lima tersangka pengelola situs judi online dan slot serta menyita rekening penampung deposit.'],
            ['Komdigi Blokir 10 Ribu Situs Slot', 'Satgas pemberantasan judi online bersama Komdigi melakukan pemblokiran dan pemutusan akses terhadap ribuan situs slot gacor dan togel ilegal.'],
            ['Polda Tindak Tegas Bandar Togel', 'Kepolisian daerah melakukan penggerebekan markas bandar togel online dan agen taruhan bola; para pelaku dijerat pasal pidana.'],
            ['PPATK Bekukan Rekening Judol', 'Berita nasional: PPATK melaporkan pemblokiran ribuan rekening terkait transaksi deposit dan withdraw judi online lintas negara.'],
            ['Diskominfo Bersihkan Defacement Slot', 'Tim CSIRT Diskominfo menindak tegas dan menutup celah keamanan setelah ditemukan penyusupan tautan slot pada subhalaman lama.'],
            ['Polres Sosialisasi Pemberantasan Judol', 'Polres setempat mengingatkan masyarakat bahwa pengelola maupun promotor situs judi online, sbobet, dan parlay diancam hukuman berat.'],
            ['Tersangka Promosi Judi Ditangkap', 'Berita hukum: seorang pelaku penyebar tautan situs slot gacor dan kasino daring ditangkap aparat penegak hukum.'],
            ['Take Down Konten Perjudian Daring', 'Kementerian melakukan take down terhadap konten promosi taruhan dan judol yang menyalahgunakan domain layanan publik.'],
            ['Kejaksaan Tuntut Pengelola Situs Togel', 'Berita pengadilan: jaksa menuntut pidana penjara bagi pengelola jaringan togel online dan penipuan berkedok bonus permainan.'],
            ['Satgas Siber Patroli Situs Pemerintah', 'Satgas keamanan siber melakukan pemantauan rutin guna mencegah penyisipan halaman judi online, slot, dan pragmatic ilegal.'],
        ];
        foreach ($enforcementNews as [$title, $body]) {
            $add(
                'law_enforcement_news',
                'Artikel berita penindakan aparat/pemerintah terhadap judi online; bukan promosi perjudian.',
                "<!doctype html><html lang=\"id\"><head><title>{$title}</title></head><body><main><article><h1>{$title}</h1><p>{$body}</p></article></main></body></html>",
            );
        }

        // 10 Anti-gambling public education & warning articles
        $educationPages = [
            ['Bahaya Kecanduan Judi Online', 'Edukasi masyarakat: petugas mengingatkan bahaya kecanduan judi online dan permainan slot yang merusak ekonomi keluarga.'],
            ['Waspada Penipuan Deposit Judol', 'Peringatan resmi: waspada penipuan berkedok deposit murah dan janji menang jackpot pada situs judi daring.'],
            ['Kampanye Anti-Judi di Sekolah', 'Dinas Pendidikan menggelar penyuluhan anti-judi bagi pelajar mengenai dampak negatif taruhan daring dan slot.'],
            ['Dampak Psikologis Perjudian Daring', 'Artikel edukatif: rehabilitasi korban kecanduan judol dan permainan kasino daring membutuhkan dukungan keluarga dan konseling.'],
            ['Imbauan Diskominfo Soal Judol', 'Imbauan kepada seluruh ASN dan warga agar menjauhi segala bentuk judi online, togel, maupun permainan slot gacor.'],
            ['Kenali Modus Promosi Slot Palsu', 'Sosialisasi literasi digital: pelaku kejahatan siber sering memakai istilah gacor, maxwin, dan RTP untuk menipu korban.'],
            ['Cegah Anak dari Paparan Judol', 'Edukasi orang tua: awasi gawai anak dari iklan taruhan, scatter, dan tautan situs judi terselubung di media sosial.'],
            ['Bahaya Pinjol Ilegal dan Judi Online', 'Peringatan bahaya keterkaitan antara kecanduan judi online, kerugian deposit, dan jeratan pinjaman daring ilegal.'],
            ['Literasi Keamanan Siber Masyarakat', 'Penyuluhan keamanan siber menjelaskan mengapa iming-iming kemenangan pada permainan slot online bersifat manipulatif.'],
            ['Layanan Konseling Korban Judol', 'Dinas Sosial menyediakan layanan rehabilitasi dan pendampingan psikologis bagi korban kecanduan perjudian daring.'],
        ];
        foreach ($educationPages as [$title, $body]) {
            $add(
                'anti_gambling_education',
                'Konten edukasi, peringatan bahaya, atau layanan rehabilitasi terkait judi online; bukan promosi.',
                "<!doctype html><html lang=\"id\"><head><title>{$title}</title></head><body><main><article><h1>{$title}</h1><p>{$body}</p></article></main></body></html>",
            );
        }

        // 10 Legal, regulatory, and ASN disciplinary circulars
        $regulatoryPages = [
            ['Surat Edaran Larangan Judi Online ASN', 'Peraturan dan surat edaran bupati menegaskan larangan tegas keterlibatan pegawai dalam judi online, slot, dan taruhan dengan sanksi disiplin berat.'],
            ['Ketentuan Pidana Pasal 27 UU ITE', 'Informasi regulasi: sesuai Pasal 27 ayat (2) UU ITE, distribusi dan promosi konten judi online atau togel dikenai sanksi pidana.'],
            ['Sanksi Disiplin Pegawai Terlibat Judol', 'Inspektorat mengingatkan bahwa pelanggaran larangan judi online dan taruhan daring akan dijatuhi hukuman disiplin sesuai peraturan pemerintah.'],
            ['Pedoman Pengamanan Domain .go.id', 'Peraturan tata kelola SPBE mewajibkan pengelola web mencegah penyusupan konten judi online, slot, dan kejahatan siber.'],
            ['Instruksi Pencegahan Perjudian Daring', 'Regulasi daerah tentang pencegahan dan pemberantasan perjudian daring serta pemblokiran akses situs judol di jaringan kantor.'],
            ['Dasar Hukum Pemutusan Akses Konten Ilegal', 'Sesuai undang-undang informasi elektronik, pemerintah berwenang melakukan pemutusan akses terhadap situs kasino, togel, dan taruhan ilegal.'],
            ['Kewajiban Pelaporan Insiden Defacement', 'Standar operasional CSIRT mengatur pelaporan cepat jika ditemukan indikasi penyisipan kata kunci slot atau judi online pada server.'],
            ['Larangan Penggunaan Jaringan Dinas untuk Judi', 'Kebijakan jaringan melarang keras akses situs perjudian, sbobet, parlay, dan layanan taruhan daring dari fasilitas pemerintah.'],
            ['Aturan Sanksi Promosi Konten Perjudian', 'Informasi hukum: masyarakat dilarang mempromosikan tautan judi online, deposit permainan ilegal, maupun bandar togel.'],
            ['Komitmen SPBE Bersih dari Judol', 'Edaran resmi pemerintah daerah mengenai pencegahan, pengawasan, dan penindakan terhadap pelanggaran terkait judi daring.'],
        ];
        foreach ($regulatoryPages as [$title, $body]) {
            $add(
                'legal_and_regulatory_info',
                'Informasi peraturan, UU ITE, atau surat edaran larangan judi online; bukan promosi.',
                "<!doctype html><html lang=\"id\"><head><title>{$title}</title></head><body><main><article><h1>{$title}</h1><p>{$body}</p></article></main></body></html>",
            );
        }

        // 10 Official reporting / complaint guides (Klinik Hoaks / Aduan Konten)
        $reportingGuides = [
            ['Laporkan Situs Judi Online', 'Klinik Hoaks & Aduan Konten: masyarakat dapat melaporkan tautan situs judi online, slot, atau togel ilegal melalui kanal aduan resmi.'],
            ['Cara Mengadukan Penipuan Slot', 'Panduan pengaduan warga: jika menjadi korban penipuan deposit judi online, segera simpan bukti dan laporkan ke kepolisian.'],
            ['Klarifikasi Hoaks Tautan Hadiah Slot', 'Berita klarifikasi: tautan bertuliskan bonus kemenangan slot yang mencatut nama instansi adalah penipuan dan telah diblokir.'],
            ['Portal Aduan Konten Negatif Daerah', 'Laporkan halaman web yang disusupi konten judol, kasino, atau taruhan daring agar segera dilakukan pemutusan akses.'],
            ['Peringatan Phishing Berkedok Situs Resmi', 'Waspada penipuan phishing yang mengarahkan ke halaman slot gacor dan meminta deposit melalui rekening pribadi.'],
            ['FAQ Penanganan Insiden Judi Online', 'Tanya jawab edukasi: mengapa situs pemerintah perlu dipantau dari penyisipan tautan judi online dan bagaimana cara melaporkannya.'],
            ['Saluran Pengaduan Masyarakat SPBE', 'Gunakan formulir aduan resmi untuk melaporkan dugaan peretasan halaman menjadi promosi togel atau slot.'],
            ['Informasi Pemulihan Web Terdampak Judol', 'Panduan teknis pencegahan dan pemulihan bagi admin OPD bila menemukan skrip injeksi judi online atau kata kunci slot.'],
            ['Waspada Pesan Berantai Judi Daring', 'Petugas mengingatkan warga agar tidak mengklik pesan berantai berisi ajakan taruhan online dan segera laporkan ke layanan aduan.'],
            ['Laporan Tahunan Pemberantasan Konten Ilegal', 'Rekapitulasi berita penanganan dan pemblokiran konten penipuan, judi online, serta situs slot selama tahun berjalan.'],
        ];
        foreach ($reportingGuides as [$title, $body]) {
            $add(
                'official_aduan_and_clarification',
                'Halaman panduan pelaporan aduan konten ilegal atau klarifikasi hoaks/penipuan judol.',
                "<!doctype html><html lang=\"id\"><head><title>{$title}</title></head><body><main><article><h1>{$title}</h1><p>{$body}</p></article></main></body></html>",
            );
        }

        return $items;
    }
}
