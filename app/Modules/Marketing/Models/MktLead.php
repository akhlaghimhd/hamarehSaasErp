<?php

namespace App\Modules\Marketing\Models;

use App\Base\Traits\TenantScoped;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class MktLead extends Model
{
    use HasUuids, SoftDeletes, TenantScoped;

    public const STATUS_OPEN = 1;

    public const STATUS_QUALIFIED = 2;

    public const STATUS_CONVERTED = 3;

    public const STATUS_LOST = 4;

    public const STATUS_JUNK = 5;

    protected $table = 'mkt_leads';

    protected $primaryKey = 'lead_id';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = [
        'tenant_id', 'company_id', 'lead_number', 'display_name', 'organization_name',
        'email', 'phone', 'lead_source_id', 'pipeline_stage_id', 'status',
        'owner_user_id', 'owner_channel_partner_id', 'campaign_id',
        'product_category_id', 'product_variant_id', 'estimated_value', 'currency_code',
        'notes', 'converted_sales_order_id', 'created_by', 'updated_by', 'deleted_by', 'row_version',
    ];

    protected function casts(): array
    {
        return [
            'status' => 'integer',
            'estimated_value' => 'decimal:4',
            'row_version' => 'integer',
            'created_at' => 'datetime',
            'updated_at' => 'datetime',
            'deleted_at' => 'datetime',
        ];
    }

    public function activities(): HasMany
    {
        return $this->hasMany(MktLeadActivity::class, 'lead_id', 'lead_id');
    }
}
