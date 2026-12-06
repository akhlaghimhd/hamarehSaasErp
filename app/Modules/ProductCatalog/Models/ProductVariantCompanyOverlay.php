<?php

namespace App\Modules\ProductCatalog\Models;

use App\Base\Traits\TenantScoped;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class ProductVariantCompanyOverlay extends Model
{
    use HasUuids, SoftDeletes, TenantScoped;

    protected $table = 'product_variant_company_overlays';

    protected $primaryKey = 'product_variant_company_overlay_id';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = [
        'product_variant_company_overlay_id',
        'tenant_id',
        'product_variant_id',
        'company_id',
        'local_sku',
        'local_barcode',
        'local_name',
        'is_active',
        'created_by',
        'updated_by',
        'row_version',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'row_version' => 'integer',
            'created_at' => 'datetime',
            'updated_at' => 'datetime',
            'deleted_at' => 'datetime',
        ];
    }
}
