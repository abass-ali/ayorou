@extends('layouts.app')
@section('title', $module->name)
@section('content')
@php $canEdit = auth()->user()->canEditData() && $scenario->isEditable(); @endphp
<div class="flex items-center justify-between mb-3">
    <div><h1 class="text-xl font-bold">{{ $module->name }}</h1><p class="text-sm text-slate-500">{{ $module->description }}</p></div>
    <div class="flex gap-2 no-print">
        <a class="border rounded px-3 py-1 text-sm bg-white" href="{{ route('catalogue.index', $module->code) }}">Rubriques &amp; intitulés</a>
        <a class="border rounded px-3 py-1 text-sm bg-white" href="{{ route('years.show', $scenario) }}">+ Année</a>
        <a class="border rounded px-3 py-1 text-sm bg-white" href="{{ route('excel.export', [$scenario, 'modules' => [$module->code]]) }}">Exporter ce module (Excel)</a>
        @if($canEdit)
        <form method="POST" action="{{ route('runs.store', $scenario) }}">@csrf <button class="bg-emerald-700 text-white rounded px-3 py-1 text-sm">Lancer le calcul</button></form>
        @endif
    </div>
</div>
<form method="POST" action="{{ route('modules.update', [$scenario, $module->code]) }}">
@csrf @method('PUT')
<div class="bg-white rounded shadow overflow-x-auto">
<table class="text-sm min-w-full">
    <thead class="text-white"><tr><th class="px-2 py-1 bg-slate-800 text-left sticky left-0">Série</th><th class="px-2 py-1 bg-slate-800">Unité</th>@include('partials.yearcols', ['years' => $years, 'scenario' => $scenario])</tr></thead>
    <tbody>
    @foreach($series as $s)
        <tr class="border-t {{ $s->kind === 'total' ? 'font-semibold bg-slate-50' : '' }}">
            <td class="px-2 py-1 sticky left-0 bg-inherit whitespace-nowrap" style="padding-left: {{ 0.5 + $s->level * 1 }}rem" title="{{ $s->code }}">{{ $s->label }}</td>
            <td class="px-2 text-slate-500">{{ $s->is_percentage ? '%' : $s->unit }}</td>
            @foreach($years as $y)
                @php
                    $v = $values[$s->id][$y] ?? null;
                    $proj = $scenario->isProjection($y);
                    $editable = $canEdit && $s->kind !== 'solver' && ($s->kind === 'input' || !$proj);
                    $shown = $v === null ? '' : number_format($s->display($v), $s->decimals, '.', '');
                @endphp
                <td class="num px-1 {{ $editable ? 'bg-yellow-50' : '' }}">
                    @if($editable)
                        <input class="cell-input border rounded px-1 py-0.5" name="values[{{ $s->id }}][{{ $y }}]" value="{{ $shown }}" inputmode="decimal">
                    @else
                        {{ $s->format($v) }}
                    @endif
                </td>
            @endforeach
        </tr>
    @endforeach
    </tbody>
</table>
</div>
@if($canEdit)<div class="mt-3 no-print"><button class="bg-slate-800 text-white rounded px-4 py-2 text-sm">Enregistrer les modifications</button>
<span class="text-xs text-slate-500 ml-3">Cellules jaunes = saisies (hypothèses, historique). Les ratios se saisissent en %. Les autres valeurs sont calculées par le modèle.</span></div>@endif
</form>
@endsection
