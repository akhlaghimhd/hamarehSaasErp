<?php

namespace App\Modules\ProductCatalog\Models;

use App\Base\Traits\TenantScoped;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class ProductTemplate extends Model
{
    use HasUuids, SoftDeletes, TenantScoped;

    public const LIFECYCLE_DRAFT = 1;

    public const LIFECYCLE_ACTIVE = 2;

    public const LIFECYCLE_PHASE_OUT = 3;

    public const LIFECYCLE_OBSOLETE = 4;

    protected $table = 'product_templates';

    protected $primaryKey = 'product_template_id';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = [
        'product_template_id',
        'tenant_id',
        'product_category_id',
        'code',
        'name',
        'description',
        'product_kind',
        'brand_name',
        'manufacturer_name',
        'mpn',
        'external_ref_system',
        'external_ref_key',
        'is_stockable',
        'is_sellable',
        'is_purchasable',
        'is_manufacturable',
        'is_service',
        'is_digital',
        'is_license',
        'is_subscription',
        'is_bundle',
        'lifecycle_status',
        'base_uom_code',
        'sales_uom_code',
        'purchase_uom_code',
        'stock_uom_code',
        'tax_category_code',
        'default_fulfillment_profile',
        'subscription_interval_unit',
        'subscription_interval_count',
        'subscription_trial_days',
        'license_class',
        'license_term_days',
        'digital_delivery_channel',
        'digital_asset_ref',
        // planning (D06/D07) — column names match migration
        'planning_strategy',
        'lead_time_days',
        'safety_stock_qty',
        'reorder_point_qty',
        // F01 company visibility
        'company_scope_mode',
        // F03 shared catalog
        'catalog_share_mode',
        'shared_from_template_id',
        'owner_company_id',
        // H03 approval
        'approval_status',
        'approval_requested_at',
        'approval_requested_by',
        'approved_at',
        'approved_by',
        'approval_note',
        'created_by',
        'updated_by',
        'deleted_by',
        'row_version',
    ];

    protected function casts(): array
    {
        return [
            'is_stockable' => 'boolean',
            'is_sellable' => 'boolean',
            'is_purchasable' => 'boolean',
            'is_manufacturable' => 'boolean',
            'is_service' => 'boolean',
            'is_digital' => 'boolean',
            'is_license' => 'boolean',
            'is_subscription' => 'boolean',
            'is_bundle' => 'boolean',
            'lifecycle_status' => 'integer',
            'default_fulfillment_profile' => 'integer',
            'subscription_interval_count' => 'integer',
            'subscription_trial_days' => 'integer',
            'license_term_days' => 'integer',
            'planning_strategy' => 'integer',
            'lead_time_days' => 'integer',
            'safety_stock_qty' => 'decimal:4',
            'reorder_point_qty' => 'decimal:4',
            'company_scope_mode' => 'integer',
            'catalog_share_mode' => 'integer',
            'approval_status' => 'integer',
            'approval_requested_at' => 'datetime',
            'approved_at' => 'datetime',
            'row_version' => 'integer',
            'created_at' => 'datetime',
            'updated_at' => 'datetime',
            'deleted_at' => 'datetime',
        ];
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(ProductCategory::class, 'product_category_id', 'product_category_id');
    }

    public function variants(): HasMany
    {
        return $this->hasMany(ProductVariant::class, 'product_template_id', 'product_template_id');
    }

    public function sharedFrom(): BelongsTo
    {
        return $this->belongsTo(self::class, 'shared_from_template_id', 'product_template_id');
    }

    public function bundleComponents(): HasMany
    {
        return $this->hasMany(ProductBundleComponent::class, 'parent_template_id', 'product_template_id');
    }
}
