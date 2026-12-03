<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * ProductCatalog W0 permission catalog (idempotent insert-only).
 * Codes align with Routes/api.php middleware.
 */
class ProductCatalogPermissionSeeder extends Seeder
{
    public function run(): void
    {
        if (! Schema::hasTable('tenant_permissions') || ! Schema::hasTable('tenants')) {
            return;
        }

        $perms = [
            ['code' => 'product-catalog.category.view', 'name' => 'مشاهده دسته‌بندی محصول', 'action_type' => 'READ', 'description' => 'مشاهده فهرست و جزئیات دسته‌بندی‌های محصول.'],
            ['code' => 'product-catalog.category.create', 'name' => 'ایجاد دسته‌بندی محصول', 'action_type' => 'CREATE', 'description' => 'ایجاد دسته‌بندی جدید در کاتالوگ محصول.'],
            ['code' => 'product-catalog.category.update', 'name' => 'ویرایش دسته‌بندی محصول', 'action_type' => 'UPDATE', 'description' => 'ویرایش نام، کد و وضعیت دسته‌بندی.'],
            ['code' => 'product-catalog.category.delete', 'name' => 'حذف دسته‌بندی محصول', 'action_type' => 'DELETE', 'description' => 'حذف نرم دسته‌بندی بدون قالب یا زیرمجموعه.'],

            ['code' => 'product-catalog.template.view', 'name' => 'مشاهده قالب محصول', 'action_type' => 'READ', 'description' => 'مشاهده قالب‌های محصول و ویژگی‌های پایه.'],
            ['code' => 'product-catalog.template.create', 'name' => 'ایجاد قالب محصول', 'action_type' => 'CREATE', 'description' => 'ایجاد قالب محصول (و در صورت نیاز Variant پیش‌فرض).'],
            ['code' => 'product-catalog.template.update', 'name' => 'ویرایش قالب محصول', 'action_type' => 'UPDATE', 'description' => 'ویرایش نام، پرچم‌ها و چرخه عمر قالب.'],
            ['code' => 'product-catalog.template.delete', 'name' => 'حذف قالب محصول', 'action_type' => 'DELETE', 'description' => 'حذف نرم قالب و Variantهای وابسته.'],

            ['code' => 'product-catalog.variant.view', 'name' => 'مشاهده Variant محصول', 'action_type' => 'READ', 'description' => 'مشاهده SKU و Variantهای قابل فروش/انبار.'],
            ['code' => 'product-catalog.variant.create', 'name' => 'ایجاد Variant محصول', 'action_type' => 'CREATE', 'description' => 'افزودن SKU جدید زیر یک قالب.'],
            ['code' => 'product-catalog.variant.update', 'name' => 'ویرایش Variant محصول', 'action_type' => 'UPDATE', 'description' => 'ویرایش SKU، بارکد و ویژگی‌های Variant.'],
            ['code' => 'product-catalog.variant.delete', 'name' => 'حذف Variant محصول', 'action_type' => 'DELETE', 'description' => 'حذف نرم Variant (حداقل یک Variant باید بماند).'],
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
                    'module_name' => 'ProductCatalog',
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
