<?php

use App\Http\Middleware\AuditAdminAction;
use App\Http\Middleware\CheckUserStatus;
use App\Http\Middleware\ContentSecurityPolicy;
use App\Http\Middleware\EnforceAdminSecurity;
use App\Http\Middleware\EnsureCandidateAccess;
use App\Http\Middleware\EnsureCandidatePremium;
use App\Http\Middleware\EnsureDatabaseExists;
use App\Http\Middleware\EnsureEntrepriseAccess;
use App\Http\Middleware\SetLocale;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Spatie\Permission\Exceptions\UnauthorizedException;
use Spatie\Permission\Middleware\PermissionMiddleware;
use Spatie\Permission\Middleware\RoleMiddleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withCommands()
    ->withMiddleware(function (Middleware $middleware): void {
        // Anti-empoisonnement par en-tête Host : en production, seul le
        // domaine déclaré dans APP_URL (et ses sous-domaines) est accepté,
        // pour que les liens de reset/vérification ne pointent jamais
        // vers un domaine étranger.
        $appHost = parse_url((string) env('APP_URL', ''), PHP_URL_HOST);
        if ($appHost && ! in_array($appHost, ['localhost', '127.0.0.1'], true)) {
            $middleware->trustHosts(at: [
                '^'.preg_quote($appHost).'$',
                '^.+\.'.preg_quote($appHost).'$',
            ]);
        }

        // Proxies de confiance (audit G14) : pilotés par TRUSTED_PROXIES
        // dans le .env du serveur, jamais codés en dur. Défaut (variable
        // absente ou vide) : AUCUN proxy de confiance — les en-têtes
        // X-Forwarded-* d'un client direct sont ignorés, donc l'IP vue
        // par le throttle et la liste IP admin ne peut pas être falsifiée.
        // À régler seulement si la topologie réelle met un proxy devant
        // l'app (à confirmer au déploiement VPS) : liste d'IP/CIDR du
        // proxy séparées par des virgules, ou REMOTE_ADDR si seul le
        // proxy peut joindre l'app. '*' (faire confiance à l'appelant
        // direct, quel qu'il soit) n'est accepté que s'il est écrit
        // explicitement dans le .env — réservé à la démo derrière
        // Tailscale Funnel, jamais en production publique.
        // En-têtes limités à FOR/PROTO/PORT : X-Forwarded-Host n'est
        // volontairement pas cru, pour ne pas rouvrir l'empoisonnement
        // par Host fermé par trustHosts ci-dessus (B7) ; les URL de
        // production partent de toute façon d'APP_URL (forceRootUrl).
        $trustedProxies = array_values(array_filter(array_map(
            'trim',
            explode(',', (string) env('TRUSTED_PROXIES', ''))
        )));
        if ($trustedProxies !== []) {
            $middleware->trustProxies(
                at: $trustedProxies === ['*'] ? '*' : $trustedProxies,
                headers: Request::HEADER_X_FORWARDED_FOR
                    | Request::HEADER_X_FORWARDED_PROTO
                    | Request::HEADER_X_FORWARDED_PORT,
            );
        }

        // Le webhook Stripe arrive sans jeton CSRF : sa signature fait foi.
        $middleware->validateCsrfTokens(except: ['stripe/webhook']);
        // Extend Laravel's default web group instead of replacing it. The
        // defaults provide encrypted cookies, CSRF protection and bindings.
        $middleware->web(append: [
            EnsureDatabaseExists::class,
            ContentSecurityPolicy::class,
            SetLocale::class,
        ]);

        $middleware->alias([
            'role' => RoleMiddleware::class,
            'permission' => PermissionMiddleware::class,
            'user.status' => CheckUserStatus::class,
            'entreprise.access' => EnsureEntrepriseAccess::class,
            'candidate.access' => EnsureCandidateAccess::class,
            'candidate.premium' => EnsureCandidatePremium::class,
            'admin.security' => EnforceAdminSecurity::class,
            'admin.audit' => AuditAdminAction::class,
            'throttle' => ThrottleRequests::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Log des tentatives d'accès non autorisé
        $exceptions->reportable(function (UnauthorizedException $e) {
            Log::warning('Permission denied', [
                'user_id' => auth()->id(),
                'route' => request()->path(),
                'method' => request()->method(),
            ]);
        });

        // Réponses JSON pour les erreurs d'autorisation
        $exceptions->renderable(function (AuthorizationException $e, Request $request) {
            if ($request->expectsJson()) {
                return response()->json(['message' => 'Non autorisé'], 403);
            }
        });

        // Ne pas exposer les détails d'erreur en production
        $exceptions->renderable(function (Throwable $e, Request $request) {
            if (app()->isProduction() && ! $request->expectsJson()) {
                Log::error($e->getMessage(), [
                    'exception' => get_class($e),
                    'route' => $request->path(),
                    'user_id' => auth()->id(),
                ]);
            }
        });
    })->create();
