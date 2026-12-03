<?php

namespace App\Modules\Inventory\Models;

use App\Base\Traits\TenantScoped;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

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
        'product_variant_id',
        'batch_id',
        'qty_on_hand',
        'qty_reserved',
        'qty_available',
        'updated_at',
        'row_version',
    ];

    protected function casts(): array
    {
        return [
            'qty_on_hand' => 'decimal:4',
            'qty_reserved' => 'decimal:4',
            'qty_available' => 'decimal:4',
            'row_version' => 'integer',
            'updated_at' => 'datetime',
        ];
    }
}
