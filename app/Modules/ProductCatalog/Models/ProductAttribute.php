<?php

namespace App\Modules\ProductCatalog\Models;

use App\Base\Traits\TenantScoped;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class ProductAttribute extends Model
{
    use HasUuids, SoftDeletes, TenantScoped;

    public const USAGE_AXIS = 'axis';

    public const USAGE_SPEC = 'spec';

    protected $table = 'product_attributes';

    protected $primaryKey = 'product_attribute_id';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = [
        'product_attribute_id',
        'tenant_id',
        'code',
        'name',
        'input_type',
        'display_type',
        'usage_kind',
        'is_variant',
        'is_required',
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
            'is_variant' => 'boolean',
            'is_required' => 'boolean',
            'sort_order' => 'integer',
            'row_version' => 'integer',
            'created_at' => 'datetime',
            'updated_at' => 'datetime',
            'deleted_at' => 'datetime',
        ];
    }

    public function values(): HasMany
    {
        return $this->hasMany(ProductAttributeValue::class, 'product_attribute_id', 'product_attribute_id')
            ->orderBy('sort_order')
            ->orderBy('code');
    }

    public function isVariantAxis(): bool
    {
        if ($this->usage_kind !== null && $this->usage_kind !== '') {
            return $this->usage_kind !== self::USAGE_SPEC;
        }

        return (bool) ($this->is_variant ?? true);
    }
}
