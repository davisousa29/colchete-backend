<?php

namespace App\Exceptions;

use Exception;
use Illuminate\Http\JsonResponse;

/**
 * Login recusado porque a conta já está aberta no número máximo de aparelhos.
 * Leva o ticket (para escolher qual desconectar sem repetir senha/2FA) e a lista de aparelhos.
 */
class LimiteDispositivosAtingido extends Exception
{
    public function __construct(
        public readonly string $ticket,
        public readonly array $sessoes,
        public readonly int $limite,
    ) {
        parent::__construct('Limite de dispositivos conectados atingido.');
    }

    /** O Laravel chama este método sozinho para montar a resposta. */
    public function render(): JsonResponse
    {
        return response()->json([
            'message'  => "Sua conta já está conectada em {$this->limite} dispositivos. Escolha um para desconectar e continuar.",
            'code'     => 'limite_dispositivos',
            'ticket'   => $this->ticket,
            'sessoes'  => $this->sessoes,
        ], 409);
    }
}
