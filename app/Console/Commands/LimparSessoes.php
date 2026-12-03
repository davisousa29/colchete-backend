<?php

namespace App\Console\Commands;

use App\Models\Sessao;
use Illuminate\Console\Command;

class LimparSessoes extends Command
{
    protected $signature = 'sessoes:limpar';

    protected $description = 'Encerra sessões abandonadas e apaga o histórico de sessões antigas';

    /** Por quanto tempo o histórico de sessões encerradas é guardado (auditoria). */
    private const HISTORICO_DIAS = 90;

    public function handle(): int
    {
        // 1. Sem uso além da janela de renovação do token: não renovam mais, então encerra
        $expiradas = Sessao::whereNull('encerrada_em')
            ->where('ultimo_acesso_em', '<', now()->subMinutes((int) config('jwt.refresh_ttl')))
            ->update(['encerrada_em' => now(), 'motivo_encerramento' => 'expirada']);

        // 2. Histórico antigo: guarda IP e navegador, então não fica para sempre (LGPD)
        $apagadas = Sessao::whereNotNull('encerrada_em')
            ->where('encerrada_em', '<', now()->subDays(self::HISTORICO_DIAS))
            ->delete();

        $this->info("Sessões expiradas: {$expiradas} · Histórico apagado: {$apagadas}");

        return self::SUCCESS;
    }
}
