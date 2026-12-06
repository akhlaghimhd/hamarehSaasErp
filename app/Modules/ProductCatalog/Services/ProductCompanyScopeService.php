<?php

namespace App\Modules\ProductCatalog\Services;

use App\Base\Context\TenantContext;
use App\Modules\ProductCatalog\Models\ProductTemplate;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * PC-DEBT-F01 — company visibility for templates (Catalog half of Holding).
 */
class ProductCompanyScopeService
{
    public const MODE_TENANT_WIDE = 1;

    public const MODE_RESTRICTED = 2;

    /** @return list<array{company_id: string, is_active: bool}> */
    public function listForTemplate(string $templateId): array
    {
        ProductTemplate::where('product_template_id', $templateId)->firstOrFail();
        if (! Schema::hasTable('product_template_company_scopes')) {
            return [];
        }

        return DB::table('product_template_company_scopes')
            ->where('product_template_id', $templateId)
            ->orderBy('company_id')
            ->get(['company_id', 'is_active'])
            ->map(fn ($r) => [
                'company_id' => (string) $r->company_id,
                'is_active' => (bool) $r->is_active,
            ])
            ->all();
    }

    /**
     * @param  list<string>  $companyIds
     * @return list<array{company_id: string, is_active: bool}>
     */
    public function sync(string $templateId, array $companyIds, int $mode = self::MODE_RESTRICTED): array
    {
        $tpl = ProductTemplate::where('product_template_id', $templateId)->firstOrFail();
        if (! Schema::hasTable('product_template_company_scopes')) {
            throw new \RuntimeException('جدول دامنه شرکت قالب هنوز migrate نشده است.');
        }

        if (! in_array($mode, [self::MODE_TENANT_WIDE, self::MODE_RESTRICTED], true)) {
            throw new \InvalidArgumentException('حالت دامنه شرکت نامعتبر است.');
        }

        $tenantId = TenantContext::getInstance()->getTenantId();
        $companyIds = array_values(array_unique(array_filter(array_map('strval', $companyIds))));

        if ($mode === self::MODE_RESTRICTED && $companyIds === []) {
            throw new \InvalidArgumentException('برای حالت محدود، حداقل یک شرکت الزامی است.');
        }

        return DB::transaction(function () use ($tenantId, $templateId, $companyIds, $mode, $tpl) {
            DB::table('product_template_company_scopes')->where('product_template_id', $templateId)->delete();

            if ($mode === self::MODE_RESTRICTED) {
                foreach ($companyIds as $companyId) {
                    if (! Str::isUuid($companyId)) {
                        throw new \InvalidArgumentException('شناسه شرکت نامعتبر است.');
                    }
                    DB::table('product_template_company_scopes')->insert([
                        'product_template_company_scope_id' => (string) Str::uuid(),
                        'tenant_id' => $tenantId,
                        'product_template_id' => $templateId,
                        'company_id' => $companyId,
                        'is_active' => true,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                }
            }

            if (Schema::hasColumn('product_templates', 'company_scope_mode')) {
                $tpl->update([
                    'company_scope_mode' => $mode,
                    'row_version' => ((int) ($tpl->row_version ?? 1)) + 1,
                ]);
            }

            return $this->listForTemplate($templateId);
        });
    }

    /**
     * Whether a template is visible for the given company (null company => tenant-wide only / unrestricted).
     */
    public function isVisibleToCompany(string $templateId, ?string $companyId): bool
    {
        if (! Schema::hasTable('product_template_company_scopes')) {
            return true;
        }

        $tpl = ProductTemplate::where('product_template_id', $templateId)->first();
        if (! $tpl) {
            return false;
        }

        $mode = (int) ($tpl->company_scope_mode ?? self::MODE_TENANT_WIDE);
        if ($mode === self::MODE_TENANT_WIDE) {
            return true;
        }

        if (! $companyId) {
            return false;
        }

        return DB::table('product_template_company_scopes')
            ->where('product_template_id', $templateId)
            ->where('company_id', $companyId)
            ->where('is_active', true)
            ->exists();
    }
}
