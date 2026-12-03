<?php

namespace App\Services\Auth;

use App\Exceptions\LimiteDispositivosAtingido;
use App\Models\Configuracao;
use App\Models\Sessao;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Único lugar que emite token de login: aplica o limite de dispositivos.
 * Login, verificação 2FA, confirmação de cadastro e login social passam por aqui.
 */
class SessaoService
{
    private const PLATAFORMAS = ['ios', 'android', 'web'];
    private const TICKET_MINUTOS = 5;

    /**
     * Abre uma sessão e devolve o token JWT (com o "sid").
     * @throws LimiteDispositivosAtingido quando a conta já está no limite
     */
    public function abrir(User $user, Request $request): string
    {
        $sessao = DB::transaction(function () use ($user, $request) {
            // Trava o usuário durante a conferência: dois logins ao mesmo tempo
            // não conseguem passar os dois pela última vaga
            User::whereKey($user->id)->lockForUpdate()->first();

            $ativas = $user->sessoes()->ativas()->orderByDesc('ultimo_acesso_em')->get();

            if ($ativas->count() >= $this->limite()) {
                throw new LimiteDispositivosAtingido(
                    ticket:  $this->criarTicket($user),
                    sessoes: $ativas->map(fn (Sessao $s) => $this->resumo($s))->all(),
                    limite:  $this->limite(),
                );
            }

            return $user->sessoes()->create([
                ...$this->identificar($request),
                'ultimo_acesso_em' => now(),
            ]);
        });

        return auth()->claims(['sid' => $sessao->id])->login($user);
    }

    /**
     * Com o ticket do login recusado: encerra o aparelho escolhido e abre a nova sessão.
     * Devolve [usuário, token] ou null se o ticket for inválido/expirado.
     */
    public function substituir(string $ticket, string $sessaoId, Request $request): ?array
    {
        // pull = lê e apaga: o ticket só pode ser usado uma vez
        $userId = Cache::pull($this->chaveTicket($ticket));
        $user   = $userId ? User::find($userId) : null;

        if (!$user || !$user->active) {
            return null;
        }

        $user->sessoes()->ativas()->whereKey($sessaoId)->first()?->encerrar('substituida');

        return [$user, $this->abrir($user, $request)];
    }

    /** A sessão do token ainda vale para este usuário? Devolve a sessão ou null. */
    public function validar(User $user, ?string $sid): ?Sessao
    {
        if (!$sid) {
            return null; // token antigo, de antes do limite de dispositivos
        }

        return $user->sessoes()->ativas()->whereKey($sid)->first();
    }

    /** Anota o último acesso, no máximo a cada 5 minutos (evita uma escrita no banco por requisição). */
    public function registrarAcesso(Sessao $sessao): void
    {
        if ($sessao->ultimo_acesso_em->lt(now()->subMinutes(5))) {
            $sessao->forceFill(['ultimo_acesso_em' => now()])->save();
        }
    }

    /** Encerra a sessão do token atual (usado no logout). */
    public function encerrarAtual(string $motivo): void
    {
        $user = auth()->user();
        $sid  = auth()->payload()->get('sid');

        if ($user && $sid) {
            $user->sessoes()->whereKey($sid)->first()?->encerrar($motivo);
        }
    }

    /** Dados de exibição de uma sessão (vai para o app/site). */
    public function resumo(Sessao $sessao): array
    {
        return [
            'id'               => $sessao->id,
            'plataforma'       => $sessao->plataforma,
            'dispositivo'      => $sessao->dispositivo,
            'ultimo_acesso_em' => $sessao->ultimo_acesso_em->toIso8601String(),
        ];
    }

    /** Id da sessão do token atual (ou null). */
    public function idAtual(): ?string
    {
        return auth()->payload()->get('sid');
    }

    /**
     * Encerra todas as sessões ativas do usuário, menos a $exceto (se informada).
     * Usado ao trocar ou redefinir a senha.
     */
    public function encerrarTodas(User $user, string $motivo, ?string $exceto = null): int
    {
        return $user->sessoes()
            ->whereNull('encerrada_em')
            ->when($exceto, fn ($q) => $q->whereKeyNot($exceto))
            ->update([
                'encerrada_em'        => now(),
                'motivo_encerramento' => $motivo,
            ]);
    }

    private function limite(): int
    {
        return max(1, (int) (Configuracao::valor('limite_dispositivos') ?? 2));
    }

    private function criarTicket(User $user): string
    {
        $ticket = Str::random(64);
        Cache::put($this->chaveTicket($ticket), $user->id, now()->addMinutes(self::TICKET_MINUTOS));

        return $ticket;
    }

    private function chaveTicket(string $ticket): string
    {
        return 'login-pendente:' . hash('sha256', $ticket);
    }

    /** Plataforma e nome do aparelho, enviados pelo app/site nos cabeçalhos. */
    private function identificar(Request $request): array
    {
        $plataforma = strtolower((string) $request->header('X-Plataforma'));

        return [
            'plataforma'  => in_array($plataforma, self::PLATAFORMAS, true) ? $plataforma : 'web',
            // O app/site envia o nome codificado (encodeURIComponent); aqui volta ao texto normal
            'dispositivo' => Str::limit(strip_tags(rawurldecode((string) $request->header('X-Dispositivo'))), 100, '') ?: null,
            'ip'          => $request->ip(),
            'user_agent'  => $request->userAgent(),
        ];
    }
}
