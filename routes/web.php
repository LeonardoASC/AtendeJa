<?php

use App\Http\Controllers\ProfileController;
use Illuminate\Foundation\Application;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;
use App\Http\Controllers\SiteController;
use App\Http\Controllers\UserController;
use App\Http\Controllers\AdminController;
use App\Http\Controllers\AvaliacaoController;
use App\Http\Controllers\AvaliacaoPublicaController;
use App\Http\Controllers\TipoAtendimentoController;
use App\Http\Controllers\RoleController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\SenhaController;
use Illuminate\Support\Facades\Cache;
use App\Http\Controllers\GuicheController;
use App\Http\Controllers\RelatorioController;
use App\Http\Controllers\VoucherController;
use App\Http\Controllers\SolicitacaoController;
use App\Http\Controllers\LicencaSemVencimentoController;
use App\Http\Controllers\HistoricoAtendimentoController;
use App\Http\Controllers\VisitaTecnicaController;

Route::get('/', fn () => redirect()->route('login'))->name('site.index');
// Route::get('/senhas/{codigo}/ticket-virtual', [SenhaController::class, 'ticketVirtual'])->name('senhas.ticket-virtual');

Route::get('/senhas/{token}/ticket-virtual', [SenhaController::class, 'ticketVirtual'])->name('senhas.ticket-virtual')->whereUlid('token');

Route::middleware(['auth:admin', 'verified'])->prefix('admin')->group(function () {
    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard')->middleware('permission:ver-dashboard');
    Route::get('/ranking', [DashboardController::class, 'ranking'])->name('dashboard.ranking')->middleware('permission:ver-dashboard');
    Route::get('/telao', [SenhaController::class, 'telao'])->name('senhas.telao')->middleware('permission:ver-telao');
    Route::get('/senhas/perguntas-frequentes', [SenhaController::class, 'perguntasFrequentes'])->name('senhas.perguntas-frequentes');

    Route::get('/avaliar', [AvaliacaoPublicaController::class, 'index'])->name('avaliacoes.publico.index');
    Route::get('/avaliar/{servicoAvaliacao:slug}', [AvaliacaoPublicaController::class, 'show'])->name('avaliacoes.publico.show');
    Route::post('/avaliar/{servicoAvaliacao:slug}', [AvaliacaoPublicaController::class, 'store'])->name('avaliacoes.publico.store')->middleware('throttle:120,1');
    Route::get('/avaliar/{servicoAvaliacao:slug}/sucesso', [AvaliacaoPublicaController::class, 'sucesso'])->name('avaliacoes.publico.sucesso');

    Route::resource('tipo-atendimentos', TipoAtendimentoController::class)->middleware('permission:ver-tipoAtendimento');

    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');

    Route::resource('users', UserController::class)->middleware('permission:ver-usuarios');
    Route::resource('admins', AdminController::class)->middleware('permission:ver-admin');
    Route::resource('roles', RoleController::class)->middleware('permission:ver-cargos');
    Route::get('/avaliacoes', [AvaliacaoController::class, 'index'])->name('avaliacoes.index')->middleware('permission:ver-avaliacoes');
    Route::get('/avaliacoes/pdf', [AvaliacaoController::class, 'gerarPdf'])->name('avaliacoes.pdf')->middleware('permission:ver-avaliacoes');
    Route::post('/avaliacoes', [AvaliacaoController::class, 'store'])->name('avaliacoes.store')->middleware('permission:criar-avaliacoes');
    Route::put('/avaliacoes/{servicoAvaliacao}', [AvaliacaoController::class, 'update'])->name('avaliacoes.update')->middleware('permission:editar-avaliacoes');
    Route::delete('/avaliacoes/{servicoAvaliacao}', [AvaliacaoController::class, 'destroy'])->name('avaliacoes.destroy')->middleware('permission:excluir-avaliacoes');
    Route::post('/avaliacoes/reordenar', [AvaliacaoController::class, 'reordenar'])->name('avaliacoes.reordenar')->middleware('permission:ver-avaliacoes');

    Route::resource('senhas', SenhaController::class)->middleware('permission:ver-senhas');
    Route::post('/senhas/chamar', [SenhaController::class, 'chamar'])->name('senhas.chamar')->middleware('permission:editar-senhas');
    Route::post('/senhas/{senha}/finalizar', [SenhaController::class, 'finalizar'])->name('senhas.finalizar')->middleware('permission:editar-senhas');
    Route::post('/senhas/{senha}/cancelar', [SenhaController::class, 'cancelar'])->name('senhas.cancelar')->middleware('permission:editar-senhas');
    Route::post('/senhas/{senha}/chamar', [SenhaController::class, 'chamarSenha'])->name('senhas.chamarSenha')->middleware('permission:editar-senhas');

    Route::get('/solicitacoes', [SolicitacaoController::class, 'index'])->name('solicitacoes.index')->middleware('permission:criar-solicitacoes');
    Route::get('/licenca-sem-vencimento', [LicencaSemVencimentoController::class, 'index'])->name('licenca-sem-vencimento.index')->middleware('permission:ver-licencasSemVencimento|criar-licencasSemVencimento');
    Route::get('/licenca-sem-vencimento/criar', [LicencaSemVencimentoController::class, 'create'])->name('licenca-sem-vencimento.create')->middleware('permission:criar-licencasSemVencimento');
    Route::post('/licenca-sem-vencimento', [LicencaSemVencimentoController::class, 'store'])->name('licenca-sem-vencimento.store')->middleware('permission:criar-licencasSemVencimento');
    Route::get('/licenca-sem-vencimento/{licencaSemVencimento}/pdf', [LicencaSemVencimentoController::class, 'pdf'])->name('licenca-sem-vencimento.pdf')->middleware('permission:ver-licencasSemVencimento|criar-licencasSemVencimento');
    Route::get('/solicitacoes/criar', [SolicitacaoController::class, 'create'])->name('solicitacoes.create')->middleware('permission:criar-solicitacoes');
    Route::post('/solicitacoes/formulario', [SolicitacaoController::class, 'formularioStore'])->name('solicitacoes.formulario.store')->middleware('permission:criar-solicitacoes');
    Route::get('/solicitacoes/dados-api', [SolicitacaoController::class, 'dadosApiForm'])->name('solicitacoes.dados-api.form')->middleware('permission:criar-solicitacoes');
    Route::post('/solicitacoes/dados-api', [SolicitacaoController::class, 'dadosApiStore'])->name('solicitacoes.dados-api.store')->middleware('permission:criar-solicitacoes');
    Route::get('/solicitacoes/assinar', [SolicitacaoController::class, 'assinarForm'])->name('solicitacoes.assinar.form')->middleware('permission:criar-solicitacoes');
    Route::post('/solicitacoes/assinar', [SolicitacaoController::class, 'assinarStore'])->name('solicitacoes.assinar.store')->middleware('permission:criar-solicitacoes');
    Route::get('/solicitacoes/foto', [SolicitacaoController::class, 'fotoForm'])->name('solicitacoes.foto.form')->middleware('permission:criar-solicitacoes');
    Route::post('/solicitacoes/foto', [SolicitacaoController::class, 'fotoStore'])->name('solicitacoes.foto.store')->middleware('permission:criar-solicitacoes');
    Route::get('/solicitacoes/finalizar', [SolicitacaoController::class, 'finalizar'])->name('solicitacoes.finalizar')->middleware('permission:criar-solicitacoes');
    Route::post('/solicitacoes', [SolicitacaoController::class, 'store'])->name('solicitacoes.store')->middleware('permission:criar-solicitacoes');
    Route::get('/solicitacoes/{solicitacao}/sucesso', [SolicitacaoController::class, 'sucesso'])->name('solicitacoes.sucesso')->middleware('permission:criar-solicitacoes');

    Route::get('/atender-solicitacao', [SolicitacaoController::class, 'atenderSolicitacao'])->name('atender.solicitacao')->middleware('permission:ver-solicitacoes');
    Route::post('/solicitacoes/{solicitacao}/marcar-enviado', [SolicitacaoController::class, 'marcarEnviado'])->name('solicitacoes.marcar-enviado')->middleware('permission:editar-solicitacoes');
    Route::get('/solicitacoes/{solicitacao}/pdf', [SolicitacaoController::class, 'gerarPdf'])->name('solicitacoes.pdf')->middleware('permission:ver-solicitacoes');
    Route::get('/solicitacoes/{solicitacao}/visualizar-pdf', [SolicitacaoController::class, 'visualizarPdf'])->name('solicitacoes.visualizar-pdf')->middleware('permission:ver-solicitacoes');

    Route::get('/visitas-tecnicas', [VisitaTecnicaController::class, 'index'])->name('visitas-tecnicas.index')->middleware('permission:ver-visitasTecnicas');
    Route::get('/visitas-tecnicas/{visitaTecnica}', [VisitaTecnicaController::class, 'show'])->name('visitas-tecnicas.show')->middleware('permission:ver-visitasTecnicas');

    Route::get('/select-guiche', [GuicheController::class, 'selectGuiche'])->name('guiche.select')->middleware('permission:ver-guiche');
    Route::get('/select-guiche/{guiche:slug}', [GuicheController::class, 'guichePanel'])->name('guiche.panel')->middleware('permission:ver-guiche');
    Route::get('/historico-atendimentos', [HistoricoAtendimentoController::class, 'index'])->name('historico-atendimentos.index')->middleware('permission:ver-guiche|ver-senhas');
    Route::get('/historico-atendimentos/{senha}/historico-cidadao', [HistoricoAtendimentoController::class, 'historicoCidadao'])->name('historico-atendimentos.historico-cidadao')->middleware('permission:ver-guiche|ver-senhas');
    Route::post('/historico-atendimentos/{senha}/avaliacao', [HistoricoAtendimentoController::class, 'salvarAvaliacao'])->name('historico-atendimentos.salvar-avaliacao')->middleware('permission:ver-guiche|ver-senhas');

    Route::resource('guiches', GuicheController::class)->parameters(['guiches' => 'guiche'])->middleware('permission:ver-guiche');

    Route::get('/relatorios', [RelatorioController::class, 'index'])->name('relatorio.index')->middleware('permission:ver-relatorios');
    Route::get('/relatorios/senhas/pdf', [RelatorioController::class, 'senhasPdf'])->name('relatorios.senhas.pdf')->middleware('permission:ver-relatorios');
    Route::resource('vouchers', VoucherController::class)->middleware('permission:ver-voucher');
    Route::post('/vouchers/{voucher}/use', [VoucherController::class, 'use'])->name('vouchers.use');
    Route::post('/vouchers/import', [VoucherController::class, 'import'])->name('vouchers.import');

    Route::get('/busca-cpf/consultar', [SiteController::class, 'consultarCpf'])->name('busca.cpf.search');
});

require __DIR__ . '/auth.php';
