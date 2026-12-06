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
use App\Modules\ProductCatalog\Services\CrossModuleVariantUsageGuard;
use App\Modules\SaasPlatform\Models\Tenant;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/** PC-DEBT-H01 — cross-module delete blockers */
class ProductCatalogCrossModuleDeleteH01Test extends TestCase
{
    protected Tenant $tenant;

    protected User $user;

    protected string $token;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tenant = Tenant::factory()->create(['tenant_code' => 'PCAT_H01', 'status' => 1]);
        $this->user = User::factory()->create(['status' => 1]);
        TenantUser::factory()->create([
            'tenant_id' => $this->tenant->tenant_id,
            'user_id' => $this->user->user_id,
            'status' => 1,
        ]);
        $role = TenantRole::factory()->create([
            'tenant_id' => $this->tenant->tenant_id,
            'code' => 'pcat-h01',
            'name' => 'PC H01',
            'status' => 1,
        ]);
        foreach ([
            'product-catalog.template.view',
            'product-catalog.template.create',
            'product-catalog.template.delete',
            'product-catalog.variant.create',
            'product-catalog.variant.delete',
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
        $this->token = $this->user->createToken('h01', ['tenant:'.$this->tenant->tenant_id])->plainTextToken;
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

    protected function authHeaders(): array
    {
        return [
            'Authorization' => 'Bearer '.$this->token,
            'X-Tenant-ID' => $this->tenant->tenant_id,
            'Accept' => 'application/json',
        ];
    }

    #[Test]
    public function guard_allows_variant_without_downstream_usage(): void
    {
        CrossModuleVariantUsageGuard::assertSafeToRemove((string) Str::uuid());
        $this->assertTrue(true);
    }

    #[Test]
    public function can_delete_template_when_no_downstream_usage(): void
    {
        $tpl = $this->withHeaders($this->authHeaders())
            ->postJson('/api/v1/product-catalog/templates', [
                'code' => 'H01-FREE',
                'name' => 'بدون وابستگی',
                'is_stockable' => true,
                'create_default_variant' => true,
                'default_sku' => 'H01-FREE-01',
            ]);
        $tpl->assertStatus(201);
        $id = $tpl->json('data.product_template_id');

        $del = $this->withHeaders($this->authHeaders())
            ->deleteJson('/api/v1/product-catalog/templates/'.$id);
        $del->assertStatus(200);
    }

    #[Test]
    public function blocks_delete_when_positive_stock_balance_exists(): void
    {
        if (! Schema::hasTable('inv_stock_balances')
            || ! Schema::hasColumn('inv_stock_balances', 'product_variant_id')) {
            $this->markTestSkipped('inv_stock_balances not present');
        }

        $qtyCol = Schema::hasColumn('inv_stock_balances', 'qty_on_hand')
            ? 'qty_on_hand'
            : (Schema::hasColumn('inv_stock_balances', 'quantity') ? 'quantity' : null);
        if ($qtyCol === null) {
            $this->markTestSkipped('no qty column on inv_stock_balances');
        }

        $tpl = $this->withHeaders($this->authHeaders())
            ->postJson('/api/v1/product-catalog/templates', [
                'code' => 'H01-STOCK',
                'name' => 'با موجودی',
                'is_stockable' => true,
                'create_default_variant' => true,
                'default_sku' => 'H01-STOCK-01',
            ]);
        $tpl->assertStatus(201);
        $templateId = $tpl->json('data.product_template_id');

        $variants = $this->withHeaders($this->authHeaders())
            ->getJson('/api/v1/product-catalog/variants?product_template_id='.$templateId);
        $variants->assertStatus(200);
        $variantId = $variants->json('data.0.product_variant_id');
        $this->assertNotEmpty($variantId);

        $row = [
            'product_variant_id' => $variantId,
            $qtyCol => 5,
        ];
        if (Schema::hasColumn('inv_stock_balances', 'tenant_id')) {
            $row['tenant_id'] = $this->tenant->tenant_id;
        }
        if (Schema::hasColumn('inv_stock_balances', 'inv_stock_balance_id')) {
            $row['inv_stock_balance_id'] = (string) Str::uuid();
        }
        if (Schema::hasColumn('inv_stock_balances', 'created_at')) {
            $row['created_at'] = now();
            $row['updated_at'] = now();
        }

        try {
            DB::table('inv_stock_balances')->insert($row);
        } catch (\Throwable $e) {
            $this->markTestSkipped('could not insert stock balance: '.$e->getMessage());
        }

        $del = $this->withHeaders($this->authHeaders())
            ->deleteJson('/api/v1/product-catalog/templates/'.$templateId);
        $del->assertStatus(422);
        $this->assertStringContainsString('موجودی', (string) $del->json('message'));
    }
}
