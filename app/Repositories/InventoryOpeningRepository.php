<?php

namespace App\Repositories;

use App\Models\InventoryOpening;
use App\Models\Product;
use App\Support\NameSlug;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Pagination\LengthAwarePaginator;

class InventoryOpeningRepository extends BaseRepository
{
    public function __construct(InventoryOpening $model)
    {
        $this->model = $model;
    }

    public function getModel(): string
    {
        return InventoryOpening::class;
    }

    public function paginateWarehouseIdsForOpening(
        int $businessId,
        array $filters,
        int $perPage,
        int $page
    ): LengthAwarePaginator {
        $query = $this->model->newQuery()
            ->select('warehouse_id')
            ->where('business_id', $businessId)
            ->groupBy('warehouse_id');

        return $this->applyFilters($query, $filters)
            ->orderBy('warehouse_id')
            ->paginate($perPage, ['*'], 'page', $page);
    }

    private function applyFilters(Builder $query, array $filters): Builder
    {
        if (! empty($filters['keyword'])) {
            $keyword = trim((string) $filters['keyword']);
            $productNames = Product::query()
                ->when(
                    isset($filters['business_id']),
                    fn (Builder $productQuery) => $productQuery->where('business_id', $filters['business_id'])
                )
                ->where(function (Builder $productQuery) use ($keyword) {
                    $productQuery
                        ->where('sku', 'like', '%' . $keyword . '%')
                        ->orWhere('name', 'like', '%' . $keyword . '%')
                        ->orWhere('barcode', 'like', '%' . $keyword . '%')
                        ->orWhere('name_slug', 'like', '%' . NameSlug::from($keyword) . '%');
                })
                ->select('name');

            $query->where(function (Builder $keywordQuery) use ($keyword, $productNames) {
                $keywordQuery
                    ->where('product_name', 'like', '%' . $keyword . '%')
                    ->orWhereIn('product_name', $productNames)
                    ->orWhereHas('product', function (Builder $productQuery) use ($keyword) {
                        $productQuery
                            ->where('sku', 'like', '%' . $keyword . '%')
                            ->orWhere('name', 'like', '%' . $keyword . '%')
                            ->orWhere('barcode', 'like', '%' . $keyword . '%')
                            ->orWhere('name_slug', 'like', '%' . NameSlug::from($keyword) . '%');
                    });
            });
        }

        if (! empty($filters['product_id'])) {
            $query->where('product_id', $filters['product_id']);
        }

        if (! empty($filters['warehouse_id'])) {
            $query->where('warehouse_id', $filters['warehouse_id']);
        }

        if (! empty($filters['opening_date_from'])) {
            $query->whereDate('opening_date', '>=', $filters['opening_date_from']);
        }

        if (! empty($filters['opening_date_to'])) {
            $query->whereDate('opening_date', '<=', $filters['opening_date_to']);
        }

        return $query;
    }

    public function queryForBusiness(int $businessId, array $filters = []): Builder
    {
        $query = $this->model->newQuery()
            ->with(['business', 'warehouse', 'creator', 'updater'])
            ->where('business_id', $businessId)
            ->select('inventory_openings.*');

        return $this->applyFilters($query, $filters)
            ->orderByDesc('inventory_openings.id');
    }

    public function getGroupedByWarehouse(
        int $businessId,
        array $filters = [],
        array $warehouseIds = []
    ): Collection {
        $query = $this->model->newQuery()
            ->with(['business', 'warehouse', 'creator', 'updater'])
            ->where('business_id', $businessId)
            ->select('inventory_openings.*');

        if (! empty($warehouseIds)) {
            $query->whereIn('warehouse_id', $warehouseIds);
        }

        return $this->applyFilters($query, $filters)
            ->orderBy('warehouse_id')
            ->orderBy('inventory_openings.id')
            ->get()
            ->groupBy('warehouse_id');
    }

    public function createForBusiness(int $businessId, array $attributes)
    {
        $query = $this->model->newQuery();

        $data = array_merge($attributes, [
            'business_id' => $businessId,
        ]);

        return $query->create($data);
    }

    public function updateForBusiness(int $businessId, array $attributes, int $id)
    {
        $document = $this->model->newQuery()
            ->where('business_id', $businessId)
            ->findOrFail($id);
        unset($attributes['business_id']);
        $attributes['updated_by'] = auth()->id();
        $document->update($attributes);

        return $document->refresh();
    }

    public function findForBusinessOrFail(int $businessId, int $id)
    {
        return $this->model->newQuery()
            ->with(['warehouse', 'product'])
            ->where('business_id', $businessId)
            ->where('id', $id)
            ->firstOrFail();
    }

    public function findForBusinessForUpdateOrFail(int $businessId, int $id): InventoryOpening
    {
        return $this->model->newQuery()
            ->where('business_id', $businessId)
            ->whereKey($id)
            ->lockForUpdate()
            ->firstOrFail();
    }

    public function lockForStockKeys(int $businessId, array $keys): void
    {
        $normalizedKeys = [];
        foreach ($keys as $key) {
            $normalizedKeys[$key['warehouse_id'].':'.$key['product_id']] = [
                'warehouse_id' => (int) $key['warehouse_id'],
                'product_id' => (int) $key['product_id'],
            ];
        }

        $normalizedKeys = array_values($normalizedKeys);
        usort(
            $normalizedKeys,
            fn (array $left, array $right): int => [$left['warehouse_id'], $left['product_id']]
                <=> [$right['warehouse_id'], $right['product_id']],
        );

        foreach ($normalizedKeys as $key) {
            $this->model->newQuery()
                ->where('business_id', $businessId)
                ->where('warehouse_id', $key['warehouse_id'])
                ->where('product_id', $key['product_id'])
                ->orderBy('id')
                ->lockForUpdate()
                ->get();
        }
    }
}
