<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreAvaliacaoRequest;
use App\Http\Requests\UpdateAvaliacaoRequest;
use App\Models\Avaliacao;
use App\Models\ServicoAvaliacao;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;

class AvaliacaoController extends Controller
{
    private function validarFiltros(Request $request): array
    {
        return $request->validate([
            'servico_id' => ['nullable', 'integer', 'exists:servicos_avaliacao,id'],
            'data_inicio' => ['nullable', 'date'],
            'data_fim' => ['nullable', 'date'],
        ]) + ['servico_id' => null, 'data_inicio' => null, 'data_fim' => null];
    }

    private function avaliacoesFiltradas(array $filtros): Builder
    {
        return Avaliacao::query()
            ->when($filtros['servico_id'], fn ($query, $id) => $query->where('servico_avaliacao_id', $id))
            ->when($filtros['data_inicio'], fn ($query, $inicio) => $query->whereDate('created_at', '>=', $inicio))
            ->when($filtros['data_fim'], fn ($query, $fim) => $query->whereDate('created_at', '<=', $fim));
    }

    public function index(Request $request)
    {
        $filtros = $this->validarFiltros($request);
        $avaliacoes = $this->avaliacoesFiltradas($filtros);

        $servicos = ServicoAvaliacao::query()
            ->withCount('avaliacoes')
            ->withAvg('avaliacoes', 'nota')
            ->orderBy('ordem')
            ->orderBy('nome')
            ->get();

        $resumoNotas = (clone $avaliacoes)
            ->selectRaw('nota, COUNT(*) as quantidade')
            ->groupBy('nota')
            ->orderBy('nota')
            ->pluck('quantidade', 'nota');

        $ultimasAvaliacoes = $avaliacoes
            ->with('servicoAvaliacao:id,nome,slug')
            ->latest()
            ->orderByDesc('id')
            ->paginate(10)
            ->withQueryString();

        return Inertia::render('Autenticado/Avaliacoes/Index', [
            'servicos' => $servicos,
            'filtros' => $filtros,
            'resumoNotas' => [
                1 => (int) ($resumoNotas[1] ?? 0),
                2 => (int) ($resumoNotas[2] ?? 0),
                3 => (int) ($resumoNotas[3] ?? 0),
                4 => (int) ($resumoNotas[4] ?? 0),
                5 => (int) ($resumoNotas[5] ?? 0),
            ],
            'niveis' => [
                1 => 'Pessimo',
                2 => 'Ruim',
                3 => 'Regular',
                4 => 'Bom',
                5 => 'Otimo',
            ],
            'ultimasAvaliacoes' => $ultimasAvaliacoes,
        ]);
    }

    public function gerarPdf(Request $request)
    {
        $filtros = $this->validarFiltros($request);
        $avaliacoes = $this->avaliacoesFiltradas($filtros)
            ->with('servicoAvaliacao:id,nome')
            ->latest()
            ->orderByDesc('id')
            ->get(['servico_avaliacao_id', 'created_at', 'nota', 'comentario']);

        return Pdf::loadView('relatorios.avaliacoes', [
            'avaliacoes' => $avaliacoes,
            'resumoNotas' => $avaliacoes->countBy('nota'),
            'servico' => $filtros['servico_id']
                ? ServicoAvaliacao::whereKey($filtros['servico_id'])->value('nome')
                : 'Todos os serviços',
            'inicio' => $request->date('data_inicio'),
            'fim' => $request->date('data_fim'),
        ])->setPaper('a4')->download('avaliacoes_'.now()->format('Y-m-d_H-i-s').'.pdf');
    }

    public function store(StoreAvaliacaoRequest $request)
    {
        $dados = $request->validated();

        ServicoAvaliacao::create([
            'nome' => $dados['nome'],
            'slug' => $dados['slug'],
            'descricao' => $dados['descricao'] ?? null,
            'ordem' => ((int) ServicoAvaliacao::query()->max('ordem')) + 1,
            'ativo' => (bool) ($dados['ativo'] ?? true),
        ]);

        return redirect()
            ->route('avaliacoes.index')
            ->with('success', 'Servico para avaliacao criado com sucesso.');
    }

    public function update(UpdateAvaliacaoRequest $request, ServicoAvaliacao $servicoAvaliacao)
    {
        $dados = $request->validated();

        $servicoAvaliacao->update([
            'nome' => $dados['nome'],
            'slug' => $dados['slug'],
            'descricao' => $dados['descricao'] ?? null,
            'ativo' => (bool) ($dados['ativo'] ?? true),
        ]);

        return redirect()
            ->route('avaliacoes.index')
            ->with('success', 'Servico para avaliacao atualizado com sucesso.');
    }

    public function destroy(ServicoAvaliacao $servicoAvaliacao)
    {
        $servicoAvaliacao->delete();

        return redirect()
            ->route('avaliacoes.index')
            ->with('success', 'Servico para avaliacao removido com sucesso.');
    }

    public function reordenar(Request $request)
    {
        $dados = $request->validate([
            'servico_ids' => ['required', 'array', 'min:1'],
            'servico_ids.*' => ['required', 'integer', 'exists:servicos_avaliacao,id'],
        ]);

        DB::transaction(function () use ($dados) {
            foreach ($dados['servico_ids'] as $indice => $id) {
                ServicoAvaliacao::query()
                    ->where('id', $id)
                    ->update(['ordem' => $indice + 1]);
            }
        });

        return back()->with('success', 'Ordem dos servicos atualizada com sucesso.');
    }
}
