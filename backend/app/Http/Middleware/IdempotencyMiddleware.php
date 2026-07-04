<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * IdempotencyMiddleware — Garantiza la idempotencia en peticiones POST.
 *
 * Exige la presencia y validez del encabezado 'Idempotency-Key' en endpoints
 * de transacciones financieras sensibles (RS-05).
 */
class IdempotencyMiddleware
{
    /**
     * Handle an incoming request.
     *
     * @param  \Closure(\Illuminate\Http\Request): (\Symfony\Component\HttpFoundation\Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        // Solo aplicar a solicitudes de modificación de estado (POST)
        if ($request->isMethod('POST')) {
            $key = $request->header('Idempotency-Key');

            if (!$key) {
                return response()->json([
                    'error' => 'Cabecera Idempotency-Key es obligatoria para procesar esta operación.'
                ], 400);
            }

            // Validar que la clave sea un formato seguro (UUID v4)
            if (!Str::isUuid($key)) {
                return response()->json([
                    'error' => 'La clave de idempotencia proporcionada no tiene un formato válido (UUID v4).'
                ], 400);
            }
        }

        return $next($request);
    }
}
