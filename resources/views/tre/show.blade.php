@extends('layouts.app')
@section('title', 'TRE')
@section('content')
@php $canEdit = auth()->user()->canEditData() && $scenario->isEditable() && $editable; @endphp
<div class="flex items-center justify-between mb-3">
    <div><h1 class="text-xl font-bold">Tableau ressources-emplois {{ $year }}</h1><p class="text-sm text-slate-500">Montants en {{ config('ayorou.unit') }}. Ressources = production + importations + impôts ; emplois = consommations intermédiaires + consommation finale + FBCF + stocks + exportations.</p></div>
    <form method="GET" class="no-print flex gap-2 items-center text-sm">
        <select name="year" onchange="this.form.submit()" class="border rounded px-2 py-1">@foreach($years as $y)<option @selected($y==$year)>{{ $y }}</option>@endforeach</select>
    </form>
</div>
<form method="POST" action="{{ route('tre.update', $scenario) }}">@csrf @method('PUT') <input type="hidden" name="year" value="{{ $year }}">
<div class="bg-white rounded shadow overflow-x-auto">
<table class="text-sm min-w-full">
    <thead class="bg-slate-800 text-white"><tr><th class="px-2 py-1 text-left">Produit</th>@foreach($columns as $c)<th class="px-2 py-1 text-right" title="{{ $c->grp }}">{{ $c->label }}</th>@endforeach<th class="px-2 text-right">Ressources</th><th class="px-2 text-right">Emplois</th><th class="px-2 text-right">Écart</th></tr></thead>
    @foreach($products as $p)
    @php $b = $bal[$p->id]; @endphp
    <tr class="border-t"><td class="px-2 py-1 whitespace-nowrap">{{ $p->label }}</td>
        @foreach($columns as $c)
            <td class="num px-1">@if($canEdit)<input class="cell-input border rounded px-1 py-0.5 bg-yellow-50" name="cells[{{ $p->id }}][{{ $c->code }}]" value="{{ number_format($cells[$p->id][$c->code] ?? 0, 2, '.', '') }}">@else{{ number_format($cells[$p->id][$c->code] ?? 0, 2, ',', ' ') }}@endif</td>
        @endforeach
        <td class="num px-2">{{ number_format($b['res'], 2, ',', ' ') }}</td><td class="num px-2">{{ number_format($b['emp'], 2, ',', ' ') }}</td>
        <td class="num px-2 font-semibold {{ abs($b['ecart']) <= config('ayorou.tre_tolerance') ? 'text-green-700' : 'text-red-700' }}">{{ number_format($b['ecart'], 3, ',', ' ') }}</td></tr>
    @endforeach
</table>
</div>
@if($canEdit)<button class="mt-3 bg-slate-800 text-white rounded px-4 py-2 text-sm no-print">Enregistrer le TRE {{ $year }}</button>@endif
</form>
<div class="mt-3 text-sm text-slate-600">
    Contrôle du solveur : PIB du TRE = {{ $solver['TRE_PIB'] !== null ? number_format($solver['TRE_PIB'], 2, ',', ' ') : '–' }} ·
    Écart ressources-emplois = {{ $solver['TRE_ECART'] !== null ? number_format($solver['TRE_ECART'], 4, ',', ' ') : '–' }} ·
    Itérations = {{ $solver['TRE_ITER'] !== null ? (int) $solver['TRE_ITER'] : '–' }}
    @if(!$editable)<div class="text-xs mt-1">Année de projection : le TRE est calculé par le modèle et n'est pas modifiable ici.</div>@endif
</div>
@endsection
