<?php

namespace App\Modules\Pricing\Models;

use App\Base\Traits\TenantScoped;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class PriceListItem extends Model
{
    use HasUuids, SoftDeletes, TenantScoped;

    protected $table = 'price_list_items';

    protected $primaryKey = 'price_list_item_id';

    public $incrementing = false;

    protected $keyType = 'string';

    public $timestamps = false;

    protected $fillable = [
        'tenant_id',
        'price_list_id',
        'product_variant_id',
        'uom_code',
        'min_qty',
        'unit_price',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'min_qty' => 'decimal:4',
            'unit_price' => 'decimal:4',
            'created_at' => 'datetime',
            'deleted_at' => 'datetime',
        ];
    }

    public function priceList(): BelongsTo
    {
        return $this->belongsTo(PriceList::class, 'price_list_id', 'price_list_id');
    }
}
