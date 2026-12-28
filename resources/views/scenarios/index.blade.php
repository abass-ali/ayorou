@extends('layouts.app')
@section('title', 'Scénarios')
@section('content')
<h1 class="text-xl font-bold mb-4">Scénarios</h1>
<div class="bg-white rounded shadow p-4 mb-4">
<table class="w-full text-sm">
    <thead><tr class="text-left text-slate-500"><th>Code</th><th>Nom</th><th>ModCal</th><th>Période</th><th>Statut</th><th></th></tr></thead>
    @foreach($scenarios as $s)
    <tr class="border-t align-top">
        <td class="py-2 font-semibold">{{ $s->code }}</td>
        <td>{{ $s->name }}<div class="text-xs text-slate-500">{{ $s->description }}</div></td>
        <td colspan="3">
            @can('edit-data')
            <form method="POST" action="{{ route('scenarios.update', $s) }}" class="flex items-center gap-2">@csrf @method('PUT')
                <select name="mod_cal" class="border rounded px-1"><option value="1" @selected($s->mod_cal==1)>1 — solde</option><option value="2" @selected($s->mod_cal==2)>2 — itérations</option></select>
                <span class="text-slate-500">{{ $s->start_year }}–{{ $s->last_year }}</span>
                <select name="status" class="border rounded px-1">@foreach(['brouillon','valide','archive'] as $st)<option @selected($s->status==$st)>{{ $st }}</option>@endforeach</select>
                <button class="border rounded px-2">Enregistrer</button>
            </form>
            @else {{ $s->mod_cal }} · {{ $s->status }} @endcan
        </td>
        <td class="text-right whitespace-nowrap">
            <a class="text-blue-700 underline" href="{{ route('modules.show', [$s, 'HYPO']) }}">Ouvrir</a>
            @can('admin') @if($s->code !== 'BASE')
            <form method="POST" action="{{ route('scenarios.destroy', $s) }}" class="inline" onsubmit="return confirm('Supprimer ce scénario ?')">@csrf @method('DELETE')<button class="text-red-700 underline ml-2">Supprimer</button></form>
            @endif @endcan
        </td>
    </tr>
    @endforeach
</table>
</div>
@can('edit-data')
<div class="bg-white rounded shadow p-4">
    <h2 class="font-semibold mb-2">Nouveau scénario (copie ou scénario vide)</h2>
    <form method="POST" action="{{ route('scenarios.store') }}" class="grid md:grid-cols-5 gap-2 text-sm items-end">@csrf
        <label>Code<input name="code" required maxlength="40" class="w-full border rounded px-2 py-1" placeholder="OPTIMISTE"></label>
        <label>Nom<input name="name" required class="w-full border rounded px-2 py-1"></label>
        <label>Copier depuis<select name="copy_from" class="w-full border rounded px-2 py-1"><option value="">— scénario vide —</option>@foreach($scenarios as $s)<option value="{{ $s->id }}">{{ $s->code }}</option>@endforeach</select></label>
        <label>ModCal<select name="mod_cal" class="w-full border rounded px-2 py-1"><option value="1">1</option><option value="2">2</option></select></label>
        <button class="bg-slate-800 text-white rounded py-1.5">Créer</button>
        <div class="md:col-span-5 text-xs text-slate-500">Scénario vide : renseignez la période (ignorée si vous copiez un scénario).</div>
        <label>Première année<input type="number" name="start_year" value="{{ old('start_year', 2018) }}" class="w-full border rounded px-2 py-1"></label>
        <label>Début projection<input type="number" name="first_projection_year" value="{{ old('first_projection_year', 2023) }}" class="w-full border rounded px-2 py-1"></label>
        <label>Dernière année<input type="number" name="last_year" value="{{ old('last_year', 2027) }}" class="w-full border rounded px-2 py-1"></label>
        <label class="md:col-span-5">Description<input name="description" class="w-full border rounded px-2 py-1"></label>
    </form>
</div>
@endcan
@endsection
