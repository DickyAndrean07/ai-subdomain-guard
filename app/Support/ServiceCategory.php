<?php

declare(strict_types=1);

namespace App\Support;

final class ServiceCategory
{
    public const UNCATEGORIZED_KEY = 'uncategorized';

    public const UNCATEGORIZED_LABEL = 'Belum dikategorikan';

    public const UNCATEGORIZED_COLOR = '#7c857d';

    /**
     * Official 13 Layanan Publik categories (Portal Kabupaten Gresik).
     *
     * @var list<array{key: string, label: string, color: string}>
     */
    private const CATEGORIES = [
        ['key' => 'administrasi_kependudukan', 'label' => 'Administrasi Kependudukan', 'color' => '#e8ea3b'],
        ['key' => 'ketenagakerjaan', 'label' => 'Ketenagakerjaan', 'color' => '#10d07a'],
        ['key' => 'komunikasi_pengaduan_publik', 'label' => 'Komunikasi dan Pengaduan Publik', 'color' => '#f25ae8'],
        ['key' => 'layanan_lainnya', 'label' => 'Layanan Lainnya', 'color' => '#ff9c42'],
        ['key' => 'pajak_pendapatan_negara', 'label' => 'Pajak dan Pendapatan Negara', 'color' => '#ff6b5c'],
        ['key' => 'pelayanan_kesehatan', 'label' => 'Pelayanan Kesehatan', 'color' => '#38bdf8'],
        ['key' => 'pendidikan_formal', 'label' => 'Pendidikan Formal Anak Usia Dini, Dasar, dan Menengah', 'color' => '#a78bfa'],
        ['key' => 'pengadaan_barang_jasa', 'label' => 'Pengadaan Barang/Jasa Pemerintah', 'color' => '#facc15'],
        ['key' => 'pengelolaan_kawasan_permukiman', 'label' => 'Pengelolaan Kawasan Permukiman', 'color' => '#2dd4bf'],
        ['key' => 'pembangunan_infrastruktur_tata_ruang', 'label' => 'Pengelolaan Pembangunan Infrastruktur dan Tata Ruang', 'color' => '#60a5fa'],
        ['key' => 'peraturan_perundang_undangan', 'label' => 'Penyelenggaraan Peraturan Perundang-undangan', 'color' => '#fb7185'],
        ['key' => 'perizinan_berusaha', 'label' => 'Perizinan Berusaha', 'color' => '#a3e635'],
        ['key' => 'riset_inovasi', 'label' => 'Riset dan Inovasi', 'color' => '#c084fc'],
    ];

    /**
     * @return list<array{key: string, label: string, color: string}>
     */
    public static function all(): array
    {
        return self::CATEGORIES;
    }

    /**
     * @return list<string>
     */
    public static function keys(): array
    {
        return array_column(self::CATEGORIES, 'key');
    }

    /**
     * @return array{key: string, label: string, color: string}|null
     */
    public static function find(?string $key): ?array
    {
        if ($key === null || $key === '') {
            return null;
        }

        foreach (self::CATEGORIES as $category) {
            if ($category['key'] === $key) {
                return $category;
            }
        }

        return null;
    }

    /**
     * @return array{key: string, label: string, color: string}
     */
    public static function metaFor(?string $key): array
    {
        return self::find($key) ?? [
            'key' => self::UNCATEGORIZED_KEY,
            'label' => self::UNCATEGORIZED_LABEL,
            'color' => self::UNCATEGORIZED_COLOR,
        ];
    }
}
