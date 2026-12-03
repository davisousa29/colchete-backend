<?php

use App\Http\Controllers\Api\Auth\AuthController;
use App\Http\Controllers\Api\PerfilController;
use App\Http\Controllers\Api\Fazenda\FazendaController;
use App\Http\Controllers\Api\Consultor\ContratoController;
use App\Http\Controllers\Api\BuscaController;
use App\Http\Controllers\Api\Racao\ExigenciaController;
use App\Http\Controllers\Api\Racao\IngredienteController;
use App\Http\Controllers\Api\Racao\RacaoController;
use App\Http\Controllers\Api\Clima\ClimaController;
use App\Http\Controllers\Api\Projecao\ProjecaoVendaController;
use App\Http\Controllers\Api\Notificacao\NotificacaoController;
use App\Http\Controllers\Api\Auth\RecuperacaoSenhaController;
use App\Http\Controllers\Api\Auth\GoogleAuthController;
use App\Http\Controllers\Api\Auth\DoisFatoresController;
use App\Http\Controllers\Api\Subscription\SubscriptionController;
use App\Http\Controllers\Api\Subscription\CheckoutController;
use App\Http\Controllers\Api\Suporte\SuporteController;
use App\Http\Controllers\Api\Webhook\AsaasWebhookController;
use App\Http\Controllers\Api\Termo\TermoController;
use App\Http\Controllers\Api\Auth\CadastroController;
use App\Http\Controllers\Api\Conta\ContaController;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\Auth\SessaoController;
use App\Http\Controllers\Api\Conta\SessoesController;

// Limites de tentativas (throttle:<nome>): definidos no AppServiceProvider,
// cada um com o próprio contador

// ── Rotas públicas ────────────────────────────────────
Route::prefix('auth')->group(function () {
    Route::post('/register',           [CadastroController::class, 'iniciar'])->middleware('throttle:cadastro');
    Route::post('/register/confirmar', [CadastroController::class, 'confirmar'])->middleware('throttle:cadastro-confirmar');
    Route::post('/register/reenviar',  [CadastroController::class, 'reenviar'])->middleware('throttle:cadastro-reenviar');
    Route::post('/login',    [AuthController::class, 'login'])->middleware('throttle:login');
    Route::post('/refresh', [AuthController::class, 'refresh'])->middleware('throttle:refresh');
    Route::post('/sessoes/substituir', [SessaoController::class, 'substituir'])->middleware('throttle:login');

    // Recuperação de senha
    Route::post('/recuperar-senha', [RecuperacaoSenhaController::class, 'solicitar'])->middleware('throttle:recuperar-senha');
    Route::post('/redefinir-senha', [RecuperacaoSenhaController::class, 'redefinir'])->middleware('throttle:redefinir-senha');
});

// ── Webhooks (público — autenticado pelo token no header) ──────────────
Route::post('/webhooks/asaas', [AsaasWebhookController::class, 'handle']);

// ── Suporte ao usuário ──────────────
Route::get('/suporte', [SuporteController::class, 'contato'])->middleware('throttle:60,1');

// ── Termos vigentes (público — usado no modal do cadastro) ─────────────
Route::get('/termos', [TermoController::class, 'vigentes'])->middleware('throttle:termos');

// ── 2FA no login ─────────────────────
Route::prefix('2fa')->group(function () {
    Route::post('/login/enviar-email', [DoisFatoresController::class, 'enviarCodigoEmail'])->middleware('throttle:2fa-enviar-email');
    Route::post('/login/verificar',    [DoisFatoresController::class, 'verificarLogin'])->middleware('throttle:2fa-verificar');
});

// ── Rotas protegidas — token JWT ───────────────────────────
Route::middleware(['auth:api', 'sessao.ativa'])->group(function () {

    Route::prefix('auth')->group(function () {
        Route::get('/me',      [AuthController::class, 'me']);
        Route::post('/logout', [AuthController::class, 'logout']);
    });

    // Conta: fora dos bloqueios de termos e de assinatura (exigência das lojas)
    Route::delete('/conta', [ContaController::class, 'destroy'])->middleware('throttle:exclusao-conta');
    Route::put('/conta/senha', [ContaController::class, 'alterarSenha'])->middleware('throttle:alteracao-senha');    // Dispositivos conectados: disponível mesmo com a assinatura vencida (é segurança da conta)
    Route::get('/conta/sessoes',         [SessoesController::class, 'index']);
    Route::delete('/conta/sessoes/{id}', [SessoesController::class, 'destroy'])->whereUuid('id');

    Route::prefix('termos')->group(function () {
        Route::get('/pendentes', [TermoController::class, 'pendentes']);
        Route::post('/aceitar',  [TermoController::class, 'aceitar'])->middleware('throttle:termos-aceitar');
    });

    Route::middleware('termos.aceitos')->group(function () {

        Route::prefix('subscription')->group(function () {
            Route::get('/status', [SubscriptionController::class, 'status']);
            Route::get('/plans',          [CheckoutController::class, 'plans']);
            Route::post('/checkout',      [CheckoutController::class, 'store'])->middleware('throttle:checkout');
            Route::get('/checkout/{id}',  [CheckoutController::class, 'show'])->whereUuid('id');
        });

        Route::middleware('subscription.active')->group(function () {

            Route::prefix('perfil')->group(function () {
                Route::get('/',  [PerfilController::class, 'show']);
                Route::post('/', [PerfilController::class, 'save']);
            });

            Route::prefix('fazendas')->group(function () {
                Route::get('/',        [FazendaController::class, 'index']);
                Route::post('/',       [FazendaController::class, 'store']);
                Route::get('/{id}',    [FazendaController::class, 'show']);
                Route::put('/{id}',    [FazendaController::class, 'update']);
                Route::delete('/{id}', [FazendaController::class, 'destroy']);
            });

            Route::prefix('contratos')->group(function () {
                Route::get('/',                [ContratoController::class, 'index']);
                Route::post('/',               [ContratoController::class, 'store']);
                Route::get('/{id}',            [ContratoController::class, 'show']);
                Route::post('/{id}/responder', [ContratoController::class, 'responder']);
                Route::post('/{id}/encerrar',  [ContratoController::class, 'encerrar']);
            });

            Route::prefix('busca')->group(function () {
                Route::get('/fazendeiros',            [BuscaController::class, 'fazendeiros']);
                Route::get('/fazendeiros/{username}', [BuscaController::class, 'perfilFazendeiro']);
            });

            // ── Programa de Formulação de Ração ───────────────────────────────
            Route::prefix('racao')->group(function () {

                Route::post('/exigencias', [ExigenciaController::class, 'calcular']);
                Route::post('/calcular',   [RacaoController::class, 'calcular']);

                Route::get('/ingredientes',              [IngredienteController::class, 'index']);
                Route::post('/ingredientes',             [IngredienteController::class, 'store']);
                Route::get('/ingredientes/{id}',         [IngredienteController::class, 'show']);

                Route::get('/programas',                          [RacaoController::class, 'index']);
                Route::post('/programas',                         [RacaoController::class, 'store']);
                Route::get('/programas/{id}',                     [RacaoController::class, 'show']);
                Route::post('/programas/{id}/ingredientes',       [RacaoController::class, 'salvarIngredientes']);
                Route::post('/programas/{id}/encerrar',           [RacaoController::class, 'encerrar']);
                Route::get('/programas/{id}/pdf',                 [RacaoController::class, 'pdf']);
            });

            // ── Dados de referência — espécies, raças, categorias, sistemas ───
            Route::prefix('referencia')->group(function () {
                Route::get('/especies',    fn() => response()->json(['especies'  => \App\Models\Especie::where('ativo', true)->get()]));
                Route::get('/racas',       fn() => response()->json(['racas'     => \App\Models\Raca::where('ativo', true)->get()]));
                Route::get('/categorias',  fn() => response()->json(['categorias'=> \App\Models\CategoriaAnimal::where('ativo', true)->get()]));
                Route::get('/sistemas',    fn() => response()->json(['sistemas'  => \App\Models\SistemaProducao::where('ativo', true)->get()]));

                Route::get('/racas/{especie_id}',      fn($id) => response()->json(['racas'     => \App\Models\Raca::where('especie_id', $id)->where('ativo', true)->get()]));
                Route::get('/categorias/{especie_id}', fn($id) => response()->json(['categorias'=> \App\Models\CategoriaAnimal::where('especie_id', $id)->where('ativo', true)->get()]));
                Route::get('/sistemas/{especie_id}',   fn($id) => response()->json(['sistemas'  => \App\Models\SistemaProducao::where('especie_id', $id)->where('ativo', true)->get()]));
            });

            Route::prefix('clima')->group(function () {
                Route::get('/anual', [ClimaController::class, 'anual']);
            });

            Route::prefix('projecoes')->group(function () {
                Route::get('/',                [ProjecaoVendaController::class, 'index']);
                Route::post('/',               [ProjecaoVendaController::class, 'store']);
                Route::get('/{id}',            [ProjecaoVendaController::class, 'show']);
                Route::delete('/{id}',         [ProjecaoVendaController::class, 'destroy']);
                Route::get('/{id}/pdf',        [ProjecaoVendaController::class, 'pdf']);
                Route::patch('/{id}/contrato', [ProjecaoVendaController::class, 'vincularContrato']);
            });

            Route::prefix('notificacoes')->group(function () {
                Route::get('/',              [NotificacaoController::class, 'index']);
                Route::get('/ultimas',       [NotificacaoController::class, 'ultimas']);
                Route::get('/nao-lidas',     [NotificacaoController::class, 'contarNaoLidas']);
                Route::patch('/{id}/lida',   [NotificacaoController::class, 'marcarLida']);
                Route::patch('/todas/lidas', [NotificacaoController::class, 'marcarTodasLidas']);
            });

            Route::prefix('2fa')->middleware('throttle:2fa-configurar')->group(function () {
                Route::get('/status',     [DoisFatoresController::class, 'status']);
                Route::post('/gerar',     [DoisFatoresController::class, 'gerar']);
                Route::post('/confirmar', [DoisFatoresController::class, 'confirmar']);
                Route::post('/desativar', [DoisFatoresController::class, 'desativar']);
            });

        }); // fim do subscription.active

    }); // fim do termos.aceitos

}); // fim do auth:api
