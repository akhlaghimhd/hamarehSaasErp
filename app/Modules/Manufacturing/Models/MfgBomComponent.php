<?php

namespace App\Modules\Manufacturing\Models;

use App\Base\Traits\TenantScoped;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class MfgBomComponent extends Model
{
    use HasUuids, SoftDeletes, TenantScoped;

    protected $table = 'mfg_bom_components';

    protected $primaryKey = 'bom_component_id';

    public $incrementing = false;

    protected $keyType = 'string';

    public $timestamps = false;

    protected $fillable = [
        'tenant_id', 'bom_id', 'component_variant_id', 'quantity',
        'uom_code', 'scrap_percent', 'sort_order', 'created_at',
    ];

    protected function casts(): array
    {
        return [
            'quantity' => 'decimal:4',
            'scrap_percent' => 'decimal:4',
            'sort_order' => 'integer',
            'created_at' => 'datetime',
            'deleted_at' => 'datetime',
        ];
    }
}
