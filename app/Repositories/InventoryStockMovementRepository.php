<?php

namespace App\Repositories;

use App\Models\InventoryStockMovement;
use Illuminate\Database\Eloquent\Builder;

class InventoryStockMovementRepository extends BaseRepository
{
    public function __construct(InventoryStockMovement $model)
    {
        $this->model = $model;
    }

    public function getModel(): string
    {
        return InventoryStockMovement::class;
    }

    public function createForBusiness(int $businessId, array $attributes)
    {
        $query = $this->model->newQuery();
        $data = array_merge($attributes, [
            'business_id' => $businessId,
        ]);

        return $query->create($data);
    }

    public function countBySource(int $businessId, string $sourceType, int $sourceId): int
    {
        $query = $this->model->newQuery();

        return $query->where([
            'business_id' => $businessId,
            'source_type' => $sourceType,
            'source_id' => $sourceId,
        ])->count();
    }

    public function hasOperationalMovementForStockKeys(int $businessId, array $keys): bool
    {
        if ($keys === []) {
            return false;
        }

        return $this->model->newQuery()
            ->where('business_id', $businessId)
            ->whereIn('source_type', [
                InventoryStockMovement::SOURCE_WAREHOUSE_DOCUMENT,
                InventoryStockMovement::SOURCE_WAREHOUSE_DOCUMENT_REVERSAL,
            ])
            ->where(function (Builder $query) use ($keys): void {
                foreach ($keys as $key) {
                    $query->orWhere(function (Builder $stockQuery) use ($key): void {
                        $stockQuery
                            ->where('warehouse_id', $key['warehouse_id'])
                            ->where('product_id', $key['product_id']);
                    });
                }
            })
            ->exists();
    }

    public function latestOpeningMovement(int $businessId, int $openingId): ?InventoryStockMovement
    {
        return $this->model->newQuery()
            ->where('business_id', $businessId)
            ->where('source_type', InventoryStockMovement::SOURCE_INVENTORY_OPENING)
            ->where('source_id', $openingId)
            ->latest('id')
            ->first();
    }

    public function aggregateForStock(int $businessId, int $warehouseId, int $productId): array
    {
        $aggregate = $this->model->newQuery()
            ->where('business_id', $businessId)
            ->where('warehouse_id', $warehouseId)
            ->where('product_id', $productId)
            ->selectRaw('COALESCE(SUM(quantity_delta), 0) AS quantity_on_hand')
            ->selectRaw('COALESCE(SUM(value_delta), 0) AS inventory_value')
            ->first();

        $lastMovement = $this->model->newQuery()
            ->where('business_id', $businessId)
            ->where('warehouse_id', $warehouseId)
            ->where('product_id', $productId)
            ->latest('id')
            ->first(['id', 'posted_at']);

        return [
            'quantity_on_hand' => (float) $aggregate->quantity_on_hand,
            'inventory_value' => (float) $aggregate->inventory_value,
            'last_movement_id' => $lastMovement?->id,
            'last_movement_at' => $lastMovement?->posted_at,
        ];
    }
}
