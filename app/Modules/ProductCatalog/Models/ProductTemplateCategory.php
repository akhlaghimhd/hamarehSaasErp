<?php

namespace App\Modules\ProductCatalog\Models;

use App\Base\Traits\TenantScoped;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class ProductTemplateCategory extends Model
{
    use HasUuids, SoftDeletes, TenantScoped;

    protected $table = 'product_template_categories';

    protected $primaryKey = 'product_template_category_id';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = [
        'product_template_category_id',
        'tenant_id',
        'product_template_id',
        'product_category_id',
        'is_primary',
        'created_by',
        'updated_by',
        'deleted_by',
        'row_version',
    ];

    protected function casts(): array
    {
        return [
            'is_primary' => 'boolean',
            'row_version' => 'integer',
            'created_at' => 'datetime',
            'updated_at' => 'datetime',
            'deleted_at' => 'datetime',
        ];
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(ProductCategory::class, 'product_category_id', 'product_category_id');
    }

    public function template(): BelongsTo
    {
        return $this->belongsTo(ProductTemplate::class, 'product_template_id', 'product_template_id');
    }
}
