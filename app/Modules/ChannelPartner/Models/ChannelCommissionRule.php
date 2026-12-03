<?php

namespace App\Modules\ChannelPartner\Models;

use App\Base\Traits\TenantScoped;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class ChannelCommissionRule extends Model
{
    use HasUuids, SoftDeletes, TenantScoped;

    protected $table = 'channel_commission_rules';

    protected $primaryKey = 'commission_rule_id';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = [
        'tenant_id', 'agreement_id', 'revenue_type', 'commission_type', 'commission_value',
        'calculation_basis', 'minimum_amount', 'maximum_amount',
        'effective_from', 'effective_to', 'status', 'row_version',
    ];

    protected function casts(): array
    {
        return [
            'commission_type' => 'integer',
            'commission_value' => 'decimal:4',
            'minimum_amount' => 'decimal:4',
            'maximum_amount' => 'decimal:4',
            'status' => 'integer',
            'row_version' => 'integer',
        ];
    }
}
