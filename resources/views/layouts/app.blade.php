<!doctype html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'AYOROU') — Cadrage macroéconomique</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js"></script>
    <style>
        td.num { text-align: right; font-variant-numeric: tabular-nums; }
        .cell-input { width: 5.5rem; text-align: right; }
        @media print { .no-print { display: none !important; } body { background: #fff; } }
    </style>
</head>
<body class="bg-slate-50 text-slate-800">
<header class="bg-slate-800 text-white no-print">
    <div class="max-w-screen-2xl mx-auto px-4 py-3 flex items-center gap-6">
        <a href="{{ route('dashboard') }}" class="font-bold text-lg tracking-wide">AYOROU</a>
        <nav class="flex gap-4 text-sm">
            <a href="{{ route('dashboard') }}" class="hover:underline">Tableau de bord</a>
            <a href="{{ route('scenarios.index') }}" class="hover:underline">Scénarios</a>
            <a href="{{ route('compare') }}" class="hover:underline">Comparaison</a>
            <a href="{{ route('catalogue.index') }}" class="hover:underline">Rubriques</a>
            @can('admin')<a href="{{ route('backup.index') }}" class="hover:underline">Sauvegarde</a>@endcan
        </nav>
        <div class="ml-auto text-sm flex items-center gap-3">
            <span>{{ auth()->user()->name }} <span class="text-slate-300">({{ auth()->user()->role }})</span></span>
            <form method="POST" action="{{ route('logout') }}">@csrf <button class="underline">Déconnexion</button></form>
        </div>
    </div>
</header>

<div class="max-w-screen-2xl mx-auto px-4 py-4 flex gap-4">
    @isset($scenario)
        <aside class="w-52 shrink-0 no-print">
            <div class="bg-white rounded shadow p-3 text-sm">
                <div class="font-semibold">{{ $scenario->code }}</div>
                <div class="text-slate-500 mb-2">{{ $scenario->name }}</div>
                <div class="text-xs mb-3">ModCal {{ $scenario->mod_cal }} · {{ $scenario->status }}<br>Projection dès {{ $scenario->first_projection_year }}</div>
                <ul class="space-y-1">
                    @foreach(($modules ?? collect()) as $m)
                        @if($m->code === 'TRE')
                            <li><a class="block px-2 py-1 rounded hover:bg-slate-100 {{ request()->routeIs('tre.*') ? 'bg-slate-200 font-semibold' : '' }}" href="{{ route('tre.show', $scenario) }}">{{ $m->name }}</a></li>
                        @elseif($m->code === 'SYNTHESE')
                            <li><a class="block px-2 py-1 rounded hover:bg-slate-100 {{ request()->routeIs('synthese.*') ? 'bg-slate-200 font-semibold' : '' }}" href="{{ route('synthese.show', $scenario) }}">{{ $m->name }} &amp; critères</a></li>
                        @else
                            <li><a class="block px-2 py-1 rounded hover:bg-slate-100 {{ (request()->route('module') ?? '') === $m->code ? 'bg-slate-200 font-semibold' : '' }}" href="{{ route('modules.show', [$scenario, $m->code]) }}">{{ $m->name }}</a></li>
                        @endif
                    @endforeach
                </ul>
                <hr class="my-3">
                <ul class="space-y-1">
                    <li><a class="block px-2 py-1 rounded hover:bg-slate-100" href="{{ route('years.show', $scenario) }}">Années &amp; période</a></li>
                    <li><a class="block px-2 py-1 rounded hover:bg-slate-100" href="{{ route('catalogue.index') }}">Rubriques &amp; intitulés</a></li>
                    <li><a class="block px-2 py-1 rounded hover:bg-slate-100" href="{{ route('runs.index', $scenario) }}">Calcul &amp; journal</a></li>
                    <li><a class="block px-2 py-1 rounded hover:bg-slate-100" href="{{ route('excel.index', $scenario) }}">Import / export Excel</a></li>
                </ul>
            </div>
        </aside>
    @endisset
    <main class="flex-1 min-w-0">
        @if(session('ok'))<div class="mb-3 rounded bg-green-100 text-green-800 px-3 py-2 text-sm no-print">{{ session('ok') }}</div>@endif
        @if(session('err'))<div class="mb-3 rounded bg-red-100 text-red-800 px-3 py-2 text-sm no-print">{{ session('err') }}</div>@endif
        @if($errors->any())
            <div class="mb-3 rounded bg-red-100 text-red-800 px-3 py-2 text-sm no-print">
                <ul class="list-disc ml-5">@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul>
            </div>
        @endif
        @yield('content')
    </main>
</div>
@stack('scripts')
</body>
</html>
