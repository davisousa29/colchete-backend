<?php

namespace App\Http\Middleware;

use App\Services\Auth\SessaoService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Recusa tokens cuja sessão foi encerrada (desconectada em outro aparelho,
 * substituída, logout) ou que não têm sessão (emitidos antes do limite de dispositivos).
 */
class EnsureSessaoAtiva
{
    public function __construct(private SessaoService $sessoes) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user   = $request->user();
        $sessao = $user ? $this->sessoes->validar($user, auth()->payload()->get('sid')) : null;

        if (!$sessao) {
            auth()->invalidate(); // põe o token na lista negra: não renova mais

            return response()->json([
                'message' => 'Sua sessão foi encerrada. Entre novamente.',
                'code'    => 'sessao_encerrada',
            ], 401);
        }

        $this->sessoes->registrarAcesso($sessao);

        return $next($request);
    }
}
