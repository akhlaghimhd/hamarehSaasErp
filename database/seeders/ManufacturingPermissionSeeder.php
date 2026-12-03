<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class ManufacturingPermissionSeeder extends Seeder
{
    public function run(): void
    {
        if (! Schema::hasTable('tenant_permissions') || ! Schema::hasTable('tenants')) {
            return;
        }

        $perms = [
            ['code' => 'mfg.bom.create', 'name' => 'ایجاد BOM', 'action_type' => 'CREATE'],
            ['code' => 'mfg.bom.view', 'name' => 'مشاهده BOM', 'action_type' => 'READ'],
            ['code' => 'mfg.work-center.create', 'name' => 'ایجاد مرکز کار', 'action_type' => 'CREATE'],
            ['code' => 'mfg.production.create', 'name' => 'ایجاد سفارش تولید', 'action_type' => 'CREATE'],
            ['code' => 'mfg.production.release', 'name' => 'انتشار سفارش تولید', 'action_type' => 'UPDATE'],
            ['code' => 'mfg.production.view', 'name' => 'مشاهده سفارش تولید', 'action_type' => 'READ'],
        ];

        foreach (DB::table('tenants')->pluck('tenant_id') as $tenantId) {
            $tenantId = (string) $tenantId;
            DB::statement("SELECT set_config('app.current_tenant_id', ?, false)", [$tenantId]);
            foreach ($perms as $perm) {
                if (DB::table('tenant_permissions')->where('tenant_id', $tenantId)->where('code', $perm['code'])->exists()) {
                    continue;
                }
                DB::table('tenant_permissions')->insert([
                    'tenant_permission_id' => (string) Str::uuid(),
                    'tenant_id' => $tenantId,
                    'code' => $perm['code'],
                    'name' => $perm['name'],
                    'module_name' => 'Manufacturing',
                    'action_type' => $perm['action_type'],
                    'description' => $perm['name'],
                    'status' => 1,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        }
    }
}
