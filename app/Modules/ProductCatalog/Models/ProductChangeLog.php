<?php

namespace App\Modules\ProductCatalog\Models;

use App\Base\Traits\TenantScoped;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class ProductChangeLog extends Model
{
    use HasUuids, TenantScoped;

    public $timestamps = false;

    protected $table = 'product_change_logs';

    protected $primaryKey = 'product_change_log_id';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = [
        'product_change_log_id',
        'tenant_id',
        'entity_type',
        'entity_id',
        'action',
        'before_json',
        'after_json',
        'actor_user_id',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'before_json' => 'array',
            'after_json' => 'array',
            'created_at' => 'datetime',
        ];
    }
}
