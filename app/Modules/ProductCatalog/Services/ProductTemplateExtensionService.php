<?php

namespace App\Modules\ProductCatalog\Services;

use App\Base\Context\TenantContext;
use App\Modules\ProductCatalog\Models\ProductTemplate;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * PC-DEBT-F03 — create/list company extensions of a shared master template.
 */
class ProductTemplateExtensionService
{
    /** @return list<array<string, mixed>> */
    public function listForShared(string $sharedTemplateId): array
    {
        ProductTemplate::where('product_template_id', $sharedTemplateId)->firstOrFail();
        if (! Schema::hasTable('product_template_extensions')) {
            return [];
        }

        return DB::table('product_template_extensions as pte')
            ->leftJoin('product_templates as pt', 'pt.product_template_id', '=', 'pte.extension_template_id')
            ->where('pte.shared_template_id', $sharedTemplateId)
            ->whereNull('pte.deleted_at')
            ->orderBy('pte.company_id')
            ->get([
                'pte.product_template_extension_id',
                'pte.shared_template_id',
                'pte.extension_template_id',
                'pte.company_id',
                'pte.inherit_variants',
                'pte.inherit_attributes',
                'pte.is_active',
                'pte.note',
                'pt.code as extension_code',
                'pt.name as extension_name',
            ])
            ->map(fn ($r) => (array) $r)
            ->all();
    }

    /**
     * Promote a standalone template to shared_master (no clone).
     */
    public function markSharedMaster(string $templateId): ProductTemplate
    {
        $tpl = ProductTemplate::where('product_template_id', $templateId)->firstOrFail();
        $mode = (int) ($tpl->catalog_share_mode ?? ProductCatalogSharePolicy::MODE_STANDALONE);
        if ($mode === ProductCatalogSharePolicy::MODE_COMPANY_EXTENSION) {
            throw new \InvalidArgumentException('قالب توسعه محلی را نمی‌توان به پایه اشتراکی تبدیل کرد.');
        }

        if (! Schema::hasColumn('product_templates', 'catalog_share_mode')) {
            throw new \RuntimeException('ستون‌های اشتراک کاتالوگ هنوز migrate نشده‌اند.');
        }

        $tpl->update([
            'catalog_share_mode' => ProductCatalogSharePolicy::MODE_SHARED_MASTER,
            'shared_from_template_id' => null,
            'row_version' => ((int) ($tpl->row_version ?? 1)) + 1,
        ]);

        return $tpl->fresh();
    }

    /**
     * Create a company-local extension shell linked to a shared master.
     *
     * @param  array{company_id: string, code: string, name: string, inherit_variants?: bool, inherit_attributes?: bool, note?: string|null}  $data
     * @return array{extension: ProductTemplate, link: array<string, mixed>}
     */
    public function createExtension(string $sharedTemplateId, array $data): array
    {
        $shared = ProductTemplate::where('product_template_id', $sharedTemplateId)->firstOrFail();
        if (! Schema::hasTable('product_template_extensions')) {
            throw new \RuntimeException('جدول توسعه قالب هنوز migrate نشده است.');
        }

        $sharedMode = (int) ($shared->catalog_share_mode ?? ProductCatalogSharePolicy::MODE_STANDALONE);
        if ($sharedMode !== ProductCatalogSharePolicy::MODE_SHARED_MASTER) {
            // auto-promote standalone to shared master for convenience
            if ($sharedMode === ProductCatalogSharePolicy::MODE_STANDALONE) {
                $shared = $this->markSharedMaster($sharedTemplateId);
            } else {
                throw new \InvalidArgumentException('فقط از روی قالب پایه اشتراکی می‌توان توسعه محلی ساخت.');
            }
        }

        $companyId = (string) ($data['company_id'] ?? '');
        if ($companyId === '' || ! Str::isUuid($companyId)) {
            throw new \InvalidArgumentException('شناسه شرکت نامعتبر است.');
        }

        $code = trim((string) ($data['code'] ?? ''));
        $name = trim((string) ($data['name'] ?? ''));
        if ($code === '' || $name === '') {
            throw new \InvalidArgumentException('کد و نام قالب توسعه الزامی است.');
        }

        $exists = DB::table('product_template_extensions')
            ->where('shared_template_id', $sharedTemplateId)
            ->where('company_id', $companyId)
            ->whereNull('deleted_at')
            ->exists();
        if ($exists) {
            throw new \InvalidArgumentException('برای این شرکت از قبل توسعه روی این قالب پایه ثبت شده است.');
        }

        if (ProductTemplate::where('code', $code)->exists()) {
            throw new \InvalidArgumentException('کد قالب تکراری است.');
        }

        $tenantId = TenantContext::getInstance()->getTenantId();
        $actor = Auth::id() ? (string) Auth::id() : null;

        return DB::transaction(function () use ($tenantId, $shared, $sharedTemplateId, $companyId, $code, $name, $data, $actor) {
            $extension = ProductTemplate::create([
                'product_template_id' => (string) Str::uuid(),
                'tenant_id' => $tenantId,
                'code' => $code,
                'name' => $name,
                'description' => $shared->description,
                'base_uom_code' => $shared->base_uom_code ?? 'EA',
                'is_stockable' => (bool) ($shared->is_stockable ?? true),
                'is_purchasable' => (bool) ($shared->is_purchasable ?? true),
                'is_sellable' => (bool) ($shared->is_sellable ?? true),
                'lifecycle_status' => 1,
                'is_active' => true,
                'catalog_share_mode' => ProductCatalogSharePolicy::MODE_COMPANY_EXTENSION,
                'shared_from_template_id' => $sharedTemplateId,
                'owner_company_id' => $companyId,
                'created_by' => $actor,
                'row_version' => 1,
            ]);

            $linkId = (string) Str::uuid();
            DB::table('product_template_extensions')->insert([
                'product_template_extension_id' => $linkId,
                'tenant_id' => $tenantId,
                'shared_template_id' => $sharedTemplateId,
                'extension_template_id' => $extension->product_template_id,
                'company_id' => $companyId,
                'inherit_variants' => array_key_exists('inherit_variants', $data) ? (bool) $data['inherit_variants'] : true,
                'inherit_attributes' => array_key_exists('inherit_attributes', $data) ? (bool) $data['inherit_attributes'] : true,
                'is_active' => true,
                'note' => $data['note'] ?? null,
                'created_by' => $actor,
                'row_version' => 1,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            ProductChangeLogWriter::write(
                'template',
                (string) $extension->product_template_id,
                'extension_created',
                null,
                [
                    'shared_template_id' => $sharedTemplateId,
                    'company_id' => $companyId,
                    'code' => $code,
                ],
                $actor
            );

            return [
                'extension' => $extension->fresh(),
                'link' => [
                    'product_template_extension_id' => $linkId,
                    'shared_template_id' => $sharedTemplateId,
                    'extension_template_id' => $extension->product_template_id,
                    'company_id' => $companyId,
                ],
            ];
        });
    }
}
