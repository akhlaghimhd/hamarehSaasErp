<?php

namespace App\Modules\Inventory\Models;

use App\Base\Traits\TenantScoped;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class InvStockReservation extends Model
{
    use HasUuids, SoftDeletes, TenantScoped;

    public const STATUS_ACTIVE = 1;

    public const STATUS_RELEASED = 2;

    public const STATUS_CONSUMED = 3;

    protected $table = 'inv_stock_reservations';

    protected $primaryKey = 'reservation_id';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = [
        'tenant_id',
        'company_id',
        'warehouse_id',
        'location_id',
        'product_variant_id',
        'qty_reserved',
        'source_document_type',
        'source_document_id',
        'source_line_id',
        'status',
        'row_version',
    ];

    protected function casts(): array
    {
        return [
            'qty_reserved' => 'decimal:4',
            'status' => 'integer',
            'row_version' => 'integer',
            'created_at' => 'datetime',
            'updated_at' => 'datetime',
            'deleted_at' => 'datetime',
        ];
    }
}
