@extends('layouts.app')
@section('title', 'Comparaison')
@section('content')
<h1 class="text-xl font-bold mb-3">Comparaison de scénarios</h1>
<form method="GET" class="bg-white rounded shadow p-3 mb-4 text-sm flex flex-wrap gap-4 items-end">
    <div>@foreach($all as $s)<label class="mr-3"><input type="checkbox" name="s[]" value="{{ $s->id }}" @checked($selected->contains('id', $s->id))> {{ $s->code }}</label>@endforeach</div>
    <label>Indicateur <select name="serie" class="border rounded px-2 py-1">@foreach($series as $s)<option value="{{ $s->code }}" @selected($s->code === $serie->code)>{{ $s->label }}</option>@endforeach</select></label>
    <button class="bg-slate-800 text-white rounded px-3 py-1">Afficher</button>
</form>
<div class="bg-white rounded shadow overflow-x-auto mb-4"><table class="w-full text-sm">
<thead class="bg-slate-800 text-white"><tr><th class="px-2 py-1 text-left">{{ $serie->label }}</th>@foreach($years as $y)<th class="px-2 text-right">{{ $y }}</th>@endforeach</tr></thead>
@foreach($selected as $s)<tr class="border-t"><td class="px-2 py-1 font-semibold">{{ $s->code }}</td>@foreach($years as $y)<td class="num px-2">{{ $serie->format($data[$s->id][$y] ?? null) }}</td>@endforeach</tr>@endforeach
</table></div>
<div class="bg-white rounded shadow p-4 min-w-0"><div class="relative h-80"><canvas id="cmp"></canvas></div></div>
@endsection
@push('scripts')
<script>
const years=@json($years), data=@json($data), pct={{ $serie->is_percentage ? 'true' : 'false' }};
const colors=['#1f3a5f','#dc2626','#059669','#f59e0b','#7c3aed'];
const ds=@json($selected->pluck('code','id')); let i=0;
new Chart(document.getElementById('cmp'),{type:'line',options:{responsive:true,maintainAspectRatio:false,plugins:{legend:{position:'bottom'}}},data:{labels:years,datasets:Object.entries(ds).map(([id,code])=>({label:code,borderColor:colors[i++%5],data:years.map(y=>data[id]&&data[id][y]!=null?(pct?+(data[id][y]*100).toFixed(2):data[id][y]):null)}))}});
</script>
@endpush
