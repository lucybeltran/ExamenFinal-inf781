<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * SecurityHeadersMiddleware — Inyección de cabeceras OWASP de endurecimiento (Hardening).
 *
 * Configura políticas de seguridad que previenen clickjacking, XSS, robo de datos
 * por referencia y restricciones de hardware del navegador (RS-06).
 */
class SecurityHeadersMiddleware
{
    /**
     * Handle an incoming request.
     *
     * @param  \Closure(\Illuminate\Http\Request): (\Symfony\Component\HttpFoundation\Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        // X-Frame-Options: Evita ataques de Clickjacking denegando iframes
        $response->headers->set('X-Frame-Options', 'DENY');

        // X-Content-Type-Options: Obliga al navegador a respetar los Content-Type enviados (anti-MIME-sniffing)
        $response->headers->set('X-Content-Type-Options', 'nosniff');

        // X-XSS-Protection: Habilita el bloqueo de scripts reflejados en navegadores antiguos
        $response->headers->set('X-XSS-Protection', '1; mode=block');

        // Referrer-Policy: Controla la información de referencia enviada en redirecciones
        $response->headers->set('Referrer-Policy', 'no-referrer-when-downgrade');

        // Content-Security-Policy (CSP): Limita el origen de recursos ejecutables
        // Siendo una API REST pura, restringimos a orígenes vacíos o propios
        $response->headers->set('Content-Security-Policy', "default-src 'none'; frame-ancestors 'none'; sandbox;");

        // Permissions-Policy: Desactiva características invasivas de hardware
        $response->headers->set('Permissions-Policy', 'geolocation=(), camera=(), microphone=(), payment=()');

        return $response;
    }
}
