<?php

namespace App\Modules\Manufacturing\Models;

use App\Base\Traits\TenantScoped;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/** Maps to legacy table mfg_bom_items */
class MfgBomComponent extends Model
{
    use HasUuids, SoftDeletes, TenantScoped;

    protected $table = 'mfg_bom_items';

    protected $primaryKey = 'bom_item_id';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = [
        'tenant_id',
        'bom_id',
        'material_item_id',
        'component_variant_id',
        'quantity',
        'uom_code',
        'scrap_percentage',
        'notes',
        'created_by',
        'updated_by',
        'deleted_by',
        'row_version',
    ];

    protected function casts(): array
    {
        return [
            'quantity' => 'decimal:4',
            'scrap_percentage' => 'decimal:4',
            'row_version' => 'integer',
            'created_at' => 'datetime',
            'updated_at' => 'datetime',
            'deleted_at' => 'datetime',
        ];
    }
}
