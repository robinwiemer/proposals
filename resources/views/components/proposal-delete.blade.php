@props(['proposal', 'compact' => false])
<form method="post" action="{{ route('proposals.destroy', $proposal) }}"
      data-confirm="Das Angebot „{{ $proposal->title }}“ ({{ $proposal->number }}) endgültig löschen? Alle Dokumentstände, Empfängerlinks, Aktivitäten, Versandaufträge und vorhandenen Unterschriftsnachweise werden entfernt. Dies kann nicht rückgängig gemacht werden.">
    @csrf
    @method('DELETE')
    <button type="submit" class="{{ $compact ? 'icon-btn' : 'btn btn-danger' }}"
            @if(!$compact) style="width:100%" @endif
            title="Angebot endgültig löschen" aria-label="Angebot {{ $proposal->number }} endgültig löschen">
        <i data-lucide="trash-2"></i>
        @unless($compact)
            Angebot löschen
        @endunless
    </button>
</form>
