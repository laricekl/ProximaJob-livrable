<?php

namespace App\Http\Middleware;

use App\Services\AdminAuditService;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

class AuditAdminAction
{
    /**
     * GET sensibles tracés en plus des écritures (G16) : consultation de
     * fiches personnelles et téléchargement de documents candidats.
     * Les GET ordinaires (listes, tableaux de bord) ne sont pas journalisés
     * pour ne pas noyer le journal.
     */
    private const SENSITIVE_GET_ROUTE_PATTERNS = [
        'admin.candidatures.show',
        'admin.candidatures.document',
        'admin.candidatures.other-document',
        'admin.users.show',
        '*.export*',
        '*.download*',
    ];

    public function __construct(private readonly AdminAuditService $audit) {}

    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);
        $user = $request->user();

        if (! $user?->hasAnyRole(['admin', 'Marketing']) || $response->getStatusCode() >= 400) {
            return $response;
        }

        $isWrite = ! in_array($request->method(), ['GET', 'HEAD', 'OPTIONS'], true);
        $routeName = $request->route()?->getName() ?: $request->path();
        $isSensitiveRead = $request->isMethod('GET')
            && Str::is(self::SENSITIVE_GET_ROUTE_PATTERNS, $routeName);

        if ($isWrite || $isSensitiveRead) {
            $this->audit->record(
                'admin.request.'.strtolower($request->method()),
                null,
                ($isSensitiveRead && ! $isWrite
                    ? 'Consultation administrative sensible : '
                    : 'Action administrative exécutée : ').$routeName.'.',
                ['route' => $routeName, 'method' => $request->method()]
            );
        }

        return $response;
    }
}
