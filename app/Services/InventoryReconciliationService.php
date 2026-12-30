<?php

namespace App\Services;

use App\Support\BusinessContext;
use Illuminate\Support\Facades\DB;

class InventoryReconciliationService
{
    public function __construct(
        protected BusinessContext $businessContext,
    ) {}

    /**
     * Return a bounded, read-only comparison of the ledger and stock snapshot.
     *
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function report(array $filters): array
    {
        $businessId = $this->businessContext->resolveBusinessId($filters['business_id'] ?? null);
        $limit = min(max((int) ($filters['limit'] ?? 100), 1), 100);

        $ledgerScopeQuery = DB::table('inventory_stock_movements')
            ->where('business_id', $businessId)
            ->when(
                $filters['warehouse_id'] ?? null,
                fn ($query, $warehouseId) => $query->where('warehouse_id', $warehouseId),
            )
            ->when(
                $filters['product_id'] ?? null,
                fn ($query, $productId) => $query->where('product_id', $productId),
            );

        $movementQuery = (clone $ledgerScopeQuery)
            ->when(
                $filters['movement_date_from'] ?? null,
                fn ($query, $date) => $query->whereDate('movement_date', '>=', $date),
            )
            ->when(
                $filters['movement_date_to'] ?? null,
                fn ($query, $date) => $query->whereDate('movement_date', '<=', $date),
            );

        $ledgerRows = (clone $ledgerScopeQuery)
            ->select([
                'warehouse_id',
                'product_id',
            ])
            ->selectRaw('COALESCE(SUM(quantity_delta), 0) AS ledger_quantity')
            ->selectRaw('COALESCE(SUM(value_delta), 0) AS ledger_value')
            ->groupBy('warehouse_id', 'product_id')
            ->orderBy('warehouse_id')
            ->orderBy('product_id')
            ->limit($limit + 1)
            ->get()
            ->keyBy(fn ($row): string => $row->warehouse_id.':'.$row->product_id);

        $snapshotRows = DB::table('inventory_stocks')
            ->where('business_id', $businessId)
            ->when(
                $filters['warehouse_id'] ?? null,
                fn ($query, $warehouseId) => $query->where('warehouse_id', $warehouseId),
            )
            ->when(
                $filters['product_id'] ?? null,
                fn ($query, $productId) => $query->where('product_id', $productId),
            )
            ->select([
                'warehouse_id',
                'product_id',
                'quantity_on_hand',
                'inventory_value',
                'avg_unit_cost',
                'last_movement_id',
                'last_movement_at',
            ])
            ->orderBy('warehouse_id')
            ->orderBy('product_id')
            ->limit($limit + 1)
            ->get()
            ->keyBy(fn ($row): string => $row->warehouse_id.':'.$row->product_id);

        $movementKeys = (clone $movementQuery)
            ->select(['warehouse_id', 'product_id'])
            ->groupBy('warehouse_id', 'product_id')
            ->orderBy('warehouse_id')
            ->orderBy('product_id')
            ->limit($limit + 1)
            ->get()
            ->map(fn ($row): string => $row->warehouse_id.':'.$row->product_id);
        $truncated = $ledgerRows->count() > $limit
            || $movementKeys->count() > $limit
            || $snapshotRows->count() > $limit;
        $keys = $movementKeys
            ->merge($ledgerRows->keys())
            ->merge($snapshotRows->keys())
            ->unique()
            ->sort()
            ->take($limit);
        $warehouseNames = DB::table('warehouses')
            ->where('business_id', $businessId)
            ->whereIn('id', $keys->map(fn (string $key): int => (int) explode(':', $key)[0]))
            ->pluck('name', 'id');
        $productNames = DB::table('products')
            ->where('business_id', $businessId)
            ->whereIn('id', $keys->map(fn (string $key): int => (int) explode(':', $key)[1]))
            ->pluck('name', 'id');

        $items = $keys->map(function (string $key) use (
            $businessId,
            $ledgerRows,
            $snapshotRows,
            $warehouseNames,
            $productNames,
            $movementQuery,
        ): array {
            [$warehouseId, $productId] = array_map('intval', explode(':', $key));
            $ledger = $ledgerRows->get($key);
            $snapshot = $snapshotRows->get($key);
            $ledgerQuantity = (float) ($ledger->ledger_quantity ?? 0);
            $ledgerValue = (float) ($ledger->ledger_value ?? 0);
            $snapshotQuantity = (float) ($snapshot->quantity_on_hand ?? 0);
            $snapshotValue = (float) ($snapshot->inventory_value ?? 0);
            $quantityDelta = round($ledgerQuantity - $snapshotQuantity, 2);
            $valueDelta = round($ledgerValue - $snapshotValue, 2);
            $expectedAverage = $ledgerQuantity > 0
                ? round($ledgerValue / $ledgerQuantity, 2)
                : 0.0;
            $averageDelta = round($expectedAverage - (float) ($snapshot->avg_unit_cost ?? 0), 2);

            $latestMovement = (clone $movementQuery)
                ->where('warehouse_id', $warehouseId)
                ->where('product_id', $productId)
                ->orderByDesc('posted_at')
                ->orderByDesc('id')
                ->first([
                    'id',
                    'source_type',
                    'source_id',
                    'source_line_id',
                    'posted_at',
                ]);
            $status = $ledger === null || $snapshot === null
                || $quantityDelta !== 0.0
                || $valueDelta !== 0.0
                || $averageDelta !== 0.0
                ? 'MISMATCH'
                : 'MATCH';

            return [
                'status' => $status,
                'severity' => $status === 'MATCH' ? null : 'high',
                'business_id' => $businessId,
                'warehouse_id' => $warehouseId,
                'warehouse_name' => $warehouseNames->get($warehouseId),
                'product_id' => $productId,
                'product_name' => $productNames->get($productId),
                'ledger_quantity' => number_format($ledgerQuantity, 2, '.', ''),
                'snapshot_quantity' => number_format($snapshotQuantity, 2, '.', ''),
                'quantity_delta' => number_format($quantityDelta, 2, '.', ''),
                'ledger_value' => number_format($ledgerValue, 2, '.', ''),
                'snapshot_value' => number_format($snapshotValue, 2, '.', ''),
                'value_delta' => number_format($valueDelta, 2, '.', ''),
                'expected_avg_unit_cost' => number_format($expectedAverage, 2, '.', ''),
                'snapshot_avg_unit_cost' => number_format((float) ($snapshot->avg_unit_cost ?? 0), 2, '.', ''),
                'last_ledger_movement_id' => $latestMovement?->id,
                'last_ledger_posted_at' => $latestMovement?->posted_at,
                'snapshot_last_movement_id' => $snapshot?->last_movement_id,
                'snapshot_last_movement_at' => $snapshot?->last_movement_at,
                'latest_source_type' => $latestMovement?->source_type,
                'latest_source_id' => $latestMovement?->source_id,
                'latest_source_line_id' => $latestMovement?->source_line_id,
            ];
        })->values();

        return [
            'read_only' => true,
            'business_id' => $businessId,
            'limit' => $limit,
            'truncated' => $truncated,
            'summary' => [
                'checked' => $items->count(),
                'matches' => $items->where('status', 'MATCH')->count(),
                'mismatches' => $items->where('status', 'MISMATCH')->count(),
            ],
            'items' => $items->all(),
        ];
    }
}
