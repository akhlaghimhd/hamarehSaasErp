<?php

namespace App\Modules\Marketing\Models;

use App\Base\Traits\TenantScoped;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class MktLeadActivity extends Model
{
    use HasUuids, SoftDeletes, TenantScoped;

    protected $table = 'mkt_lead_activities';

    protected $primaryKey = 'lead_activity_id';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = [
        'tenant_id', 'lead_id', 'activity_type', 'subject', 'body',
        'performed_by', 'performed_at', 'row_version',
    ];

    protected function casts(): array
    {
        return [
            'performed_at' => 'datetime',
            'row_version' => 'integer',
            'created_at' => 'datetime',
            'updated_at' => 'datetime',
            'deleted_at' => 'datetime',
        ];
    }
}
