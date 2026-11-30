<?php

namespace Tests\Feature;

use App\Jobs\OpenOneDocProtocolJob;
use Barryvdh\DomPDF\Facade\Pdf;
use App\Models\Admin;
use App\Models\Solicitacao;
use App\Models\TipoAtendimento;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class LicencaSemVencimentoTest extends TestCase
{
    use RefreshDatabase;

    private const ASSINATURA = 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+aP1sAAAAASUVORK5CYII=';

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Mail::fake();
        Queue::fake();
        Storage::fake('local');
        foreach (['criar-solicitacoes', 'ver-solicitacoes'] as $permission) {
            Permission::firstOrCreate(['name' => $permission, 'guard_name' => 'admin']);
        }
    }

    private function atendente(array $permissions = ['criar-solicitacoes', 'ver-solicitacoes']): Admin
    {
        $admin = Admin::factory()->create([
            'name' => 'Atendente de Teste',
            'email' => 'atendente@example.test',
            'password' => bcrypt('teste1234'),
            'email_verified_at' => now(),
        ]);
        $admin->givePermissionTo($permissions);

        return $admin;
    }

    private function dados(): array
    {
        return [
            'nome' => 'Servidor de Teste',
            'cpf' => '529.982.247-25',
            'matricula' => '12345',
            'telefone' => '(38) 99999-9999',
            'email' => 'servidor@example.test',
            'dados_formulario' => [
                'cargo_efetivo' => 'Analista',
                'lotacao' => 'Secretaria de Administração',
                'whatsapp' => '(38) 98888-8888',
                'ato_autorizativo' => 'Portaria 123/2026',
                'data_ato' => '2026-11-20',
                'inicio_licenca' => '2026-12-01',
                'termino_licenca' => '2027-12-01',
                'base_contribuicao' => '5000.00',
                'aliquota' => '14.00',
                'valor_contribuicao' => '700.00',
                'competencia_inicial' => '2026-12',
                'data_formalizacao' => null,
                'numero_protocolo' => null,
                'competencia_registrada' => null,
                'observacoes' => 'Documentação conferida.',
                'responsavel_atendimento' => 'Atendente de Teste',
                'responsavel_registro' => null,
                'documentos' => ['autorizacao_licenca' => true, 'demonstrativo_remuneracao' => false],
            ],
        ];
    }

    public function test_formulario_exige_autenticacao_e_permissao(): void
    {
        $this->get(route('licenca-sem-vencimento.create'))->assertRedirect();
        $this->actingAs($this->atendente([]), 'admin')
            ->get(route('licenca-sem-vencimento.create'))->assertForbidden();
        $this->get(route('licenca-sem-vencimento.index'))->assertForbidden();
        $this->post(route('licenca-sem-vencimento.store'), $this->dados())->assertForbidden();
    }

    public function test_formulario_exibe_todas_as_declaracoes_sem_criar_tipo_no_get(): void
    {
        $this->actingAs($this->atendente(), 'admin')
            ->get(route('licenca-sem-vencimento.create'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Solicitacao/LicencaSemVencimento')
                ->has('termo.declaracoes', 11)
                ->has('termo.documentos', 2)
                ->where('rascunho', null));
        $this->assertDatabaseMissing('tipo_atendimentos', ['nome' => 'Licença Sem Vencimento']);
    }

    public function test_cria_licenca_diretamente_e_normaliza_os_dados_sem_etapa_de_assinatura(): void
    {
        $this->actingAs($this->atendente(), 'admin')
            ->withSession(['dados_solicitacao' => ['dados_formulario' => ['_formulario' => 'licenca-sem-vencimento'], 'assinatura' => 'antiga']])
            ->post(route('licenca-sem-vencimento.store'), $this->dados())
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('licenca-sem-vencimento.index'))
            ->assertSessionMissing('dados_solicitacao');

        $solicitacao = Solicitacao::sole();
        $this->assertSame('52998224725', $solicitacao->cpf);
        $this->assertSame('38999999999', $solicitacao->telefone);
        $this->assertSame('38988888888', $solicitacao->dados_formulario['whatsapp']);
        $this->assertSame('licenca-sem-vencimento', $solicitacao->dados_formulario['_formulario']);
        $this->assertArrayNotHasKey('assinatura', $solicitacao->dados_formulario);
        $this->assertArrayNotHasKey('aceite', $solicitacao->dados_formulario);
        $this->assertFalse($solicitacao->tipoAtendimento->tem_formulario);

        $this->post(route('licenca-sem-vencimento.store'), $this->dados())->assertRedirect();
        $this->assertEquals(1, TipoAtendimento::where('nome', 'Licença Sem Vencimento')->count());
        $this->get(route('licenca-sem-vencimento.create'))->assertInertia(fn (Assert $page) => $page
            ->where('rascunho', null));
    }

    public function test_impede_cpf_datas_e_valores_invalidos(): void
    {
        $dados = $this->dados();
        $dados['cpf'] = '11111111111';
        $dados['dados_formulario']['termino_licenca'] = '2026-11-01';
        $dados['dados_formulario']['base_contribuicao'] = '-1';
        $dados['dados_formulario']['aliquota'] = '101';
        $dados['dados_formulario']['competencia_inicial'] = '2026-13';

        $this->actingAs($this->atendente(), 'admin')
            ->post(route('licenca-sem-vencimento.store'), $dados)
            ->assertSessionHasErrors(['cpf', 'dados_formulario.termino_licenca', 'dados_formulario.base_contribuicao',
                'dados_formulario.aliquota', 'dados_formulario.competencia_inicial']);
        $this->assertDatabaseCount('solicitacoes', 0);
    }

    public function test_pdf_fica_disponivel_na_lista_com_espaco_para_assinatura_no_papel(): void
    {
        $this->actingAs($this->atendente(), 'admin')
            ->post(route('licenca-sem-vencimento.store'), $this->dados())->assertSessionHasNoErrors()->assertRedirect();

        $solicitacao = Solicitacao::sole();
        $this->assertSame('licenca-sem-vencimento', $solicitacao->dados_formulario['_formulario']);
        $this->assertSame('pendente', $solicitacao->status);
        Storage::disk('local')->assertExists($solicitacao->anexo);
        $this->assertStringStartsWith('%PDF-', Storage::disk('local')->get($solicitacao->anexo));
        Queue::assertNotPushed(OpenOneDocProtocolJob::class);
        Mail::assertNothingSent();

        $html = view('relatorios.solicitacao-licenca-sem-vencimento', compact('solicitacao'))->render();
        $this->assertStringContainsString('signature-space', $html);
        $this->assertStringContainsString('Assinatura do servidor', $html);
        $this->assertStringNotContainsString('data:image/png;base64', $html);
        $pdf = Pdf::loadView('relatorios.solicitacao-licenca-sem-vencimento', compact('solicitacao'))->setPaper('a4', 'portrait');
        $pdf->output();
        $this->assertSame(3, $pdf->getDomPDF()->getCanvas()->get_page_count());

        $this->get(route('solicitacoes.pdf', $solicitacao))->assertDownload('licenca-sem-vencimento-' . $solicitacao->id . '.pdf');
        $this->get(route('solicitacoes.visualizar-pdf', $solicitacao))->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->get(route('licenca-sem-vencimento.pdf', $solicitacao))->assertOk()
            ->assertHeader('Content-Type', 'application/pdf')
            ->assertHeader('Content-Disposition', 'inline; filename="licenca-sem-vencimento-' . $solicitacao->id . '.pdf"');
        $this->get(route('licenca-sem-vencimento.index'))->assertInertia(fn (Assert $page) => $page
            ->component('Autenticado/LicencasSemVencimento/Index')
            ->has('licencas.data', 1)
            ->where('licencas.data.0.id', $solicitacao->id)
            ->where('licencas.data.0.anexo', $solicitacao->anexo));
        $this->get(route('solicitacoes.sucesso', $solicitacao))->assertRedirect(route('licenca-sem-vencimento.index'));
        $this->get(route('atender.solicitacao'))->assertInertia(fn (Assert $page) => $page
            ->has('solicitacoesPendentes.data', 1)
            ->where('solicitacoesPendentes.data.0.id', $solicitacao->id)
            ->where('solicitacoesPendentesCount', 1));
        $this->assertDatabaseCount('solicitacoes', 1);
    }

    public function test_tipo_licenca_redireciona_e_rejeita_formulario_generico(): void
    {
        $tipo = TipoAtendimento::create(['nome' => 'Licença Sem Vencimento', 'tem_formulario' => true]);
        $this->actingAs($this->atendente(), 'admin')
            ->get(route('solicitacoes.create', ['tipo' => $tipo->id]))
            ->assertRedirect(route('licenca-sem-vencimento.create'));
        $this->post(route('solicitacoes.formulario.store'), ['tipo_atendimento_id' => $tipo->id])
            ->assertRedirect(route('licenca-sem-vencimento.create'));
        $this->postJson(route('solicitacoes.store'), ['tipo_atendimento_id' => $tipo->id])->assertUnprocessable();
    }

    public function test_termo_para_assinatura_manuscrita_nao_dispara_envio_automatico(): void
    {
        TipoAtendimento::create(['nome' => 'Licença Sem Vencimento', 'tem_formulario' => true, 'onedoc_enabled' => true]);
        $this->actingAs($this->atendente(), 'admin')
            ->post(route('licenca-sem-vencimento.store'), $this->dados())->assertRedirect();
        Queue::assertNotPushed(OpenOneDocProtocolJob::class);
        Mail::assertNothingSent();
    }

    public function test_solicitacoes_existentes_continuam_para_foto(): void
    {
        $tipo = TipoAtendimento::create(['nome' => 'Adiantamento 13º', 'tem_formulario' => true]);
        $this->actingAs($this->atendente(), 'admin')
            ->withSession(['dados_solicitacao' => ['tipo_atendimento_id' => $tipo->id]])
            ->post(route('solicitacoes.assinar.store'), ['assinatura' => self::ASSINATURA])
            ->assertRedirect(route('solicitacoes.foto.form'));
    }

    public function test_atendente_com_permissao_de_criar_pode_listar_e_abrir_o_pdf(): void
    {
        $this->actingAs($this->atendente(['criar-solicitacoes']), 'admin')
            ->post(route('licenca-sem-vencimento.store'), $this->dados())->assertSessionHasNoErrors()->assertRedirect();
        $this->get(route('licenca-sem-vencimento.index'))->assertOk();
        $this->get(route('licenca-sem-vencimento.pdf', Solicitacao::sole()))->assertOk();
    }

    public function test_lista_filtra_por_cpf_formatado_e_nao_inclui_outros_tipos(): void
    {
        $this->actingAs($this->atendente(), 'admin')
            ->post(route('licenca-sem-vencimento.store'), $this->dados())->assertRedirect();
        $licenca = Solicitacao::sole();
        $outro = $licenca->replicate();
        $outro->dados_formulario = [];
        $outro->save();
        $dados = $this->dados();
        $dados['cpf'] = '11144477735';
        $dados['nome'] = 'Outro Servidor';
        $this->post(route('licenca-sem-vencimento.store'), $dados)->assertRedirect();

        $this->get(route('licenca-sem-vencimento.index'))->assertInertia(fn (Assert $page) => $page->has('licencas.data', 2));
        $this->get(route('licenca-sem-vencimento.index', ['busca' => '529.982.247-25']))
            ->assertInertia(fn (Assert $page) => $page->has('licencas.data', 1)->where('licencas.data.0.id', $licenca->id));
        $this->get(route('licenca-sem-vencimento.pdf', $outro))->assertNotFound();
    }

    public function test_licenca_nao_aparece_na_selecao_do_totem(): void
    {
        TipoAtendimento::create(['nome' => 'Licença Sem Vencimento', 'tem_formulario' => true]);
        $tipo = TipoAtendimento::create(['nome' => 'Adiantamento 13º', 'tem_formulario' => true]);
        $this->actingAs($this->atendente(), 'admin')->get(route('solicitacoes.index'))
            ->assertInertia(fn (Assert $page) => $page->has('tiposAtendimento', 1)->where('tiposAtendimento.0.id', $tipo->id));
    }

    public function test_rascunho_antigo_nao_pode_passar_pelo_fluxo_de_assinatura_digital(): void
    {
        $this->actingAs($this->atendente(), 'admin')
            ->withSession(['dados_solicitacao' => ['dados_formulario' => ['_formulario' => 'licenca-sem-vencimento']]])
            ->get(route('solicitacoes.assinar.form'))->assertRedirect(route('licenca-sem-vencimento.create'));
        $this->post(route('solicitacoes.assinar.store'), ['assinatura' => self::ASSINATURA])
            ->assertRedirect(route('licenca-sem-vencimento.create'));
        $this->get(route('solicitacoes.finalizar'))->assertRedirect(route('licenca-sem-vencimento.create'));
        $this->assertDatabaseCount('solicitacoes', 0);
    }

    public function test_falha_ao_salvar_pdf_nao_deixa_registro_incompleto(): void
    {
        $disk = \Mockery::mock(\Illuminate\Contracts\Filesystem\Filesystem::class);
        $disk->shouldReceive('put')->once()->andReturnFalse();
        $disk->shouldReceive('delete')->once()->andReturnTrue();
        Storage::shouldReceive('disk')->with('local')->andReturn($disk);

        $this->actingAs($this->atendente(), 'admin')
            ->from(route('licenca-sem-vencimento.create'))
            ->post(route('licenca-sem-vencimento.store'), $this->dados())
            ->assertRedirect(route('licenca-sem-vencimento.create'))
            ->assertSessionHasErrors('error');
        $this->assertDatabaseCount('solicitacoes', 0);
        Queue::assertNothingPushed();
    }
}
