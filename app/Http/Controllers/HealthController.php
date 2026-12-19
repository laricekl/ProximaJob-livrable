<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class HealthController extends Controller
{
    /**
     * Vérifie l'état de santé de l'application.
     */
    public function check(): JsonResponse
    {
        $checks = [
            'database' => $this->checkDatabase(),
            'cache' => $this->checkCache(),
        ];

        $allPassed = !in_array(false, array_column($checks, 'ok'), true);
        $status = $allPassed ? 200 : 503;

        // Détail DB/cache réservé aux utilisateurs authentifiés (ou en
        // local) : en public, seul le statut global est exposé. La sonde
        // de vivacité publique reste /up (bootstrap/app.php).
        $payload = [
            'status' => $allPassed ? 'healthy' : 'degraded',
            'timestamp' => now()->toIso8601String(),
        ];

        if (app()->environment('local') || auth()->check()) {
            $payload['checks'] = $checks;
        }

        return response()->json($payload, $status);
    }

    private function checkDatabase(): array
    {
        try {
            DB::connection()->getPdo();
            return ['ok' => true, 'message' => 'Connecté'];
        } catch (\Exception $e) {
            report($e);
            return ['ok' => false, 'message' => 'Indisponible'];
        }
    }

    private function checkCache(): array
    {
        try {
            $key = 'health_check_' . time();
            Cache::put($key, true, 10);
            $value = Cache::get($key);
            Cache::forget($key);
            return ['ok' => $value === true, 'message' => $value === true ? 'Fonctionnel' : 'Échec lecture/écriture'];
        } catch (\Exception $e) {
            report($e);
            return ['ok' => false, 'message' => 'Indisponible'];
        }
    }
}
