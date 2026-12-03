<?php

namespace App\Modules\ChannelPartner\Models;

use App\Base\Traits\TenantScoped;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class ChannelAgreement extends Model
{
    use HasUuids, SoftDeletes, TenantScoped;

    protected $table = 'channel_agreements';

    protected $primaryKey = 'agreement_id';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = [
        'tenant_id', 'channel_partner_id', 'principal_company_id', 'agreement_number',
        'start_date', 'end_date', 'payment_cycle', 'commission_earning_event', 'status',
        'description', 'can_own_leads', 'can_sell', 'can_hold_stock',
        'created_by', 'updated_by', 'deleted_by', 'row_version',
    ];

    protected function casts(): array
    {
        return [
            'can_own_leads' => 'boolean',
            'can_sell' => 'boolean',
            'can_hold_stock' => 'boolean',
            'status' => 'integer',
            'start_date' => 'date',
            'end_date' => 'date',
            'row_version' => 'integer',
        ];
    }

    public function commissionRules(): HasMany
    {
        return $this->hasMany(ChannelCommissionRule::class, 'agreement_id', 'agreement_id');
    }
}
