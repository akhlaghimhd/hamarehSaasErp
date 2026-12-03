<?php

namespace App\Modules\Marketing\Models;

use App\Base\Traits\TenantScoped;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class MktLeadSource extends Model
{
    use HasUuids, SoftDeletes, TenantScoped;

    protected $table = 'mkt_lead_sources';

    protected $primaryKey = 'lead_source_id';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = ['tenant_id', 'code', 'name', 'is_active', 'row_version'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'row_version' => 'integer'];
    }
}
