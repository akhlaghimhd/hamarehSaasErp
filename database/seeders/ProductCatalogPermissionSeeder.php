<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class ProductCatalogPermissionSeeder extends Seeder
{
    public function run(): void
    {
        $perms = [
            ['code' => 'product-catalog.category.view', 'name' => 'مشاهده دسته محصول', 'action_type' => 'READ', 'description' => 'مشاهده دسته‌بندی‌های محصول.'],
            ['code' => 'product-catalog.category.create', 'name' => 'ایجاد دسته محصول', 'action_type' => 'CREATE', 'description' => 'ایجاد دسته‌بندی محصول.'],
            ['code' => 'product-catalog.category.update', 'name' => 'ویرایش دسته محصول', 'action_type' => 'UPDATE', 'description' => 'ویرایش دسته‌بندی محصول.'],
            ['code' => 'product-catalog.category.delete', 'name' => 'حذف دسته محصول', 'action_type' => 'DELETE', 'description' => 'حذف نرم دسته‌بندی محصول.'],

            ['code' => 'product-catalog.template.view', 'name' => 'مشاهده قالب محصول', 'action_type' => 'READ', 'description' => 'مشاهده قالب‌های محصول و ویژگی‌های پایه.'],
            ['code' => 'product-catalog.template.create', 'name' => 'ایجاد قالب محصول', 'action_type' => 'CREATE', 'description' => 'ایجاد قالب محصول (و در صورت نیاز Variant پیش‌فرض).'],
            ['code' => 'product-catalog.template.update', 'name' => 'ویرایش قالب محصول', 'action_type' => 'UPDATE', 'description' => 'ویرایش نام، پرچم‌ها و چرخه عمر قالب.'],
            ['code' => 'product-catalog.template.delete', 'name' => 'حذف قالب محصول', 'action_type' => 'DELETE', 'description' => 'حذف نرم قالب و Variantهای وابسته.'],

            ['code' => 'product-catalog.variant.view', 'name' => 'مشاهده Variant محصول', 'action_type' => 'READ', 'description' => 'مشاهده SKU و Variantهای قابل فروش/انبار.'],
            ['code' => 'product-catalog.variant.create', 'name' => 'ایجاد Variant محصول', 'action_type' => 'CREATE', 'description' => 'افزودن SKU جدید زیر یک قالب.'],
            ['code' => 'product-catalog.variant.update', 'name' => 'ویرایش Variant محصول', 'action_type' => 'UPDATE', 'description' => 'ویرایش SKU، بارکد و ویژگی‌های Variant.'],
            ['code' => 'product-catalog.variant.delete', 'name' => 'حذف Variant محصول', 'action_type' => 'DELETE', 'description' => 'حذف نرم Variant (حداقل یک Variant باید بماند).'],

            ['code' => 'product-catalog.attribute.view', 'name' => 'مشاهده ویژگی محصول', 'action_type' => 'READ', 'description' => 'مشاهده Attributeها (رنگ، سایز، …) و مقادیر.'],
            ['code' => 'product-catalog.attribute.create', 'name' => 'ایجاد ویژگی محصول', 'action_type' => 'CREATE', 'description' => 'تعریف Attribute و مقادیر برای ماتریس Variant.'],
            ['code' => 'product-catalog.attribute.update', 'name' => 'ویرایش ویژگی محصول', 'action_type' => 'UPDATE', 'description' => 'ویرایش Attribute و مقادیر.'],
            ['code' => 'product-catalog.attribute.delete', 'name' => 'حذف ویژگی محصول', 'action_type' => 'DELETE', 'description' => 'حذف نرم Attribute.'],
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
