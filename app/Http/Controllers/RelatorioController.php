<?php

namespace App\Http\Controllers;

use App\Models\Relatorio;
use App\Http\Requests\StoreRelatorioRequest;
use App\Http\Requests\UpdateRelatorioRequest;
use Inertia\Inertia;
use App\Models\Senha;
use App\Models\Guiche;
use App\Models\TipoAtendimento;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;


class RelatorioController extends Controller
{
    private const STATUS = ['aguardando', 'atendendo', 'atendida', 'cancelada'];

    /**
     * Normaliza os filtros recebidos da requisição.
     */
    private function filtros(Request $request): array
    {
        $status = $request->input('status');

        return [
            'busca'               => trim((string) $request->input('busca', '')),
            'tipo_atendimento_id' => $request->integer('tipo_atendimento_id') ?: null,
            'guiche_id'           => $request->integer('guiche_id') ?: null,
            'status'              => in_array($status, self::STATUS, true) ? $status : null,
            'from'                => $request->date('from'),
            'to'                  => $request->date('to'),
        ];
    }

    /**
     * Consulta base de senhas com todos os filtros aplicados
     * (compartilhada entre a tela e o PDF).
     */
    private function consultaFiltrada(array $f): Builder
    {
        return Senha::query()
            ->when($f['busca'] !== '', function (Builder $q) use ($f) {
                $termo = $f['busca'];
                $cpf   = preg_replace('/\D/', '', $termo);

                $q->where(function (Builder $sub) use ($termo, $cpf) {
                    $sub->where('nome', 'like', "%{$termo}%")
                        ->orWhere('codigo', 'like', "%{$termo}%")
                        ->orWhere('matricula', 'like', "%{$termo}%")
                        ->orWhere('email', 'like', "%{$termo}%")
                        ->orWhere('atendente_nome', 'like', "%{$termo}%");

                    if ($cpf !== '') {
                        $sub->orWhere('cpf', 'like', "%{$cpf}%");
                    }
                });
            })
            ->when($f['tipo_atendimento_id'], fn($q) => $q->where('tipo_atendimento_id', $f['tipo_atendimento_id']))
            ->when($f['guiche_id'], fn($q) => $q->where('guiche_id', $f['guiche_id']))
            ->when($f['status'], fn($q) => $q->where('status', $f['status']))
            ->when($f['from'], fn($q) => $q->whereDate('created_at', '>=', $f['from']))
            ->when($f['to'], fn($q) => $q->whereDate('created_at', '<=', $f['to']));
    }

    /**
     * Display a listing of the resource.
     */
    public function index(Request $request)
    {
        $f       = $this->filtros($request);
        $perPage = in_array($request->integer('per_page'), [10, 25, 50, 100], true) ? $request->integer('per_page') : 25;
        $columns = $request->input('columns', []);

        $base = $this->consultaFiltrada($f);

        $senhas = (clone $base)
            ->with(['tipoAtendimento:id,nome', 'guiche:id,nome'])
            ->latest('created_at')
            ->paginate($perPage)
            ->withQueryString();

        // Totais por status
        $porStatus = (clone $base)
            ->selectRaw('status, COUNT(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        $total = (int) $porStatus->sum();

        // Atendimentos por tipo
        $porTipo = (clone $base)
            ->selectRaw('tipo_atendimento_id, COUNT(*) as total')
            ->selectRaw("SUM(CASE WHEN status = 'atendida' THEN 1 ELSE 0 END) as atendidas")
            ->selectRaw("AVG(CASE WHEN status = 'atendida' THEN tempo_atendimento END) as tempo_medio")
            ->groupBy('tipo_atendimento_id')
            ->orderByDesc('total')
            ->get();

        $nomesTipos = TipoAtendimento::whereIn('id', $porTipo->pluck('tipo_atendimento_id'))->pluck('nome', 'id');

        $porTipo = $porTipo->map(fn($r) => [
            'id'          => $r->tipo_atendimento_id,
            'nome'        => $nomesTipos[$r->tipo_atendimento_id] ?? 'Sem tipo',
            'total'       => (int) $r->total,
            'atendidas'   => (int) $r->atendidas,
            'tempo_medio' => $r->tempo_medio !== null ? (int) round($r->tempo_medio) : null,
        ])->values();

        // Atendimentos por guichê
        $porGuiche = (clone $base)
            ->whereNotNull('guiche_id')
            ->selectRaw('guiche_id, COUNT(*) as total')
            ->groupBy('guiche_id')
            ->orderByDesc('total')
            ->get();

        $nomesGuiches = Guiche::whereIn('id', $porGuiche->pluck('guiche_id'))->pluck('nome', 'id');

        $porGuiche = $porGuiche->map(fn($r) => [
            'id'    => $r->guiche_id,
            'nome'  => $nomesGuiches[$r->guiche_id] ?? "Guichê {$r->guiche_id}",
            'total' => (int) $r->total,
        ])->values();

        $tempoMedio = (clone $base)
            ->where('status', 'atendida')
            ->whereNotNull('tempo_atendimento')
            ->avg('tempo_atendimento');

        $metricas = [
            'total'           => $total,
            'atendidas'       => (int) ($porStatus['atendida'] ?? 0),
            'aguardando'      => (int) ($porStatus['aguardando'] ?? 0),
            'atendendo'       => (int) ($porStatus['atendendo'] ?? 0),
            'canceladas'      => (int) ($porStatus['cancelada'] ?? 0),
            'servicos_ativos' => $porTipo->count(),
            'servicos_total'  => TipoAtendimento::count(),
            'tempo_medio'     => $tempoMedio !== null ? (int) round($tempoMedio) : null,
            'por_tipo'        => $porTipo,
            'por_guiche'      => $porGuiche,
        ];

        $availableColumns = [
            ['key' => 'codigo',    'label' => 'Senha'],
            ['key' => 'nome',      'label' => 'Nome'],
            ['key' => 'cpf',       'label' => 'CPF'],
            ['key' => 'tipo',      'label' => 'Tipo'],
            ['key' => 'status',    'label' => 'Status'],
            ['key' => 'guiche',    'label' => 'Guichê'],
            ['key' => 'atendente', 'label' => 'Atendente'],
            ['key' => 'criado_em', 'label' => 'Criado em'],
            ['key' => 'tempo',     'label' => 'Tempo atendimento'],
        ];

        return Inertia::render('Autenticado/Relatorios/Index', [
            'senhas'           => $senhas,
            'metricas'         => $metricas,
            'tiposAtendimento' => TipoAtendimento::orderBy('nome')->get(['id', 'nome']),
            'guiches'          => Guiche::orderBy('nome')->get(['id', 'nome']),
            'filters'          => [
                'busca'               => $f['busca'],
                'tipo_atendimento_id' => $f['tipo_atendimento_id'],
                'guiche_id'           => $f['guiche_id'],
                'status'              => $f['status'],
                'from'                => optional($f['from'])->format('Y-m-d'),
                'to'                  => optional($f['to'])->format('Y-m-d'),
                'columns'             => $columns,
                'per_page'            => $perPage,
            ],
            'availableColumns' => $availableColumns,
        ]);
    }

    public function senhasPdf(Request $request)
    {
        try {
            $f = $this->filtros($request);

            // Validar se há filtro de data
            if (!$f['from'] || !$f['to']) {
                return back()->with('error', 'É obrigatório filtrar por período (De e Até)');
            }

            // Limitar a máximo 90 dias (3 meses)
            $days = abs($f['to']->diffInDays($f['from']));
            if ($days > 90) {
                return back()->with('error', 'Máximo 3 meses por relatório. Filtre um período menor.');
            }

            $senhas = $this->consultaFiltrada($f)
                ->with(['tipoAtendimento:id,nome', 'guiche:id,nome'])
                ->latest('created_at')
                ->limit(1000)
                ->get();

            if ($senhas->isEmpty()) {
                return back()->with('warning', 'Nenhuma senha encontrada neste período');
            }

            $pdf = Pdf::loadView('relatorios.senhas', compact('senhas'))
                ->setPaper('a4', 'portrait')
                ->setOptions(['defaultFont' => 'sans-serif', 'isRemoteEnabled' => false]);

            $filename = 'relatorio_senhas_' . now()->format('Y-m-d_H-i-s') . '.pdf';

            return $pdf->download($filename);
        } catch (\Exception $e) {
            Log::error('ERRO ao gerar PDF:', [
                'message' => $e->getMessage(),
                'code' => $e->getCode(),
                'file' => $e->getFile(),
                'line' => $e->getLine(),
                'trace' => $e->getTraceAsString(),
                'memory_used' => memory_get_usage(true) / 1024 / 1024 . 'MB',
            ]);

            return back()->with('error', 'Erro ao gerar PDF: ' . $e->getMessage());
        }
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create()
    {
        //
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(StoreRelatorioRequest $request)
    {
        //
    }

    /**
     * Display the specified resource.
     */
    public function show(Relatorio $relatorio)
    {
        //
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(Relatorio $relatorio)
    {
        //
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(UpdateRelatorioRequest $request, Relatorio $relatorio)
    {
        //
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Relatorio $relatorio)
    {
        //
    }
}
