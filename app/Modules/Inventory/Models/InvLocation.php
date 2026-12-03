<?php

namespace App\Modules\Inventory\Models;

use App\Base\Traits\TenantScoped;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class InvLocation extends Model
{
    use HasUuids, SoftDeletes, TenantScoped;

    public const TYPE_STORAGE = 1;

    public const TYPE_RECEIVING = 2;

    public const TYPE_SHIPPING = 3;

    public const TYPE_QC = 4;

    protected $table = 'inv_locations';

    protected $primaryKey = 'location_id';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = [
        'tenant_id',
        'warehouse_id',
        'parent_location_id',
        'code',
        'name',
        'location_type',
        'aisle',
        'rack',
        'shelf',
        'status',
        'is_active',
        'created_by',
        'updated_by',
        'deleted_by',
        'row_version',
    ];

    protected function casts(): array
    {
        return [
            'location_type' => 'integer',
            'status' => 'integer',
            'is_active' => 'boolean',
            'row_version' => 'integer',
            'created_at' => 'datetime',
            'updated_at' => 'datetime',
            'deleted_at' => 'datetime',
        ];
    }

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(InvWarehouse::class, 'warehouse_id', 'warehouse_id');
    }
}
