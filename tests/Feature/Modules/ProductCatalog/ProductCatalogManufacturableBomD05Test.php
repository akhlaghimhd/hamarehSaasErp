<?php

namespace Tests\Feature\Modules\ProductCatalog;

use App\Base\Context\ScopeContext;
use App\Base\Context\TenantContext;
use App\Modules\IdentityCore\Models\TenantPermission;
use App\Modules\IdentityCore\Models\TenantRole;
use App\Modules\IdentityCore\Models\TenantRolePermission;
use App\Modules\IdentityCore\Models\TenantUser;
use App\Modules\IdentityCore\Models\TenantUserRole;
use App\Modules\IdentityCore\Models\User;
use App\Modules\SaasPlatform\Models\Tenant;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/** PC-DEBT-D05 — manufacturable + active requires approved BOM */
class ProductCatalogManufacturableBomD05Test extends TestCase
{
    protected Tenant $tenant;

    protected User $user;

    protected string $token;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tenant = Tenant::factory()->create(['tenant_code' => 'PCAT_D05', 'status' => 1]);
        $this->user = User::factory()->create(['status' => 1]);
        TenantUser::factory()->create([
            'tenant_id' => $this->tenant->tenant_id,
            'user_id' => $this->user->user_id,
            'status' => 1,
        ]);
        $role = TenantRole::factory()->create([
            'tenant_id' => $this->tenant->tenant_id,
            'code' => 'pcat-d05',
            'name' => 'PC D05',
            'status' => 1,
        ]);
        foreach ([
            'product-catalog.template.view',
            'product-catalog.template.create',
            'product-catalog.template.update',
        ] as $code) {
            $parts = explode('.', $code);
            $perm = TenantPermission::create([
                'tenant_permission_id' => (string) Str::uuid(),
                'tenant_id' => $this->tenant->tenant_id,
                'code' => $code,
                'name' => $code,
                'module_name' => 'ProductCatalog',
                'action_type' => strtoupper($parts[2] ?? 'VIEW'),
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
        $this->token = $this->user->createToken('d05', ['tenant:'.$this->tenant->tenant_id])->plainTextToken;
        TenantContext::getInstance()->setTenantId($this->tenant->tenant_id);
        app()->instance('current_tenant_id', $this->tenant->tenant_id);
        ScopeContext::resetInstance();
    }

    protected function tearDown(): void
    {
        ScopeContext::resetInstance();
        TenantContext::resetInstance();
        parent::tearDown();
    }

    #[Test]
    public function rejects_activating_manufacturable_without_bom_when_mfg_tables_exist(): void
    {
        if (! Schema::hasTable('mfg_boms') || ! Schema::hasColumn('mfg_boms', 'finished_variant_id')) {
            $this->markTestSkipped('mfg_boms.finished_variant_id not available');
        }

        $headers = [
            'Authorization' => 'Bearer '.$$this->token,
            'X-Tenant-ID' => $this->tenant->tenant_id,
            'Accept' => 'application/json',
        ];

        $create = $this->withHeaders($headers)->postJson('/api/v1/product-catalog/templates', [
            'code' => 'D05-MFG',
            'name' => 'قابل ساخت پیش‌نویس',
            'is_manufacturable' => true,
            'is_stockable' => true,
            'lifecycle_status' => 1,
            'create_default_variant' => true,
            'default_sku' => 'D05-MFG-01',
        ]);
        $create->assertStatus(201);
        $id = $create->json('data.product_template_id');
        $rv = $create->json('data.row_version') ?? 1;

        $upd = $this->withHeaders($headers)->putJson('/api/v1/product-catalog/templates/'.$id, [
            'lifecycle_status' => 2,
            'row_version' => $rv,
        ]);

        $upd->assertStatus(422);
        $this->assertStringContainsString('BOM', (string) $upd->json('message'));
    }
}
