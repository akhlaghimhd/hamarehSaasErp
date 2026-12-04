<?php

namespace App\Modules\ProductCatalog\Models;

use App\Base\Traits\TenantScoped;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProductVariantAttributeValue extends Model
{
    use HasUuids, TenantScoped;

    protected $table = 'product_variant_attribute_values';

    protected $primaryKey = 'product_variant_attribute_value_id';

    public $incrementing = false;

    protected $keyType = 'string';

    public $timestamps = true;

    protected $fillable = [
        'product_variant_attribute_value_id',
        'tenant_id',
        'product_variant_id',
        'product_attribute_id',
        'product_attribute_value_id',
        'created_by',
        'updated_by',
        'row_version',
    ];

    protected function casts(): array
    {
        return [
            'row_version' => 'integer',
            'created_at' => 'datetime',
            'updated_at' => 'datetime',
        ];
    }

    public function value(): BelongsTo
    {
        return $this->belongsTo(ProductAttributeValue::class, 'product_attribute_value_id', 'product_attribute_value_id');
    }
}
