<?php

namespace App\Modules\ChannelPartner\Models;

use App\Base\Traits\TenantScoped;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class ChannelCommission extends Model
{
    use HasUuids, SoftDeletes, TenantScoped;

    protected $table = 'channel_commissions';

    protected $primaryKey = 'commission_id';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = [
        'tenant_id', 'channel_partner_id', 'agreement_id', 'commission_rule_id',
        'source_type', 'source_id', 'principal_company_id', 'base_amount',
        'commission_type_snapshot', 'commission_value_snapshot', 'commission_amount',
        'currency_id', 'status', 'calculated_at', 'paid_at', 'row_version',
    ];

    protected function casts(): array
    {
        return [
            'base_amount' => 'decimal:4',
            'commission_value_snapshot' => 'decimal:4',
            'commission_amount' => 'decimal:4',
            'status' => 'integer',
            'calculated_at' => 'datetime',
            'paid_at' => 'datetime',
            'row_version' => 'integer',
        ];
    }
}
