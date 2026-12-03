<?php

namespace App\Modules\Manufacturing\Models;

use App\Base\Traits\TenantScoped;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class MfgProductionOrder extends Model
{
    use HasUuids, SoftDeletes, TenantScoped;

    public const STATUS_DRAFT = 1;

    public const STATUS_RELEASED = 2;

    public const STATUS_IN_PROGRESS = 3;

    public const STATUS_COMPLETED = 4;

    public const STATUS_CANCELLED = 5;

    protected $table = 'mfg_production_orders';

    protected $primaryKey = 'production_order_id';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = [
        'tenant_id', 'company_id', 'order_number', 'finished_variant_id', 'bom_id',
        'qty_planned', 'qty_completed', 'status', 'source_document_type', 'source_document_id',
        'created_by', 'updated_by', 'deleted_by', 'row_version',
    ];

    protected function casts(): array
    {
        return [
            'qty_planned' => 'decimal:4',
            'qty_completed' => 'decimal:4',
            'status' => 'integer',
            'row_version' => 'integer',
            'created_at' => 'datetime',
            'updated_at' => 'datetime',
            'deleted_at' => 'datetime',
        ];
    }
}
