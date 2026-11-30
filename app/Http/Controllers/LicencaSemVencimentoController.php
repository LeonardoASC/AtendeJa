<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreLicencaSemVencimentoRequest;
use App\Models\LicencaSemVencimento;
use App\Services\LicencaSemVencimentoPdfService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Throwable;

class LicencaSemVencimentoController extends Controller
{
    public function index(Request $request)
    {
        $filtros = $request->validate(['busca' => ['nullable', 'string', 'max:255']]);
        $busca = trim($filtros['busca'] ?? '');
        $cpfBusca = preg_replace('/\D/', '', $busca);
        $licencas = LicencaSemVencimento::query()
            ->when($busca !== '', function ($query) use ($busca, $cpfBusca) {
                $query->where(function ($query) use ($busca, $cpfBusca) {
                    $query->where('nome', 'like', '%' . $busca . '%')
                        ->orWhere('matricula', 'like', '%' . $busca . '%');
                    if ($cpfBusca !== '') {
                        $query->orWhere('cpf', 'like', '%' . $cpfBusca . '%');
                    }
                });
            })
            ->latest('id')
            ->paginate(20, ['id', 'nome', 'cpf', 'matricula', 'inicio_licenca', 'termino_licenca', 'anexo', 'created_at'])
            ->withQueryString();

        return Inertia::render('Autenticado/LicencasSemVencimento/Index', [
            'licencas' => $licencas,
            'filtros' => ['busca' => $busca],
        ]);
    }

    public function create()
    {
        return Inertia::render('Autenticado/LicencasSemVencimento/Create', [
            'termo' => config('licenca_sem_vencimento'),
        ]);
    }

    public function store(StoreLicencaSemVencimentoRequest $request, LicencaSemVencimentoPdfService $pdfService)
    {
        $dados = $request->validated();
        $camposLicenca = $dados['dados_formulario'];
        unset($dados['dados_formulario']);
        $pdfPath = null;

        try {
            DB::transaction(function () use ($dados, $camposLicenca, $pdfService, &$pdfPath) {
                $licenca = LicencaSemVencimento::create([
                    ...$dados,
                    ...$camposLicenca,
                    'admin_id' => auth('admin')->id(),
                ]);
                $pdfPath = $pdfService->gerar($licenca);
                $licenca->update(['anexo' => $pdfPath]);
            });
        } catch (Throwable $e) {
            if ($pdfPath) {
                Storage::disk('local')->delete($pdfPath);
            }
            Log::error('Erro ao criar licença sem vencimento', ['error' => $e->getMessage()]);

            return back()->withErrors(['error' => 'Não foi possível criar a licença e gerar o PDF. Tente novamente.'])->withInput();
        }

        return redirect()->route('licenca-sem-vencimento.index')
            ->with('success', 'Licença criada. Abra o PDF na lista para imprimir e colher a assinatura do servidor.');
    }

    public function pdf(LicencaSemVencimento $licencaSemVencimento)
    {
        // O disco público é consultado apenas para PDFs preservados da versão anterior.
        foreach (['local', 'public'] as $disk) {
            if ($licencaSemVencimento->anexo && Storage::disk($disk)->exists($licencaSemVencimento->anexo)) {
                return response()->file(Storage::disk($disk)->path($licencaSemVencimento->anexo), [
                    'Content-Disposition' => 'inline; filename="licenca-sem-vencimento-' . $licencaSemVencimento->id . '.pdf"',
                ]);
            }
        }

        abort(404, 'PDF não encontrado');
    }
}
