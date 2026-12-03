<?php

namespace App\Http\Controllers\Api\Auth;

use App\Http\Controllers\Controller;
use App\Services\Auth\SessaoService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class SessaoController extends Controller
{
    /**
     * Login recusado pelo limite de dispositivos: com o ticket recebido,
     * encerra o aparelho escolhido e conclui o login neste.
     */
    public function substituir(Request $request, SessaoService $sessoes)
    {
        $validator = Validator::make($request->all(), [
            'ticket'    => 'required|string|size:64',
            'sessao_id' => 'required|uuid',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'message' => 'Dados inválidos.',
                'errors'  => $validator->errors(),
            ], 422);
        }

        $resultado = $sessoes->substituir($request->ticket, $request->sessao_id, $request);

        if (!$resultado) {
            return response()->json([
                'message' => 'O tempo para escolher o dispositivo acabou. Faça login novamente.',
                'code'    => 'ticket_invalido',
            ], 401);
        }

        [$user, $token] = $resultado;

        return response()->json([
            'message' => 'Login realizado com sucesso.',
            'user'    => $user,
            'token'   => $token,
        ]);
    }
}
