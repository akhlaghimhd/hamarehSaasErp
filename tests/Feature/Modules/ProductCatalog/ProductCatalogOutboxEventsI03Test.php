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
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/** PC-DEBT-I03 — ProductCatalog outbox events */
class ProductCatalogOutboxEventsI03Test extends TestCase
{
    protected Tenant $tenant;

    protected User $user;

    protected string $token;

    protected function setUp(): void
    {
        parent::setUp();

        if (! Schema::hasTable('event_outbox')) {
            $this->markTestSkipped('event_outbox table missing');
        }

        $this->tenant = Tenant::factory()->create(['tenant_code' => 'PCAT_I03', 'status' => 1]);
        $this->user = User::factory()->create(['status' => 1]);
        TenantUser::factory()->create([
            'tenant_id' => $this->tenant->tenant_id,
            'user_id' => $this->user->user_id,
            'status' => 1,
        ]);
        $role = TenantRole::factory()->create([
            'tenant_id' => $this->tenant->tenant_id,
            'code' => 'pcat-i03',
            'name' => 'PC I03',
            'status' => 1,
        ]);
        foreach ([
            'product-catalog.template.view',
            'product-catalog.template.create',
            'product-catalog.template.delete',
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
        $this->token = $this->user->createToken('i03', ['tenant:'.$this->tenant->tenant_id])->plainTextToken;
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
    public function create_template_writes_created_outbox_event(): void
    {
        $before = DB::table('event_outbox')
            ->where('event_type', 'product_catalog.template.created.v1')
            ->count();

        $res = $this->withHeaders([
            'Authorization' => 'Bearer '.$this->token,
            'X-Tenant-ID' => $this->tenant->tenant_id,
            'Accept' => 'application/json',
        ])->postJson('/api/v1/product-catalog/templates', [
            'code' => 'I03-EVT',
            'name' => 'رویداد ایجاد',
            'is_stockable' => true,
            'create_default_variant' => true,
            'default_sku' => 'I03-EVT-01',
        ]);

        $res->assertStatus(201);
        $templateId = $res->json('data.product_template_id');

        $row = DB::table('event_outbox')
            ->where('event_type', 'product_catalog.template.created.v1')
            ->where('aggregate_id', $templateId)
            ->orderByDesc('created_at')
            ->first();

        $this->assertNotNull($row);
        $this->assertSame($this->tenant->tenant_id, $row->tenant_id);
        $this->assertSame('product_template', $row->aggregate_type);
        $payload = json_decode($row->payload, true);
        $this->assertSame($templateId, $payload['product_template_id'] ?? null);
        $this->assertGreaterThanOrEqual($before + 1, DB::table('event_outbox')
            ->where('event_type', 'product_catalog.template.created.v1')
            ->count());
    }
}
