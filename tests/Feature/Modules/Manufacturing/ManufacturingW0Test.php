<?php

namespace Tests\Feature\Modules\Manufacturing;

use App\Base\Context\ScopeContext;
use App\Base\Context\TenantContext;
use App\Modules\IdentityCore\Models\TenantPermission;
use App\Modules\IdentityCore\Models\TenantRole;
use App\Modules\IdentityCore\Models\TenantRolePermission;
use App\Modules\IdentityCore\Models\TenantUser;
use App\Modules\IdentityCore\Models\TenantUserRole;
use App\Modules\IdentityCore\Models\User;
use App\Modules\ProductCatalog\Models\ProductTemplate;
use App\Modules\ProductCatalog\Models\ProductVariant;
use App\Modules\SaasPlatform\Models\Tenant;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class ManufacturingW0Test extends TestCase
{
    protected Tenant $tenant;

    protected User $user;

    protected string $token;

    protected string $fgVariantId;

    protected string $compVariantId;

    protected string $companyId;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tenant = Tenant::factory()->create(['tenant_code' => 'MFG_W0', 'status' => 1]);
        $this->user = User::factory()->create(['status' => 1]);
        TenantUser::factory()->create([
            'tenant_id' => $this->tenant->tenant_id,
            'user_id' => $this->user->user_id,
            'status' => 1,
        ]);

        $role = TenantRole::factory()->create([
            'tenant_id' => $this->tenant->tenant_id,
            'code' => 'mfg-full',
            'name' => 'MFG',
            'status' => 1,
        ]);

        foreach (['mfg.bom.create', 'mfg.work-center.create', 'mfg.production.create', 'mfg.production.release'] as $code) {
            $perm = TenantPermission::create([
                'tenant_permission_id' => (string) Str::uuid(),
                'tenant_id' => $this->tenant->tenant_id,
                'code' => $code,
                'name' => $code,
                'module_name' => 'Manufacturing',
                'action_type' => 'CREATE',
                'status' => 1,
            ]);
            TenantRolePermission::create([
                'tenant_role_permission_id' => (string) Str::uuid(),
                'tenant_id' => $this->tenant->tenant_id,
                'tenant_role_id' => $role->tenant_role_id,
                'tenant_permission_id' => $perm->tenant_permission_id,
            ]);
        }

        TenantUserRole::create([
            'tenant_user_role_id' => (string) Str::uuid(),
            'tenant_id' => $this->tenant->tenant_id,
            'user_id' => $this->user->user_id,
            'tenant_role_id' => $role->tenant_role_id,
        ]);

        $this->token = $this->user->createToken('mfg-w0', ['tenant:'.$this->tenant->tenant_id])->plainTextToken;
        $this->companyId = (string) Str::uuid();

        TenantContext::getInstance()->setTenantId($this->tenant->tenant_id);
        app()->instance('current_tenant_id', $this->tenant->tenant_id);
        ScopeContext::resetInstance();

        $fgT = (string) Str::uuid();
        $compT = (string) Str::uuid();
        $this->fgVariantId = (string) Str::uuid();
        $this->compVariantId = (string) Str::uuid();

        foreach ([[$fgT, 'FG-T', $this->fgVariantId, 'FG-SKU'], [$compT, 'COMP-T', $this->compVariantId, 'COMP-SKU']] as [$tid, $code, $vid, $sku]) {
            ProductTemplate::withoutGlobalScopes()->create([
                'product_template_id' => $tid,
                'tenant_id' => $this->tenant->tenant_id,
                'code' => $code,
                'name' => $code,
                'lifecycle_status' => 2,
                'is_manufacturable' => $code === 'FG-T',
                'row_version' => 1,
            ]);
            ProductVariant::withoutGlobalScopes()->create([
                'product_variant_id' => $vid,
                'tenant_id' => $this->tenant->tenant_id,
                'product_template_id' => $tid,
                'sku' => $sku,
                'is_active' => true,
                'row_version' => 1,
            ]);
        }
    }

    protected function tearDown(): void
    {
        ScopeContext::resetInstance();
        TenantContext::resetInstance();
        parent::tearDown();
    }

    #[Test]
    public function can_create_bom_and_release_production_order(): void
    {
        $h = [
            'Authorization' => 'Bearer '.$this->token,
            'X-Tenant-ID' => $this->tenant->tenant_id,
            'Accept' => 'application/json',
        ];

        $bom = $this->withHeaders($h)->postJson('/api/v1/manufacturing/boms', [
            'company_id' => $this->companyId,
            'finished_variant_id' => $this->fgVariantId,
            'version_code' => 'V1',
            'components' => [[
                'component_variant_id' => $this->compVariantId,
                'quantity' => 2,
                'uom_code' => 'EA',
            ]],
        ]);
        $bom->assertStatus(201);
        $bomId = $bom->json('data.bom_id');

        $po = $this->withHeaders($h)->postJson('/api/v1/manufacturing/production-orders', [
            'company_id' => $this->companyId,
            'finished_variant_id' => $this->fgVariantId,
            'bom_id' => $bomId,
            'qty_planned' => 10,
        ]);
        $po->assertStatus(201);
        $poId = $po->json('data.production_order_id');

        $rel = $this->withHeaders($h)->postJson('/api/v1/manufacturing/production-orders/'.$poId.'/release');
        $rel->assertStatus(200);
        $this->assertEquals(2, $rel->json('data.status'));
    }
}
