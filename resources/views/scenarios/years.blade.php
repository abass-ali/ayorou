@extends('layouts.app')
@section('title', 'Années')
@section('content')
<h1 class="text-xl font-bold mb-1">Période du scénario {{ $scenario->code }}</h1>
<p class="text-sm text-slate-600 mb-4">Années {{ $scenario->start_year }} à {{ $scenario->last_year }} · observées jusqu'en {{ $scenario->first_projection_year - 1 }} · projetées dès {{ $scenario->first_projection_year }}.</p>
@can('edit-data')
<div class="grid md:grid-cols-2 gap-4">
<div class="bg-white rounded shadow p-4">
    <h2 class="font-semibold mb-2">Ajouter des années</h2>
    <form method="POST" action="{{ route('years.store', $scenario) }}" class="space-y-3 text-sm">@csrf
        <label class="block">Où ?
            <select name="where" class="border rounded px-2 py-1 ml-2"><option value="fin">À la fin (années futures)</option><option value="debut">Au début (années passées)</option></select></label>
        <label class="block">Nombre d'années <input type="number" name="count" value="1" min="1" max="10" class="border rounded px-2 py-1 w-20 ml-2"></label>
        <label class="block"><input type="hidden" name="copy_hypotheses" value="0"><input type="checkbox" name="copy_hypotheses" value="1" checked>
            Pour une année ajoutée à la fin : reprendre les hypothèses de l'année précédente comme point de départ</label>
        <button class="bg-slate-800 text-white rounded px-3 py-1">Ajouter</button>
    </form>
    <p class="text-xs text-slate-500 mt-3">Ensuite, ouvrez chaque module pour compléter les cellules jaunes de la nouvelle année, puis lancez le calcul. Pour des années passées, toutes les rubriques (sauf le solveur) sont saisissables.</p>
</div>
<div class="bg-white rounded shadow p-4">
    <h2 class="font-semibold mb-2">Dernière année observée</h2>
    <form method="POST" action="{{ route('years.update', $scenario) }}" class="space-y-3 text-sm">@csrf @method('PUT')
        <label class="block">Première année de projection
            <select name="first_projection_year" class="border rounded px-2 py-1 ml-2">
                @for($y = $scenario->start_year + 1; $y <= $scenario->last_year; $y++)<option @selected($y == $scenario->first_projection_year)>{{ $y }}</option>@endfor
            </select></label>
        <button class="bg-slate-800 text-white rounded px-3 py-1">Enregistrer</button>
    </form>
    <p class="text-xs text-slate-500 mt-3">Quand les chiffres réels d'une année sont publiés, avancez la première année de projection : cette année devient observée et ses valeurs (y compris les séries calculées) peuvent être corrigées à la main.</p>
</div>
</div>
@else
<p class="text-sm text-slate-500">Vous n'avez pas le droit de modifier la période.</p>
@endcan
@endsection
