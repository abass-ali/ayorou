@extends('layouts.app')
@section('title', 'Calcul')
@section('content')
<div class="flex items-center justify-between mb-3"><h1 class="text-xl font-bold">Calcul du modèle — {{ $scenario->code }}</h1>
@can('edit-data')<form method="POST" action="{{ route('runs.store', $scenario) }}">@csrf<button class="bg-emerald-700 text-white rounded px-4 py-2 text-sm">Lancer le calcul (ModCal {{ $scenario->mod_cal }})</button></form>@endcan</div>
<div class="bg-white rounded shadow overflow-x-auto"><table class="w-full text-sm">
<thead class="bg-slate-800 text-white"><tr><th class="px-2 py-1 text-left">#</th><th>Statut</th><th>ModCal</th><th>Itérations max</th><th>Erreur max</th><th>Début</th><th>Fin</th><th class="text-left">Journal</th></tr></thead>
@forelse($runs as $r)
<tr class="border-t align-top"><td class="px-2 py-1">{{ $r->id }}</td>
<td class="text-center {{ $r->status === 'success' ? 'text-green-700' : ($r->status === 'failed' ? 'text-red-700' : ($r->status === 'warning' ? 'text-amber-700' : '')) }}">{{ $r->status }}</td>
<td class="text-center">{{ $r->mod_cal }}</td><td class="text-center">{{ $r->iterations ?? '–' }}</td>
<td class="text-center">{{ $r->max_error !== null ? sprintf('%.2e', $r->max_error) : '–' }}</td>
<td class="text-center">{{ $r->started_at?->format('d/m H:i:s') }}</td><td class="text-center">{{ $r->finished_at?->format('H:i:s') }}</td>
<td class="text-xs">
@php $lg = is_array($r->log) ? $r->log : []; @endphp
@if(!empty($lg['error']))<div class="text-red-700">{{ $lg['error'] }}</div>@endif
@foreach(($lg['warnings'] ?? []) as $w)<div class="text-amber-700">{{ $w }}</div>@endforeach
@if(!empty($lg['years']))<div class="text-slate-500">Années calculées : {{ is_array($lg['years']) ? count($lg['years']) : $lg['years'] }}</div>@endif
</td></tr>
@empty<tr><td class="p-3 text-slate-500" colspan="8">Aucun calcul.</td></tr>@endforelse
</table></div>
@endsection
