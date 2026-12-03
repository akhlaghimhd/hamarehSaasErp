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
        'weight_net',
        'weight_gross',
        'weight_uom_code',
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
            'valuation_method' => 'integer',
            'weight_net' => 'decimal:6',
            'weight_gross' => 'decimal:6',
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

    /** Effective stockable: variant override or template flag. */
    public function isEffectivelyStockable(): bool
    {
        if ($this->is_stockable !== null) {
            return (bool) $this->is_stockable;
        }

        return (bool) ($this->template?->is_stockable ?? true);
    }
}
