<?php

namespace App\Modules\Marketing\Models;

use App\Base\Traits\TenantScoped;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class MktPipelineStage extends Model
{
    use HasUuids, SoftDeletes, TenantScoped;

    protected $table = 'mkt_pipeline_stages';

    protected $primaryKey = 'pipeline_stage_id';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = [
        'tenant_id', 'code', 'name', 'sort_order', 'is_won', 'is_lost', 'is_active', 'row_version',
    ];

    protected function casts(): array
    {
        return [
            'is_won' => 'boolean',
            'is_lost' => 'boolean',
            'is_active' => 'boolean',
            'sort_order' => 'integer',
            'row_version' => 'integer',
        ];
    }
}
