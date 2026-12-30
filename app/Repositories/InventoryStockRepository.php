<?php

namespace App\Repositories;

use App\Models\InventoryStock;
use Illuminate\Support\Facades\DB;

class InventoryStockRepository extends BaseRepository
{
    public function __construct(InventoryStock $inventoryStock)
    {
        $this->model = $inventoryStock;
    }

    public function getModel(): string
    {
        return InventoryStock::class;
    }

    public function createForBusiness(int $businessId, array $attributes)
    {
        $query = $this->model->newQuery();
        $data = array_merge($attributes, [
            'business_id' => $businessId,
        ]);

        return $query->create($data);
    }

    public function findByWarehouseAndProduct(int $businessId, int $productId, int $warehouseId)
    {
        $query = $this->model->newQuery();
        $data = $query->where([
            'warehouse_id' => $warehouseId,
            'product_id' => $productId,
            'business_id' => $businessId,
        ]);

        return $data->first();
    }

    public function lockByWarehouseAndProduct(int $businessId, int $warehouseId, int $productId): ?InventoryStock
    {
        return $this->model->newQuery()
            ->where([
                'business_id' => $businessId,
                'warehouse_id' => $warehouseId,
                'product_id' => $productId,
            ])
            ->lockForUpdate()
            ->first();
    }

    /**
     * @param  array<int, array{warehouse_id: int, product_id: int}>  $keys
     * @return array<string, InventoryStock|null>
     */
    public function lockKeys(int $businessId, array $keys, bool $createMissing = false): array
    {
        $normalizedKeys = $this->normalizeKeys($keys);
        usort(
            $normalizedKeys,
            fn (array $left, array $right): int => [$left['warehouse_id'], $left['product_id']]
                <=> [$right['warehouse_id'], $right['product_id']],
        );

        $stocks = [];
        foreach ($normalizedKeys as $key) {
            if ($createMissing) {
                $now = now();
                DB::table($this->model->getTable())->upsert([[
                    'business_id' => $businessId,
                    'warehouse_id' => $key['warehouse_id'],
                    'product_id' => $key['product_id'],
                    'quantity_on_hand' => 0,
                    'avg_unit_cost' => 0,
                    'inventory_value' => 0,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]], [
                    'business_id',
                    'warehouse_id',
                    'product_id',
                ], [
                    'updated_at',
                ]);
            }

            $stocks[$this->stockKey($key)] = $this->lockByWarehouseAndProduct(
                $businessId,
                $key['warehouse_id'],
                $key['product_id'],
            );
        }

        return $stocks;
    }

    public function updateForBusiness(int $businessId, array $attributes, int $stockId): InventoryStock
    {
        $query = $this->model->newQuery();
        $data = $query->where([
            'business_id' => $businessId,
            'id' => $stockId,
        ])->firstOrFail();
        $data->update($attributes);

        return $data->fresh();
    }

    protected function stockKey(array $key): string
    {
        return $key['warehouse_id'].':'.$key['product_id'];
    }

    /**
     * @param  array<int, array{warehouse_id: int, product_id: int}>  $keys
     * @return array<int, array{warehouse_id: int, product_id: int}>
     */
    protected function normalizeKeys(array $keys): array
    {
        $normalizedKeys = [];
        foreach ($keys as $key) {
            $normalizedKeys[$this->stockKey($key)] = [
                'warehouse_id' => (int) $key['warehouse_id'],
                'product_id' => (int) $key['product_id'],
            ];
        }

        return array_values($normalizedKeys);
    }
}
