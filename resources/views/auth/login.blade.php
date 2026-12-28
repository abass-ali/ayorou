<!doctype html>
<html lang="fr">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Connexion — AYOROU</title>
<script src="https://cdn.tailwindcss.com"></script></head>
<body class="bg-slate-100 min-h-screen flex items-center justify-center">
<form method="POST" action="{{ route('login') }}" class="bg-white shadow rounded p-6 w-full max-w-sm space-y-4">
    @csrf
    <h1 class="text-xl font-bold">AYOROU</h1>
    <p class="text-sm text-slate-500">Plateforme de cadrage macroéconomique et budgétaire</p>
    @if($errors->any())<div class="text-sm text-red-700 bg-red-50 rounded p-2">{{ $errors->first() }}</div>@endif
    <label class="block text-sm">Courriel<input name="email" type="email" value="{{ old('email') }}" required autofocus class="mt-1 w-full border rounded px-2 py-1"></label>
    <label class="block text-sm">Mot de passe<input name="password" type="password" required class="mt-1 w-full border rounded px-2 py-1"></label>
    <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="remember" value="1"> Rester connecté</label>
    <button class="w-full bg-slate-800 text-white rounded py-2">Se connecter</button>
</form>
</body></html>
