<?php

namespace App\Modules\Inventory\Models;

use App\Base\Traits\TenantScoped;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class InvMovementLine extends Model
{
    use HasUuids, TenantScoped;

    protected $table = 'inv_movement_lines';

    protected $primaryKey = 'movement_line_id';

    public $incrementing = false;

    protected $keyType = 'string';

    public $timestamps = false;

    protected $fillable = [
        'tenant_id',
        'movement_id',
        'product_variant_id',
        'qty',
        'from_warehouse_id',
        'from_location_id',
        'to_warehouse_id',
        'to_location_id',
        'batch_id',
        'line_no',
        'row_version',
    ];

    protected function casts(): array
    {
        return [
            'qty' => 'decimal:4',
            'line_no' => 'integer',
            'row_version' => 'integer',
        ];
    }

    public function movement(): BelongsTo
    {
        return $this->belongsTo(InvMovement::class, 'movement_id', 'movement_id');
    }
}
