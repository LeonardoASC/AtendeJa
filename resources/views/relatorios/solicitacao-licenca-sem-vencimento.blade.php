<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <title>Licença Sem Vencimento</title>
    <style>
        @page { margin: 32px 33px 83px; }
        body { font-family: 'Times', serif; font-size: 11pt; line-height: 1.15; color: #111; }
        .border { position: fixed; top: -17px; right: -17px; bottom: -67px; left: -17px; border: 0.5px solid #5dbb85; z-index: -2; }
        .watermark { position: fixed; top: 125px; left: 0; width: 100%; z-index: -1; }
        footer { position: fixed; bottom: -56px; left: 0; right: 0; text-align: center; font-size: 7pt; line-height: 1.6; color: #777; }
        footer a { color: #185ba8; }
        h1 { font-size: 11pt; text-align: justify; margin: 8px 0 26px; }
        h2 { font-size: 11pt; font-weight: normal; margin: 17px 0 13px; }
        p { margin: 0 0 12px; text-align: justify; overflow-wrap: break-word; }
        .field { margin-bottom: 20px; }
        .value { border-bottom: 0.5px solid #222; padding: 0 3px; }
        .blank { display: inline-block; min-width: 200px; }
        .page-break { page-break-before: always; }
        .clauses p { margin: 0 0 2px; }
        .signature { width: 300px; margin: 12px 0 20px; page-break-inside: avoid; }
        .signature img { display: block; max-height: 44px; max-width: 280px; margin: 0 auto; }
        .signature-space { height: 44px; }
        .signature-label { border-top: 0.5px solid #111; padding-top: 3px; }
        .staff-name { min-height: 16px; }
        .admin .field { margin-bottom: 14px; }
        .documents p { margin-bottom: 7px; }
    </style>
</head>
<body>
    @php
        $dados = $solicitacao->dados_formulario ?? [];
        $termo = config('licenca_sem_vencimento');
        $date = fn ($value) => $value ? \Carbon\Carbon::createFromFormat('Y-m-d', $value)->format('d/m/Y') : '____/____/________';
        $month = fn ($value) => $value ? \Carbon\Carbon::createFromFormat('Y-m', $value)->format('m/Y') : '';
        $money = fn ($value) => number_format((float) $value, 2, ',', '.');
        $cpf = preg_replace('/(\d{3})(\d{3})(\d{3})(\d{2})/', '$1.$2.$3-$4', $solicitacao->cpf);
    @endphp

    <div class="border"></div>
    <img class="watermark" src="{{ public_path('images/licenca-sem-vencimento-marca.jpeg') }}" alt="">
    <footer>
        Av. José Correia Machado, 1.380 1º andar – Jardim São Luiz, Montes Claros (MG), 39401-856<br>
        Geral: (38) 2211-3896/ 2211-3898<br>
        <a href="https://prevmoc.mg.gov.br">https://prevmoc.mg.gov.br</a><br>
        facebook.com/prevmoc &nbsp;&nbsp;&nbsp; @prevmoc
    </footer>

    <h1>{{ $termo['titulo'] }}</h1>
    <h2><strong>1.</strong> IDENTIFICAÇÃO DO SERVIDOR</h2>
    <p class="field">Nome: <span class="value blank">{{ $solicitacao->nome }}</span></p>
    <p class="field">CPF: <span class="value blank">{{ $cpf }}</span></p>
    <p class="field">Matrícula: <span class="value blank">{{ $solicitacao->matricula }}</span></p>
    <p class="field">Cargo efetivo: <span class="value blank">{{ $dados['cargo_efetivo'] }}</span></p>
    <p class="field">Secretaria/Unidade de lotação: <span class="value blank">{{ $dados['lotacao'] }}</span></p>
    <p class="field">Telefone: <span class="value blank">{{ $solicitacao->telefone }}</span></p>
    <p class="field">Email: <span class="value blank">{{ $solicitacao->email }}</span></p>
    <p class="field">Whatsapp: <span class="value blank">{{ $dados['whatsapp'] ?? '' }}</span></p>

    <h2><strong>2.</strong> IDENTIFICAÇÃO DA LICENÇA SEM REMUNERAÇÃO</h2>
    <p class="field">Ato administrativo autorizativo: <span class="value">{{ $dados['ato_autorizativo'] }}</span></p>
    <p class="field">Data do ato: <span class="value">{{ $date($dados['data_ato']) }}</span></p>
    <p class="field">Início da licença: <span class="value">{{ $date($dados['inicio_licenca']) }}</span></p>
    <p class="field">Término autorizado: <span class="value">{{ $date($dados['termino_licenca']) }}</span></p>

    <h2><strong>3.</strong> INFORMAÇÕES CONTRIBUTIVAS</h2>
    <p class="field">Base mensal de contribuição previdenciária: R$ <span class="value">{{ $money($dados['base_contribuicao']) }}</span></p>
    <p class="field">Alíquota da contribuição do servidor: <span class="value">{{ $money($dados['aliquota']) }}</span> %</p>
    <p class="field">Valor mensal inicial da contribuição: R$ <span class="value">{{ $money($dados['valor_contribuicao']) }}</span></p>
    <p class="field">Competência inicial abrangida pela opção: <span class="value">{{ $month($dados['competencia_inicial']) }}</span></p>
    <p>{{ $termo['informacoes'] }}</p>

    <h2><strong>4.</strong> DECLARAÇÃO DE OPÇÃO E RESPONSABILIDADE</h2>
    <p>{{ $termo['opcao'] }}</p>

    <div class="page-break"></div>
    <p>Declaro estar ciente de que:</p>
    <div class="clauses">
        @foreach ($termo['declaracoes'] as $declaracao)
            <p>{{ $declaracao }}</p>
        @endforeach
    </div>
    <p style="margin-top: 14px">{{ $termo['ciencia'] }}</p>
    <p>Montes Claros/MG, {{ $solicitacao->created_at->locale('pt_BR')->translatedFormat('d \d\e F \d\e Y') }}.</p>

    <div class="signature">
        @if (!empty($solicitacao->assinatura))
            <img src="{{ $solicitacao->assinatura }}" alt="Assinatura do servidor">
        @else
            <div class="signature-space"></div>
        @endif
        <div class="signature-label">Assinatura do servidor</div>
    </div>
    <div class="signature">
        <div class="staff-name">{{ $dados['responsavel_atendimento'] ?? '' }}</div>
        <div class="signature-label">Responsável pelo atendimento – PREVMOC</div>
    </div>

    <div class="admin">
        <h2><strong>5.</strong> REGISTRO ADMINISTRATIVO DO PREVMOC</h2>
        <p class="field">Data da formalização da opção: <span class="value">{{ $date($dados['data_formalizacao'] ?? null) }}</span></p>
        <p class="field">Número do protocolo: <span class="value blank">{{ $dados['numero_protocolo'] ?? '' }}</span></p>
        <p class="field">Competência inicial registrada: <span class="value blank">{{ $month($dados['competencia_registrada'] ?? null) }}</span></p>
        <p class="field">Observações: <span class="value blank">{!! nl2br(e($dados['observacoes'] ?? '')) !!}</span></p>
        <p style="margin-top: 22px">Documentos apresentados:</p>
    </div>

    <div class="page-break"></div>
    <div class="documents">
        @foreach ($termo['documentos'] as $key => $documento)
            <p>- [{{ !empty($dados['documentos'][$key]) ? 'X' : ' ' }}] {{ $documento }}</p>
        @endforeach
    </div>
    <div class="signature" style="margin-top: 28px">
        <div class="staff-name">{{ $dados['responsavel_registro'] ?? '' }}</div>
        <div class="signature-label">Responsável pelo registro – PREVMOC</div>
    </div>
</body>
</html>
