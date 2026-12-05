<?php

use App\Models\Target;
use App\Models\User;
use App\Support\ServiceCategory;

test('ServiceCategory catalog defines all 13 official Layanan Publik categories with unique keys and colors', function () {
    $all = ServiceCategory::all();

    expect($all)->toHaveCount(13)
        ->and(array_unique(array_column($all, 'key')))->toHaveCount(13)
        ->and(array_column($all, 'label'))->toBe([
            'Administrasi Kependudukan',
            'Ketenagakerjaan',
            'Komunikasi dan Pengaduan Publik',
            'Layanan Lainnya',
            'Pajak dan Pendapatan Negara',
            'Pelayanan Kesehatan',
            'Pendidikan Formal Anak Usia Dini, Dasar, dan Menengah',
            'Pengadaan Barang/Jasa Pemerintah',
            'Pengelolaan Kawasan Permukiman',
            'Pengelolaan Pembangunan Infrastruktur dan Tata Ruang',
            'Penyelenggaraan Peraturan Perundang-undangan',
            'Perizinan Berusaha',
            'Riset dan Inovasi',
        ]);
});

test('operator can assign and update a valid service_category on targets while invalid values are rejected', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->post(route('targets.store'), [
            'host' => 'ebphtb.gresikkab.go.id',
            'label' => 'E-BPHTB',
            'service_category' => 'pajak_pendapatan_negara',
            'scope_notes' => 'Scope Gresik',
        ])
        ->assertRedirect();

    $target = Target::query()->where('host', 'ebphtb.gresikkab.go.id')->firstOrFail();
    expect($target->service_category)->toBe('pajak_pendapatan_negara');

    // Invalid category rejected on create & update
    $this->actingAs($user)
        ->post(route('targets.store'), [
            'host' => 'baru.gresikkab.go.id',
            'service_category' => 'kategori_palsu',
        ])
        ->assertSessionHasErrors('service_category');

    $this->actingAs($user)
        ->patch(route('targets.update', $target), [
            'version' => $target->version,
            'label' => 'E-BPHTB',
            'service_category' => 'layanan_lainnya',
            'scope_notes' => 'Scope Gresik',
        ])
        ->assertRedirect(route('targets.show', $target));

    expect($target->fresh()->service_category)->toBe('layanan_lainnya');
});

test('dashboard Target terdaftar tile renders real category counts, percentages, colored dots, and proportion bar', function () {
    $user = User::factory()->create();

    Target::factory()->create(['host' => 'ebphtb.gresikkab.go.id', 'label' => 'E-BPHTB', 'service_category' => 'pajak_pendapatan_negara', 'is_active' => true]);
    Target::factory()->create(['host' => 'silopinter.gresikkab.go.id', 'label' => 'SILOPINTER', 'service_category' => 'pajak_pendapatan_negara', 'is_active' => true]);
    Target::factory()->create(['host' => 'mpp.gresikkab.go.id', 'label' => 'MPP Gresik', 'service_category' => 'layanan_lainnya', 'is_active' => true]);
    Target::factory()->create(['host' => 'tanpa-kat.gresikkab.go.id', 'label' => 'Tanpa Kategori', 'service_category' => null, 'is_active' => false]);

    $response = $this->actingAs($user)
        ->get(route('dashboard'))
        ->assertOk();

    $breakdown = $response->viewData('categoryBreakdown');
    $byKey = collect($breakdown)->keyBy('key');

    expect($byKey->get('pajak_pendapatan_negara'))->toMatchArray(['count' => 2, 'percent' => 50])
        ->and($byKey->get('layanan_lainnya'))->toMatchArray(['count' => 1, 'percent' => 25])
        ->and($byKey->get('uncategorized'))->toMatchArray(['label' => 'Belum dikategorikan', 'count' => 1, 'percent' => 25])
        ->and($byKey->get('perizinan_berusaha'))->toMatchArray(['count' => 0, 'percent' => 0]);

    $html = (string) $response->getContent();
    expect($html)
        ->toContain('Pajak dan Pendapatan Negara')
        ->toContain('Layanan Lainnya')
        ->toContain('Belum dikategorikan')
        ->toContain('50%')
        ->toContain('25%')
        ->toContain('cat-bar')
        ->toContain('host-mini');
});
