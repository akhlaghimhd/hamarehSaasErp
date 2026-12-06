<?php

namespace App\Modules\ProductCatalog\Models;

use App\Base\Traits\TenantScoped;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class ProductBundleComponent extends Model
{
    use HasUuids, SoftDeletes, TenantScoped;

    protected $table = 'product_bundle_components';

    protected $primaryKey = 'product_bundle_component_id';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = [
        'product_bundle_component_id',
        'tenant_id',
        'parent_template_id',
        'component_variant_id',
        'qty',
        'sort_order',
        'is_optional',
        'created_by',
        'updated_by',
        'deleted_by',
        'row_version',
    ];

    protected function casts(): array
    {
        return [
            'qty' => 'float',
            'sort_order' => 'integer',
            'is_optional' => 'boolean',
            'row_version' => 'integer',
            'created_at' => 'datetime',
            'updated_at' => 'datetime',
            'deleted_at' => 'datetime',
        ];
    }

    public function parentTemplate(): BelongsTo
    {
        return $this->belongsTo(ProductTemplate::class, 'parent_template_id', 'product_template_id');
    }

    public function componentVariant(): BelongsTo
    {
        return $this->belongsTo(ProductVariant::class, 'component_variant_id', 'product_variant_id');
    }
}
