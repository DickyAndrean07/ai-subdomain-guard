<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\AttentionMute;
use App\Models\IncidentContact;
use App\Models\TelegramNotificationLog;
use App\Support\TelegramNotifier;
use App\Support\WhatsAppReportLinkBuilder;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

final class IncidentContactController extends Controller
{
    public function edit(TelegramNotifier $telegram): View
    {
        $tableReady = Schema::hasTable('incident_contacts');
        $telegramSchemaReady = $telegram->isSchemaReady();
        $recentLogs = $telegramSchemaReady
            ? TelegramNotificationLog::query()->with('target:id,host')->latest('id')->limit(10)->get()
            : collect();
        $activeMutes = AttentionMute::isTableReady()
            ? AttentionMute::query()->with('target:id,host')->latest('id')->get()
            : collect();

        return view('contacts.edit', [
            'tableReady' => $tableReady,
            'telegramSchemaReady' => $telegramSchemaReady,
            'telegramGloballyConfigured' => $telegram->isGloballyConfigured(),
            'telegramCooldownMinutes' => (int) config('telegram.cooldown_minutes', 1440),
            'definitions' => IncidentContact::definitions(),
            'contacts' => IncidentContact::indexedByType(),
            'recentTelegramLogs' => $recentLogs,
            'activeMutes' => $activeMutes,
        ]);
    }

    public function update(Request $request, TelegramNotifier $telegram): RedirectResponse
    {
        if (! Schema::hasTable('incident_contacts')) {
            throw ValidationException::withMessages([
                'contacts' => 'Tabel kontak tujuan laporan (incident_contacts) belum dimigrasikan pada database aktif ini.',
            ]);
        }

        $definitions = IncidentContact::definitions();
        $telegramSchemaReady = $telegram->isSchemaReady();
        $validated = $request->validate([
            'contacts' => ['required', 'array'],
            'contacts.*.division_name' => ['nullable', 'string', 'max:150'],
            'contacts.*.pic_name' => ['nullable', 'string', 'max:150'],
            'contacts.*.whatsapp_number' => ['nullable', 'string', 'max:32'],
            'contacts.*.telegram_chat_id' => ['nullable', 'string', 'max:64'],
            'contacts.*.telegram_enabled' => ['nullable', 'boolean'],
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

            $payload = [
                'division_name' => $division !== '' ? $division : $meta['default_division'],
                'pic_name' => $pic !== '' ? $pic : null,
                'whatsapp_number' => $phone,
            ];

            if ($telegramSchemaReady) {
                $rawChatId = trim((string) ($row['telegram_chat_id'] ?? ''));
                $chatId = null;
                if ($rawChatId !== '') {
                    $chatId = TelegramNotifier::normalizeChatId($rawChatId);
                    if ($chatId === null) {
                        $errors["contacts.{$type}.telegram_chat_id"] = 'Format Telegram Chat ID untuk '.$meta['label'].' tidak valid. Gunakan angka ID akun (mis. 123456789) atau ID grup (mis. -1001234567890).';
                    }
                }
                $tgEnabled = filter_var($row['telegram_enabled'] ?? false, FILTER_VALIDATE_BOOLEAN);
                if ($tgEnabled && $chatId === null) {
                    $errors["contacts.{$type}.telegram_chat_id"] = 'Isi Telegram Chat ID terlebih dahulu sebelum mengaktifkan notifikasi otomatis Telegram untuk '.$meta['label'].'.';
                }

                $payload['telegram_chat_id'] = $chatId;
                $payload['telegram_enabled'] = $tgEnabled && $chatId !== null;
            }

            $normalized[$type] = $payload;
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

        return redirect()->route('contacts.edit')->with('status', 'Kontak tujuan laporan WhatsApp dan Telegram berhasil disimpan.');
    }

    public function testTelegram(Request $request, string $type, TelegramNotifier $telegram): RedirectResponse
    {
        $definitions = IncidentContact::definitions();
        if (! array_key_exists($type, $definitions)) {
            abort(404);
        }

        if (! $telegram->isSchemaReady()) {
            return redirect()->route('contacts.edit')->withErrors([
                'telegram' => 'Migrasi tabel notifikasi Telegram belum dijalankan pada database aktif ini.',
            ]);
        }

        if (! $telegram->isGloballyConfigured()) {
            return redirect()->route('contacts.edit')->withErrors([
                'telegram' => 'Bot Telegram belum diaktifkan di .env lokal (set TELEGRAM_NOTIFICATIONS_ENABLED=true dan TELEGRAM_BOT_TOKEN).',
            ]);
        }

        $contact = IncidentContact::query()->where('incident_type', $type)->first();
        if (! $contact instanceof IncidentContact || ! $contact->hasTelegramChatId()) {
            return redirect()->route('contacts.edit')->withErrors([
                'telegram' => 'Simpan Telegram Chat ID untuk jalur '.$definitions[$type]['label'].' terlebih dahulu sebelum mengirim pesan uji.',
            ]);
        }

        $user = $request->user();
        $actorIdentifier = $user !== null ? $user->name.' (operator:'.$user->id.')' : 'operator';
        $log = $telegram->sendTestMessage($contact, $actorIdentifier);

        if ($log->status === TelegramNotificationLog::STATUS_SENT) {
            return redirect()->route('contacts.edit')->with(
                'status',
                'Pesan uji Telegram berhasil dikirim ke Chat ID '.$contact->telegram_chat_id.' ('.$definitions[$type]['label'].').'
            );
        }

        return redirect()->route('contacts.edit')->withErrors([
            'telegram' => 'Gagal mengirim pesan uji Telegram ke Chat ID '.$contact->telegram_chat_id.': '.($log->error_summary ?: 'kesalahan tidak diketahui'),
        ]);
    }
}
