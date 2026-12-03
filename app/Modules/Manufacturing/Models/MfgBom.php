<?php

namespace App\Modules\Manufacturing\Models;

use App\Base\Traits\TenantScoped;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class MfgBom extends Model
{
    use HasUuids, SoftDeletes, TenantScoped;

    protected $table = 'mfg_boms';

    protected $primaryKey = 'bom_id';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = [
        'tenant_id',
        'company_id',
        'item_id',
        'finished_variant_id',
        'version_code',
        'title',
        'is_active',
        'status',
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
            'row_version' => 'integer',
            'created_at' => 'datetime',
            'updated_at' => 'datetime',
            'deleted_at' => 'datetime',
        ];
    }

    public function components(): HasMany
    {
        return $this->hasMany(MfgBomComponent::class, 'bom_id', 'bom_id');
    }
}
