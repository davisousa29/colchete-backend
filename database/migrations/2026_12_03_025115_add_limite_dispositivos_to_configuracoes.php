<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('configuracoes')->insert([
            'chave'      => 'limite_dispositivos',
            'valor'      => '2',
            'descricao'  => 'Quantos aparelhos/navegadores podem ficar conectados ao mesmo tempo na mesma conta',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        DB::table('configuracoes')->where('chave', 'limite_dispositivos')->delete();
    }
};
