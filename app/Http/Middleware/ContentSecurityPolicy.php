<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class ContentSecurityPolicy
{
    /**
     * Handle an incoming request.
     *
     * @param  \Closure(\Illuminate\Http\Request): (\Symfony\Component\HttpFoundation\Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        /** @var Response $response */
        $response = $next($request);

        // Autorise le serveur Vite uniquement en développement local.
        $viteSources = app()->isLocal()
            ? ' http://127.0.0.1:5173 http://localhost:5173'
            : '';

        $viteConnections = app()->isLocal()
            ? $viteSources.' ws://127.0.0.1:5173 ws://localhost:5173'
            : '';

        // Politique CSP — c'est la SEULE source de cet en-tête (ne pas la
        // doubler dans public/.htaccess : mod_headers écraserait celle-ci
        // par une politique plus faible).
        //
        // 'unsafe-inline' et 'unsafe-eval' sont conservés sciemment, faute
        // de pouvoir les retirer sans casser l'interface (audit G13,
        // 18 déc. 2026) :
        // - 'unsafe-inline' (script) : 26 blocs <script> inline et 59
        //   attributs onclick= dans resources/views (modale de candidature,
        //   navigation, CV, admin…). Les retirer exige de déplacer ce JS
        //   dans des fichiers ou d'adopter des nonces/hachages partout.
        // - 'unsafe-eval' : Alpine.js (build standard, resources/js/app.js)
        //   évalue les expressions x-data/x-on (24 usages) via le
        //   constructeur Function. Le retirer exige le build
        //   @alpinejs/csp et la réécriture des expressions inline.
        // - 'unsafe-inline' (style) : 32 blocs <style> et ~101 attributs
        //   style= dans les vues Blade.
        // Resserré là où c'est prouvable sans risque : aucun CDN script/
        // style n'est chargé par les vues (jsdelivr retiré), aucun
        // formulaire ne poste vers l'extérieur (form-action 'self'),
        // aucune balise <base> (base-uri 'self'), frame-ancestors aligné
        // sur X-Frame-Options.
        $csp = implode('; ', [
            "default-src 'self'",
            "script-src 'self' 'unsafe-inline' 'unsafe-eval'".$viteSources,
            "style-src 'self' 'unsafe-inline' https://fonts.googleapis.com".$viteSources,
            "font-src 'self' https://fonts.gstatic.com",
            "img-src 'self' data: blob:",
            "connect-src 'self'".$viteConnections,
            "frame-src 'self'",
            "frame-ancestors 'self'",
            "base-uri 'self'",
            "form-action 'self'",
            "object-src 'none'",
        ]);

        $response->headers->set('Content-Security-Policy', $csp);
        $response->headers->set('X-Frame-Options', 'SAMEORIGIN');
        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');

        // Aucune de ces capacités n'est utilisée par l'application
        // (pas de caméra/micro/géolocalisation ; le paiement Stripe se
        // fait par redirection vers le Checkout hébergé, pas via l'API
        // Payment Request de notre origine). Le presse-papiers n'est pas
        // restreint : « copier la lettre » l'utilise (detail-candidature).
        $response->headers->set('Permissions-Policy', implode(', ', [
            'accelerometer=()',
            'camera=()',
            'geolocation=()',
            'gyroscope=()',
            'magnetometer=()',
            'microphone=()',
            'payment=()',
            'usb=()',
            'interest-cohort=()',
        ]));

        // HSTS uniquement en production sur une requête HTTPS : posé en
        // local/HTTP, il bloquerait l'accès de développement, et hors
        // HTTPS les navigateurs l'ignorent de toute façon. Sans
        // includeSubDomains ni preload tant que l'inventaire des
        // sous-domaines du domaine de production n'est pas confirmé
        // (à confirmer au déploiement VPS). Derrière un proxy TLS, la
        // détection HTTPS dépend de TRUSTED_PROXIES (voir bootstrap/app.php).
        if (app()->isProduction() && $request->isSecure()) {
            $response->headers->set('Strict-Transport-Security', 'max-age=31536000');
        }

        return $response;
    }
}
