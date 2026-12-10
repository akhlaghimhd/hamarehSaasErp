<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Scenario seeder: سررسید هوشمند ۱۴۰۶ (مانا / کیوان)
 * Hybrid physical + license + optional accessory; MTO planning.
 *
 * Run after ProductCatalogDemoSeeder (or standalone):
 *   docker compose exec app php artisan db:seed --class=SmartPlanner1406DemoSeeder
 */
class SmartPlanner1406DemoSeeder extends Seeder
{
    public const SYSTEM_TENANT_ID = '00000000-0000-0000-0000-000000000001';

    public const DEMO_TENANT_ID = '3ab77cac-1343-4b13-8e14-0d887aad132a';

    public function run(): void
    {
        if (! Schema::hasTable('product_templates')) {
            $this->command?->warn('SmartPlanner1406DemoSeeder: product_templates missing — skip.');

            return;
        }

        $tenantId = $this->resolveTenantId();
        if (! $tenantId) {
            $this->command?->warn('SmartPlanner1406DemoSeeder: no tenant — skip.');

            return;
        }

        DB::statement("SELECT set_config('app.current_tenant_id', ?, false)", [$tenantId]);
        $this->command?->info("SmartPlanner1406DemoSeeder tenant_id={$tenantId}");

        DB::transaction(function () use ($tenantId) {
            $catId = $this->upsertCategory($tenantId, 'CAT-PLANNER', 'سررسید و دفتر',
                $this->upsertCategory($tenantId, 'CAT-FG-ROOT', 'محصول نهایی', null, 13),
                50
            );

            // Physical body components (MTS stock)
            $bodyManaId = $this->upsertTemplate($tenantId, [
                'code' => 'SP1406-BODY-MANA',
                'name' => 'بدنه سررسید مانا ۱۴۰۶',
                'description' => 'کاغذ و جلد پایه — انبار از قبل',
                'product_category_id' => $catId,
                'is_stockable' => true,
                'is_sellable' => false,
                'is_purchasable' => true,
                'is_manufacturable' => true,
                'lifecycle_status' => 2,
                'base_uom_code' => 'EA',
                'default_fulfillment_profile' => 1,
                'planning_strategy' => 1, // MTS
            ]);
            $bodyManaVid = $this->upsertVariant($tenantId, $bodyManaId, [
                'sku' => 'SP1406-BODY-MANA',
                'name_override' => 'بدنه مانا ۱۴۰۶',
            ]);

            $bodyKeyvanId = $this->upsertTemplate($tenantId, [
                'code' => 'SP1406-BODY-KEYVAN',
                'name' => 'بدنه سررسید کیوان ۱۴۰۶',
                'description' => 'کاغذ و جلد پایه کیوان — انبار از قبل',
                'product_category_id' => $catId,
                'is_stockable' => true,
                'is_sellable' => false,
                'is_purchasable' => true,
                'is_manufacturable' => true,
                'lifecycle_status' => 2,
                'base_uom_code' => 'EA',
                'default_fulfillment_profile' => 1,
                'planning_strategy' => 1,
            ]);
            $bodyKeyvanVid = $this->upsertVariant($tenantId, $bodyKeyvanId, [
                'sku' => 'SP1406-BODY-KEYVAN',
                'name_override' => 'بدنه کیوان ۱۴۰۶',
            ]);

            // License component (digital)
            $licId = $this->upsertTemplate($tenantId, [
                'code' => 'SP1406-LIC-SMART',
                'name' => 'لایسنس نرم‌افزار سررسید هوشمند',
                'description' => 'فعال‌سازی بخش هوشمند — بدون انبار',
                'product_category_id' => $catId,
                'is_stockable' => false,
                'is_sellable' => true,
                'is_purchasable' => false,
                'is_digital' => true,
                'is_license' => true,
                'lifecycle_status' => 2,
                'base_uom_code' => 'EA',
                'default_fulfillment_profile' => 3,
                'license_class' => 'term',
                'license_term_days' => 365,
                'digital_delivery_channel' => 'api',
            ]);
            $licVid = $this->upsertVariant($tenantId, $licId, [
                'sku' => 'SP1406-LIC-SMART',
                'name_override' => 'لایسنس سررسید هوشمند',
                'is_stockable' => false,
            ]);

            // Optional accessory
            $accId = $this->upsertTemplate($tenantId, [
                'code' => 'SP1406-ACC-PEN',
                'name' => 'قلم همراه سررسید',
                'description' => 'قلم اختیاری',
                'product_category_id' => $catId,
                'is_stockable' => true,
                'is_sellable' => true,
                'is_purchasable' => true,
                'lifecycle_status' => 2,
                'base_uom_code' => 'EA',
                'default_fulfillment_profile' => 1,
                'planning_strategy' => 1,
            ]);
            $accVid = $this->upsertVariant($tenantId, $accId, [
                'sku' => 'SP1406-ACC-PEN',
                'name_override' => 'قلم همراه',
            ]);

            // Offer bundles MTO (assemble/customize on order)
            $offerManaId = $this->upsertTemplate($tenantId, [
                'code' => 'SP1406-OFFER-MANA',
                'name' => 'سررسید هوشمند مانا ۱۴۰۶',
                'description' => 'بسته نهایی: بدنه + لایسنس + قلم اختیاری — مونتاژ/سفارشی‌سازی روی سفارش',
                'product_category_id' => $catId,
                'is_stockable' => false,
                'is_sellable' => true,
                'is_purchasable' => false,
                'is_manufacturable' => true,
                'is_bundle' => true,
                'lifecycle_status' => 2,
                'base_uom_code' => 'EA',
                'default_fulfillment_profile' => 1,
                'planning_strategy' => 2, // MTO
            ]);
            $this->upsertVariant($tenantId, $offerManaId, [
                'sku' => 'SP1406-OFFER-MANA',
                'name_override' => 'سررسید هوشمند مانا ۱۴۰۶',
                'is_stockable' => false,
            ]);

            $offerKeyvanId = $this->upsertTemplate($tenantId, [
                'code' => 'SP1406-OFFER-KEYVAN',
                'name' => 'سررسید هوشمند کیوان ۱۴۰۶',
                'description' => 'بسته نهایی کیوان: بدنه + لایسنس + قلم اختیاری',
                'product_category_id' => $catId,
                'is_stockable' => false,
                'is_sellable' => true,
                'is_purchasable' => false,
                'is_manufacturable' => true,
                'is_bundle' => true,
                'lifecycle_status' => 2,
                'base_uom_code' => 'EA',
                'default_fulfillment_profile' => 1,
                'planning_strategy' => 2,
            ]);
            $this->upsertVariant($tenantId, $offerKeyvanId, [
                'sku' => 'SP1406-OFFER-KEYVAN',
                'name_override' => 'سررسید هوشمند کیوان ۱۴۰۶',
                'is_stockable' => false,
            ]);

            if (Schema::hasTable('product_bundle_components')) {
                $this->syncBundle($tenantId, $offerManaId, [
                    ['component_variant_id' => $bodyManaVid, 'qty' => 1, 'sort_order' => 0, 'is_optional' => false],
                    ['component_variant_id' => $licVid, 'qty' => 1, 'sort_order' => 1, 'is_optional' => false],
                    ['component_variant_id' => $accVid, 'qty' => 1, 'sort_order' => 2, 'is_optional' => true],
                ]);
                $this->syncBundle($tenantId, $offerKeyvanId, [
                    ['component_variant_id' => $bodyKeyvanVid, 'qty' => 1, 'sort_order' => 0, 'is_optional' => false],
                    ['component_variant_id' => $licVid, 'qty' => 1, 'sort_order' => 1, 'is_optional' => false],
                    ['component_variant_id' => $accVid, 'qty' => 1, 'sort_order' => 2, 'is_optional' => true],
                ]);
            } else {
                $this->command?->warn('product_bundle_components missing — offers without components.');
            }
        });

        $this->command?->info('SmartPlanner1406DemoSeeder done.');
    }

    private function resolveTenantId(): ?string
    {
        $fromEnv = env('DEMO_TENANT_ID');
        if (is_string($fromEnv) && $fromEnv !== '' && DB::table('tenants')->where('tenant_id', $fromEnv)->exists()) {
            return $fromEnv;
        }
        if (DB::table('tenants')->where('tenant_id', self::DEMO_TENANT_ID)->exists()) {
            return self::DEMO_TENANT_ID;
        }
        $byCode = DB::table('tenants')->where('tenant_code', 'demo')->value('tenant_id');
        if ($byCode) {
            return (string) $byCode;
        }
        $nonSystem = DB::table('tenants')
            ->where('tenant_id', '!=', self::SYSTEM_TENANT_ID)
            ->orderBy('created_at')
            ->value('tenant_id');

        return $nonSystem ? (string) $nonSystem : null;
    }

    private function upsertCategory(string $tenantId, string $code, string $name, ?string $parentId, int $sort): string
    {
        $existing = DB::table('product_categories')
            ->where('tenant_id', $tenantId)->where('code', $code)->whereNull('deleted_at')->first();
        if ($existing) {
            return (string) $existing->product_category_id;
        }
        $id = (string) Str::uuid();
        DB::table('product_categories')->insert([
            'product_category_id' => $id,
            'tenant_id' => $tenantId,
            'parent_category_id' => $parentId,
            'code' => $code,
            'name' => $name,
            'description' => $name,
            'sort_order' => $sort,
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
            'row_version' => 1,
        ]);

        return $id;
    }

    /** @param array<string, mixed> $data */
    private function upsertTemplate(string $tenantId, array $data): string
    {
        $existing = DB::table('product_templates')
            ->where('tenant_id', $tenantId)->where('code', $data['code'])->whereNull('deleted_at')->first();

        $row = array_merge([
            'tenant_id' => $tenantId,
            'is_stockable' => true,
            'is_sellable' => true,
            'is_purchasable' => false,
            'is_manufacturable' => false,
            'is_service' => false,
            'is_digital' => false,
            'is_license' => false,
            'is_subscription' => false,
            'is_bundle' => false,
            'lifecycle_status' => 2,
            'base_uom_code' => 'EA',
            'updated_at' => now(),
            'row_version' => 1,
        ], $data);

        if ($existing) {
            unset($row['code'], $row['tenant_id']);
            DB::table('product_templates')
                ->where('product_template_id', $existing->product_template_id)
                ->update($row);

            return (string) $existing->product_template_id;
        }

        $id = (string) Str::uuid();
        $row['product_template_id'] = $id;
        $row['created_at'] = now();
        DB::table('product_templates')->insert($row);

        return $id;
    }

    /** @param array<string, mixed> $data */
    private function upsertVariant(string $tenantId, string $templateId, array $data): string
    {
        $sku = $data['sku'];
        $existing = DB::table('product_variants')
            ->where('tenant_id', $tenantId)->where('sku', $sku)->whereNull('deleted_at')->first();

        $row = array_merge([
            'tenant_id' => $tenantId,
            'product_template_id' => $templateId,
            'is_active' => true,
            'is_stockable' => true,
            'updated_at' => now(),
            'row_version' => 1,
        ], $data);

        if ($existing) {
            unset($row['sku'], $row['tenant_id']);
            DB::table('product_variants')
                ->where('product_variant_id', $existing->product_variant_id)
                ->update($row);

            return (string) $existing->product_variant_id;
        }

        $id = (string) Str::uuid();
        $row['product_variant_id'] = $id;
        $row['created_at'] = now();
        DB::table('product_variants')->insert($row);

        return $id;
    }

    /** @param list<array{component_variant_id: string, qty: float|int, sort_order: int, is_optional: bool}> $rows */
    private function syncBundle(string $tenantId, string $parentTemplateId, array $rows): void
    {
        DB::table('product_bundle_components')
            ->where('tenant_id', $tenantId)
            ->where('parent_template_id', $parentTemplateId)
            ->whereNull('deleted_at')
            ->update(['deleted_at' => now(), 'updated_at' => now()]);

        foreach ($rows as $row) {
            DB::table('product_bundle_components')->insert([
                'product_bundle_component_id' => (string) Str::uuid(),
                'tenant_id' => $tenantId,
                'parent_template_id' => $parentTemplateId,
                'component_variant_id' => $row['component_variant_id'],
                'qty' => $row['qty'],
                'sort_order' => $row['sort_order'],
                'is_optional' => $row['is_optional'],
                'created_at' => now(),
                'updated_at' => now(),
                'row_version' => 1,
            ]);
        }
    }
}
