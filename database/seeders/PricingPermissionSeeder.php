<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class PricingPermissionSeeder extends Seeder
{
    public function run(): void
    {
        if (! Schema::hasTable('tenant_permissions') || ! Schema::hasTable('tenants')) {
            return;
        }

        $perms = [
            ['code' => 'pricing.list.view', 'name' => 'مشاهده لیست قیمت', 'action_type' => 'READ', 'description' => 'مشاهده و resolve قیمت.'],
            ['code' => 'pricing.list.manage', 'name' => 'مدیریت لیست قیمت', 'action_type' => 'UPDATE', 'description' => 'ایجاد لیست و قلم قیمت.'],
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
                    'module_name' => 'Pricing',
                    'action_type' => $perm['action_type'],
                    'description' => $perm['description'],
                    'status' => 1,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        }
    }
}
