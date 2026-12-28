@extends('layouts.app')
@section('title', 'Rubriques')
@section('content')
@php $isAdmin = auth()->user()->can('admin'); $canEdit = auth()->user()->can('edit-data'); @endphp
<h1 class="text-xl font-bold mb-1">Rubriques et intitulés</h1>
<p class="text-sm text-slate-600 mb-3">Le catalogue est commun à tous les scénarios : un intitulé modifié ici change partout. Les codes ne se modifient pas (ils sont utilisés dans les formules).</p>
<div class="flex flex-wrap gap-1 mb-3 text-sm">
    @foreach($modules as $m)<a href="{{ route('catalogue.index', $m->code) }}" class="px-3 py-1 rounded {{ $m->code === $current->code ? 'bg-slate-800 text-white' : 'bg-white shadow hover:bg-slate-100' }}">{{ $m->name }}</a>@endforeach
</div>

<form method="POST" action="{{ route('catalogue.update', $current->code) }}">@csrf @method('PUT')
<div class="bg-white rounded shadow p-3 mb-3 text-sm grid md:grid-cols-2 gap-3">
    <label>Nom du module<input name="module_name" value="{{ $current->name }}" class="w-full border rounded px-2 py-1" @disabled(!$canEdit)></label>
    <label>Description<input name="module_description" value="{{ $current->description }}" class="w-full border rounded px-2 py-1" @disabled(!$canEdit)></label>
</div>
<div class="bg-white rounded shadow overflow-x-auto">
<table class="text-sm min-w-full">
    <thead class="bg-slate-800 text-white"><tr>
        <th class="px-2 py-1 text-left">Code</th><th class="px-2 text-left">Intitulé</th><th class="px-2 text-left">Unité</th><th class="px-2">Déc.</th><th class="px-2">Niveau</th><th class="px-2">Ordre</th><th class="px-2">Type</th><th></th></tr></thead>
    <tbody>
    @foreach($series as $s)
        @php $locked = $s->kind === 'solver'; @endphp
        <tr class="border-t align-top">
            <td class="px-2 py-1 font-mono text-xs whitespace-nowrap">{{ $s->code }}@if($s->is_percentage) <span class="text-slate-400">(%)</span>@endif</td>
            <td class="px-1"><input class="w-full min-w-[22rem] border rounded px-1 py-0.5" name="series[{{ $s->id }}][label]" value="{{ $s->label }}" @disabled(!$canEdit)></td>
            <td class="px-1"><input class="w-24 border rounded px-1 py-0.5" name="series[{{ $s->id }}][unit]" value="{{ $s->unit }}" @disabled(!$canEdit)></td>
            <td class="px-1"><input type="number" min="0" max="6" class="w-14 border rounded px-1 py-0.5" name="series[{{ $s->id }}][decimals]" value="{{ $s->decimals }}" @disabled(!$canEdit)></td>
            <td class="px-1"><input type="number" min="0" max="3" class="w-14 border rounded px-1 py-0.5" name="series[{{ $s->id }}][level]" value="{{ $s->level }}" @disabled(!$canEdit)></td>
            <td class="px-1"><input type="number" class="w-16 border rounded px-1 py-0.5" name="series[{{ $s->id }}][sort]" value="{{ $s->sort }}" @disabled(!$canEdit)></td>
            <td class="px-1">
                @if($isAdmin && !$locked)
                    <select name="series[{{ $s->id }}][kind]" class="border rounded px-1 py-0.5">@foreach(['input'=>'saisie','calculated'=>'calculée','ratio'=>'ratio','total'=>'total'] as $k=>$l)<option value="{{ $k }}" @selected($s->kind===$k)>{{ $l }}</option>@endforeach</select>
                @else <span class="text-slate-500">{{ ['input'=>'saisie','calculated'=>'calculée','ratio'=>'ratio','total'=>'total','solver'=>'solveur'][$s->kind] }}</span>@endif
            </td>
            <td class="px-1 whitespace-nowrap">@if($isAdmin && !$locked)<button type="submit" form="del-{{ $s->id }}" class="text-red-700 underline text-xs" onclick="return confirm('Supprimer {{ $s->code }} et toutes ses valeurs ?')">Supprimer</button>@endif</td>
        </tr>
        @if($isAdmin && !$locked)
        <tr class="bg-slate-50"><td></td><td colspan="7" class="px-1 pb-1"><input class="w-full border rounded px-1 py-0.5 font-mono text-xs" placeholder="Formule (rubrique calculée) — ex. PIB_REEL[-1] * (1 + H_G_PIB)" name="series[{{ $s->id }}][formula]" value="{{ $s->formula }}"></td></tr>
        @endif
    @endforeach
    </tbody>
</table>
</div>
@if($canEdit)<button class="mt-3 bg-slate-800 text-white rounded px-4 py-2 text-sm">Enregistrer les modifications</button>
<span class="text-xs text-slate-500 ml-3">Ordre : numéro de tri (10, 20, 30…) ; niveau : indentation de 0 à 3.</span>@endif
</form>
@foreach($series as $s)@if($isAdmin && $s->kind !== 'solver')<form id="del-{{ $s->id }}" method="POST" action="{{ route('catalogue.destroy', $s) }}">@csrf @method('DELETE')</form>@endif @endforeach

@if($canEdit)
<div class="bg-white rounded shadow p-4 mt-5">
    <h2 class="font-semibold mb-2">Ajouter une rubrique à « {{ $current->name }} »</h2>
    <form method="POST" action="{{ route('catalogue.store', $current->code) }}" class="grid md:grid-cols-6 gap-2 text-sm items-end">@csrf
        <label>Code<input name="code" required value="{{ old('code') }}" placeholder="EXPORT_OR" class="w-full border rounded px-2 py-1 font-mono"></label>
        <label class="md:col-span-2">Intitulé<input name="label" required value="{{ old('label') }}" class="w-full border rounded px-2 py-1"></label>
        <label>Unité<input name="unit" value="{{ old('unit', 'mrds FCFA') }}" class="w-full border rounded px-2 py-1"></label>
        <label>Décimales<input type="number" name="decimals" value="{{ old('decimals', 1) }}" min="0" max="6" class="w-full border rounded px-2 py-1"></label>
        <label>Niveau<input type="number" name="level" value="{{ old('level', 0) }}" min="0" max="3" class="w-full border rounded px-2 py-1"></label>
        <label>Type<select name="kind" class="w-full border rounded px-2 py-1"><option value="input">saisie</option>@if($isAdmin)<option value="calculated">calculée</option><option value="ratio">ratio</option><option value="total">total</option>@endif</select></label>
        <label class="flex items-center gap-2"><input type="hidden" name="is_percentage" value="0"><input type="checkbox" name="is_percentage" value="1"> en % (valeurs saisies en %)</label>
        @if($isAdmin)<label class="md:col-span-3">Formule (si calculée)<input name="formula" value="{{ old('formula') }}" class="w-full border rounded px-2 py-1 font-mono text-xs"></label>@endif
        <button class="bg-emerald-700 text-white rounded py-1.5">Ajouter</button>
    </form>
    <p class="text-xs text-slate-500 mt-2">La nouvelle rubrique est ajoutée à la fin du module ; changez son « Ordre » pour la placer ailleurs. Une rubrique en % doit être créée comme telle : la valeur « 4,5 » saisie est stockée 0,045.</p>
</div>
@endif
@endsection
