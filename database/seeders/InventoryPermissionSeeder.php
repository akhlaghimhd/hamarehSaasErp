<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Inventory W0 permission catalog (idempotent insert-only).
 */
class InventoryPermissionSeeder extends Seeder
{
    public function run(): void
    {
        if (! Schema::hasTable('tenant_permissions') || ! Schema::hasTable('tenants')) {
            return;
        }

        $perms = [
            ['code' => 'inventory.warehouse.view', 'name' => 'مشاهده انبار', 'action_type' => 'READ', 'description' => 'مشاهده فهرست انبارها.'],
            ['code' => 'inventory.warehouse.create', 'name' => 'ایجاد انبار', 'action_type' => 'CREATE', 'description' => 'ایجاد انبار جدید.'],
            ['code' => 'inventory.warehouse.update', 'name' => 'ویرایش انبار', 'action_type' => 'UPDATE', 'description' => 'ویرایش انبار.'],
            ['code' => 'inventory.warehouse.delete', 'name' => 'حذف انبار', 'action_type' => 'DELETE', 'description' => 'حذف نرم انبار بدون موجودی.'],

            ['code' => 'inventory.location.view', 'name' => 'مشاهده موقعیت انبار', 'action_type' => 'READ', 'description' => 'مشاهده موقعیت‌های داخل انبار.'],
            ['code' => 'inventory.location.create', 'name' => 'ایجاد موقعیت انبار', 'action_type' => 'CREATE', 'description' => 'ایجاد موقعیت داخل انبار.'],

            ['code' => 'inventory.stock.view', 'name' => 'مشاهده موجودی', 'action_type' => 'READ', 'description' => 'مشاهده موجودی بر اساس Variant.'],

            ['code' => 'inventory.movement.create', 'name' => 'ثبت حرکت موجودی', 'action_type' => 'CREATE', 'description' => 'ثبت و پست رسید/حواله/انتقال/تعدیل.'],
            ['code' => 'inventory.movement.view', 'name' => 'مشاهده حرکت موجودی', 'action_type' => 'READ', 'description' => 'مشاهده حرکات موجودی.'],
        ];

        $tenantIds = DB::table('tenants')->pluck('tenant_id')->map(fn ($id) => (string) $id)->all();

        foreach ($tenantIds as $tenantId) {
            DB::statement("SELECT set_config('app.current_tenant_id', ?, false)", [$tenantId]);

            foreach ($perms as $perm) {
                $exists = DB::table('tenant_permissions')
                    ->where('tenant_id', $tenantId)
                    ->where('code', $perm['code'])
                    ->exists();

                if ($exists) {
                    continue;
                }

                DB::table('tenant_permissions')->insert([
                    'tenant_permission_id' => (string) Str::uuid(),
                    'tenant_id' => $tenantId,
                    'code' => $perm['code'],
                    'name' => $perm['name'],
                    'module_name' => 'Inventory',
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
