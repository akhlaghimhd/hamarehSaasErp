<?php

namespace App\Modules\Inventory\Models;

use App\Base\Traits\TenantScoped;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * Legacy columns: quantity_on_hand / quantity_reserved / quantity_available (generated).
 * W0 adds product_variant_id (nullable) alongside legacy item_id.
 */
class InvStockBalance extends Model
{
    use HasUuids, TenantScoped;

    protected $table = 'inv_stock_balances';

    protected $primaryKey = 'stock_balance_id';

    public $incrementing = false;

    protected $keyType = 'string';

    public $timestamps = false;

    protected $fillable = [
        'tenant_id',
        'company_id',
        'warehouse_id',
        'location_id',
        'item_id',
        'product_variant_id',
        'batch_id',
        'quantity_on_hand',
        'quantity_reserved',
        'updated_at',
        'row_version',
    ];

    protected function casts(): array
    {
        return [
            'quantity_on_hand' => 'decimal:4',
            'quantity_reserved' => 'decimal:4',
            'quantity_available' => 'decimal:4',
            'row_version' => 'integer',
            'updated_at' => 'datetime',
        ];
    }
}
