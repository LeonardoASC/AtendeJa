<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\Avaliacao;
use App\Models\ServicoAvaliacao;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\View;
use Inertia\Testing\AssertableInertia;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class AvaliacoesPdfTest extends TestCase
{
    use RefreshDatabase;

    private Admin $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = Admin::factory()->create([
            'name' => 'Atendente',
            'email' => 'atendente@example.test',
            'password' => 'teste1234',
            'email_verified_at' => now(),
        ]);
        $this->actingAs($this->admin, 'admin');
        Permission::firstOrCreate(['name' => 'ver-avaliacoes', 'guard_name' => 'admin']);
    }

    public function test_exige_permissao_para_ver_avaliacoes(): void
    {
        $this->get(route('avaliacoes.pdf'))->assertForbidden();
    }

    public function test_exporta_todas_as_paginas_do_servico_e_periodo_filtrados(): void
    {
        $this->admin->givePermissionTo('ver-avaliacoes');
        $servico = ServicoAvaliacao::create(['nome' => 'Recepção', 'slug' => 'recepcao']);
        $outro = ServicoAvaliacao::create(['nome' => 'Protocolo', 'slug' => 'protocolo']);

        $registrar = function ($servico, $data, $nota) {
            $avaliacao = new Avaliacao(['nota' => $nota, 'comentario' => 'Atendimento rápido']);
            $avaliacao->created_at = $data;
            $servico->avaliacoes()->save($avaliacao);
        };

        $registrar($servico, '2026-12-01 23:59:59', 1);
        $registrar($servico, '2026-12-02 00:00:00', 3);
        for ($i = 0; $i < 10; $i++) {
            $registrar($servico, '2026-12-03 23:59:59', 5);
        }
        $registrar($outro, '2026-12-03 12:00:00', 2);
        $registrar($servico, '2026-12-04 00:00:00', 4);

        $filtros = [
            'servico_id' => $servico->id,
            'data_inicio' => '2026-12-02',
            'data_fim' => '2026-12-03',
            'page' => 2,
        ];

        $this->withoutVite()->get(route('avaliacoes.index', $filtros))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('ultimasAvaliacoes.total', 11)
                ->has('ultimasAvaliacoes.data', 1)
                ->where('resumoNotas.3', 1)
                ->where('resumoNotas.5', 10)
            );

        View::composer('relatorios.avaliacoes', function ($view) {
            $dados = $view->getData();
            $this->assertSame('Recepção', $dados['servico']);
            $this->assertCount(11, $dados['avaliacoes']);
            $this->assertSame([5 => 10, 3 => 1], $dados['resumoNotas']->all());
            $this->assertSame(3, $dados['avaliacoes']->last()->nota);
        });

        $response = $this->get(route('avaliacoes.pdf', $filtros));

        $response->assertOk()->assertDownload()->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringStartsWith('%PDF-', $response->getContent());
    }

    public function test_gera_pdf_sem_filtros_e_sem_registros(): void
    {
        $this->admin->givePermissionTo('ver-avaliacoes');
        $this->get(route('avaliacoes.pdf'))->assertOk()->assertDownload();
    }
}
