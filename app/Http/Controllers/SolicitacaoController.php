<?php

namespace App\Http\Controllers;

use App\Models\Solicitacao;
use App\Models\TipoAtendimento;
use App\Http\Requests\StoreLicencaSemVencimentoRequest;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Barryvdh\DomPDF\Facade\Pdf;
use App\Jobs\OpenOneDocProtocolJob;
use Illuminate\Support\Facades\Mail;
use App\Mail\SolicitacaoConfirmadaMail;
use Illuminate\Support\Str;

class SolicitacaoController extends Controller
{
    public function licencaIndex(Request $request)
    {
        $filtros = $request->validate(['busca' => ['nullable', 'string', 'max:255']]);
        $busca = trim($filtros['busca'] ?? '');
        $cpfBusca = preg_replace('/\D/', '', $busca);
        $licencas = Solicitacao::query()
            ->where('dados_formulario->_formulario', 'licenca-sem-vencimento')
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
            ->paginate(20)
            ->withQueryString();

        return Inertia::render('Autenticado/LicencasSemVencimento/Index', [
            'licencas' => $licencas,
            'filtros' => ['busca' => $busca],
        ]);
    }

    public function licencaForm()
    {
        $rascunho = session('dados_solicitacao', []);

        return Inertia::render('Solicitacao/LicencaSemVencimento', [
            'termo' => config('licenca_sem_vencimento'),
            'rascunho' => $this->isLicencaSemVencimento($rascunho) ? $rascunho : null,
        ]);
    }

    public function licencaStore(StoreLicencaSemVencimentoRequest $request)
    {
        $dados = $request->validated();
        $dados['dados_formulario']['_formulario'] = 'licenca-sem-vencimento';
        $pdfPath = null;

        try {
            DB::transaction(function () use ($dados, &$pdfPath) {
                $tipo = TipoAtendimento::firstOrCreate(
                    ['nome' => 'Licença Sem Vencimento'],
                    ['tem_formulario' => false]
                );
                if ($tipo->tem_formulario) {
                    $tipo->update(['tem_formulario' => false]);
                }

                $solicitacao = Solicitacao::create([
                    'tipo_atendimento_id' => $tipo->id,
                    'nome' => $dados['nome'],
                    'cpf' => $dados['cpf'],
                    'matricula' => $dados['matricula'],
                    'telefone' => $dados['telefone'],
                    'email' => $dados['email'],
                    'dados_formulario' => $dados['dados_formulario'],
                    'status' => 'pendente',
                    'admin_id' => auth('admin')->id(),
                ]);

                $pdfPath = 'SolicitacaoAnexos/licenca-sem-vencimento-' . $solicitacao->id . '-' . Str::uuid() . '.pdf';
                $pdf = Pdf::loadView('relatorios.solicitacao-licenca-sem-vencimento', compact('solicitacao'))
                    ->setPaper('a4', 'portrait');
                if (!Storage::disk('local')->put($pdfPath, $pdf->output())) {
                    throw new \RuntimeException('Não foi possível salvar o PDF da licença.');
                }
                $solicitacao->update(['anexo' => $pdfPath]);
            });
        } catch (\Throwable $e) {
            if ($pdfPath) {
                Storage::disk('local')->delete($pdfPath);
            }
            Log::error('Erro ao criar licença sem vencimento', ['error' => $e->getMessage()]);

            return back()->withErrors(['error' => 'Não foi possível criar a licença e gerar o PDF. Tente novamente.'])->withInput();
        }

        if ($this->isLicencaSemVencimento(session('dados_solicitacao', []))) {
            session()->forget('dados_solicitacao');
        }

        return redirect()->route('licenca-sem-vencimento.index')
            ->with('success', 'Licença criada. Abra o PDF na lista para imprimir e colher a assinatura do servidor.');
    }

    public function licencaPdf(Solicitacao $solicitacao)
    {
        abort_unless($this->isLicencaSemVencimento($solicitacao->toArray()), 404);
        $disk = $this->resolveAnexoStorageDisk($solicitacao);
        abort_unless($disk, 404, 'PDF não encontrado');

        return response()->file(Storage::disk($disk)->path($solicitacao->anexo), [
            'Content-Disposition' => 'inline; filename="licenca-sem-vencimento-' . $solicitacao->id . '.pdf"',
        ]);
    }

    private function isLicencaSemVencimento(array $dados): bool
    {
        return ($dados['dados_formulario']['_formulario'] ?? null) === 'licenca-sem-vencimento';
    }

    /**
     * Exibe a página para selecionar o tipo de solicitação
     */
    public function index()
    {
        $tiposAtendimento = TipoAtendimento::comFormulario()
            ->where('nome', '<>', 'Licença Sem Vencimento')
            ->orderBy('nome')
            ->get();

        return Inertia::render('Solicitacao/Index', [
            'tiposAtendimento' => $tiposAtendimento,
        ]);
    }

    /**
     * Exibe o formulário específico para o tipo de solicitação selecionado
     */
    public function create(Request $request)
    {
        $tipoId = $request->query('tipo');

        if (!$tipoId) {
            return redirect()->route('solicitacoes.index')
                ->with('error', 'Selecione um tipo de solicitação.');
        }

        $tipoAtendimento = TipoAtendimento::findOrFail($tipoId);

        if ($this->normalizarIdentificadorTipo($tipoAtendimento->nome) === 'LICENCASEMVENCIMENTO') {
            return redirect()->route('licenca-sem-vencimento.create');
        }

        // Verifica se o tipo tem formulário habilitado
        if (!$tipoAtendimento->tem_formulario) {
            return redirect()->route('solicitacoes.index')
                ->with('error', 'Este tipo de atendimento não possui formulário de solicitação.');
        }

        return Inertia::render('Solicitacao/Formulario', [
            'tipoAtendimento' => $tipoAtendimento,
        ]);
    }

    /**
     * Salva os dados do formulário na sessão e redireciona para assinatura
     */
    public function formularioStore(Request $request)
    {
        if ($this->tipoEhLicenca($request->input('tipo_atendimento_id'))) {
            return redirect()->route('licenca-sem-vencimento.create')
                ->with('error', 'Preencha o formulário específico de Licença Sem Vencimento.');
        }

        $validated = $request->validate([
            'tipo_atendimento_id' => 'required|exists:tipo_atendimentos,id',
            'nome' => 'required|string|max:255',
            'cpf' => 'required|string|size:11',
            'email' => 'nullable|email|max:255',
            'matricula' => 'nullable|string|max:50',
            'telefone' => 'nullable|string|max:20',
            'dados_formulario' => 'nullable|array',
        ]);

        if (empty($validated['email'])) {
            return back()->withErrors([
                'email' => 'E-mail não cadastrado. Por favor, dirija-se à recepção para realizar a atualização cadastral antes de fazer a solicitação.'
            ])->withInput();
        }

        unset($validated['dados_formulario']['_formulario']);
        $this->atualizarDadosSolicitacao($validated);

        $tipoAtendimento = TipoAtendimento::find($validated['tipo_atendimento_id']);

        if ($this->deveExibirEtapaDadosApi($tipoAtendimento)) {
            return redirect()->route('solicitacoes.dados-api.form');
        }

        return redirect()->route('solicitacoes.assinar.form');
    }

    public function dadosApiForm()
    {
        $dadosSolicitacao = session('dados_solicitacao');

        if (!$dadosSolicitacao) {
            return redirect()->route('solicitacoes.index')
                ->with('error', 'Sessão expirada. Por favor, preencha o formulário novamente.');
        }

        $tipoAtendimento = TipoAtendimento::find($dadosSolicitacao['tipo_atendimento_id']);

        if (!$this->deveExibirEtapaDadosApi($tipoAtendimento)) {
            return redirect()->route('solicitacoes.assinar.form');
        }

        return Inertia::render('Solicitacao/DadosApi', [
            'dadosSolicitacao' => $dadosSolicitacao,
            'tipoAtendimento' => $tipoAtendimento,
        ]);
    }

    public function dadosApiStore()
    {
        $dadosSolicitacao = session('dados_solicitacao');

        if (!$dadosSolicitacao) {
            return redirect()->route('solicitacoes.index')
                ->with('error', 'Sessão expirada. Por favor, preencha o formulário novamente.');
        }

        $validated = request()->validate([
            'recadastramento' => 'nullable|array',
            'recadastramento.alteracoesCampos' => 'nullable|array',
            'recadastramento.novosDependentes' => 'nullable|array',
            'recadastramento.dependentesParaRemover' => 'nullable|array',
            'recadastramento.resumo' => 'nullable|array',
        ]);

        $this->atualizarDadosSolicitacao([
            'recadastramento' => $validated['recadastramento'] ?? [
                'alteracoesCampos' => [],
                'novosDependentes' => [],
                'dependentesParaRemover' => [],
                'resumo' => [
                    'totalCamposAlterados' => 0,
                    'totalNovosDependentes' => 0,
                    'totalDependentesParaRemover' => 0,
                ],
            ],
        ]);

        return redirect()->route('solicitacoes.assinar.form');
    }

    /**
     * Processa a assinatura e salva na sessão
     */
    public function assinarStore(Request $request)
    {
        $dadosSolicitacao = session('dados_solicitacao');

        if (!$dadosSolicitacao) {
            return redirect()->route('solicitacoes.index')
                ->with('error', 'Sessao expirada. Por favor, preencha o formulario novamente.');
        }

        if ($this->isLicencaSemVencimento($dadosSolicitacao)) {
            return redirect()->route('licenca-sem-vencimento.create');
        }

        $validated = $request->validate(['assinatura' => 'required|string']);
        $this->atualizarDadosSolicitacao($validated);

        return redirect()->route('solicitacoes.foto.form');
    }

    private function deveExibirEtapaDadosApi(?TipoAtendimento $tipoAtendimento): bool
    {
        $nomeTipo = $this->normalizarIdentificadorTipo($tipoAtendimento?->nome);
        $nomeAlvo = $this->normalizarIdentificadorTipo('RECADASTRAMENTO / PROVA DE VIDA');

        return $nomeTipo === $nomeAlvo;
    }

    private function normalizarIdentificadorTipo(?string $nome): string
    {
        $normalizado = Str::upper(Str::ascii(trim((string) $nome)));

        // Remove separadores e pontuação para comparar apenas conteúdo semântico.
        return preg_replace('/[^A-Z0-9]+/', '', $normalizado) ?? '';
    }

    public function assinarForm()
    {
        $dadosSolicitacao = session('dados_solicitacao');

        if ($dadosSolicitacao && $this->isLicencaSemVencimento($dadosSolicitacao)) {
            return redirect()->route('licenca-sem-vencimento.create');
        }

        if (!$dadosSolicitacao) {
            return redirect()->route('solicitacoes.index')
                ->with('error', 'Sessão expirada. Por favor, preencha o formulário novamente.');
        }

        $tipoAtendimento = TipoAtendimento::find($dadosSolicitacao['tipo_atendimento_id']);

        return Inertia::render('Solicitacao/Assinatura', [
            'dadosSolicitacao' => $dadosSolicitacao,
            'tipoAtendimento' => $tipoAtendimento,
        ]);
    }

    /**
     * Exibe a página de foto
     */
    public function fotoForm()
    {
        $dadosSolicitacao = session('dados_solicitacao');

        if (!$dadosSolicitacao) {
            return redirect()->route('solicitacoes.index')
                ->with('error', 'Sessão expirada. Por favor, preencha o formulário novamente.');
        }

        $tipoAtendimento = TipoAtendimento::find($dadosSolicitacao['tipo_atendimento_id']);

        return Inertia::render('Solicitacao/Foto', [
            'dadosSolicitacao' => $dadosSolicitacao,
            'tipoAtendimento' => $tipoAtendimento,
        ]);
    }

    /**
     * Processa a foto e salva na sessão
     */
    public function fotoStore(Request $request)
    {
        $request->validate([
            'foto' => 'required|file|image|max:5120',
        ]);

        $dadosSolicitacao = session('dados_solicitacao');

        if (!$dadosSolicitacao) {
            return redirect()->route('solicitacoes.index')
                ->with('error', 'Sessão expirada. Por favor, preencha o formulário novamente.');
        }

        $path = $request->file('foto')->store('SolicitacaoFoto', 'public');

        $this->atualizarDadosSolicitacao([
            'foto' => $path,
        ]);

        return redirect()->route('solicitacoes.finalizar');
    }

    /**
     * Finaliza a solicitação criando no banco
     */
    public function finalizar()
    {
        $dadosSolicitacao = session('dados_solicitacao');

        if (!$dadosSolicitacao) {
            return redirect()->route('solicitacoes.index')
                ->with('error', 'Sessão expirada. Por favor, preencha o formulário novamente.');
        }

        if ($this->isLicencaSemVencimento($dadosSolicitacao)) {
            return redirect()->route('licenca-sem-vencimento.create');
        }

        try {
            $tipoAtendimento = TipoAtendimento::find($dadosSolicitacao['tipo_atendimento_id']);
            $isRecadastramento = $this->deveExibirEtapaDadosApi($tipoAtendimento);

            $pdfPath = $isRecadastramento
                ? $this->gerarPdfRecadastramentoAnexo($dadosSolicitacao)
                : $this->gerarPdfAnexo($dadosSolicitacao);

            $dadosFormulario = $dadosSolicitacao['dados_formulario'] ?? [];
            if (!is_array($dadosFormulario)) {
                $dadosFormulario = [];
            }

            if (!empty($dadosSolicitacao['recadastramento'])) {
                $dadosFormulario['_recadastramento'] = $dadosSolicitacao['recadastramento'];
            }

            $solicitacao = Solicitacao::create([
                'tipo_atendimento_id' => $dadosSolicitacao['tipo_atendimento_id'],
                'nome' => $dadosSolicitacao['nome'],
                'cpf' => $dadosSolicitacao['cpf'],
                'email' => $dadosSolicitacao['email'] ?? null,
                'matricula' => $dadosSolicitacao['matricula'] ?? null,
                'telefone' => $dadosSolicitacao['telefone'] ?? null,
                'dados_formulario' => $dadosFormulario,
                'anexo' => $pdfPath,
                'status' => 'pendente',
            ]);

            OpenOneDocProtocolJob::dispatch($solicitacao->id);

            // Envio de email para ambos os emails (antigo e novo) se for recadastramento
            $emailsParaEnviar = [];
            if (!empty($solicitacao->email)) {
                $emailsParaEnviar[] = $solicitacao->email;
            }
            if ($isRecadastramento && !empty($dadosSolicitacao['recadastramento']['alteracoesCampos'])) {
                foreach ($dadosSolicitacao['recadastramento']['alteracoesCampos'] as $alteracao) {
                    if (
                        isset($alteracao['chave']) &&
                        (strtoupper($alteracao['chave']) === 'EMAIL' || preg_match('/EMAIL$/i', $alteracao['chave'])) &&
                        !empty($alteracao['valorNovo'])
                    ) {
                        $novoEmail = $alteracao['valorNovo'];
                        if (filter_var($novoEmail, FILTER_VALIDATE_EMAIL) && !in_array($novoEmail, $emailsParaEnviar)) {
                            $emailsParaEnviar[] = $novoEmail;
                        }
                    }
                }
            }

            if (!empty($emailsParaEnviar)) {
                try {
                    $solicitacao->load('tipoAtendimento');
                    foreach ($emailsParaEnviar as $emailDestino) {
                        Mail::to($emailDestino)->send(new SolicitacaoConfirmadaMail($solicitacao));
                    }
                } catch (\Throwable $e) {
                    Log::warning('Falha ao enviar email de confirmação da solicitação', [
                        'solicitacao_id' => $solicitacao->id,
                        'emails' => $emailsParaEnviar,
                        'error' => $e->getMessage(),
                    ]);
                }
            }

            session()->forget('dados_solicitacao');

            return redirect()->route('solicitacoes.sucesso', ['solicitacao' => $solicitacao->id]);
        } catch (\Exception $e) {
            Log::error('Erro ao criar solicitação', [
                'error' => $e->getMessage(),
                'data' => $dadosSolicitacao
            ]);

            return back()->withErrors(['error' => 'Ocorreu um erro ao processar sua solicitação. Tente novamente.'])->withInput();
        }
    }

    /**
     * Armazena a solicitação no banco de dados (usado diretamente se necessário)
     */
    public function store(Request $request)
    {
        if ($this->tipoEhLicenca($request->input('tipo_atendimento_id'))) {
            return response()->json(['message' => 'Utilize o formulário específico de Licença Sem Vencimento.'], 422);
        }

        $validated = $request->validate([
            'tipo_atendimento_id' => 'required|integer',
            'nome' => 'required|string|max:255',
            'cpf' => 'required|string|max:20',
            'email' => 'nullable|email|max:255',
            'matricula' => 'nullable|string|max:50',
            'telefone' => 'nullable|string|max:30',
            'dados_formulario' => 'nullable|array',
            'observacoes' => 'nullable|string|max:1000',
            'assinatura' => 'required|string',
            'foto' => 'nullable',
        ]);

        unset($validated['dados_formulario']['_formulario']);

        try {

            if ($request->hasFile('foto')) {
                $fotoPath = $request->file('foto')->store('SolicitacaoFoto', 'public');
                $validated['foto'] = $fotoPath;
            }

            $pdfPath = $this->gerarPdfAnexo($validated);

            $solicitacao = Solicitacao::create([
                'tipo_atendimento_id' => (int) $validated['tipo_atendimento_id'],
                'nome' => $validated['nome'],
                'cpf' => preg_replace('/\D+/', '', $validated['cpf']),
                'email' => $validated['email'] ?? null,
                'matricula' => $validated['matricula'] ?? null,
                'telefone' => $validated['telefone'] ?? null,
                'dados_formulario' => $validated['dados_formulario'] ?? [],
                'observacoes' => $validated['observacoes'] ?? null,
                'anexo' => $pdfPath,
                'onedoc_status' => null,
            ]);

            OpenOneDocProtocolJob::dispatch($solicitacao->id);

            return response()->json([
                'success' => true,
                'solicitacao_id' => $solicitacao->id,
            ]);
        } catch (\Throwable $e) {
            Log::error('Erro ao criar solicitação', [
                'error' => $e->getMessage(),
                'data' => $validated,
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Erro ao criar solicitação.',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Exibe página de sucesso após criação da solicitação
     */
    public function sucesso(Solicitacao $solicitacao)
    {
        if ($this->isLicencaSemVencimento($solicitacao->toArray())) {
            return redirect()->route('licenca-sem-vencimento.index');
        }

        $solicitacao->load('tipoAtendimento');

        return Inertia::render('Solicitacao/Sucesso', [
            'solicitacao' => [
                'id' => $solicitacao->id,
                'tipo' => $solicitacao->tipoAtendimento->nome,
                'nome' => $solicitacao->nome,
                'status' => $solicitacao->status,
                'created_at' => $solicitacao->created_at->format('d/m/Y H:i'),
            ],
        ]);
    }

    public function atenderSolicitacao(Request $request)
    {
        $filtros = [
            'busca' => trim((string) $request->query('busca', '')),
            'tipo_atendimento_id' => $request->query('tipo_atendimento_id'),
            'data_inicio' => $request->query('data_inicio'),
            'data_fim' => $request->query('data_fim'),
        ];

        $consultaBase = Solicitacao::with(['tipoAtendimento', 'admin'])
            ->when($filtros['busca'] !== '', function ($query) use ($filtros) {
                $termo = $filtros['busca'];

                $query->where(function ($subQuery) use ($termo) {
                    $subQuery->where('nome', 'like', "%{$termo}%")
                        ->orWhere('cpf', 'like', "%{$termo}%")
                        ->orWhere('matricula', 'like', "%{$termo}%")
                        ->orWhere('email', 'like', "%{$termo}%");
                });
            })
            ->when(!empty($filtros['tipo_atendimento_id']), function ($query) use ($filtros) {
                $query->where('tipo_atendimento_id', $filtros['tipo_atendimento_id']);
            })
            ->when(!empty($filtros['data_inicio']), function ($query) use ($filtros) {
                $query->whereDate('created_at', '>=', $filtros['data_inicio']);
            })
            ->when(!empty($filtros['data_fim']), function ($query) use ($filtros) {
                $query->whereDate('created_at', '<=', $filtros['data_fim']);
            });

        $solicitacoesPendentes = (clone $consultaBase)
            ->pendentesParaAtendimento()
            ->orderBy('created_at', 'desc')
            ->paginate(20, ['*'], 'pendentes_page')
            ->withQueryString();

        $solicitacoesEnviadas = (clone $consultaBase)
            ->where('status', 'enviado')
            ->orderBy('created_at', 'desc')
            ->paginate(20, ['*'], 'enviadas_page')
            ->withQueryString();

        $tiposAtendimento = TipoAtendimento::comFormulario()
            ->orderBy('nome')
            ->get(['id', 'nome']);

        $filaJobs = app('queue')->size();

        return Inertia::render('Autenticado/Solicitacao/Index', [
            'solicitacoesPendentes' => $solicitacoesPendentes,
            'solicitacoesEnviadas' => $solicitacoesEnviadas,
            'tiposAtendimento' => $tiposAtendimento,
            'filtros' => $filtros,
            'filaJobs' => $filaJobs,
        ]);
    }

    /**
     * Marca uma solicitação como enviada
     */
    public function marcarEnviado(Solicitacao $solicitacao)
    {
        $solicitacao->update([
            'status' => 'enviado',
            'admin_id' => auth('admin')->id(),
        ]);

        return redirect()->back()->with('success', 'Solicitação marcada como enviada.');
    }

    /**
     * Gera PDF da solicitação
     */
    public function gerarPdf(Solicitacao $solicitacao)
    {
        if ($this->isLicencaSemVencimento($solicitacao->toArray())) {
            $disk = $this->resolveAnexoStorageDisk($solicitacao);
            abort_unless($disk, 404, 'PDF não encontrado');

            return Storage::disk($disk)->download($solicitacao->anexo, 'licenca-sem-vencimento-' . $solicitacao->id . '.pdf');
        }

        $solicitacao->load('tipoAtendimento', 'admin');

        $pdf = Pdf::loadView('relatorios.solicitacao', [
            'solicitacao' => $solicitacao
        ]);

        $pdf->setPaper('a4', 'portrait');

        return $pdf->download('solicitacao-' . $solicitacao->id . '.pdf');
    }

    /**
     * Visualiza o PDF anexo da solicitação
     */
    public function visualizarPdf(Solicitacao $solicitacao)
    {
        $diskName = $this->resolveAnexoStorageDisk($solicitacao);

        if (!$diskName) {
            abort(404, 'PDF não encontrado');
        }

        return response()->file(Storage::disk($diskName)->path($solicitacao->anexo));
    }

    public function visualizarAnexoOneDoc(Request $request, Solicitacao $solicitacao, ?int $expires = null, ?string $token = null, ?string $filename = null)
    {
        if (!$this->validarTokenAnexoOneDoc($request, $solicitacao, $expires, $token)) {
            Log::warning('OneDoc anexo bloqueado por token invalido', [
                'solicitacao_id' => $solicitacao->id,
                'ip' => $request->ip(),
                'user_agent' => $request->userAgent(),
                'expires' => $expires ?? $request->query('expires'),
                'filename' => $filename,
            ]);

            abort(403, 'Link invalido');
        }

        if (!$this->podeBaixarAnexoOneDoc($solicitacao)) {
            Log::warning('OneDoc anexo bloqueado por status', [
                'solicitacao_id' => $solicitacao->id,
                'status' => $solicitacao->status,
                'onedoc_opened_at' => optional($solicitacao->onedoc_opened_at)->toDateTimeString(),
            ]);

            abort(403, 'Anexo indisponivel');
        }

        $diskName = $this->resolveAnexoStorageDisk($solicitacao);

        if (!$diskName) {
            Log::warning('OneDoc anexo nao encontrado', [
                'solicitacao_id' => $solicitacao->id,
                'path' => $solicitacao->anexo,
            ]);

            abort(404, 'PDF nao encontrado');
        }

        // Log::info('OneDoc anexo acessado', [
        //     'solicitacao_id' => $solicitacao->id,
        //     'disk' => $diskName,
        //     'path' => $solicitacao->anexo,
        //     'ip' => $request->ip(),
        //     'user_agent' => $request->userAgent(),
        // ]);

        return response()->file(Storage::disk($diskName)->path($solicitacao->anexo), [
            'Content-Type' => 'application/pdf',
        ]);
    }

    private function validarTokenAnexoOneDoc(Request $request, Solicitacao $solicitacao, ?int $routeExpires = null, ?string $routeToken = null): bool
    {
        $expires = $routeExpires ?? (int) $request->query('expires', 0);
        $token = $routeToken ?? (string) $request->query('token', '');

        if ($expires <= 0 || $token === '' || $expires < now()->getTimestamp()) {
            return false;
        }

        $expected = substr(hash_hmac('sha256', "{$solicitacao->id}|{$expires}", (string) config('app.key')), 0, 32);

        return hash_equals($expected, $token);
    }

    private function podeBaixarAnexoOneDoc(Solicitacao $solicitacao): bool
    {
        if ($solicitacao->status !== 'enviado') {
            return true;
        }

        if (!$solicitacao->onedoc_opened_at) {
            return false;
        }

        $graceMinutes = max(0, (int) config('onedoc.anexo_download_grace_minutes', 30));

        return $solicitacao->onedoc_opened_at->greaterThanOrEqualTo(now()->subMinutes($graceMinutes));
    }

    private function resolveAnexoStorageDisk(Solicitacao $solicitacao): ?string
    {
        if (!$solicitacao->anexo) {
            return null;
        }

        foreach (['local', 'public'] as $diskName) {
            if (Storage::disk($diskName)->exists($solicitacao->anexo)) {
                return $diskName;
            }
        }

        return null;
    }

    private function gerarPdfAnexo(array $dados)
    {
        // Gera um ID temporário único baseado no timestamp
        $idTemp = 'SOL-' . date('YmdHis') . '-' . substr(uniqid(), -4);

        // Cria uma solicitação temporária para a view do PDF
        $solicitacaoTemp = (object) [
            'id' => $idTemp,
            'nome' => $dados['nome'],
            'cpf' => $dados['cpf'],
            'email' => $dados['email'] ?? null,
            'matricula' => $dados['matricula'] ?? null,
            'telefone' => $dados['telefone'] ?? null,
            'dados_formulario' => $dados['dados_formulario'] ?? [],
            'assinatura' => $dados['assinatura'],
            'foto' => $dados['foto'] ?? null,
            'status' => 'pendente',
            'created_at' => now(),
            'tipoAtendimento' => (object) [
                'nome' => TipoAtendimento::find($dados['tipo_atendimento_id'])->nome ?? 'N/A'
            ],
            'admin' => null,
        ];

        $pdf = Pdf::loadView('relatorios.solicitacao', [
            'solicitacao' => $solicitacaoTemp
        ]);

        $pdf->setPaper('a4', 'portrait');

        $filename = 'solicitacao-' . time() . '-' . uniqid() . '.pdf';
        $path = 'SolicitacaoAnexos/' . $filename;

        Storage::disk('local')->put($path, $pdf->output());

        return $path;
    }

    private function gerarPdfRecadastramentoAnexo(array $dados): string
    {
        $recadastramento = $dados['recadastramento'] ?? null;
        if (!is_array($recadastramento)) {
            $recadastramento = [];
        }

        $alteracoesCampos = $recadastramento['alteracoesCampos'] ?? [];
        $novosDependentes = $recadastramento['novosDependentes'] ?? [];
        $dependentesParaRemover = $recadastramento['dependentesParaRemover'] ?? [];
        $dadosFormulario = $dados['dados_formulario'] ?? [];
        if (!is_array($dadosFormulario)) {
            $dadosFormulario = [];
        }
        $alteracoesCampos = $this->normalizarAlteracoesRecadastramentoParaPdf(
            is_array($alteracoesCampos) ? $alteracoesCampos : []
        );
        $alteracoesClassificadas = $this->classificarAlteracoesRecadastramento($alteracoesCampos);
        $alteracoesDependentesAgrupadas = $this->agruparAlteracoesDependentes(
            $alteracoesClassificadas['dependentes'],
            $dadosFormulario
        );
        $fotoPath = !empty($dados['foto']) ? public_path('storage/' . $dados['foto']) : null;

        $pdf = Pdf::loadView('relatorios.solicitacao-recadastramento', [
            'dadosBasicos' => [
                'nome' => $dados['nome'] ?? '',
                'email' => $dados['email'] ?? '',
                'cpf' => $dados['cpf'] ?? '',
                'telefone' => $dados['telefone'] ?? '',
                'matricula' => $dados['matricula'] ?? '',
            ],
            'alteracoesDadosPessoais' => $alteracoesClassificadas['dadosPessoais'],
            'alteracoesDependentesAgrupadas' => $alteracoesDependentesAgrupadas,
            'novosDependentes' => is_array($novosDependentes) ? $novosDependentes : [],
            'dependentesParaRemover' => is_array($dependentesParaRemover) ? $dependentesParaRemover : [],
            'assinatura' => $dados['assinatura'] ?? null,
            'foto' => $fotoPath && file_exists($fotoPath) ? $fotoPath : null,
            'geradoEm' => now(),
        ]);

        $pdf->setPaper('a4', 'portrait');

        $filename = 'solicitacao-recadastramento-' . time() . '-' . uniqid() . '.pdf';
        $path = 'SolicitacaoAnexos/' . $filename;

        Storage::disk('local')->put($path, $pdf->output());

        return $path;
    }

    private function atualizarDadosSolicitacao(array $dados): void
    {
        $atuais = session('dados_solicitacao', []);
        session(['dados_solicitacao' => array_merge($atuais, $dados)]);
    }

    private function tipoEhLicenca(mixed $tipoId): bool
    {
        if (!is_numeric($tipoId)) {
            return false;
        }

        return $this->normalizarIdentificadorTipo(TipoAtendimento::find($tipoId)?->nome) === 'LICENCASEMVENCIMENTO';
    }

    private function normalizarAlteracoesRecadastramentoParaPdf(array $alteracoesCampos): array
    {
        return array_map(function ($alteracao) {
            if (!is_array($alteracao)) {
                return $alteracao;
            }

            $chaveFinal = $this->extrairUltimoSegmentoChave(
                Str::upper((string) ($alteracao['chave'] ?? ''))
            );

            foreach (['valorAnterior', 'valorNovo'] as $campoValor) {
                if (array_key_exists($campoValor, $alteracao)) {
                    $alteracao[$campoValor] = $this->formatarValorRecadastramentoParaPdf(
                        $chaveFinal,
                        $alteracao[$campoValor]
                    );
                }
            }

            return $alteracao;
        }, $alteracoesCampos);
    }

    private function formatarValorRecadastramentoParaPdf(string $campo, mixed $valor): mixed
    {
        if (!is_scalar($valor)) {
            return $valor;
        }

        $texto = trim((string) $valor);
        if ($texto === '') {
            return $valor;
        }

        $opcoes = $this->carregarOpcoesRecadastramentoParaPdf();

        return $opcoes[$campo][$texto] ?? $valor;
    }

    private function carregarOpcoesRecadastramentoParaPdf(): array
    {
        static $opcoes = null;

        if ($opcoes !== null) {
            return $opcoes;
        }

        $path = base_path('resources/js/Pages/Solicitacao/Utils/fieldOptions.json');
        $fieldOptions = is_file($path) ? json_decode((string) file_get_contents($path), true) : [];

        if (!is_array($fieldOptions)) {
            $fieldOptions = [];
        }

        $opcoes = [
            'RACA_COR' => $this->mapearOpcoesPorValor($fieldOptions['racaCorOptions'] ?? []),
            'ESTADO_CIVIL' => $this->mapearOpcoesPorValor($fieldOptions['estadoCivilOptions'] ?? []),
            'CAPACIDADE' => $this->mapearOpcoesPorValor($fieldOptions['capacidadeCodigoOptions'] ?? []),
            'VINCULO' => $this->mapearOpcoesPorValor($fieldOptions['vinculoCodigoOptions'] ?? []),
        ];

        return $opcoes;
    }

    private function mapearOpcoesPorValor(array $opcoes): array
    {
        $mapa = [];

        foreach ($opcoes as $opcao) {
            if (!is_array($opcao) || !array_key_exists('value', $opcao) || !array_key_exists('label', $opcao)) {
                continue;
            }

            $mapa[(string) $opcao['value']] = (string) $opcao['label'];
        }

        return $mapa;
    }

    private function classificarAlteracoesRecadastramento(array $alteracoesCampos): array
    {
        $dadosPessoais = [];
        $dependentes = [];

        foreach ($alteracoesCampos as $alteracao) {
            $chave = Str::upper((string) ($alteracao['chave'] ?? ''));
            $ehDependente = str_contains($chave, 'DEPENDENTES') || str_contains($chave, 'DEPENDENTE');

            if ($ehDependente) {
                $dependentes[] = $alteracao;
                continue;
            }

            $dadosPessoais[] = $alteracao;
        }

        return [
            'dadosPessoais' => $dadosPessoais,
            'dependentes' => $dependentes,
        ];
    }

    private function agruparAlteracoesDependentes(array $alteracoesDependentes, array $dadosFormulario): array
    {
        $dependentesOriginais = $this->extrairDependentesOriginais($dadosFormulario);
        $grupos = [];

        foreach ($alteracoesDependentes as $alteracao) {
            $chave = Str::upper((string) ($alteracao['chave'] ?? ''));
            preg_match('/DEPENDENTES?\[(\d+)\]/', $chave, $matches);
            $indice = isset($matches[1]) ? (int) $matches[1] : null;
            $chaveGrupo = $indice !== null ? (string) $indice : 'sem-indice';

            if (!isset($grupos[$chaveGrupo])) {
                $nomeOriginal = $indice !== null ? ($dependentesOriginais[$indice]['NOME'] ?? null) : null;

                $grupos[$chaveGrupo] = [
                    'indice' => $indice,
                    'titulo' => $indice !== null ? 'Dependente ' . ($indice + 1) : 'Dependente',
                    'nome' => $nomeOriginal,
                    'alteracoes' => [],
                ];
            }

            $grupos[$chaveGrupo]['alteracoes'][] = $alteracao;

            $campoFinal = $this->extrairUltimoSegmentoChave($chave);
            if ($campoFinal === 'NOME') {
                $grupos[$chaveGrupo]['nome'] = $alteracao['valorNovo'] ?: ($alteracao['valorAnterior'] ?? $grupos[$chaveGrupo]['nome']);
            }
        }

        return array_values($grupos);
    }

    private function extrairDependentesOriginais(array $dadosFormulario): array
    {
        $dependentes = $dadosFormulario['DEPENDENTES'] ?? $dadosFormulario['dependentes'] ?? [];

        return is_array($dependentes) ? $dependentes : [];
    }

    private function extrairUltimoSegmentoChave(string $chave): string
    {
        $segmentos = explode('.', $chave);
        $ultimo = end($segmentos);

        return preg_replace('/\[\d+\]/', '', (string) $ultimo) ?? '';
    }
}
