<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('licencas_sem_vencimento', function (Blueprint $table) {
            $table->id();
            $table->string('nome');
            $table->string('cpf', 11)->index();
            $table->string('matricula', 50)->nullable();
            $table->string('telefone', 20)->nullable();
            $table->string('email')->nullable();
            $table->string('cargo_efetivo', 150)->nullable();
            $table->string('lotacao', 200)->nullable();
            $table->string('whatsapp', 20)->nullable();
            $table->string('ato_autorizativo', 200)->nullable();
            $table->date('data_ato')->nullable();
            $table->date('inicio_licenca')->nullable();
            $table->date('termino_licenca')->nullable();
            $table->decimal('base_contribuicao', 12, 2)->nullable();
            $table->decimal('aliquota', 5, 2)->nullable();
            $table->decimal('valor_contribuicao', 12, 2)->nullable();
            $table->char('competencia_inicial', 7)->nullable();
            $table->date('data_formalizacao')->nullable();
            $table->string('numero_protocolo', 80)->nullable();
            $table->char('competencia_registrada', 7)->nullable();
            $table->text('observacoes')->nullable();
            $table->string('responsavel_atendimento', 150)->nullable();
            $table->string('responsavel_registro', 150)->nullable();
            $table->json('documentos')->nullable();
            $table->string('anexo')->nullable();
            // Mesmo padrão de visitas técnicas: sem FK para compatibilidade com admins em produção.
            $table->unsignedBigInteger('admin_id')->nullable()->index();
            // Cópia original apenas para permitir reverter a transferência sem perda de dados.
            $table->json('dados_migracao')->nullable();
            $table->timestamps();
        });

        if (!Schema::hasTable('solicitacoes')) {
            return;
        }

        $campos = [
            'cargo_efetivo', 'lotacao', 'whatsapp', 'ato_autorizativo', 'data_ato',
            'inicio_licenca', 'termino_licenca', 'base_contribuicao', 'aliquota',
            'valor_contribuicao', 'competencia_inicial', 'data_formalizacao',
            'numero_protocolo', 'competencia_registrada', 'observacoes',
            'responsavel_atendimento', 'responsavel_registro',
        ];

        DB::transaction(function () use ($campos) {
            DB::table('solicitacoes')
                ->where('dados_formulario->_formulario', 'licenca-sem-vencimento')
                ->orderBy('id')
                ->chunkById(100, function ($registros) use ($campos) {
                    foreach ($registros as $registro) {
                        $original = (array) $registro;
                        $formulario = json_decode($registro->dados_formulario, true, 512, JSON_THROW_ON_ERROR);
                        $dados = array_fill_keys($campos, null);
                        foreach ($campos as $campo) {
                            $dados[$campo] = ($formulario[$campo] ?? null) === '' ? null : ($formulario[$campo] ?? null);
                        }
                        DB::table('licencas_sem_vencimento')->insert([
                            ...$dados,
                            'id' => $registro->id,
                            'nome' => $registro->nome,
                            'cpf' => $registro->cpf,
                            'matricula' => $registro->matricula,
                            'telefone' => $registro->telefone,
                            'email' => $registro->email,
                            'documentos' => json_encode($formulario['documentos'] ?? [], JSON_THROW_ON_ERROR),
                            'anexo' => $registro->anexo,
                            'admin_id' => $registro->admin_id,
                            'dados_migracao' => json_encode($original, JSON_THROW_ON_ERROR),
                            'created_at' => $registro->created_at,
                            'updated_at' => $registro->updated_at,
                        ]);
                        DB::table('solicitacoes')->where('id', $registro->id)->delete();
                    }
                });

            // Desativa apenas o formulário antigo; mantém o tipo e suas referências existentes.
            DB::table('tipo_atendimentos')->where('nome', 'Licença Sem Vencimento')->update(['tem_formulario' => false]);
        });
    }

    public function down(): void
    {
        DB::transaction(function () {
            DB::table('licencas_sem_vencimento')->whereNotNull('dados_migracao')
                ->orderBy('id')->chunkById(100, function ($registros) {
                    foreach ($registros as $registro) {
                        $original = json_decode($registro->dados_migracao, true, 512, JSON_THROW_ON_ERROR);
                        // insert preserva o registro atual caso o ID já exista: o rollback falha em vez de sobrescrevê-lo.
                        DB::table('solicitacoes')->insert($original);
                    }
                });
        });
        Schema::dropIfExists('licencas_sem_vencimento');
    }
};
