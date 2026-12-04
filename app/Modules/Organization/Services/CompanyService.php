<?php

namespace App\Modules\Organization\Services;

use App\Modules\Organization\Models\Branch;
use App\Modules\Organization\Models\Company;
use App\Modules\Organization\Models\Department;
use App\Modules\Organization\DTOs\CreateCompanyDTO;
use App\Modules\Organization\DTOs\UpdateCompanyDTO;
use App\Base\Context\TenantContext;
use App\Base\Services\ScopeAccessGuard;
use App\Modules\SaasPlatform\Services\FeatureCatalogService;
use Illuminate\Support\Facades\DB;

class CompanyService
{
    public function __construct(
        protected ScopeAccessGuard $scopeAccessGuard = new ScopeAccessGuard()
    ) {
    }

    public function createCompany(CreateCompanyDTO $dto): Company
    {
        $tenantId = TenantContext::getInstance()->getTenantId();

        $existingCount = Company::where('tenant_id', $tenantId)->count();
        if ($existingCount >= 1) {
            app(FeatureCatalogService::class)->assertEnabled(
                $tenantId,
                FeatureCatalogService::CODE_MULTI_COMPANY
            );
        }

        if (Company::where('tenant_id', $tenantId)->where('code', $dto->code)->exists()) {
            throw new \Exception('کد شرکت وارد شده قبلاً در سیستم ثبت شده است.');
        }

        $entityKind = $this->normalizeEntityKind($dto->entityKind);
        $parentId = $dto->parentCompanyId;
        $isPrimary = (bool) $dto->isPrimary;
        $rateType = $this->normalizeRateType($dto->defaultConsolRateType);

        if ($existingCount >= 1) {
            if ($parentId === null || $parentId === '') {
                throw new \Exception(
                    'پس از ثبت شرکت اصلی، هر شرکت جدید باید شرکت والد داشته باشد.'
                );
            }
            $isPrimary = false;
        }

        $this->assertParentValid($tenantId, $parentId, null);
        $this->assertEntityKindRules($entityKind, $parentId);
        $this->assertEliminationCurrency($tenantId, $entityKind, $parentId, $dto->baseCurrencyId);

        $hasPrimary = Company::where('tenant_id', $tenantId)->where('is_primary', true)->exists();
        if (!$hasPrimary && $existingCount === 0) {
            $isPrimary = true;
            $parentId = null;
        }

        $company = DB::transaction(function () use ($tenantId, $dto, $entityKind, $parentId, $isPrimary, $rateType) {
            if ($isPrimary) {
                $this->clearPrimaryFlags($tenantId);
            }

            $company = Company::create([
                'tenant_id'                 => $tenantId,
                'code'                      => $dto->code,
                'name'                      => $dto->name,
                'legal_name'                => $dto->legalName ?? $dto->name,
                'trade_name'                => $dto->tradeName,
                'company_type'              => $dto->companyType,
                'registration_number'       => $dto->registrationNumber,
                'registration_date'         => $dto->registrationDate,
                'registration_place'        => $dto->registrationPlace,
                'incorporation_country_id'  => $dto->incorporationCountryId,
                'economic_code'             => $dto->economicCode,
                'tax_identifier'            => $dto->taxIdentifier,
                'national_id'               => $dto->nationalId,
                'vat_registration'          => $dto->vatRegistration,
                'is_active'                 => $dto->isActive,
                'status'                    => $dto->status,
                'is_primary'                => $isPrimary,
                'parent_company_id'         => $parentId,
                'entity_kind'               => $entityKind,
                'base_currency_id'          => $dto->baseCurrencyId,
                'chart_of_accounts_id'      => $dto->chartOfAccountsId,
                'default_consol_rate_type'  => $rateType,
                'row_version'               => 1,
            ]);

            $this->ensureDefaultBranchQuietly($company->company_id, $tenantId);

            return $company;
        });

        HierarchySyncService::safe(function (HierarchySyncService $sync) use ($company) {
            $sync->syncCompany($company);
            $sync->syncBranchesForCompany($company->company_id);
        });

        return $company;
    }

    /**
     * @param  bool  $light  When true, skip withCount and return only lookup columns (pricing / dropdowns).
     */
    public function getAllCompanies(bool $onlyTrashed = false, bool $light = false)
    {
        $q = Company::query();

        if ($light) {
            $q->select([
                'company_id',
                'tenant_id',
                'code',
                'name',
                'legal_name',
                'is_primary',
                'is_active',
                'parent_company_id',
                'deleted_at',
            ]);
        } else {
            $q->withCount(['branches', 'departments', 'children']);
        }

        if ($onlyTrashed) {
            $q->onlyTrashed();
        }

        return $q
            ->orderByDesc('is_primary')
            ->orderBy('created_at', 'desc')
            ->get();
    }

    public function updateCompany(string $companyId, UpdateCompanyDTO $dto): Company
    {
        $tenantId = TenantContext::getInstance()->getTenantId();

        $company = Company::where('tenant_id', $tenantId)
            ->where('company_id', $companyId)
            ->firstOrFail();

        $this->scopeAccessGuard->assertAccess('COMPANY', $companyId);

        if ($company->code !== $dto->code) {
            if (Company::where('tenant_id', $tenantId)
                ->where('code', $dto->code)
                ->where('company_id', '!=', $companyId)
                ->exists()) {
                throw new \Exception('کد شرکت وارد شده قبلاً در سیستم ثبت شده است.');
            }
        }

        $entityKind = $this->normalizeEntityKind(
            $dto->entityKind !== null && $dto->entityKind !== ''
                ? $dto->entityKind
                : $company->entity_kind
        );

        $parentId = $dto->parentCompanyIdProvided
            ? $dto->parentCompanyId
            : $company->parent_company_id;

        $isPrimary = $dto->isPrimary !== null
            ? (bool) $dto->isPrimary
            : (bool) $company->is_primary;

        $baseCurrencyId = $dto->baseCurrencyIdProvided
            ? $dto->baseCurrencyId
            : $company->base_currency_id;

        $rateType = $this->normalizeRateType(
            $dto->defaultConsolRateType !== null
                ? $dto->defaultConsolRateType
                : $company->default_consol_rate_type
        );

        // Re-validate hierarchy when parent/primary/kind/currency change
        $this->assertParentValid($tenantId, $parentId, $companyId);
        $this->assertEntityKindRules($entityKind, $parentId);
        $this->assertEliminationCurrency($tenantId, $entityKind, $parentId, $baseCurrencyId);
        $this->assertPrimaryTransition($tenantId, $company, $isPrimary, $parentId);

        $company = DB::transaction(function () use ($company, $dto, $entityKind, $parentId, $isPrimary, $baseCurrencyId, $rateType, $tenantId) {
            if ($isPrimary && ! $company->is_primary) {
                $this->clearPrimaryFlags($tenantId);
            }

            $company->update([
                'code'                      => $dto->code,
                'name'                      => $dto->name,
                'legal_name'                => $dto->legalName ?? $dto->name,
                'trade_name'                => $dto->tradeName,
                'company_type'              => $dto->companyType,
                'registration_number'       => $dto->registrationNumber,
                'registration_date'         => $dto->registrationDate,
                'registration_place'        => $dto->registrationPlace,
                'incorporation_country_id'  => $dto->incorporationCountryId,
                'economic_code'             => $dto->economicCode,
                'tax_identifier'            => $dto->taxIdentifier,
                'national_id'               => $dto->nationalId,
                'vat_registration'          => $dto->vatRegistration,
                'is_active'                 => $dto->isActive,
                'status'                    => $dto->status,
                'is_primary'                => $isPrimary,
                'parent_company_id'         => $parentId,
                'entity_kind'               => $entityKind,
                'base_currency_id'          => $baseCurrencyId,
                'chart_of_accounts_id'      => $dto->chartOfAccountsIdProvided
                    ? $dto->chartOfAccountsId
                    : $company->chart_of_accounts_id,
                'default_consol_rate_type'  => $rateType,
                'row_version'               => ((int) ($company->row_version ?? 1)) + 1,
            ]);

            return $company->fresh();
        });

        HierarchySyncService::safe(function (HierarchySyncService $sync) use ($company) {
            $sync->syncCompany($company);
            $sync->syncBranchesForCompany($company->company_id);
        });

        return $company;
    }

    public function deleteCompany(string $companyId): void
    {
        $tenantId = TenantContext::getInstance()->getTenantId();
        $company = Company::where('tenant_id', $tenantId)->where('company_id', $companyId)->firstOrFail();
        $this->scopeAccessGuard->assertAccess('COMPANY', $companyId);

        if ($company->is_primary) {
            throw new \Exception('شرکت اصلی قابل حذف نیست.');
        }

        $children = Company::where('parent_company_id', $companyId)->count();
        if ($children > 0) {
            throw new \Exception('این شرکت دارای زیرمجموعه است و قابل حذف نیست.');
        }

        $company->delete();
    }

    public function restoreCompany(string $companyId): Company
    {
        $tenantId = TenantContext::getInstance()->getTenantId();
        $company = Company::onlyTrashed()
            ->where('tenant_id', $tenantId)
            ->where('company_id', $companyId)
            ->firstOrFail();

        $company->restore();
        $company->update(['row_version' => ((int) ($company->row_version ?? 1)) + 1]);

        return $company->fresh();
    }

    public function getCompanyById(string $companyId, bool $withTrashed = true): ?Company
    {
        $tenantId = TenantContext::getInstance()->getTenantId();
        $q = Company::query()->where('tenant_id', $tenantId)->where('company_id', $companyId);
        if ($withTrashed) {
            $q->withTrashed();
        }

        return $q->first();
    }

    public function ensurePrimaryCompanyForTenant(string $tenantId, ?string $name = null, string $code = 'HQ'): Company
    {
        return DB::transaction(function () use ($tenantId, $name, $code) {
            $existing = Company::where('tenant_id', $tenantId)->where('is_primary', true)->orderBy('created_at')->first();
            if ($existing) {
                $this->ensureDefaultBranchQuietly($existing->company_id, $tenantId);

                return $existing;
            }

            $any = Company::where('tenant_id', $tenantId)->orderBy('created_at')->first();
            if ($any) {
                $this->clearPrimaryFlags($tenantId);
                $any->update([
                    'is_primary'         => true,
                    'parent_company_id'  => null,
                    'row_version'        => ((int) ($any->row_version ?? 1)) + 1,
                ]);
                $fresh = $any->fresh();
                $this->ensureDefaultBranchQuietly($fresh->company_id, $tenantId);

                return $fresh;
            }

            $created = Company::create([
                'tenant_id'   => $tenantId,
                'code'        => $code,
                'name'        => $name ?: 'شرکت اصلی',
                'legal_name'  => $name ?: 'شرکت اصلی',
                'is_active'   => true,
                'status'      => 1,
                'is_primary'  => true,
                'entity_kind' => 'operating',
                'row_version' => 1,
            ]);
            $this->ensureDefaultBranchQuietly($created->company_id, $tenantId);

            return $created;
        });
    }

    protected function clearPrimaryFlags(string $tenantId): void
    {
        Company::where('tenant_id', $tenantId)->where('is_primary', true)->update(['is_primary' => false]);
    }

    protected function ensureDefaultBranchQuietly(string $companyId, string $tenantId): void
    {
        $exists = Branch::where('company_id', $companyId)->where('is_head_office', true)->exists();
        if ($exists) {
            return;
        }
        Branch::create([
            'branch_id'      => (string) \Illuminate\Support\Str::uuid(),
            'tenant_id'      => $tenantId,
            'company_id'     => $companyId,
            'code'           => 'HQ',
            'name'           => 'دفتر مرکزی',
            'is_head_office' => true,
            'is_active'      => true,
            'row_version'    => 1,
        ]);
    }

    protected function assertParentValid(string $tenantId, ?string $parentId, ?string $selfId): void
    {
        if ($parentId === null || $parentId === '') {
            return;
        }
        if ($selfId !== null && $parentId === $selfId) {
            throw new \Exception('شرکت نمی‌تواند والد خودش باشد.');
        }
        $parent = Company::where('tenant_id', $tenantId)->where('company_id', $parentId)->first();
        if (! $parent) {
            throw new \Exception('شرکت والد یافت نشد.');
        }
    }

    protected function assertEntityKindRules(string $entityKind, ?string $parentId): void
    {
        // reserved for future rules
    }

    protected function assertEliminationCurrency(string $tenantId, string $entityKind, ?string $parentId, ?string $baseCurrencyId): void
    {
        // reserved for future rules
    }

    protected function assertPrimaryTransition(string $tenantId, Company $company, bool $isPrimary, ?string $parentId): void
    {
        if ($company->is_primary && ! $isPrimary) {
            throw new \Exception(
                'شرکت اصلی (ریشه) نمی‌تواند زیرمجموعهٔ شرکت دیگری شود. جابه‌جایی ریشه فقط توسط مالک پلتفرم مجاز است.'
            );
        }
        if ($isPrimary) {
            if ($parentId === null || $parentId === '') {
                // ok root
            } else {
                // primary must not have parent
            }
        } else {
            if ($parentId === null || $parentId === '') {
                throw new \Exception(
                    'شرکت غیر اصلی باید شرکت والد داشته باشد. ایجاد ریشهٔ دوم مجاز نیست.'
                );
            }
        }
    }

    protected function normalizeEntityKind(?string $kind): string
    {
        $k = strtolower(trim((string) $kind));
        $allowed = ['operating', 'holding', 'elimination', 'consolidation'];
        return in_array($k, $allowed, true) ? $k : 'operating';
    }

    protected function normalizeRateType(?string $t): ?string
    {
        if ($t === null || $t === '') {
            return null;
        }
        $t = strtolower(trim($t));
        return in_array($t, ['closing', 'average', 'historical'], true) ? $t : null;
    }
}
