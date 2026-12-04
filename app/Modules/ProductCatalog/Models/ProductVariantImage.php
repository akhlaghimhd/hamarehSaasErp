<?php

namespace App\Modules\ProductCatalog\Models;

use App\Base\Traits\TenantScoped;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Storage;

class ProductVariantImage extends Model
{
    use HasUuids, SoftDeletes, TenantScoped;

    protected $table = 'product_variant_images';

    protected $primaryKey = 'product_variant_image_id';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = [
        'tenant_id',
        'product_variant_id',
        'storage_path',
        'original_name',
        'mime_type',
        'size_bytes',
        'sort_order',
        'is_primary',
        'created_by',
        'updated_by',
        'deleted_by',
        'row_version',
    ];

    protected $appends = ['url'];

    protected function casts(): array
    {
        return [
            'is_primary' => 'boolean',
            'size_bytes' => 'integer',
            'sort_order' => 'integer',
            'row_version' => 'integer',
            'created_at' => 'datetime',
            'updated_at' => 'datetime',
            'deleted_at' => 'datetime',
        ];
    }

    public function variant(): BelongsTo
    {
        return $this->belongsTo(ProductVariant::class, 'product_variant_id', 'product_variant_id');
    }

    public function getUrlAttribute(): ?string
    {
        if (! $this->storage_path) {
            return null;
        }

        return Storage::disk('public')->url($this->storage_path);
    }
}
