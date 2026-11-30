<?php

namespace App\Http\Requests;

use App\Rules\CpfValido;
use Illuminate\Foundation\Http\FormRequest;

class StoreLicencaSemVencimentoRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'nome' => ['required', 'string', 'max:255'],
            'cpf' => ['required', 'string', 'size:11', new CpfValido],
            'matricula' => ['required', 'string', 'max:50'],
            'telefone' => ['required', 'string', 'regex:/^\d{10,11}$/'],
            'email' => ['required', 'email', 'max:255'],
            'dados_formulario' => ['required', 'array:cargo_efetivo,lotacao,whatsapp,ato_autorizativo,data_ato,inicio_licenca,termino_licenca,base_contribuicao,aliquota,valor_contribuicao,competencia_inicial,data_formalizacao,numero_protocolo,competencia_registrada,observacoes,responsavel_atendimento,responsavel_registro,documentos'],
            'dados_formulario.cargo_efetivo' => ['required', 'string', 'max:150'],
            'dados_formulario.lotacao' => ['required', 'string', 'max:200'],
            'dados_formulario.whatsapp' => ['nullable', 'string', 'regex:/^\d{10,11}$/'],
            'dados_formulario.ato_autorizativo' => ['required', 'string', 'max:200'],
            'dados_formulario.data_ato' => ['required', 'date_format:Y-m-d'],
            'dados_formulario.inicio_licenca' => ['required', 'date_format:Y-m-d'],
            'dados_formulario.termino_licenca' => ['required', 'date_format:Y-m-d', 'after_or_equal:dados_formulario.inicio_licenca'],
            'dados_formulario.base_contribuicao' => ['required', 'numeric', 'gt:0', 'max:99999999.99', 'decimal:0,2'],
            'dados_formulario.aliquota' => ['required', 'numeric', 'gt:0', 'max:100', 'decimal:0,2'],
            'dados_formulario.valor_contribuicao' => ['required', 'numeric', 'gt:0', 'max:99999999.99', 'decimal:0,2'],
            'dados_formulario.competencia_inicial' => ['required', 'date_format:Y-m'],
            'dados_formulario.data_formalizacao' => ['nullable', 'date_format:Y-m-d'],
            'dados_formulario.numero_protocolo' => ['nullable', 'string', 'max:80'],
            'dados_formulario.competencia_registrada' => ['nullable', 'date_format:Y-m'],
            'dados_formulario.observacoes' => ['nullable', 'string', 'max:1000'],
            'dados_formulario.responsavel_atendimento' => ['nullable', 'string', 'max:150'],
            'dados_formulario.responsavel_registro' => ['nullable', 'string', 'max:150'],
            'dados_formulario.documentos' => ['required', 'array:autorizacao_licenca,demonstrativo_remuneracao'],
            'dados_formulario.documentos.autorizacao_licenca' => ['required', 'boolean'],
            'dados_formulario.documentos.demonstrativo_remuneracao' => ['required', 'boolean'],
        ];
    }

    protected function prepareForValidation(): void
    {
        $dados = $this->input('dados_formulario');
        if (is_array($dados) && isset($dados['whatsapp']) && is_string($dados['whatsapp'])) {
            $dados['whatsapp'] = preg_replace('/\D/', '', $dados['whatsapp']);
        }

        $this->merge([
            'cpf' => is_string($this->cpf) ? preg_replace('/\D/', '', $this->cpf) : $this->cpf,
            'telefone' => is_string($this->telefone) ? preg_replace('/\D/', '', $this->telefone) : $this->telefone,
            'dados_formulario' => $dados,
        ]);
    }

    public function messages(): array
    {
        return [
            'required' => 'Preencha este campo.',
            'date_format' => 'Informe uma data ou competência válida.',
            'dados_formulario.termino_licenca.after_or_equal' => 'O término deve ser igual ou posterior ao início da licença.',
            'telefone.regex' => 'Informe o telefone com DDD.',
            'dados_formulario.whatsapp.regex' => 'Informe o WhatsApp com DDD.',
            'numeric' => 'Informe um valor numérico válido.',
            'gt' => 'Informe um valor maior que zero.',
            'decimal' => 'Use no máximo duas casas decimais.',
        ];
    }
}
