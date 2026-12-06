<?php

namespace App\Modules\ProductCatalog\Services;

use App\Modules\ProductCatalog\Models\ProductTemplate;

trait ProductCatalogServiceBodyP1
{
    public function listTemplates(array $filters = []): array
    {
        $onlyTrashed = (bool) ($filters['only_trashed'] ?? false);
        $perPage = (int) ($filters['per_page'] ?? 25);
        $perPage = max(1, min(100, $perPage));
        $page = max(1, (int) ($filters['page'] ?? 1));

        $q = ProductTemplate::query()
            ->with('category')
            ->withCount(['variants as variants_count']);

        if ($onlyTrashed) {
            $q->onlyTrashed();
        }

        $term = isset($filters['q']) && is_string($filters['q']) ? trim($filters['q']) : '';
        if ($term !== '') {
            $like = '%'.$term.'%';
            $q->where(function ($qq) use ($like) {
                $qq->where('code', 'ilike', $like)
                    ->orWhere('name', 'ilike', $like);
            });
        }

        if (! empty($filters['product_category_id']) && is_string($filters['product_category_id'])) {
            $q->where('product_category_id', $filters['product_category_id']);
        }

        if (array_key_exists('lifecycle_status', $filters)
            && $filters['lifecycle_status'] !== null
            && $filters['lifecycle_status'] !== '') {
            $q->where('lifecycle_status', (int) $filters['lifecycle_status']);
        }

        if (array_key_exists('is_active', $filters)
            && $filters['is_active'] !== null
            && $filters['is_active'] !== '') {
            $raw = $filters['is_active'];
            if (is_bool($raw)) {
                $q->where('is_active', $raw);
            } else {
                $parsed = filter_var($raw, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
                if ($parsed !== null) {
                    $q->where('is_active', $parsed);
                }
            }
        }

        $sort = is_string($filters['sort'] ?? null) ? (string) $filters['sort'] : 'created_at';
        $allowedSort = ['created_at', 'updated_at', 'name', 'code', 'lifecycle_status'];
        if (! in_array($sort, $allowedSort, true)) {
            $sort = 'created_at';
        }
        $dir = strtolower((string) ($filters['direction'] ?? 'desc')) === 'asc' ? 'asc' : 'desc';
        $q->orderBy($sort, $dir);
        if ($sort !== 'code') {
            $q->orderBy('code');
        }

        $paginator = $q->paginate($perPage, ['*'], 'page', $page);

        return [
            'items' => $paginator->getCollection()->values(),
            'meta' => [
                'total' => (int) $paginator->total(),
                'per_page' => (int) $paginator->perPage(),
                'current_page' => (int) $paginator->currentPage(),
                'last_page' => (int) $paginator->lastPage(),
            ],
        ];
    }

    public function getTemplate(string $id, bool $withTrashed = false): ?ProductTemplate
    {
        $q = ProductTemplate::query()->with(['category']);
        if ($withTrashed) {
            $q->withTrashed();
        }

        return $q->where('product_template_id', $id)->first();
    }
}
