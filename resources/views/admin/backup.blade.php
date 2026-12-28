@extends('layouts.app')
@section('title', 'Sauvegarde')
@section('content')
<h1 class="text-xl font-bold mb-1">Sauvegarde, restauration et vidage</h1>
<p class="text-sm text-slate-600 mb-4">Réservé aux administrateurs. La sauvegarde est un fichier SQL lisible ; la restauration l'analyse ligne par ligne et refuse tout fichier qui n'a pas le format exact produit ici.</p>

<div class="bg-white rounded shadow p-4 mb-4">
    <h2 class="font-semibold mb-2">1. Sauvegarder la base</h2>
    <form method="GET" action="{{ route('backup.download') }}" class="flex flex-wrap items-center gap-3 text-sm">
        <input type="hidden" name="with_users" value="0">
        <label class="flex items-center gap-1"><input type="checkbox" name="with_users" value="1" checked> inclure les comptes utilisateurs (mots de passe chiffrés)</label>
        <button class="bg-slate-800 text-white rounded px-3 py-1">Télécharger le fichier .sql</button>
        <button type="submit" formmethod="POST" formaction="{{ route('backup.save') }}" name="_token" value="{{ csrf_token() }}" class="border rounded px-3 py-1 bg-white">Enregistrer une copie sur le serveur</button>
    </form>
    <p class="text-xs text-slate-500 mt-2">Contenu : catalogue des rubriques, scénarios, valeurs, TRE, journaux, fiches. Les fichiers téléchargés contiennent des données sensibles : conservez-les en lieu sûr.</p>
    @if($backups)
    <table class="w-full text-sm mt-3"><thead><tr class="text-left text-slate-500"><th>Fichier</th><th>Taille</th><th>Date</th><th></th></tr></thead>
        @foreach($backups as $b)
        <tr class="border-t"><td class="py-1 font-mono text-xs">{{ $b['name'] }}</td><td>{{ number_format($b['size'] / 1024, 0, ',', ' ') }} Ko</td><td>{{ \Carbon\Carbon::createFromTimestamp($b['date'])->format('d/m/Y H:i') }}</td>
        <td class="text-right whitespace-nowrap"><a class="text-blue-700 underline" href="{{ route('backup.file', $b['name']) }}">Télécharger</a>
            <form method="POST" action="{{ route('backup.file.destroy', $b['name']) }}" class="inline" onsubmit="return confirm('Supprimer cette sauvegarde du serveur ?')">@csrf @method('DELETE')<button class="text-red-700 underline ml-2">Supprimer</button></form></td></tr>
        @endforeach
    </table>
    @endif
</div>

<div class="bg-white rounded shadow p-4 mb-4">
    <h2 class="font-semibold mb-2">2. Restaurer depuis un fichier .sql</h2>
    <form method="POST" action="{{ route('backup.restore') }}" enctype="multipart/form-data" class="space-y-2 text-sm" onsubmit="return confirm('Remplacer TOUT le contenu actuel de la base par ce fichier ?')">@csrf
        <input type="file" name="file" accept=".sql" required>
        <div class="flex flex-wrap gap-3 items-end">
            <label>Votre mot de passe<input type="password" name="password" required class="block border rounded px-2 py-1"></label>
            <label>Tapez RESTAURER<input name="confirm" required autocomplete="off" class="block border rounded px-2 py-1" placeholder="RESTAURER"></label>
            <button class="bg-amber-600 text-white rounded px-3 py-1.5">Restaurer</button>
        </div>
    </form>
    <p class="text-xs text-slate-500 mt-2">Le fichier est contrôlé en entier avant toute modification ; la restauration est atomique (tout ou rien) ; l'état actuel est d'abord copié sur le serveur (<em>avant-restauration_…sql</em>). Si la sauvegarde contient les comptes, vous serez peut-être déconnecté. Pour de gros fichiers, augmentez <code>upload_max_filesize</code> et <code>post_max_size</code> dans php.ini.</p>
</div>

<div class="bg-white rounded shadow p-4 border border-red-200">
    <h2 class="font-semibold mb-2 text-red-700">3. Vider les données</h2>
    <p class="text-sm mb-2">Supprime <strong>tous les scénarios</strong> et leurs données (valeurs, TRE, calculs, imports Excel, fiches). Le catalogue des rubriques, les critères et les comptes utilisateurs sont conservés.</p>
    <form method="POST" action="{{ route('backup.purge') }}" class="space-y-2 text-sm" onsubmit="return confirm('Supprimer définitivement tous les scénarios et leurs données ?')">@csrf
        <label class="block"><input type="checkbox" name="with_audit" value="1"> supprimer aussi tout le journal d'audit</label>
        <div class="flex flex-wrap gap-3 items-end">
            <label>Votre mot de passe<input type="password" name="password" required class="block border rounded px-2 py-1"></label>
            <label>Tapez VIDER<input name="confirm" required autocomplete="off" class="block border rounded px-2 py-1" placeholder="VIDER"></label>
            <button class="bg-red-700 text-white rounded px-3 py-1.5">Vider les données</button>
        </div>
    </form>
    <p class="text-xs text-slate-500 mt-2">Une sauvegarde de l'état actuel est créée automatiquement sur le serveur avant le vidage (<em>avant-vidage_…sql</em>).</p>
</div>
@endsection
