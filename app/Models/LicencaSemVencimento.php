<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class LicencaSemVencimento extends Model
{
    protected $table = 'licencas_sem_vencimento';

    protected $fillable = [
        'nome', 'cpf', 'matricula', 'telefone', 'email',
        'cargo_efetivo', 'lotacao', 'whatsapp',
        'ato_autorizativo', 'data_ato', 'inicio_licenca', 'termino_licenca',
        'base_contribuicao', 'aliquota', 'valor_contribuicao', 'competencia_inicial',
        'data_formalizacao', 'numero_protocolo', 'competencia_registrada',
        'observacoes', 'responsavel_atendimento', 'responsavel_registro',
        'documentos', 'anexo', 'admin_id',
    ];

    protected $hidden = ['dados_migracao'];

    protected $casts = [
        'data_ato' => 'date',
        'inicio_licenca' => 'date',
        'termino_licenca' => 'date',
        'data_formalizacao' => 'date',
        'base_contribuicao' => 'decimal:2',
        'aliquota' => 'decimal:2',
        'valor_contribuicao' => 'decimal:2',
        'documentos' => 'array',
    ];

    public function admin()
    {
        return $this->belongsTo(Admin::class);
    }
}
