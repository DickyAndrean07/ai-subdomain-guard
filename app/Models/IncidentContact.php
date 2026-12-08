<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;

/**
 * @property int $id
 * @property string $incident_type
 * @property string $division_name
 * @property string|null $pic_name
 * @property string|null $whatsapp_number
 * @property string|null $updated_by_identifier
 */
class IncidentContact extends Model
{
    public const TYPE_JUDOL = 'judol';

    public const TYPE_AVAILABILITY = 'availability';

    public const TYPE_CERTIFICATE = 'certificate';

    protected $fillable = [
        'incident_type',
        'division_name',
        'pic_name',
        'whatsapp_number',
        'updated_by_identifier',
    ];

    /**
     * @return array<string, array{label: string, default_division: string, description: string}>
     */
    public static function definitions(): array
    {
        return [
            self::TYPE_JUDOL => [
                'label' => 'Indikasi Judol / Keamanan Konten',
                'default_division' => 'Bidang Persandian & Keamanan Informasi',
                'description' => 'Tujuan laporan bila pemeriksaan menemukan indikasi promosi judi online / SEO spam atau anomali konten mencurigakan.',
            ],
            self::TYPE_AVAILABILITY => [
                'label' => 'Ketersediaan Akses Website',
                'default_division' => 'Bidang Infrastruktur TIK / Pengelola Aplikasi',
                'description' => 'Tujuan laporan bila halaman tidak dapat diakses setelah konfirmasi ulang atau mengembalikan error server (HTTP 5xx/403/429).',
            ],
            self::TYPE_CERTIFICATE => [
                'label' => 'Sertifikat SSL/TLS',
                'default_division' => 'Bidang Infrastruktur TIK / Pengelola Server & SSL',
                'description' => 'Tujuan laporan bila sertifikat TLS mendekati kedaluwarsa (<= 30 hari), kedaluwarsa, hostname tidak cocok, atau chain tidak valid.',
            ],
        ];
    }

    /**
     * @return array<string, self|null>
     */
    public static function indexedByType(): array
    {
        $result = [
            self::TYPE_JUDOL => null,
            self::TYPE_AVAILABILITY => null,
            self::TYPE_CERTIFICATE => null,
        ];

        if (! Schema::hasTable('incident_contacts')) {
            return $result;
        }

        foreach (self::query()->get() as $contact) {
            if (array_key_exists($contact->incident_type, $result)) {
                $result[$contact->incident_type] = $contact;
            }
        }

        return $result;
    }

    public function hasWhatsappNumber(): bool
    {
        return is_string($this->whatsapp_number) && preg_match('/\A[1-9][0-9]{9,14}\z/', $this->whatsapp_number) === 1;
    }

    public function displayDivision(): string
    {
        $name = trim((string) $this->division_name);
        if ($name !== '') {
            return $name;
        }

        return self::definitions()[$this->incident_type]['default_division'] ?? 'Divisi Terkait';
    }
}
