@extends('layouts.app')
@section('title', 'Tableau de bord')
@section('content')
<h1 class="text-xl font-bold mb-4">Tableau de bord</h1>
@if($current)
<div class="bg-white rounded shadow p-4 mb-4">
    <div class="flex items-center justify-between mb-2">
        <h2 class="font-semibold">Scénario {{ $current->code }} — indicateurs clés</h2>
        <a class="text-sm text-blue-700 underline" href="{{ route('synthese.show', $current) }}">Voir la synthèse</a>
    </div>
    <div class="grid grid-cols-1 lg:grid-cols-2 gap-4">
        <div class="relative min-w-0 h-72"><canvas id="c1"></canvas></div>
        <div class="relative min-w-0 h-72"><canvas id="c2"></canvas></div>
    </div>
</div>
@endif
<div class="grid grid-cols-1 md:grid-cols-2 gap-4">
    <div class="bg-white rounded shadow p-4 min-w-0">
        <h2 class="font-semibold mb-2">Scénarios</h2>
        <table class="w-full text-sm">
            @foreach($scenarios as $s)
                <tr class="border-t"><td class="py-1"><a class="text-blue-700 underline" href="{{ route('synthese.show', $s) }}">{{ $s->code }}</a> — {{ $s->name }}</td><td class="text-right text-slate-500">{{ $s->status }}</td></tr>
            @endforeach
        </table>
    </div>
    <div class="bg-white rounded shadow p-4">
        <h2 class="font-semibold mb-2">Derniers calculs</h2>
        <table class="w-full text-sm">
            @forelse($runs as $r)
                <tr class="border-t"><td class="py-1">{{ $r->scenario->code }}</td><td>{{ $r->status }}</td><td class="text-right text-slate-500">{{ $r->created_at->format('d/m/Y H:i') }}</td></tr>
            @empty
                <tr><td class="text-slate-500">Aucun calcul pour le moment.</td></tr>
            @endforelse
        </table>
    </div>
</div>
@endsection
@push('scripts')
@if($current)
<script>
const OPT = {responsive:true, maintainAspectRatio:false, plugins:{legend:{position:'bottom'}}};
const years = @json($years);
const pct = o => years.map(y => o[y] == null ? null : +(o[y]*100).toFixed(2));
const k = @json($kpis);
new Chart(document.getElementById('c1'), {type:'bar', options:OPT, data:{labels:years, datasets:[{label:'Croissance du PIB réel (%)', data:pct(k.S_G_PIB||{}), backgroundColor:'#3b82f6'},{label:'Inflation (%)', data:pct(k.S_INFL||{}), backgroundColor:'#f59e0b'}]}});
new Chart(document.getElementById('c2'), {type:'line', options:OPT, data:{labels:years, datasets:[{label:'Solde global / PIB (%)', data:pct(k.S_SOLDE_PIB||{}), borderColor:'#dc2626'},{label:'Dette / PIB (%)', data:pct(k.S_DETTE_PIB||{}), borderColor:'#1f3a5f'},{label:'Solde courant / PIB (%)', data:pct(k.S_SOLDE_COUR||{}), borderColor:'#059669'}]}});
</script>
@endif
@endpush
