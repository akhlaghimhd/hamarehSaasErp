<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class MarketingPermissionSeeder extends Seeder
{
    public function run(): void
    {
        if (! Schema::hasTable('tenant_permissions') || ! Schema::hasTable('tenants')) {
            return;
        }

        $perms = [
            ['code' => 'marketing.lead.view', 'name' => 'مشاهده سرنخ', 'action_type' => 'READ'],
            ['code' => 'marketing.lead.create', 'name' => 'ایجاد سرنخ', 'action_type' => 'CREATE'],
            ['code' => 'marketing.lead.update', 'name' => 'ویرایش سرنخ', 'action_type' => 'UPDATE'],
            ['code' => 'marketing.activity.manage', 'name' => 'مدیریت فعالیت سرنخ', 'action_type' => 'UPDATE'],
            ['code' => 'marketing.stage.manage', 'name' => 'مدیریت مرحله و منبع', 'action_type' => 'UPDATE'],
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
                    'module_name' => 'Marketing',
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
