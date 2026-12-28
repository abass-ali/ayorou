@foreach($years as $y)
    <th class="px-2 py-1 text-right {{ $scenario->isProjection($y) ? 'bg-slate-700' : 'bg-slate-600' }}">{{ $y }}</th>
@endforeach
