<?php

namespace App\Modules\ProductCatalog\Models;

use App\Base\Traits\TenantScoped;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class ProductVariant extends Model
{
    use HasUuids, SoftDeletes, TenantScoped;

    protected $table = 'product_variants';

    protected $primaryKey = 'product_variant_id';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = [
        'product_variant_id',
        'tenant_id',
        'product_template_id',
        'sku',
        'barcode',
        'name_override',
        'is_active',
        'is_stockable',
        'valuation_method',
        'requires_batch',
        'requires_serial',
        'requires_expiry',
        'shelf_life_days',
        'weight_net',
        'weight_gross',
        'weight_uom_code',
        'length_val',
        'width_val',
        'height_val',
        'dimension_uom_code',
        'min_order_qty',
        'order_multiple',
        'units_per_inner',
        'inners_per_outer',
        'outers_per_pallet',
        'inner_uom_code',
        'outer_uom_code',
        'pallet_uom_code',
        'notes',
        'image_url',
        'created_by',
        'updated_by',
        'deleted_by',
        'row_version',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'is_stockable' => 'boolean',
            'requires_batch' => 'boolean',
            'requires_serial' => 'boolean',
            'requires_expiry' => 'boolean',
            'valuation_method' => 'integer',
            'shelf_life_days' => 'integer',
            'weight_net' => 'decimal:6',
            'weight_gross' => 'decimal:6',
            'length_val' => 'decimal:6',
            'width_val' => 'decimal:6',
            'height_val' => 'decimal:6',
            'min_order_qty' => 'decimal:4',
            'order_multiple' => 'decimal:4',
            'units_per_inner' => 'decimal:4',
            'inners_per_outer' => 'decimal:4',
            'outers_per_pallet' => 'decimal:4',
            'row_version' => 'integer',
            'created_at' => 'datetime',
            'updated_at' => 'datetime',
            'deleted_at' => 'datetime',
        ];
    }

    public function template(): BelongsTo
    {
        return $this->belongsTo(ProductTemplate::class, 'product_template_id', 'product_template_id');
    }

    public function isEffectivelyStockable(): bool
    {
        if ($this->is_stockable !== null) {
            return (bool) $this->is_stockable;
        }

        return (bool) ($this->template?->is_stockable ?? true);
    }
}
