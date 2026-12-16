<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\AttentionMute;
use App\Models\IncidentContact;
use App\Models\Target;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

final class AttentionMuteController extends Controller
{
    public function store(Request $request): RedirectResponse
    {
        if (! AttentionMute::isTableReady()) {
            return redirect()->route('dashboard')->withErrors([
                'attention' => 'Tabel attention_mutes belum dimigrasikan pada database aktif ini.',
            ]);
        }

        $validated = $request->validate([
            'target_id' => ['required', 'integer', 'exists:targets,id'],
            'incident_type' => ['required', 'string', Rule::in([
                IncidentContact::TYPE_JUDOL,
                IncidentContact::TYPE_AVAILABILITY,
                IncidentContact::TYPE_CERTIFICATE,
            ])],
            'condition_key' => ['required', 'string', 'max:191'],
            'reason' => ['nullable', 'string', 'max:255'],
        ]);

        $target = Target::query()->findOrFail((int) $validated['target_id']);
        $user = $request->user();
        $actorIdentifier = 'operator:'.($user !== null ? $user->id : 'unknown');

        AttentionMute::query()->updateOrCreate(
            [
                'target_id' => $target->id,
                'incident_type' => (string) $validated['incident_type'],
                'condition_key' => (string) $validated['condition_key'],
            ],
            [
                'reason' => isset($validated['reason']) && trim((string) $validated['reason']) !== ''
                    ? trim((string) $validated['reason'])
                    : 'Ditandai sudah dicek oleh operator (kondisi normal/diterima).',
                'muted_by_identifier' => $actorIdentifier,
            ],
        );

        return redirect()->route('dashboard')->with(
            'status',
            'Kondisi pada '.$target->host.' ditandai sudah dicek (dibisukan dari Perlu ditinjau & Telegram). Dapat diaktifkan kembali kapan saja di menu Contacts.'
        );
    }

    public function destroy(AttentionMute $mute): RedirectResponse
    {
        $target = $mute->target;
        $host = $target instanceof Target ? $target->host : ('target #'.$mute->target_id);
        $mute->delete();

        return redirect()->route('contacts.edit')->with(
            'status',
            'Notifikasi dan antrean Perlu ditinjau untuk '.$host.' diaktifkan kembali.'
        );
    }
}
