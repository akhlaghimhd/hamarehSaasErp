<?php

namespace App\Modules\ProductCatalog\Models;

use App\Base\Traits\TenantScoped;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class ProductAttributeValue extends Model
{
    use HasUuids, SoftDeletes, TenantScoped;

    protected $table = 'product_attribute_values';

    protected $primaryKey = 'product_attribute_value_id';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = [
        'product_attribute_value_id',
        'tenant_id',
        'product_attribute_id',
        'code',
        'name',
        'color_hex',
        'sort_order',
        'is_active',
        'created_by',
        'updated_by',
        'deleted_by',
        'row_version',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'sort_order' => 'integer',
            'row_version' => 'integer',
            'created_at' => 'datetime',
            'updated_at' => 'datetime',
            'deleted_at' => 'datetime',
        ];
    }

    public function attribute(): BelongsTo
    {
        return $this->belongsTo(ProductAttribute::class, 'product_attribute_id', 'product_attribute_id');
    }
}
