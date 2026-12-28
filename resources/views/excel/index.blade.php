@extends('layouts.app')
@section('title', 'Excel')
@section('content')
<h1 class="text-xl font-bold mb-3">Import / export Excel — {{ $scenario->code }}</h1>
<div class="grid md:grid-cols-2 gap-4">
<div class="bg-white rounded shadow p-4"><h2 class="font-semibold mb-2">Export</h2>
<form method="GET" action="{{ route('excel.export', $scenario) }}" class="text-sm space-y-1">
@foreach($modules as $m)<label class="block"><input type="checkbox" name="modules[]" value="{{ $m->code }}" checked> {{ $m->name }}</label>@endforeach
<button class="mt-2 bg-slate-800 text-white rounded px-3 py-1">Télécharger le classeur (.xlsx)</button></form>
<p class="text-xs text-slate-500 mt-2">Une feuille par module + TRE à plat + critères. Le même fichier peut être modifié puis réimporté.</p></div>
@can('edit-data')
<div class="bg-white rounded shadow p-4"><h2 class="font-semibold mb-2">Import</h2>
<form method="POST" action="{{ route('excel.upload', $scenario) }}" enctype="multipart/form-data" class="text-sm space-y-2">@csrf
<input type="file" name="file" accept=".xlsx,.xlsm" required>
<button class="bg-emerald-700 text-white rounded px-3 py-1">Contrôler le fichier</button></form>
<p class="text-xs text-slate-500 mt-2">Étape 1 : contrôle sans écriture (aperçu et erreurs). Étape 2 : application. Les séries calculées des années de projection sont ignorées : relancez ensuite le calcul.</p></div>
@endcan
</div>
<div class="bg-white rounded shadow p-4 mt-4"><h2 class="font-semibold mb-2">Derniers imports</h2>
<table class="w-full text-sm">@forelse($batches as $b)<tr class="border-t"><td class="py-1">{{ $b->filename }}</td><td>{{ $b->status }}</td><td class="text-slate-500">{{ $b->created_at->format('d/m/Y H:i') }}</td><td class="text-right">@if($b->status==='preview')<a class="text-blue-700 underline" href="{{ route('excel.preview', [$scenario, $b]) }}">Reprendre</a>@endif</td></tr>@empty<tr><td class="text-slate-500">Aucun import.</td></tr>@endforelse</table></div>
@endsection
