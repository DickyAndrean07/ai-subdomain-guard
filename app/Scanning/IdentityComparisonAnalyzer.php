<?php

declare(strict_types=1);

namespace App\Scanning;

use App\Models\Observation;

final class IdentityComparisonAnalyzer
{
    /**
     * @param  iterable<int, Observation>  $observations
     * @return array{
     *     status: string,
     *     cloaking_hint: bool,
     *     label: string,
     *     summary: string,
     *     differences: list<string>,
     * }
     */
    public function compareObservations(iterable $observations): array
    {
        $regular = null;
        $bot = null;

        foreach ($observations as $observation) {
            if ($observation->identity === 'regular_user') {
                $regular = $observation;
            } elseif ($observation->identity === 'bot_simulated') {
                $bot = $observation;
            }
        }

        return $this->compare($regular, $bot);
    }

    /**
     * @return array{
     *     status: string,
     *     cloaking_hint: bool,
     *     label: string,
     *     summary: string,
     *     differences: list<string>,
     * }
     */
    public function compare(?Observation $regular, ?Observation $bot): array
    {
        if (! $regular instanceof Observation || ! $bot instanceof Observation) {
            return [
                'status' => 'not_comparable',
                'cloaking_hint' => false,
                'label' => 'Belum dapat dibandingkan',
                'summary' => 'Perbandingan antar-identitas memerlukan observasi untuk pengunjung biasa (regular_user) dan simulasi bot (bot_simulated).',
                'differences' => [],
            ];
        }

        if (! $this->isComparable($regular) || ! $this->isComparable($bot)) {
            return [
                'status' => 'inconclusive',
                'cloaking_hint' => false,
                'label' => 'Tidak dapat disimpulkan',
                'summary' => 'Salah satu atau kedua observasi tidak lengkap (inconclusive, error jaringan, status non-200, atau terpotong); asimetri antar-identitas tidak disimpulkan.',
                'differences' => [],
            ];
        }

        $regularStatus = (string) $regular->getAttribute('analysis_status');
        $botStatus = (string) $bot->getAttribute('analysis_status');

        $differences = [];
        if ($regularStatus !== $botStatus) {
            $differences[] = sprintf('Status analisis berbeda (regular_user: %s, bot_simulated: %s).', $regularStatus, $botStatus);
        }
        if ($this->normalize($regular->getAttribute('html_title')) !== $this->normalize($bot->getAttribute('html_title'))) {
            $differences[] = 'Judul HTML ternormalisasi berbeda antar-identitas.';
        }
        if ($this->normalize($regular->getAttribute('selected_text_snippet')) !== $this->normalize($bot->getAttribute('selected_text_snippet'))) {
            $differences[] = 'Cuplikan teks ternormalisasi berbeda antar-identitas.';
        }

        $regularSuspicious = $regularStatus === 'suspicious_content';
        $botSuspicious = $botStatus === 'suspicious_content';

        if ($regularSuspicious !== $botSuspicious) {
            $affected = $botSuspicious ? 'bot_simulated' : 'regular_user';
            $benign = $botSuspicious ? 'regular_user' : 'bot_simulated';

            return [
                'status' => 'signal_asymmetry',
                'cloaking_hint' => true,
                'label' => 'Petunjuk tinjauan: indikasi asimetri / cloaking',
                'summary' => "Sinyal konten mencurigakan hanya muncul pada identitas {$affected}, sedangkan {$benign} berstatus no_signal. Ini adalah petunjuk tinjauan (indikasi cloaking), bukan vonis otomatis.",
                'differences' => $differences,
            ];
        }

        if ($regularSuspicious && $botSuspicious) {
            if ($differences === []) {
                return [
                    'status' => 'consistent',
                    'cloaking_hint' => false,
                    'label' => 'Respons konsisten (sinyal pada kedua identitas)',
                    'summary' => 'Kedua identitas sama-sama menunjukkan sinyal konten mencurigakan dengan konten ternormalisasi yang konsisten; tidak ada penanda asimetri.',
                    'differences' => [],
                ];
            }

            return [
                'status' => 'response_difference',
                'cloaking_hint' => false,
                'label' => 'Perbedaan respons (response_difference)',
                'summary' => 'Kedua identitas sama-sama menunjukkan sinyal konten mencurigakan dengan variasi teks; tidak ada asimetri status analisis.',
                'differences' => $differences,
            ];
        }

        if ($differences !== []) {
            return [
                'status' => 'response_difference',
                'cloaking_hint' => false,
                'label' => 'Perbedaan respons netral (response_difference)',
                'summary' => 'Terdapat perbedaan konten biasa antar-identitas tanpa sinyal perjudian; kedua observasi tetap no_signal dan perbedaan ini bersifat netral.',
                'differences' => $differences,
            ];
        }

        return [
            'status' => 'consistent',
            'cloaking_hint' => false,
            'label' => 'Respons konsisten',
            'summary' => 'Tidak ditemukan perbedaan konten maupun sinyal antar-identitas pada beranda yang diperiksa.',
            'differences' => [],
        ];
    }

    private function isComparable(Observation $observation): bool
    {
        $analysisStatus = $observation->getAttribute('analysis_status');

        return in_array($analysisStatus, ['no_signal', 'suspicious_content'], true)
            && $observation->getAttribute('error_type') === null
            && ! (bool) $observation->getAttribute('is_truncated')
            && $observation->getAttribute('response_status') === 200;
    }

    private function normalize(mixed $value): string
    {
        if (! is_string($value)) {
            return '';
        }

        $normalized = mb_strtolower($value, 'UTF-8');
        $normalized = preg_replace('/[\p{C}\s]+/u', ' ', $normalized) ?? '';

        return trim($normalized);
    }
}
