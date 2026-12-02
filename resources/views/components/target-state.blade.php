@props(['active'])

<span class="target-state {{ $active ? 'is-active' : 'is-inactive' }}">
    @if ($active)
        <flux:icon.check-circle aria-hidden="true" /> Aktif
    @else
        <flux:icon.pause-circle aria-hidden="true" /> Nonaktif
    @endif
</span>
