<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\AuditService;
use App\Services\Backup\BackupService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;

/** Administration : sauvegarde SQL, restauration et vidage des données (réservé aux administrateurs, mot de passe redemandé). */
class BackupController extends Controller
{
    public function index(BackupService $backup)
    {
        return view('admin.backup', ['backups' => $backup->listServer()]);
    }

    public function download(Request $request, BackupService $backup)
    {
        set_time_limit(0);
        $withUsers = $request->boolean('with_users', true);
        $name = 'AYOROU_sauvegarde_' . now()->format('Ymd_His') . '.sql';
        AuditService::log('backup_download', null, $request->user()->id, null, null, null, null, ['with_users' => $withUsers]);
        return response()->streamDownload(function () use ($backup, $withUsers) {
            $out = fopen('php://output', 'wb');
            $backup->dump($out, $withUsers);
            fclose($out);
        }, $name, ['Content-Type' => 'application/sql; charset=UTF-8']);
    }

    public function save(Request $request, BackupService $backup)
    {
        set_time_limit(0);
        $name = $backup->saveToServer('sauvegarde', $request->boolean('with_users', true));
        AuditService::log('backup_save', null, $request->user()->id, null, null, null, null, ['file' => $name]);
        return back()->with('ok', "Sauvegarde enregistrée sur le serveur : $name");
    }

    public function file(string $name, BackupService $backup)
    {
        try {
            return response()->download($backup->serverPath($name), $name);
        } catch (\InvalidArgumentException $e) {
            abort(404);
        }
    }

    public function destroyFile(Request $request, string $name, BackupService $backup)
    {
        try {
            Storage::delete('backups/' . basename($backup->serverPath($name)));
        } catch (\InvalidArgumentException $e) {
            abort(404);
        }
        AuditService::log('backup_delete', null, $request->user()->id, null, null, null, null, ['file' => $name]);
        return back()->with('ok', 'Sauvegarde supprimée du serveur.');
    }

    public function restore(Request $request, BackupService $backup)
    {
        set_time_limit(0);
        $request->validate([
            'file' => 'required|file|max:' . (config('ayorou.backup_max_mb') * 1024),
            'password' => 'required',
            'confirm' => 'required|in:RESTAURER',
        ], ['confirm.in' => 'Tapez RESTAURER en majuscules pour confirmer.']);
        if (!Hash::check($request->input('password'), $request->user()->password)) {
            return back()->withErrors(['password' => 'Mot de passe incorrect.']);
        }
        $file = $request->file('file');
        if (strtolower($file->getClientOriginalExtension()) !== 'sql') {
            return back()->withErrors(['file' => 'Choisissez un fichier .sql produit par la sauvegarde AYOROU.']);
        }
        try {
            $info = $backup->inspect($file->getRealPath());     // contrôle complet avant toute modification
        } catch (\InvalidArgumentException $e) {
            return back()->withErrors(['file' => $e->getMessage()]);
        }
        $safety = $backup->saveToServer('avant-restauration');   // filet de sécurité : état actuel conservé
        try {
            $backup->restore($file->getRealPath(), $info);
        } catch (\Throwable $e) {
            report($e);
            return back()->withErrors(['file' => 'La restauration a échoué et a été annulée (base inchangée) : ' . $e->getMessage()]);
        }
        $total = array_sum($info['counts']);
        if (!User::whereKey($request->user()->id)->exists()) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();
            return redirect()->route('login')->withErrors(['email' => "Base restaurée ($total lignes). Reconnectez-vous avec un compte de la sauvegarde."]);
        }
        AuditService::log('restore', null, $request->user()->id, null, null, null, null, ['file' => $file->getClientOriginalName(), 'rows' => $total, 'safety' => $safety]);
        return back()->with('ok', "Base restaurée ($total lignes, sauvegarde du {$info['created']}). L'état précédent a été conservé dans $safety.");
    }

    public function purge(Request $request, BackupService $backup)
    {
        set_time_limit(0);
        $request->validate(['password' => 'required', 'confirm' => 'required|in:VIDER'], ['confirm.in' => 'Tapez VIDER en majuscules pour confirmer.']);
        if (!Hash::check($request->input('password'), $request->user()->password)) {
            return back()->withErrors(['password' => 'Mot de passe incorrect.']);
        }
        $safety = $backup->saveToServer('avant-vidage');
        $counts = $backup->purge($request->boolean('with_audit'));
        AuditService::log('purge', null, $request->user()->id, null, null, null, null, ['deleted' => $counts, 'safety' => $safety]);
        return back()->with('ok', "Données vidées ({$counts['series_values']} valeurs, {$counts['scenarios']} scénario(s)). Une sauvegarde de l'état précédent a été conservée : $safety. Créez maintenant un scénario vide dans « Scénarios ».");
    }
}
