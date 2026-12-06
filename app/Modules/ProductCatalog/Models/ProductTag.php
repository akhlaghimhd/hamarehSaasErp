<?php

namespace App\Modules\ProductCatalog\Models;

use App\Base\Traits\TenantScoped;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class ProductTag extends Model
{
    use HasUuids, SoftDeletes, TenantScoped;

    protected $table = 'product_tags';

    protected $primaryKey = 'product_tag_id';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = [
        'product_tag_id',
        'tenant_id',
        'code',
        'name',
        'color_hex',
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
            'row_version' => 'integer',
            'created_at' => 'datetime',
            'updated_at' => 'datetime',
            'deleted_at' => 'datetime',
        ];
    }
}
