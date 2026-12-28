@extends('layouts.app')
@section('title', 'Aperçu import')
@section('content')
@php $s = $batch->summary; @endphp
<h1 class="text-xl font-bold mb-3">Aperçu de l'import — {{ $batch->filename }}</h1>
<div class="grid md:grid-cols-3 gap-4 mb-4 text-sm">
    <div class="bg-white rounded shadow p-4"><div class="text-2xl font-bold">{{ $s['value_cells'] ?? 0 }}</div>valeurs à enregistrer</div>
    <div class="bg-white rounded shadow p-4"><div class="text-2xl font-bold">{{ $s['tre_cells'] ?? 0 }}</div>cellules TRE</div>
    <div class="bg-white rounded shadow p-4 {{ ($s['error_count'] ?? 0) ? 'bg-red-50' : '' }}"><div class="text-2xl font-bold">{{ $s['error_count'] ?? 0 }}</div>erreur(s)</div>
</div>
<div class="bg-white rounded shadow p-4 mb-4 text-sm"><h2 class="font-semibold mb-2">Feuilles lues</h2>
<ul class="list-disc ml-5">@foreach($s['sheets'] ?? [] as $sh)<li>{{ $sh['name'] }} — {{ $sh['type'] }} ({{ $sh['cells'] }} cellules)</li>@endforeach</ul>
@php $ig = $s['ignored'] ?? []; @endphp
<p class="mt-2 text-slate-600">Ignorées : {{ $ig['calculated_projection'] ?? 0 }} valeurs calculées en projection (recalculées par le modèle), {{ $ig['solver'] ?? 0 }} valeurs du solveur, {{ $ig['out_of_range'] ?? 0 }} hors période, {{ $ig['empty'] ?? 0 }} cellules vides.</p></div>
@if(!empty($s['errors']))
<div class="bg-white rounded shadow p-4 mb-4 text-sm"><h2 class="font-semibold mb-2 text-red-700">Erreurs</h2><ul class="list-disc ml-5">@foreach($s['errors'] as $e)<li>{{ $e }}</li>@endforeach</ul></div>
@endif
@if(!empty($s['sample']))
<div class="bg-white rounded shadow p-4 mb-4 text-sm"><h2 class="font-semibold mb-2">Extrait</h2><table class="w-full"><tr class="text-left text-slate-500"><th>Série</th><th>Année</th><th>Valeur</th><th>Statut</th></tr>
@foreach($s['sample'] as $r)<tr class="border-t"><td>{{ $r['code'] }}</td><td>{{ $r['year'] }}</td><td>{{ $r['value'] }}</td><td>{{ $r['status'] }}</td></tr>@endforeach</table></div>
@endif
@if($batch->status === 'preview')
@can('edit-data')
<form method="POST" action="{{ route('excel.apply', [$scenario, $batch]) }}" class="flex items-center gap-4 text-sm">@csrf
    @if(!empty($s['errors']))<label><input type="checkbox" name="ignore_errors" value="1"> importer malgré les erreurs (lignes en erreur ignorées)</label>@endif
    <button class="bg-emerald-700 text-white rounded px-4 py-2">Appliquer l'import</button>
    <a href="{{ route('excel.index', $scenario) }}" class="underline">Annuler</a>
</form>
@endcan
@else
<p class="text-sm text-green-700">Import déjà appliqué.</p>
@endif
@endsection
