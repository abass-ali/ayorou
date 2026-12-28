@extends('layouts.app')
@section('title', 'Synthèse')
@section('content')
<div class="flex items-center justify-between mb-3"><h1 class="text-xl font-bold">Synthèse &amp; critères de convergence — {{ $scenario->code }}</h1>
<a class="border rounded px-3 py-1 text-sm bg-white no-print" href="{{ route('excel.export', [$scenario, 'modules' => ['SYNTHESE']]) }}">Exporter (Excel)</a></div>
<div class="bg-white rounded shadow overflow-x-auto mb-4"><table class="w-full text-sm">
<thead class="bg-slate-800 text-white"><tr><th class="px-2 py-1 text-left">Indicateur</th>@foreach($years as $y)<th class="px-2 text-right">{{ $y }}</th>@endforeach</tr></thead>
@foreach($indicators as $i)
<tr class="border-t"><td class="px-2 py-1">{{ $i['series']->label }}</td>@foreach($years as $y)<td class="num px-2">{{ $i['series']->format($i['values'][$y] ?? null) }}</td>@endforeach</tr>
@endforeach
</table></div>
<div class="bg-white rounded shadow overflow-x-auto mb-4"><table class="w-full text-sm">
<thead class="bg-slate-800 text-white"><tr><th class="px-2 py-1 text-left">Critère de convergence</th>@foreach($years as $y)<th class="px-2 text-right">{{ $y }}</th>@endforeach</tr></thead>
@foreach($criteria as $c)
<tr class="border-t"><td class="px-2 py-1">{{ $c['criterion']->label }}</td>
@foreach($years as $y)@php $cell = $c['cells'][$y]; @endphp
<td class="num px-2 {{ $cell['ok'] === null ? '' : ($cell['ok'] ? 'bg-green-100 text-green-800' : 'bg-red-100 text-red-800') }}">{{ $cell['value'] === null ? '–' : number_format($cell['value']*100, 1, ',', ' ').' %' }}</td>@endforeach</tr>
@endforeach
<tr class="border-t font-semibold bg-slate-50"><td class="px-2 py-1">Critères respectés</td>@foreach($years as $y)<td class="num px-2">{{ $score[$y]['ok'] }} / {{ $score[$y]['total'] }}</td>@endforeach</tr>
</table></div>
<div class="bg-white rounded shadow p-4 mb-4 min-w-0"><div class="relative h-80"><canvas id="chart"></canvas></div></div>
<div class="grid md:grid-cols-2 gap-4">
<div class="bg-white rounded shadow p-4"><h2 class="font-semibold mb-2">Fiches de synthèse</h2>
<ul class="text-sm list-disc ml-5">@forelse($fiches as $f)<li><a class="text-blue-700 underline" href="{{ route('fiches.show', $f) }}">{{ $f->title }}</a> ({{ $f->year_from }}–{{ $f->year_to }})</li>@empty<li class="list-none text-slate-500 -ml-5">Aucune fiche.</li>@endforelse</ul></div>
@can('edit-data')
<div class="bg-white rounded shadow p-4"><h2 class="font-semibold mb-2">Nouvelle fiche de synthèse</h2>
<form method="POST" action="{{ route('fiches.store', $scenario) }}" class="space-y-2 text-sm">@csrf
<input name="title" required placeholder="Titre" class="w-full border rounded px-2 py-1" value="Fiche de synthèse {{ $scenario->code }}">
<div class="flex gap-2"><input name="year_from" type="number" value="{{ $years[0] }}" class="w-24 border rounded px-2 py-1"><input name="year_to" type="number" value="{{ end($years) }}" class="w-24 border rounded px-2 py-1"></div>
<textarea name="commentary" rows="4" placeholder="Commentaire (lecture des résultats, risques, recommandations)" class="w-full border rounded px-2 py-1"></textarea>
<button class="bg-slate-800 text-white rounded px-3 py-1">Créer la fiche</button></form></div>
@endcan
</div>
@endsection
@push('scripts')
<script>
const years=@json($years);
const rows=@json(collect($indicators)->mapWithKeys(fn($i)=>[$i['series']->code=>$i['values']]));
const p=o=>years.map(y=>o&&o[y]!=null?+(o[y]*100).toFixed(2):null);
new Chart(document.getElementById('chart'),{type:'line',options:{responsive:true,maintainAspectRatio:false,plugins:{legend:{position:'bottom'}}},data:{labels:years,datasets:[
{label:'Croissance du PIB réel (%)',data:p(rows.S_G_PIB),borderColor:'#3b82f6'},
{label:'Solde global / PIB (%)',data:p(rows.S_SOLDE_PIB),borderColor:'#dc2626'},
{label:'Dette / PIB (%)',data:p(rows.S_DETTE_PIB),borderColor:'#1f3a5f'},
{label:'Pression fiscale (%)',data:p(rows.S_PF),borderColor:'#059669'}]}});
</script>
@endpush
