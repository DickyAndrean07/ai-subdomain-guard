<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\IncidentContact;
use App\Support\WhatsAppReportLinkBuilder;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

final class IncidentContactController extends Controller
{
    public function edit(): View
    {
        $tableReady = Schema::hasTable('incident_contacts');

        return view('contacts.edit', [
            'tableReady' => $tableReady,
            'definitions' => IncidentContact::definitions(),
            'contacts' => IncidentContact::indexedByType(),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        if (! Schema::hasTable('incident_contacts')) {
            throw ValidationException::withMessages([
                'contacts' => 'Tabel kontak tujuan laporan (incident_contacts) belum dimigrasikan pada database aktif ini.',
            ]);
        }

        $definitions = IncidentContact::definitions();
        $validated = $request->validate([
            'contacts' => ['required', 'array'],
            'contacts.*.division_name' => ['nullable', 'string', 'max:150'],
            'contacts.*.pic_name' => ['nullable', 'string', 'max:150'],
            'contacts.*.whatsapp_number' => ['nullable', 'string', 'max:32'],
        ]);

        /** @var array<string, array<string, mixed>> $inputContacts */
        $inputContacts = $validated['contacts'];
        $errors = [];
        $normalized = [];

        foreach ($definitions as $type => $meta) {
            $row = is_array($inputContacts[$type] ?? null) ? $inputContacts[$type] : [];
            $division = trim((string) ($row['division_name'] ?? ''));
            $pic = trim((string) ($row['pic_name'] ?? ''));
            $rawPhone = trim((string) ($row['whatsapp_number'] ?? ''));
            $phone = null;

            if ($rawPhone !== '') {
                $phone = WhatsAppReportLinkBuilder::normalizePhone($rawPhone);
                if ($phone === null) {
                    $errors["contacts.{$type}.whatsapp_number"] = 'Format nomor WhatsApp untuk '.$meta['label'].' tidak valid. Gunakan angka seperti 0812xxxx atau 62812xxxx (10–15 digit).';
                }
            }

            $normalized[$type] = [
                'division_name' => $division !== '' ? $division : $meta['default_division'],
                'pic_name' => $pic !== '' ? $pic : null,
                'whatsapp_number' => $phone,
            ];
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        $user = $request->user();
        $actorIdentifier = 'operator:'.($user !== null ? $user->id : 'unknown');
        foreach ($normalized as $type => $payload) {
            IncidentContact::query()->updateOrCreate(
                ['incident_type' => $type],
                [
                    ...$payload,
                    'updated_by_identifier' => $actorIdentifier,
                ],
            );
        }

        return redirect()->route('contacts.edit')->with('status', 'Kontak tujuan laporan WhatsApp berhasil disimpan.');
    }
}
