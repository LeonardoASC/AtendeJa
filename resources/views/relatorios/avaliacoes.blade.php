<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <title>Relatório de avaliações</title>
    <style>
        @page { margin: 32pt; }
        body { font: 10pt/1.4 "DejaVu Sans", sans-serif; color: #1e293b; }
        h1 { font-size: 18pt; margin: 0 0 10pt; }
        p { margin: 3pt 0; word-wrap: break-word; }
        .emissao { float: right; color: #475569; font-size: 8pt; }
        table { width: 100%; border-collapse: collapse; table-layout: fixed; margin-top: 14pt; }
        th, td { padding: 6pt; text-align: left; vertical-align: top; word-wrap: break-word; }
        th { background: #273858; color: white; font-size: 9pt; }
        td { border-bottom: 1px solid #cbd5e1; }
        .resumo td { background: #f1f5f9; text-align: center; }
        .resumo strong { display: block; font-size: 13pt; }
        .nota { text-align: center; }
    </style>
</head>
<body>
    <p class="emissao">Emitido em {{ now()->format('d/m/Y H:i') }}</p>
    <h1>Relatório de avaliações</h1>
    <p><strong>Serviço</strong> &nbsp; {{ $servico }}</p>
    <p><strong>Período</strong> &nbsp;
        {{ $inicio?->format('d/m/Y') ?? 'Início dos registros' }} até {{ $fim?->format('d/m/Y') ?? 'a data de emissão' }}
    </p>
    <p>
        <strong>Total de avaliações</strong> &nbsp; {{ $avaliacoes->count() }}
        &nbsp;&nbsp;&nbsp; <strong>Média</strong> &nbsp; {{ $avaliacoes->isEmpty() ? '—' : number_format($avaliacoes->avg('nota'), 2, ',', '.') }}
    </p>

    <table class="resumo">
        <tr>
            @foreach ([1 => 'Péssimo', 2 => 'Ruim', 3 => 'Regular', 4 => 'Bom', 5 => 'Ótimo'] as $nota => $nivel)
                <td>{{ $nota }} · {{ $nivel }}<strong>{{ $resumoNotas[$nota] ?? 0 }}</strong></td>
            @endforeach
        </tr>
    </table>

    <table>
        <thead>
            <tr>
                <th style="width: 17%">Data e hora</th>
                <th style="width: 25%">Serviço</th>
                <th style="width: 8%" class="nota">Nota</th>
                <th>Comentário</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($avaliacoes as $avaliacao)
                <tr>
                    <td>{{ $avaliacao->created_at?->format('d/m/Y H:i') }}</td>
                    <td>{{ $avaliacao->servicoAvaliacao?->nome ?? 'Serviço removido' }}</td>
                    <td class="nota">{{ $avaliacao->nota }}</td>
                    <td>{{ $avaliacao->comentario ?? 'Sem comentário' }}</td>
                </tr>
            @empty
                <tr><td colspan="4">Nenhuma avaliação encontrada para os filtros aplicados.</td></tr>
            @endforelse
        </tbody>
    </table>
</body>
</html>
