<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * ProductCatalog demo/test catalog — settles PC-DEBT-I01.
 *
 * Seeds categories, attributes (COLOR/SIZE/MATERIAL), templates covering
 * product-type diversity, matrix apparel variants, batch/serial samples.
 * Target: Default Demo Tenant (same as AriaSanatDemoOrgSeeder).
 *
 * Idempotent on (tenant_id, code/sku) for active rows.
 *
 * Run:
 *   docker compose exec app php artisan db:seed --class=ProductCatalogDemoSeeder
 */
class ProductCatalogDemoSeeder extends Seeder
{
    public const SYSTEM_TENANT_ID = '00000000-0000-0000-0000-000000000001';

    public const DEMO_TENANT_ID = '3ab77cac-1343-4b13-8e14-0d887aad132a';

    public function run(): void
    {
        if (! Schema::hasTable('product_templates')) {
            $this->command?->warn('ProductCatalogDemoSeeder: product_templates missing — skip.');

            return;
        }

        $tenantId = $this->resolveTenantId();
        if (! $tenantId) {
            $this->command?->warn('ProductCatalogDemoSeeder: no tenant found — skip.');

            return;
        }

        $this->setTenantContext($tenantId);
        $this->command?->info("ProductCatalogDemoSeeder tenant_id={$tenantId}");

        DB::transaction(function () use ($tenantId) {
            $cats = $this->seedCategories($tenantId);
            $attrs = $this->seedAttributes($tenantId);
            $this->seedTemplatesAndVariants($tenantId, $cats, $attrs);
        });

        $this->command?->info('ProductCatalogDemoSeeder done (PC-DEBT-I01).');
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

    private function setTenantContext(string $tenantId): void
    {
        DB::statement("SELECT set_config('app.current_tenant_id', ?, false)", [$tenantId]);
    }

    /**
     * @return array<string, string> code => product_category_id
     */
    private function seedCategories(string $tenantId): array
    {
        $map = [];

        $rootPhysical = $this->upsertCategory($tenantId, 'CAT-PHYS', 'کالای فیزیکی', null, 10);
        $map['CAT-PHYS'] = $rootPhysical;
        $map['CAT-APPAREL'] = $this->upsertCategory($tenantId, 'CAT-APPAREL', 'پوشاک', $rootPhysical, 11);
        $map['CAT-RAW'] = $this->upsertCategory($tenantId, 'CAT-RAW', 'مواد اولیه', $rootPhysical, 12);
        $map['CAT-FG'] = $this->upsertCategory($tenantId, 'CAT-FG', 'محصول نهایی', $rootPhysical, 13);

        $rootSvc = $this->upsertCategory($tenantId, 'CAT-SVC', 'خدمات', null, 20);
        $map['CAT-SVC'] = $rootSvc;

        $rootSoft = $this->upsertCategory($tenantId, 'CAT-SOFT', 'نرم‌افزار و دیجیتال', null, 30);
        $map['CAT-SOFT'] = $rootSoft;

        $rootBundle = $this->upsertCategory($tenantId, 'CAT-BUNDLE', 'بسته‌ها', null, 40);
        $map['CAT-BUNDLE'] = $rootBundle;

        return $map;
    }

    private function upsertCategory(
        string $tenantId,
        string $code,
        string $name,
        ?string $parentId,
        int $sortOrder
    ): string {
        $existing = DB::table('product_categories')
            ->where('tenant_id', $tenantId)
            ->where('code', $code)
            ->whereNull('deleted_at')
            ->first();

        $row = [
            'tenant_id' => $tenantId,
            'parent_category_id' => $parentId,
            'code' => $code,
            'name' => $name,
            'description' => 'دسته دمو کاتالوگ — '.$name,
            'sort_order' => $sortOrder,
            'is_active' => true,
            'updated_at' => now(),
            'row_version' => 1,
        ];

        if ($existing) {
            DB::table('product_categories')
                ->where('product_category_id', $existing->product_category_id)
                ->update([
                    'parent_category_id' => $parentId,
                    'name' => $name,
                    'description' => $row['description'],
                    'sort_order' => $sortOrder,
                    'is_active' => true,
                    'updated_at' => now(),
                ]);

            return (string) $existing->product_category_id;
        }

        $id = (string) Str::uuid();
        $row['product_category_id'] = $id;
        $row['created_at'] = now();
        DB::table('product_categories')->insert($row);

        return $id;
    }

    /**
     * @return array{COLOR: array{id: string, values: array<string, string>}, SIZE: array{id: string, values: array<string, string>}, MATERIAL: array{id: string, values: array<string, string>}}
     */
    private function seedAttributes(string $tenantId): array
    {
        if (! Schema::hasTable('product_attributes')) {
            return [];
        }

        $colorId = $this->upsertAttribute($tenantId, 'COLOR', 'رنگ', 'color', 10);
        $sizeId = $this->upsertAttribute($tenantId, 'SIZE', 'سایز', 'select', 20);
        $materialId = $this->upsertAttribute($tenantId, 'MATERIAL', 'جنس', 'radio', 30);

        $colorValues = [
            'RED' => ['name' => 'قرمز', 'hex' => '#E53935', 'sort' => 1],
            'BLU' => ['name' => 'آبی', 'hex' => '#1E88E5', 'sort' => 2],
            'BLK' => ['name' => 'مشکی', 'hex' => '#212121', 'sort' => 3],
        ];
        $sizeValues = [
            'S' => ['name' => 'S', 'hex' => null, 'sort' => 1],
            'M' => ['name' => 'M', 'hex' => null, 'sort' => 2],
            'L' => ['name' => 'L', 'hex' => null, 'sort' => 3],
            'XL' => ['name' => 'XL', 'hex' => null, 'sort' => 4],
        ];
        $materialValues = [
            'COT' => ['name' => 'پنبه', 'hex' => null, 'sort' => 1],
            'POL' => ['name' => 'پلی‌استر', 'hex' => null, 'sort' => 2],
        ];

        $out = [
            'COLOR' => ['id' => $colorId, 'values' => []],
            'SIZE' => ['id' => $sizeId, 'values' => []],
            'MATERIAL' => ['id' => $materialId, 'values' => []],
        ];

        foreach ($colorValues as $code => $meta) {
            $out['COLOR']['values'][$code] = $this->upsertAttributeValue(
                $tenantId, $colorId, $code, $meta['name'], $meta['hex'], $meta['sort']
            );
        }
        foreach ($sizeValues as $code => $meta) {
            $out['SIZE']['values'][$code] = $this->upsertAttributeValue(
                $tenantId, $sizeId, $code, $meta['name'], $meta['hex'], $meta['sort']
            );
        }
        foreach ($materialValues as $code => $meta) {
            $out['MATERIAL']['values'][$code] = $this->upsertAttributeValue(
                $tenantId, $materialId, $code, $meta['name'], $meta['hex'], $meta['sort']
            );
        }

        return $out;
    }

    private function upsertAttribute(
        string $tenantId,
        string $code,
        string $name,
        string $displayType,
        int $sortOrder
    ): string {
        $existing = DB::table('product_attributes')
            ->where('tenant_id', $tenantId)
            ->where('code', $code)
            ->whereNull('deleted_at')
            ->first();

        if ($existing) {
            DB::table('product_attributes')
                ->where('product_attribute_id', $existing->product_attribute_id)
                ->update([
                    'name' => $name,
                    'display_type' => $displayType,
                    'sort_order' => $sortOrder,
                    'is_active' => true,
                    'updated_at' => now(),
                ]);

            return (string) $existing->product_attribute_id;
        }

        $id = (string) Str::uuid();
        DB::table('product_attributes')->insert([
            'product_attribute_id' => $id,
            'tenant_id' => $tenantId,
            'code' => $code,
            'name' => $name,
            'display_type' => $displayType,
            'sort_order' => $sortOrder,
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
            'row_version' => 1,
        ]);

        return $id;
    }

    private function upsertAttributeValue(
        string $tenantId,
        string $attributeId,
        string $code,
        string $name,
        ?string $colorHex,
        int $sortOrder
    ): string {
        $existing = DB::table('product_attribute_values')
            ->where('tenant_id', $tenantId)
            ->where('product_attribute_id', $attributeId)
            ->where('code', $code)
            ->whereNull('deleted_at')
            ->first();

        if ($existing) {
            DB::table('product_attribute_values')
                ->where('product_attribute_value_id', $existing->product_attribute_value_id)
                ->update([
                    'name' => $name,
                    'color_hex' => $colorHex,
                    'sort_order' => $sortOrder,
                    'is_active' => true,
                    'updated_at' => now(),
                ]);

            return (string) $existing->product_attribute_value_id;
        }

        $id = (string) Str::uuid();
        DB::table('product_attribute_values')->insert([
            'product_attribute_value_id' => $id,
            'tenant_id' => $tenantId,
            'product_attribute_id' => $attributeId,
            'code' => $code,
            'name' => $name,
            'color_hex' => $colorHex,
            'sort_order' => $sortOrder,
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
            'row_version' => 1,
        ]);

        return $id;
    }

    /**
     * @param  array<string, string>  $cats
     * @param  array<string, mixed>  $attrs
     */
    private function seedTemplatesAndVariants(string $tenantId, array $cats, array $attrs): void
    {
        // A — physical simple
        $tA = $this->upsertTemplate($tenantId, [
            'code' => 'DEMO-PHYS-SIMPLE',
            'name' => 'پیچ M8 استاندارد',
            'description' => 'کالای فیزیکی ساده — یک SKU',
            'product_category_id' => $cats['CAT-FG'] ?? null,
            'is_stockable' => true,
            'is_sellable' => true,
            'is_purchasable' => true,
            'is_manufacturable' => false,
            'lifecycle_status' => 2,
            'base_uom_code' => 'EA',
            'tax_category_code' => 'STD',
            'default_fulfillment_profile' => 1,
        ]);
        $this->upsertVariant($tenantId, $tA, [
            'sku' => 'DEMO-PHYS-SIMPLE',
            'name_override' => 'پیچ M8 استاندارد',
            'barcode' => '6260001000001',
            'weight_net' => 0.012,
            'weight_gross' => 0.015,
            'weight_uom_code' => 'KG',
            'min_order_qty' => 100,
            'order_multiple' => 50,
        ]);

        // B — apparel matrix (color × size) — no default single variant first
        $tB = $this->upsertTemplate($tenantId, [
            'code' => 'DEMO-TSHIRT',
            'name' => 'تی‌شرت سازمانی',
            'description' => 'ماتریس رنگ × سایز',
            'product_category_id' => $cats['CAT-APPAREL'] ?? null,
            'is_stockable' => true,
            'is_sellable' => true,
            'is_purchasable' => true,
            'lifecycle_status' => 2,
            'base_uom_code' => 'EA',
            'default_fulfillment_profile' => 1,
        ], createDefaultVariant: false);

        if ($attrs !== [] && Schema::hasTable('product_template_attributes')) {
            $this->attachTemplateMatrix($tenantId, $tB, $attrs, ['COLOR', 'SIZE']);
            $this->seedApparelMatrixVariants($tenantId, $tB, $attrs);
        } else {
            $this->upsertVariant($tenantId, $tB, [
                'sku' => 'DEMO-TSHIRT-DEFAULT',
                'name_override' => 'تی‌شرت سازمانی (پیش‌فرض)',
            ]);
        }

        // C — manufacturable FG
        $tC = $this->upsertTemplate($tenantId, [
            'code' => 'DEMO-MFG-PANEL',
            'name' => 'پنل مونتاژ شده',
            'description' => 'قابل ساخت — اتصال بعدی به BOM',
            'product_category_id' => $cats['CAT-FG'] ?? null,
            'is_stockable' => true,
            'is_sellable' => true,
            'is_purchasable' => false,
            'is_manufacturable' => true,
            'lifecycle_status' => 2,
            'base_uom_code' => 'EA',
            'default_fulfillment_profile' => 1,
        ]);
        $this->upsertVariant($tenantId, $tC, [
            'sku' => 'DEMO-MFG-PANEL',
            'name_override' => 'پنل مونتاژ شده',
            'requires_serial' => true,
            'weight_net' => 2.5,
            'weight_uom_code' => 'KG',
        ]);

        // D — purchasable only (raw)
        $tD = $this->upsertTemplate($tenantId, [
            'code' => 'DEMO-RAW-STEEL',
            'name' => 'ورق فولادی',
            'description' => 'فقط خرید — مواد اولیه',
            'product_category_id' => $cats['CAT-RAW'] ?? null,
            'is_stockable' => true,
            'is_sellable' => false,
            'is_purchasable' => true,
            'lifecycle_status' => 2,
            'base_uom_code' => 'KG',
            'default_fulfillment_profile' => 1,
        ]);
        $this->upsertVariant($tenantId, $tD, [
            'sku' => 'DEMO-RAW-STEEL',
            'name_override' => 'ورق فولادی',
            'requires_batch' => true,
            'weight_net' => 1,
            'weight_uom_code' => 'KG',
        ]);

        // E — sellable only
        $tE = $this->upsertTemplate($tenantId, [
            'code' => 'DEMO-SELL-ONLY',
            'name' => 'کالای مونتاژ داخلی',
            'description' => 'فقط فروش — خرید ندارد',
            'product_category_id' => $cats['CAT-FG'] ?? null,
            'is_stockable' => true,
            'is_sellable' => true,
            'is_purchasable' => false,
            'is_manufacturable' => true,
            'lifecycle_status' => 2,
            'base_uom_code' => 'EA',
        ]);
        $this->upsertVariant($tenantId, $tE, [
            'sku' => 'DEMO-SELL-ONLY',
            'name_override' => 'کالای مونتاژ داخلی',
        ]);

        // F — service
        $tF = $this->upsertTemplate($tenantId, [
            'code' => 'DEMO-SVC-INSTALL',
            'name' => 'نصب و راه‌اندازی',
            'description' => 'خدمت — غیرقابل انبار',
            'product_category_id' => $cats['CAT-SVC'] ?? null,
            'is_stockable' => false,
            'is_sellable' => true,
            'is_purchasable' => false,
            'is_service' => true,
            'lifecycle_status' => 2,
            'base_uom_code' => 'H',
            'default_fulfillment_profile' => 4,
        ]);
        $this->upsertVariant($tenantId, $tF, [
            'sku' => 'DEMO-SVC-INSTALL',
            'name_override' => 'نصب و راه‌اندازی (ساعت)',
            'is_stockable' => false,
            'min_order_qty' => 1,
        ]);

        // G — digital
        $tG = $this->upsertTemplate($tenantId, [
            'code' => 'DEMO-DIGITAL-EBOOK',
            'name' => 'کتاب الکترونیکی راهنما',
            'description' => 'دیجیتال',
            'product_category_id' => $cats['CAT-SOFT'] ?? null,
            'is_stockable' => false,
            'is_sellable' => true,
            'is_purchasable' => false,
            'is_digital' => true,
            'lifecycle_status' => 2,
            'base_uom_code' => 'EA',
            'default_fulfillment_profile' => 3,
        ]);
        $this->upsertVariant($tenantId, $tG, [
            'sku' => 'DEMO-DIGITAL-EBOOK',
            'name_override' => 'کتاب الکترونیکی راهنما',
            'is_stockable' => false,
        ]);

        // H — license
        $tH = $this->upsertTemplate($tenantId, [
            'code' => 'DEMO-LIC-ERP',
            'name' => 'لایسنس ماژول ERP',
            'description' => 'لایسنس نرم‌افزار',
            'product_category_id' => $cats['CAT-SOFT'] ?? null,
            'is_stockable' => false,
            'is_sellable' => true,
            'is_purchasable' => false,
            'is_digital' => true,
            'is_license' => true,
            'lifecycle_status' => 2,
            'base_uom_code' => 'EA',
            'default_fulfillment_profile' => 3,
        ]);
        $this->upsertVariant($tenantId, $tH, [
            'sku' => 'DEMO-LIC-ERP',
            'name_override' => 'لایسنس ماژول ERP',
            'is_stockable' => false,
        ]);

        // I — subscription
        $tI = $this->upsertTemplate($tenantId, [
            'code' => 'DEMO-SUB-SUPPORT',
            'name' => 'اشتراک پشتیبانی ماهانه',
            'description' => 'اشتراک',
            'product_category_id' => $cats['CAT-SVC'] ?? null,
            'is_stockable' => false,
            'is_sellable' => true,
            'is_purchasable' => false,
            'is_service' => true,
            'is_subscription' => true,
            'lifecycle_status' => 2,
            'base_uom_code' => 'MO',
            'default_fulfillment_profile' => 5,
        ]);
        $this->upsertVariant($tenantId, $tI, [
            'sku' => 'DEMO-SUB-SUPPORT',
            'name_override' => 'اشتراک پشتیبانی ماهانه',
            'is_stockable' => false,
        ]);

        // J — bundle flag only
        $tJ = $this->upsertTemplate($tenantId, [
            'code' => 'DEMO-BUNDLE-STARTER',
            'name' => 'بسته شروع (پرچم باندل)',
            'description' => 'is_bundle فقط — بدون اجزا (بدهی A03)',
            'product_category_id' => $cats['CAT-BUNDLE'] ?? null,
            'is_stockable' => false,
            'is_sellable' => true,
            'is_purchasable' => false,
            'is_bundle' => true,
            'lifecycle_status' => 2,
            'base_uom_code' => 'EA',
            'default_fulfillment_profile' => 1,
        ]);
        $this->upsertVariant($tenantId, $tJ, [
            'sku' => 'DEMO-BUNDLE-STARTER',
            'name_override' => 'بسته شروع',
            'is_stockable' => false,
        ]);

        // K — service + subscription combo
        $tK = $this->upsertTemplate($tenantId, [
            'code' => 'DEMO-SAAS-SEAT',
            'name' => 'صندلی SaaS سالانه',
            'description' => 'خدمت + اشتراک',
            'product_category_id' => $cats['CAT-SOFT'] ?? null,
            'is_stockable' => false,
            'is_sellable' => true,
            'is_purchasable' => false,
            'is_service' => true,
            'is_subscription' => true,
            'is_digital' => true,
            'lifecycle_status' => 2,
            'base_uom_code' => 'EA',
            'default_fulfillment_profile' => 5,
        ]);
        $this->upsertVariant($tenantId, $tK, [
            'sku' => 'DEMO-SAAS-SEAT',
            'name_override' => 'صندلی SaaS سالانه',
            'is_stockable' => false,
        ]);

        // L — digital + license
        $tL = $this->upsertTemplate($tenantId, [
            'code' => 'DEMO-LIC-DOWNLOAD',
            'name' => 'لایسنس دانلودی پلاگین',
            'description' => 'دیجیتال + لایسنس',
            'product_category_id' => $cats['CAT-SOFT'] ?? null,
            'is_stockable' => false,
            'is_sellable' => true,
            'is_purchasable' => false,
            'is_digital' => true,
            'is_license' => true,
            'lifecycle_status' => 2,
            'base_uom_code' => 'EA',
            'default_fulfillment_profile' => 3,
        ]);
        $this->upsertVariant($tenantId, $tL, [
            'sku' => 'DEMO-LIC-DOWNLOAD',
            'name_override' => 'لایسنس دانلودی پلاگین',
            'is_stockable' => false,
        ]);

        // Lifecycle samples
        $tDraft = $this->upsertTemplate($tenantId, [
            'code' => 'DEMO-DRAFT-ITEM',
            'name' => 'محصول پیش‌نویس',
            'description' => 'lifecycle=Draft',
            'product_category_id' => $cats['CAT-FG'] ?? null,
            'is_stockable' => true,
            'is_sellable' => true,
            'is_purchasable' => true,
            'lifecycle_status' => 1,
            'base_uom_code' => 'EA',
        ]);
        $this->upsertVariant($tenantId, $tDraft, [
            'sku' => 'DEMO-DRAFT-ITEM',
            'name_override' => 'محصول پیش‌نویس',
            'is_active' => false,
        ]);

        $tPhase = $this->upsertTemplate($tenantId, [
            'code' => 'DEMO-PHASEOUT',
            'name' => 'محصول در حال خروج',
            'description' => 'lifecycle=PhaseOut',
            'product_category_id' => $cats['CAT-FG'] ?? null,
            'is_stockable' => true,
            'is_sellable' => true,
            'is_purchasable' => false,
            'lifecycle_status' => 3,
            'base_uom_code' => 'EA',
        ]);
        $this->upsertVariant($tenantId, $tPhase, [
            'sku' => 'DEMO-PHASEOUT',
            'name_override' => 'محصول در حال خروج',
        ]);

        $tObs = $this->upsertTemplate($tenantId, [
            'code' => 'DEMO-OBSOLETE',
            'name' => 'محصول منسوخ',
            'description' => 'lifecycle=Obsolete',
            'product_category_id' => $cats['CAT-FG'] ?? null,
            'is_stockable' => true,
            'is_sellable' => false,
            'is_purchasable' => false,
            'lifecycle_status' => 4,
            'base_uom_code' => 'EA',
        ]);
        $this->upsertVariant($tenantId, $tObs, [
            'sku' => 'DEMO-OBSOLETE',
            'name_override' => 'محصول منسوخ',
            'is_active' => false,
        ]);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function upsertTemplate(string $tenantId, array $data, bool $createDefaultVariant = true): string
    {
        $code = $data['code'];
        $existing = DB::table('product_templates')
            ->where('tenant_id', $tenantId)
            ->where('code', $code)
            ->whereNull('deleted_at')
            ->first();

        $row = [
            'tenant_id' => $tenantId,
            'product_category_id' => $data['product_category_id'] ?? null,
            'code' => $code,
            'name' => $data['name'],
            'description' => $data['description'] ?? null,
            'is_stockable' => (bool) ($data['is_stockable'] ?? true),
            'is_sellable' => (bool) ($data['is_sellable'] ?? true),
            'is_purchasable' => (bool) ($data['is_purchasable'] ?? true),
            'is_manufacturable' => (bool) ($data['is_manufacturable'] ?? false),
            'is_service' => (bool) ($data['is_service'] ?? false),
            'is_digital' => (bool) ($data['is_digital'] ?? false),
            'is_license' => (bool) ($data['is_license'] ?? false),
            'is_subscription' => (bool) ($data['is_subscription'] ?? false),
            'is_bundle' => (bool) ($data['is_bundle'] ?? false),
            'lifecycle_status' => (int) ($data['lifecycle_status'] ?? 2),
            'base_uom_code' => $data['base_uom_code'] ?? 'EA',
            'tax_category_code' => $data['tax_category_code'] ?? null,
            'default_fulfillment_profile' => (int) ($data['default_fulfillment_profile'] ?? 1),
            'updated_at' => now(),
            'row_version' => 1,
        ];

        if ($existing) {
            $update = $row;
            unset($update['tenant_id']);
            DB::table('product_templates')
                ->where('product_template_id', $existing->product_template_id)
                ->update($update);

            return (string) $existing->product_template_id;
        }

        $id = (string) Str::uuid();
        $row['product_template_id'] = $id;
        $row['created_at'] = now();
        DB::table('product_templates')->insert($row);

        // createDefaultVariant handled by caller for clarity on matrix products
        unset($createDefaultVariant);

        return $id;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function upsertVariant(string $tenantId, string $templateId, array $data): string
    {
        $sku = $data['sku'];
        $existing = DB::table('product_variants')
            ->where('tenant_id', $tenantId)
            ->where('sku', $sku)
            ->whereNull('deleted_at')
            ->first();

        $row = [
            'tenant_id' => $tenantId,
            'product_template_id' => $templateId,
            'sku' => $sku,
            'barcode' => $data['barcode'] ?? null,
            'name_override' => $data['name_override'] ?? null,
            'is_active' => array_key_exists('is_active', $data) ? (bool) $data['is_active'] : true,
            'is_stockable' => array_key_exists('is_stockable', $data) ? $data['is_stockable'] : null,
            'valuation_method' => $data['valuation_method'] ?? null,
            'requires_batch' => (bool) ($data['requires_batch'] ?? false),
            'requires_serial' => (bool) ($data['requires_serial'] ?? false),
            'weight_net' => $data['weight_net'] ?? null,
            'weight_gross' => $data['weight_gross'] ?? null,
            'weight_uom_code' => $data['weight_uom_code'] ?? null,
            'length_val' => $data['length_val'] ?? null,
            'width_val' => $data['width_val'] ?? null,
            'height_val' => $data['height_val'] ?? null,
            'dimension_uom_code' => $data['dimension_uom_code'] ?? null,
            'min_order_qty' => $data['min_order_qty'] ?? null,
            'order_multiple' => $data['order_multiple'] ?? null,
            'notes' => $data['notes'] ?? null,
            'updated_at' => now(),
            'row_version' => 1,
        ];

        // Drop columns that may not exist on older DBs
        foreach (array_keys($row) as $col) {
            if ($col === 'tenant_id') {
                continue;
            }
            if (! Schema::hasColumn('product_variants', $col) && $col !== 'product_template_id' && $col !== 'sku') {
                // keep core always
            }
        }
        foreach (['length_val', 'width_val', 'height_val', 'dimension_uom_code', 'min_order_qty', 'order_multiple', 'notes', 'image_url'] as $opt) {
            if (array_key_exists($opt, $row) && ! Schema::hasColumn('product_variants', $opt)) {
                unset($row[$opt]);
            }
        }

        if ($existing) {
            $update = $row;
            unset($update['tenant_id']);
            DB::table('product_variants')
                ->where('product_variant_id', $existing->product_variant_id)
                ->update($update);

            return (string) $existing->product_variant_id;
        }

        $id = (string) Str::uuid();
        $row['product_variant_id'] = $id;
        $row['created_at'] = now();
        DB::table('product_variants')->insert($row);

        return $id;
    }

    /**
     * @param  array<string, mixed>  $attrs
     * @param  list<string>  $axisCodes
     */
    private function attachTemplateMatrix(string $tenantId, string $templateId, array $attrs, array $axisCodes): void
    {
        if (! Schema::hasTable('product_template_attributes')) {
            return;
        }

        // Reset matrix links for idempotent re-seed
        DB::table('product_template_attribute_values')
            ->where('tenant_id', $tenantId)
            ->where('product_template_id', $templateId)
            ->delete();
        DB::table('product_template_attributes')
            ->where('tenant_id', $tenantId)
            ->where('product_template_id', $templateId)
            ->delete();

        $seq = 0;
        foreach ($axisCodes as $axisCode) {
            if (! isset($attrs[$axisCode])) {
                continue;
            }
            $attrId = $attrs[$axisCode]['id'];
            DB::table('product_template_attributes')->insert([
                'product_template_attribute_id' => (string) Str::uuid(),
                'tenant_id' => $tenantId,
                'product_template_id' => $templateId,
                'product_attribute_id' => $attrId,
                'sequence' => $seq++,
                'created_at' => now(),
                'updated_at' => now(),
                'row_version' => 1,
            ]);

            foreach ($attrs[$axisCode]['values'] as $valueId) {
                DB::table('product_template_attribute_values')->insert([
                    'product_template_attribute_value_id' => (string) Str::uuid(),
                    'tenant_id' => $tenantId,
                    'product_template_id' => $templateId,
                    'product_attribute_id' => $attrId,
                    'product_attribute_value_id' => $valueId,
                    'created_at' => now(),
                    'updated_at' => now(),
                    'row_version' => 1,
                ]);
            }
        }
    }

    /**
     * @param  array<string, mixed>  $attrs
     */
    private function seedApparelMatrixVariants(string $tenantId, string $templateId, array $attrs): void
    {
        $colors = $attrs['COLOR']['values'] ?? [];
        $sizes = $attrs['SIZE']['values'] ?? [];
        $colorAttrId = $attrs['COLOR']['id'] ?? null;
        $sizeAttrId = $attrs['SIZE']['id'] ?? null;

        if (! $colorAttrId || ! $sizeAttrId || $colors === [] || $sizes === []) {
            $this->upsertVariant($tenantId, $templateId, [
                'sku' => 'DEMO-TSHIRT-DEFAULT',
                'name_override' => 'تی‌شرت سازمانی',
            ]);

            return;
        }

        $colorNames = ['RED' => 'قرمز', 'BLU' => 'آبی', 'BLK' => 'مشکی'];
        $sizeNames = ['S' => 'S', 'M' => 'M', 'L' => 'L', 'XL' => 'XL'];

        foreach ($colors as $colorCode => $colorValueId) {
            foreach ($sizes as $sizeCode => $sizeValueId) {
                $sku = 'DEMO-TSHIRT-'.$colorCode.'-'.$sizeCode;
                $variantId = $this->upsertVariant($tenantId, $templateId, [
                    'sku' => $sku,
                    'name_override' => 'تی‌شرت '.($colorNames[$colorCode] ?? $colorCode).' / '.($sizeNames[$sizeCode] ?? $sizeCode),
                    'barcode' => null,
                    'weight_net' => 0.25,
                    'weight_uom_code' => 'KG',
                    'min_order_qty' => 1,
                ]);

                if (! Schema::hasTable('product_variant_attribute_values')) {
                    continue;
                }

                $this->upsertVariantAttrLink($tenantId, $variantId, $colorAttrId, $colorValueId);
                $this->upsertVariantAttrLink($tenantId, $variantId, $sizeAttrId, $sizeValueId);
            }
        }
    }

    private function upsertVariantAttrLink(
        string $tenantId,
        string $variantId,
        string $attributeId,
        string $valueId
    ): void {
        $exists = DB::table('product_variant_attribute_values')
            ->where('product_variant_id', $variantId)
            ->where('product_attribute_id', $attributeId)
            ->exists();

        if ($exists) {
            DB::table('product_variant_attribute_values')
                ->where('product_variant_id', $variantId)
                ->where('product_attribute_id', $attributeId)
                ->update([
                    'product_attribute_value_id' => $valueId,
                    'tenant_id' => $tenantId,
                ]);

            return;
        }

        DB::table('product_variant_attribute_values')->insert([
            'product_variant_attribute_value_id' => (string) Str::uuid(),
            'tenant_id' => $tenantId,
            'product_variant_id' => $variantId,
            'product_attribute_id' => $attributeId,
            'product_attribute_value_id' => $valueId,
            'created_at' => now(),
            'updated_at' => now(),
            'row_version' => 1,
        ]);
    }
}
