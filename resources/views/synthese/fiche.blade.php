@extends('layouts.app')
@section('title', $fiche->title)
@section('content')
<div class="bg-white rounded shadow p-6 max-w-5xl mx-auto">
    <div class="flex justify-between items-start mb-4 no-print"><a class="text-sm text-blue-700 underline" href="{{ route('synthese.show', $scenario) }}">← Synthèse</a><button onclick="window.print()" class="border rounded px-3 py-1 text-sm">Imprimer / PDF</button></div>
    <h1 class="text-2xl font-bold">{{ $fiche->title }}</h1>
    <p class="text-sm text-slate-500 mb-4">Scénario {{ $scenario->code }} — {{ $scenario->name }} · Période {{ $fiche->year_from }}–{{ $fiche->year_to }} · ModCal {{ $scenario->mod_cal }} · édité le {{ now()->format('d/m/Y') }}</p>
    <h2 class="font-semibold mt-4 mb-1">Indicateurs</h2>
    <table class="w-full text-sm mb-4"><thead><tr class="border-b"><th class="text-left">Indicateur</th>@foreach($years as $y)<th class="text-right">{{ $y }}</th>@endforeach</tr></thead>
    @foreach($indicators as $i)<tr class="border-b"><td>{{ $i['series']->label }}</td>@foreach($years as $y)<td class="num">{{ $i['series']->format($i['values'][$y] ?? null) }}</td>@endforeach</tr>@endforeach</table>
    <h2 class="font-semibold mt-4 mb-1">Critères de convergence</h2>
    <table class="w-full text-sm mb-4"><thead><tr class="border-b"><th class="text-left">Critère</th>@foreach($years as $y)<th class="text-right">{{ $y }}</th>@endforeach</tr></thead>
    @foreach($criteria as $c)<tr class="border-b"><td>{{ $c['criterion']->label }}</td>@foreach($years as $y)@php $cell=$c['cells'][$y]; @endphp<td class="num {{ $cell['ok']===null?'':($cell['ok']?'text-green-700':'text-red-700 font-semibold') }}">{{ $cell['value']===null?'–':number_format($cell['value']*100,1,',',' ').' %' }}</td>@endforeach</tr>@endforeach
    <tr class="font-semibold"><td>Critères respectés</td>@foreach($years as $y)<td class="num">{{ $score[$y]['ok'] }}/{{ $score[$y]['total'] }}</td>@endforeach</tr></table>
    <h2 class="font-semibold mt-4 mb-1">Commentaire</h2>
    <p class="whitespace-pre-line text-sm">{{ $fiche->commentary ?: '—' }}</p>
</div>
@endsection
