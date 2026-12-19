<?php

namespace Tests\Feature;

use App\Http\Middleware\ContentSecurityPolicy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Tests\TestCase;

/**
 * Lot sécurité G13/G14/G15 (audit du 18 décembre 2026) :
 * en-têtes (HSTS, Permissions-Policy, CSP non doublée), trustProxies
 * piloté par l'environnement, défauts de configuration sûrs.
 */
class SecurityLotHeadersTest extends TestCase
{
    use RefreshDatabase;

    public function test_permissions_policy_and_single_csp_are_sent(): void
    {
        $response = $this->get('/');

        $response->assertOk();

        $permissions = (string) $response->headers->get('Permissions-Policy');
        $this->assertStringContainsString('camera=()', $permissions);
        $this->assertStringContainsString('microphone=()', $permissions);
        $this->assertStringContainsString('geolocation=()', $permissions);
        $this->assertStringContainsString('payment=()', $permissions);

        // Une seule CSP, celle du middleware : pas de doublon .htaccess,
        // pas de CDN inutilisé, directives resserrées présentes.
        $this->assertCount(1, $response->headers->all()['content-security-policy'] ?? []);
        $csp = (string) $response->headers->get('Content-Security-Policy');
        $this->assertStringContainsString("default-src 'self'", $csp);
        $this->assertStringContainsString("frame-ancestors 'self'", $csp);
        $this->assertStringContainsString("base-uri 'self'", $csp);
        $this->assertStringContainsString("form-action 'self'", $csp);
        $this->assertStringNotContainsString('jsdelivr', $csp);

        // Hors production/HTTPS : pas de HSTS.
        $this->assertNull($response->headers->get('Strict-Transport-Security'));
    }

    public function test_htaccess_does_not_duplicate_the_csp(): void
    {
        $htaccess = file_get_contents(public_path('.htaccess'));

        $this->assertStringNotContainsString('Header set Content-Security-Policy', $htaccess);
    }

    public function test_hsts_only_in_production_over_https(): void
    {
        $middleware = new ContentSecurityPolicy;
        $next = fn () => new Response('ok');

        try {
            app()->detectEnvironment(fn () => 'production');

            $https = $middleware->handle(Request::create('https://localhost/'), $next);
            $hsts = (string) $https->headers->get('Strict-Transport-Security');
            $this->assertStringContainsString('max-age=31536000', $hsts);
            $this->assertStringNotContainsString('preload', $hsts);

            $http = $middleware->handle(Request::create('http://localhost/'), $next);
            $this->assertNull($http->headers->get('Strict-Transport-Security'));

            app()->detectEnvironment(fn () => 'testing');

            $testing = $middleware->handle(Request::create('https://localhost/'), $next);
            $this->assertNull($testing->headers->get('Strict-Transport-Security'));
        } finally {
            app()->detectEnvironment(fn () => 'testing');
        }
    }

    public function test_production_config_defaults_are_safe_without_env_overrides(): void
    {
        $this->withEnv([
            'APP_ENV' => 'production',
            'APP_URL' => 'https://example.test',
            'SESSION_SECURE_COOKIE' => null,
            'SESSION_ENCRYPT' => null,
            'LOG_LEVEL' => null,
            'LOG_STACK' => null,
        ], function () {
            $session = require config_path('session.php');
            $this->assertTrue($session['secure'], 'Cookie de session secure par défaut en production');
            $this->assertTrue($session['encrypt'], 'Sessions chiffrées par défaut');

            $logging = require config_path('logging.php');
            $this->assertSame(['daily'], $logging['channels']['stack']['channels'], 'Rotation quotidienne par défaut en production');
            $this->assertSame('warning', $logging['channels']['daily']['level'], 'LOG_LEVEL warning par défaut en production');
            $this->assertSame('warning', $logging['channels']['single']['level']);
        });
    }

    public function test_local_http_defaults_do_not_break_development(): void
    {
        $this->withEnv([
            'APP_ENV' => 'local',
            'APP_URL' => 'http://localhost',
            'SESSION_SECURE_COOKIE' => null,
            'SESSION_ENCRYPT' => null,
            'LOG_LEVEL' => null,
            'LOG_STACK' => null,
        ], function () {
            $session = require config_path('session.php');
            $this->assertFalse($session['secure'], 'Pas de cookie secure forcé en local HTTP');
            $this->assertTrue($session['encrypt']);

            $logging = require config_path('logging.php');
            $this->assertSame(['single'], $logging['channels']['stack']['channels']);
            $this->assertSame('debug', $logging['channels']['single']['level']);
        });
    }

    public function test_explicit_env_values_still_win_over_safe_defaults(): void
    {
        $this->withEnv([
            'APP_ENV' => 'production',
            'APP_URL' => 'https://example.test',
            'SESSION_SECURE_COOKIE' => 'false',
            'LOG_LEVEL' => 'error',
            'LOG_STACK' => 'single',
        ], function () {
            $session = require config_path('session.php');
            $this->assertFalse($session['secure']);

            $logging = require config_path('logging.php');
            $this->assertSame('error', $logging['channels']['single']['level']);
            $this->assertSame(['single'], $logging['channels']['stack']['channels']);
        });
    }

    public function test_trusted_proxies_default_to_none_and_are_documented(): void
    {
        $bootstrap = file_get_contents(base_path('bootstrap/app.php'));
        $this->assertStringContainsString("env('TRUSTED_PROXIES'", $bootstrap);
        $this->assertStringNotContainsString("trustProxies(at: '*'", $bootstrap);
        // X-Forwarded-Host n'est pas cru (préserve trustHosts, B7).
        $this->assertStringNotContainsString('HEADER_X_FORWARDED_HOST', $bootstrap);

        foreach (['.env.example', '.env.production.example'] as $example) {
            $contents = file_get_contents(base_path($example));
            $this->assertMatchesRegularExpression('/^TRUSTED_PROXIES=$/m', $contents, "{$example} : aucun proxy de confiance par défaut");
            $this->assertStringNotContainsString('TRUSTED_PROXIES=*', $contents);
        }
    }

    public function test_production_example_never_logs_mail_in_clear(): void
    {
        $contents = file_get_contents(base_path('.env.production.example'));

        $this->assertMatchesRegularExpression('/^MAIL_MAILER=smtp$/m', $contents);
        $this->assertDoesNotMatchRegularExpression('/^MAIL_MAILER=log$/m', $contents);
        $this->assertMatchesRegularExpression('/^LOG_STACK=daily$/m', $contents);
        $this->assertMatchesRegularExpression('/^LOG_LEVEL=warning$/m', $contents);
        $this->assertMatchesRegularExpression('/^SESSION_SECURE_COOKIE=true$/m', $contents);
        $this->assertMatchesRegularExpression('/^SESSION_ENCRYPT=true$/m', $contents);
    }

    /**
     * Exécute $callback avec les variables d'environnement données
     * (null = variable absente), puis restaure l'état initial.
     *
     * @param  array<string, string|null>  $vars
     */
    private function withEnv(array $vars, callable $callback): void
    {
        $saved = [];
        foreach ($vars as $key => $value) {
            $saved[$key] = [
                'server' => $_SERVER[$key] ?? null,
                'env' => $_ENV[$key] ?? null,
                'putenv' => getenv($key),
            ];
            if ($value === null) {
                unset($_SERVER[$key], $_ENV[$key]);
                putenv($key);
            } else {
                $_SERVER[$key] = $value;
                $_ENV[$key] = $value;
                putenv("{$key}={$value}");
            }
        }

        try {
            $callback();
        } finally {
            foreach ($saved as $key => $original) {
                if ($original['server'] === null) {
                    unset($_SERVER[$key]);
                } else {
                    $_SERVER[$key] = $original['server'];
                }
                if ($original['env'] === null) {
                    unset($_ENV[$key]);
                } else {
                    $_ENV[$key] = $original['env'];
                }
                if ($original['putenv'] === false) {
                    putenv($key);
                } else {
                    putenv("{$key}={$original['putenv']}");
                }
            }
        }
    }
}
