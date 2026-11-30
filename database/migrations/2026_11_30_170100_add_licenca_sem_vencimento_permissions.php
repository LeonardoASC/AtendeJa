<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    public function up(): void
    {
        $tables = config('permission.table_names');
        foreach (['ver', 'criar'] as $acao) {
            $nome = $acao . '-licencasSemVencimento';
            DB::table($tables['permissions'])->insertOrIgnore([
                'name' => $nome, 'guard_name' => 'admin', 'created_at' => now(), 'updated_at' => now(),
            ]);
            $novoId = DB::table($tables['permissions'])->where('name', $nome)->where('guard_name', 'admin')->value('id');
            $anteriorId = DB::table($tables['permissions'])->where('name', $acao . '-solicitacoes')->where('guard_name', 'admin')->value('id');

            // Preserva os acessos atuais uma única vez, sem depender das permissões de solicitações em runtime.
            if ($anteriorId) {
                foreach (['role_has_permissions', 'model_has_permissions'] as $pivot) {
                    foreach (DB::table($tables[$pivot])->where('permission_id', $anteriorId)->get() as $vinculo) {
                        DB::table($tables[$pivot])->insertOrIgnore([...((array) $vinculo), 'permission_id' => $novoId]);
                    }
                }
            }

            $adminId = DB::table($tables['roles'])->where('name', 'Administrador')->where('guard_name', 'admin')->value('id');
            if ($adminId) {
                DB::table($tables['role_has_permissions'])->insertOrIgnore(['role_id' => $adminId, 'permission_id' => $novoId]);
            }
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        $tables = config('permission.table_names');
        DB::table($tables['permissions'])->where('guard_name', 'admin')
            ->whereIn('name', ['ver-licencasSemVencimento', 'criar-licencasSemVencimento'])->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
