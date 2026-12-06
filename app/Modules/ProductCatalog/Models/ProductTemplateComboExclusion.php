<?php

namespace App\Modules\ProductCatalog\Models;

use App\Base\Traits\TenantScoped;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class ProductTemplateComboExclusion extends Model
{
    use HasUuids, SoftDeletes, TenantScoped;

    protected $table = 'product_template_combo_exclusions';

    protected $primaryKey = 'combo_exclusion_id';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = [
        'combo_exclusion_id',
        'tenant_id',
        'product_template_id',
        'fingerprint',
        'note',
        'created_by',
        'updated_by',
        'deleted_by',
        'row_version',
    ];

    protected function casts(): array
    {
        return [
            'row_version' => 'integer',
            'created_at' => 'datetime',
            'updated_at' => 'datetime',
            'deleted_at' => 'datetime',
        ];
    }
}
