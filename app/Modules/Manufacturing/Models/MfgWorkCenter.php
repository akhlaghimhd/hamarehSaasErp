<?php

namespace App\Modules\Manufacturing\Models;

use App\Base\Traits\TenantScoped;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class MfgWorkCenter extends Model
{
    use HasUuids, SoftDeletes, TenantScoped;

    protected $table = 'mfg_work_centers';

    protected $primaryKey = 'work_center_id';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = [
        'tenant_id',
        'company_id',
        'code',
        'name',
        'capacity_hours_per_day',
        'efficiency_percentage',
        'cost_per_hour',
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
            'is_active' => 'boolean',
            'status' => 'integer',
            'capacity_hours_per_day' => 'decimal:4',
            'efficiency_percentage' => 'decimal:4',
            'cost_per_hour' => 'decimal:4',
            'row_version' => 'integer',
            'created_at' => 'datetime',
            'updated_at' => 'datetime',
            'deleted_at' => 'datetime',
        ];
    }
}
