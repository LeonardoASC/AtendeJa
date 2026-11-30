<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\LicencaSemVencimento;
use App\Models\Solicitacao;
use App\Models\TipoAtendimento;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class LicencaSemVencimentoTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Mail::fake();
        Queue::fake();
        Storage::fake('local');
        foreach (['criar-licencasSemVencimento', 'ver-licencasSemVencimento', 'criar-solicitacoes', 'ver-solicitacoes'] as $permission) {
            Permission::firstOrCreate(['name' => $permission, 'guard_name' => 'admin']);
        }
    }

    private function atendente(array $permissions = ['criar-licencasSemVencimento', 'ver-licencasSemVencimento']): Admin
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

    public function test_formulario_exige_autenticacao_e_permissoes_proprias(): void
    {
        $this->get(route('licenca-sem-vencimento.create'))->assertRedirect(route('login'));
        $this->actingAs($this->atendente(['criar-solicitacoes', 'ver-solicitacoes']), 'admin')
            ->get(route('licenca-sem-vencimento.create'))->assertForbidden();
        $this->get(route('licenca-sem-vencimento.index'))->assertForbidden();
        $this->post(route('licenca-sem-vencimento.store'), $this->dados())->assertForbidden();
    }

    public function test_formulario_usa_pagina_propria_e_nao_cria_tipo_de_atendimento(): void
    {
        $this->actingAs($this->atendente(), 'admin')->get(route('licenca-sem-vencimento.create'))
            ->assertOk()->assertInertia(fn (Assert $page) => $page
                ->component('Autenticado/LicencasSemVencimento/Create')
                ->has('termo.declaracoes', 11)->has('termo.documentos', 2)->missing('rascunho'));
        $this->assertDatabaseCount('tipo_atendimentos', 0);
    }

    public function test_cria_na_tabela_propria_sem_alterar_solicitacoes_tipos_ou_sessao_do_totem(): void
    {
        $rascunho = ['nome' => 'Pessoa de outro atendimento', 'assinatura' => 'assinatura-do-totem'];
        $this->actingAs($this->atendente(), 'admin')->withSession(['dados_solicitacao' => $rascunho])
            ->post(route('licenca-sem-vencimento.store'), $this->dados())
            ->assertSessionHasNoErrors()->assertRedirect(route('licenca-sem-vencimento.index'))
            ->assertSessionHas('dados_solicitacao', $rascunho);

        $licenca = LicencaSemVencimento::sole();
        $this->assertSame('52998224725', $licenca->cpf);
        $this->assertSame('38999999999', $licenca->telefone);
        $this->assertSame('38988888888', $licenca->whatsapp);
        $this->assertSame('Analista', $licenca->cargo_efetivo);
        $this->assertSame('5000.00', $licenca->base_contribuicao);
        $this->assertSame('2026-12-01', $licenca->inicio_licenca->toDateString());
        $this->assertStringStartsWith('LicencasSemVencimento/', $licenca->anexo);
        $this->assertDatabaseCount('solicitacoes', 0);
        $this->assertDatabaseCount('tipo_atendimentos', 0);
        Queue::assertNothingPushed();
        Mail::assertNothingSent();
    }

    public function test_impede_cpf_datas_e_valores_invalidos(): void
    {
        $dados = $this->dados();
        $dados['cpf'] = '11111111111';
        $dados['dados_formulario']['termino_licenca'] = '2026-11-01';
        $dados['dados_formulario']['base_contribuicao'] = '-1';
        $dados['dados_formulario']['aliquota'] = '101';
        $dados['dados_formulario']['competencia_inicial'] = '2026-13';
        $this->actingAs($this->atendente(), 'admin')->post(route('licenca-sem-vencimento.store'), $dados)
            ->assertSessionHasErrors(['cpf', 'dados_formulario.termino_licenca', 'dados_formulario.base_contribuicao',
                'dados_formulario.aliquota', 'dados_formulario.competencia_inicial']);
        $this->assertDatabaseCount('licencas_sem_vencimento', 0);
    }

    public function test_pdf_proprio_tem_tres_paginas_e_espaco_para_assinatura_no_papel(): void
    {
        $this->actingAs($this->atendente(), 'admin')->post(route('licenca-sem-vencimento.store'), $this->dados())
            ->assertSessionHasNoErrors()->assertRedirect();
        $licenca = LicencaSemVencimento::sole();
        $html = view('licencas-sem-vencimento.pdf', compact('licenca'))->render();
        $this->assertStringContainsString('<div class="signature-space"></div>', $html);
        $this->assertStringContainsString('Assinatura do servidor', $html);
        $this->assertStringContainsString('Portaria 123/2026', $html);
        $this->assertStringNotContainsString('data:image/png;base64', $html);
        $pdf = Pdf::loadView('licencas-sem-vencimento.pdf', compact('licenca'))->setPaper('a4', 'portrait');
        $pdf->output();
        $this->assertSame(3, $pdf->getDomPDF()->getCanvas()->get_page_count());
        $this->assertStringStartsWith('%PDF-', Storage::disk('local')->get($licenca->anexo));
        $this->get(route('licenca-sem-vencimento.pdf', $licenca))->assertOk()
            ->assertHeader('Content-Type', 'application/pdf')
            ->assertHeader('Content-Disposition', 'inline; filename="licenca-sem-vencimento-' . $licenca->id . '.pdf"');
        $this->get(route('licenca-sem-vencimento.index'))->assertInertia(fn (Assert $page) => $page
            ->component('Autenticado/LicencasSemVencimento/Index')->has('licencas.data', 1)
            ->where('licencas.data.0.anexo', $licenca->anexo)->has('licencas.data.0.inicio_licenca')
            ->missing('licencas.data.0.dados_migracao'));
    }

    public function test_criador_pode_listar_e_imprimir_e_leitor_nao_pode_criar(): void
    {
        $admin = $this->atendente(['criar-licencasSemVencimento']);
        $this->actingAs($admin, 'admin')->post(route('licenca-sem-vencimento.store'), $this->dados())
            ->assertSessionHasNoErrors()->assertRedirect();
        $this->get(route('licenca-sem-vencimento.index'))->assertOk();
        $licenca = LicencaSemVencimento::sole();
        $this->get(route('licenca-sem-vencimento.pdf', $licenca))->assertOk();
        $admin->syncPermissions(['ver-licencasSemVencimento']);
        $this->get(route('licenca-sem-vencimento.index'))->assertOk();
        $this->get(route('licenca-sem-vencimento.pdf', $licenca))->assertOk();
        $this->get(route('licenca-sem-vencimento.create'))->assertForbidden();
        $this->post(route('licenca-sem-vencimento.store'), $this->dados())->assertForbidden();
    }

    public function test_lista_filtra_por_cpf_nome_e_matricula(): void
    {
        $this->actingAs($this->atendente(), 'admin')->post(route('licenca-sem-vencimento.store'), $this->dados())->assertRedirect();
        $licenca = LicencaSemVencimento::sole();
        $dados = $this->dados();
        $dados['cpf'] = '11144477735';
        $dados['nome'] = 'Outro Servidor';
        $dados['matricula'] = '99999';
        $this->post(route('licenca-sem-vencimento.store'), $dados)->assertRedirect();
        foreach (['529.982.247-25', 'Servidor de Teste', '12345'] as $busca) {
            $this->get(route('licenca-sem-vencimento.index', compact('busca')))
                ->assertInertia(fn (Assert $page) => $page->has('licencas.data', 1)->where('licencas.data.0.id', $licenca->id));
        }
    }

    public function test_pdf_inexistente_retorna_404(): void
    {
        $this->actingAs($this->atendente(), 'admin')->get(route('licenca-sem-vencimento.pdf', 99999))->assertNotFound();
        $this->post(route('licenca-sem-vencimento.store'), $this->dados())->assertRedirect();
        $licenca = LicencaSemVencimento::sole();
        Storage::disk('local')->delete($licenca->anexo);
        $this->get(route('licenca-sem-vencimento.pdf', $licenca))->assertNotFound();
    }

    public function test_falha_ao_salvar_pdf_nao_deixa_registro_incompleto(): void
    {
        $disk = \Mockery::mock(\Illuminate\Contracts\Filesystem\Filesystem::class);
        $disk->shouldReceive('put')->once()->andReturnFalse();
        $disk->shouldReceive('delete')->once()->andReturnTrue();
        Storage::shouldReceive('disk')->with('local')->andReturn($disk);
        $this->actingAs($this->atendente(), 'admin')->from(route('licenca-sem-vencimento.create'))
            ->post(route('licenca-sem-vencimento.store'), $this->dados())
            ->assertRedirect(route('licenca-sem-vencimento.create'))->assertSessionHasErrors('error');
        $this->assertDatabaseCount('licencas_sem_vencimento', 0);
        $this->assertDatabaseCount('solicitacoes', 0);
    }

    public function test_solicitacoes_e_totem_continuam_com_seus_fluxos_originais(): void
    {
        $admin = $this->atendente(['criar-licencasSemVencimento', 'ver-solicitacoes', 'criar-solicitacoes']);
        $this->actingAs($admin, 'admin')->post(route('licenca-sem-vencimento.store'), $this->dados())->assertRedirect();
        $this->get(route('atender.solicitacao'))->assertInertia(fn (Assert $page) => $page
            ->has('solicitacoesPendentes.data', 0)->has('solicitacoesEnviadas.data', 0)->where('solicitacoesPendentesCount', 0));
        $tipo = TipoAtendimento::create(['nome' => 'Adiantamento 13º', 'tem_formulario' => true]);
        $this->get(route('solicitacoes.index'))->assertInertia(fn (Assert $page) => $page->has('tiposAtendimento', 1));
        $this->withSession(['dados_solicitacao' => ['tipo_atendimento_id' => $tipo->id]])
            ->post(route('solicitacoes.assinar.store'), ['assinatura' => 'assinatura-do-totem'])
            ->assertRedirect(route('solicitacoes.foto.form'));
    }

    public function test_migracao_transfere_apenas_licencas_preserva_pdf_e_permite_reversao(): void
    {
        Schema::drop('licencas_sem_vencimento');
        $tipo = TipoAtendimento::create(['nome' => 'Licença Sem Vencimento', 'tem_formulario' => false]);
        $dados = $this->dados();
        $antiga = Solicitacao::create([
            'tipo_atendimento_id' => $tipo->id, 'nome' => $dados['nome'], 'cpf' => '52998224725',
            'matricula' => '12345', 'telefone' => '38999999999', 'email' => $dados['email'],
            'dados_formulario' => [...$dados['dados_formulario'], '_formulario' => 'licenca-sem-vencimento'],
            'anexo' => 'SolicitacaoAnexos/arquivo-anterior.pdf',
        ]);
        DB::table('solicitacoes')->where('id', $antiga->id)->update(['onedoc_status' => 'historico-preservado']);
        Storage::disk('local')->put($antiga->anexo, '%PDF-arquivo-original');
        $outro = $antiga->replicate();
        $outro->dados_formulario = ['outro' => true];
        $outro->save();
        $migration = require database_path('migrations/2026_11_30_170000_create_licencas_sem_vencimento_table.php');
        $migration->up();

        $nova = LicencaSemVencimento::sole();
        $this->assertSame($antiga->id, $nova->id);
        $this->assertSame($antiga->anexo, $nova->anexo);
        $this->assertSame('Analista', $nova->cargo_efetivo);
        $this->assertSame('2026-12-01', $nova->inicio_licenca->toDateString());
        $this->assertDatabaseMissing('solicitacoes', ['id' => $antiga->id]);
        $this->assertDatabaseHas('solicitacoes', ['id' => $outro->id]);
        $this->assertArrayNotHasKey('dados_migracao', $nova->toArray());
        Storage::disk('local')->assertExists($antiga->anexo);
        $this->actingAs($this->atendente(), 'admin')->get(route('licenca-sem-vencimento.pdf', $nova))->assertOk();

        $migration->down();
        $this->assertDatabaseHas('solicitacoes', ['id' => $antiga->id, 'onedoc_status' => 'historico-preservado', 'anexo' => $antiga->anexo]);
        $this->assertDatabaseCount('solicitacoes', 2);
        $this->assertFalse(Schema::hasTable('licencas_sem_vencimento'));
    }

    public function test_migracao_de_permissoes_preserva_acessos_sem_dependencia_em_runtime(): void
    {
        $admin = $this->atendente(['criar-solicitacoes']);
        $role = Role::create(['name' => 'Atendimento', 'guard_name' => 'admin']);
        $role->givePermissionTo('ver-solicitacoes');
        $migration = require database_path('migrations/2026_11_30_170100_add_licenca_sem_vencimento_permissions.php');
        $migration->up();
        $this->assertTrue($admin->fresh()->hasPermissionTo('criar-licencasSemVencimento'));
        $this->assertTrue($role->fresh()->hasPermissionTo('ver-licencasSemVencimento'));
        $this->assertTrue($admin->fresh()->hasPermissionTo('criar-solicitacoes'));
    }
}
