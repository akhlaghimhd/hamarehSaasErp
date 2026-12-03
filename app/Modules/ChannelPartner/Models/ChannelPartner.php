<?php

namespace App\Modules\ChannelPartner\Models;

use App\Base\Traits\TenantScoped;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class ChannelPartner extends Model
{
    use HasUuids, SoftDeletes, TenantScoped;

    protected $table = 'channel_partners';

    protected $primaryKey = 'channel_partner_id';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = [
        'tenant_id', 'code', 'name', 'ownership_type', 'status',
        'phone', 'email', 'address', 'business_partner_id',
        'created_by', 'updated_by', 'deleted_by', 'row_version',
    ];

    protected function casts(): array
    {
        return [
            'ownership_type' => 'integer',
            'status' => 'integer',
            'row_version' => 'integer',
        ];
    }

    public function agreements(): HasMany
    {
        return $this->hasMany(ChannelAgreement::class, 'channel_partner_id', 'channel_partner_id');
    }
}
