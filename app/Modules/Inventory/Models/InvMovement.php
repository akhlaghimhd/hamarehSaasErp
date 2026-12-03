<?php

namespace App\Modules\Inventory\Models;

use App\Base\Traits\TenantScoped;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class InvMovement extends Model
{
    use HasUuids, SoftDeletes, TenantScoped;

    public const TYPE_RECEIPT = 1;

    public const TYPE_ISSUE = 2;

    public const TYPE_TRANSFER = 3;

    public const TYPE_ADJUST = 4;

    public const STATUS_DRAFT = 1;

    public const STATUS_POSTED = 2;

    protected $table = 'inv_movements';

    protected $primaryKey = 'movement_id';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = [
        'tenant_id',
        'company_id',
        'movement_number',
        'movement_type',
        'status',
        'source_document_type',
        'source_document_id',
        'notes',
        'posted_at',
        'created_by',
        'updated_by',
        'deleted_by',
        'row_version',
    ];

    protected function casts(): array
    {
        return [
            'movement_type' => 'integer',
            'status' => 'integer',
            'row_version' => 'integer',
            'posted_at' => 'datetime',
            'created_at' => 'datetime',
            'updated_at' => 'datetime',
            'deleted_at' => 'datetime',
        ];
    }

    public function lines(): HasMany
    {
        return $this->hasMany(InvMovementLine::class, 'movement_id', 'movement_id')->orderBy('line_no');
    }
}
