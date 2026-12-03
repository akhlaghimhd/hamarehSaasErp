<?php

namespace App\Modules\Pricing\Models;

use App\Base\Traits\TenantScoped;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class PriceList extends Model
{
    use HasUuids, SoftDeletes, TenantScoped;

    protected $table = 'price_lists';

    protected $primaryKey = 'price_list_id';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = [
        'tenant_id',
        'company_id',
        'code',
        'name',
        'currency_code',
        'valid_from',
        'valid_to',
        'is_default',
        'status',
        'created_by',
        'updated_by',
        'deleted_by',
        'row_version',
    ];

    protected function casts(): array
    {
        return [
            'is_default' => 'boolean',
            'status' => 'integer',
            'valid_from' => 'date',
            'valid_to' => 'date',
            'row_version' => 'integer',
            'created_at' => 'datetime',
            'updated_at' => 'datetime',
            'deleted_at' => 'datetime',
        ];
    }

    public function items(): HasMany
    {
        return $this->hasMany(PriceListItem::class, 'price_list_id', 'price_list_id');
    }
}
