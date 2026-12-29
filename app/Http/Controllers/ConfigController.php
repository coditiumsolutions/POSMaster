<?php

namespace App\Http\Controllers;

use App\Models\ConfigEntry;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ConfigController extends Controller
{
    public function __construct()
    {
        $this->middleware('auth');
        $this->middleware(function ($request, $next) {
            $user = auth()->user();
            if (!$user || !$user->isAdmin()) {
                abort(403, 'Only administrators can manage Config.');
            }

            return $next($request);
        });
    }

    public function index()
    {
        ConfigEntry::ensureReady();

        $rows = DB::table(ConfigEntry::tableName())
            ->orderBy('id')
            ->get();

        return view('config.index', compact('rows'));
    }

    public function store(Request $request)
    {
        ConfigEntry::ensureReady();

        $validated = $request->validate([
            'configkey' => 'required|string|max:100',
            'configvalue' => 'nullable|string|max:2000',
        ]);

        $key = strtolower(trim($validated['configkey']));
        $value = trim((string) ($validated['configvalue'] ?? ''));

        DB::table(ConfigEntry::tableName())->updateOrInsert(
            ['configkey' => $key],
            ['configvalue' => $value]
        );

        return redirect()->route('config.index')->with('success', 'Config saved.');
    }

    public function destroy(string $configkey)
    {
        ConfigEntry::ensureReady();

        DB::table(ConfigEntry::tableName())
            ->where('configkey', $configkey)
            ->delete();

        return redirect()->route('config.index')->with('success', 'Config deleted.');
    }
}
