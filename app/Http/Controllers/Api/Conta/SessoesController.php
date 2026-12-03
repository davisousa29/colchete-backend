<?php

namespace App\Http\Controllers\Api\Conta;

use App\Http\Controllers\Controller;
use App\Models\Sessao;
use App\Services\Auth\SessaoService;

/** Tela "Dispositivos conectados": lista e desconecta aparelhos da conta. */
class SessoesController extends Controller
{
    public function index(SessaoService $sessoes)
    {
        $atual = $sessoes->idAtual();

        $lista = auth()->user()->sessoes()->ativas()
            ->orderByDesc('ultimo_acesso_em')
            ->get()
            ->map(fn (Sessao $s) => [
                ...$sessoes->resumo($s),
                'atual'     => $s->id === $atual,
                'criada_em' => $s->created_at->toIso8601String(),
            ]);

        return response()->json(['sessoes' => $lista]);
    }

    public function destroy(string $id, SessaoService $sessoes)
    {
        if ($id === $sessoes->idAtual()) {
            return response()->json([
                'message' => 'Para desconectar este dispositivo, use a opção Sair.',
            ], 422);
        }

        // Só encontra sessões DESTE usuário: ninguém desconecta aparelho de outra conta
        $sessao = auth()->user()->sessoes()->ativas()->whereKey($id)->firstOrFail();
        $sessao->encerrar('desconectada');

        return response()->json(['message' => 'Dispositivo desconectado.']);
    }
}
