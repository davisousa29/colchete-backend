<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class Sessao extends Model
{
    use HasUuids;

    protected $table = 'sessoes';

    protected $fillable = [
        'user_id', 'plataforma', 'dispositivo', 'ip', 'user_agent', 'ultimo_acesso_em',
    ];

    protected $hidden = ['user_agent', 'ip'];

    protected function casts(): array
    {
        return [
            'ultimo_acesso_em' => 'datetime',
            'encerrada_em'     => 'datetime',
        ];
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Sessões que ainda valem: não encerradas e usadas dentro da janela de renovação
     * do token (config jwt.refresh_ttl, 14 dias). Depois disso o token não renova mais,
     * então a sessão não ocupa vaga no limite.
     */
    public function scopeAtivas(Builder $query): Builder
    {
        return $query
            ->whereNull('encerrada_em')
            ->where('ultimo_acesso_em', '>=', now()->subMinutes((int) config('jwt.refresh_ttl')));
    }

    public function encerrar(string $motivo): void
    {
        $this->forceFill([
            'encerrada_em'        => now(),
            'motivo_encerramento' => $motivo,
        ])->save();
    }
}
