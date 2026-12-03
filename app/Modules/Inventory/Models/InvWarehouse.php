<?php

namespace App\Modules\Inventory\Models;

use App\Base\Traits\TenantScoped;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class InvWarehouse extends Model
{
    use HasUuids, SoftDeletes, TenantScoped;

    protected $table = 'inv_warehouses';

    protected $primaryKey = 'warehouse_id';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = [
        'tenant_id',
        'company_id',
        'branch_id',
        'code',
        'name',
        'channel_partner_id',
        'is_bonded',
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
            'is_bonded' => 'boolean',
            'is_active' => 'boolean',
            'status' => 'integer',
            'row_version' => 'integer',
            'created_at' => 'datetime',
            'updated_at' => 'datetime',
            'deleted_at' => 'datetime',
        ];
    }

    public function locations(): HasMany
    {
        return $this->hasMany(InvLocation::class, 'warehouse_id', 'warehouse_id');
    }
}
