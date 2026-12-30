<?php

namespace App\Services;

use App\Models\InventoryOpening;
use App\Models\InventoryStockMovement;
use App\Models\Product;
use App\Repositories\InventoryOpeningRepository;
use App\Repositories\InventoryStockMovementRepository;
use App\Repositories\InventoryStockRepository;
use App\Support\BusinessContext;
use App\Traits\ApiResponse;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Psr\Container\ContainerExceptionInterface;
use Psr\Container\NotFoundExceptionInterface;

class InventoryOpeningService extends BaseBusinessCrudService
{
    use ApiResponse;

    protected array $with = [
        'business',
        'warehouse',
        'creator',
        'updater',
        'product',
        'unit',
    ];

    protected array $searchable = [
        'keyword',
        'warehouse_id',
        'product_id',
        'created_by',
        'inventory_date_from',
        'inventory_date_to',
    ];

    public function __construct(
        BusinessContext $businessContext,
        private readonly InventoryOpeningRepository $inventoryOpeningRepository,
        private readonly InventoryStockMovementRepository $inventoryStockMovementRepository,
        private readonly InventoryStockRepository $inventoryStockRepository,
    ) {
        parent::__construct($businessContext);
    }

    /**
     * @throws ContainerExceptionInterface
     * @throws NotFoundExceptionInterface
     * @throws ValidationException
     */
    public function groupedByWarehouse(array $filters): array
    {
        $businessId = $this->businessContext->resolveBusinessId($filters['business_id'] ?? null);

        $perPage = (int) request()->get('per_page', 10);
        $page = (int) request()->get('page', 1);

        $paginator = $this->inventoryOpeningRepository
            ->paginateWarehouseIdsForOpening($businessId, $filters, $perPage, $page);

        $warehouseIds = $paginator->getCollection()
            ->pluck('warehouse_id')
            ->values();
        $openings = $this->inventoryOpeningRepository->getGroupedByWarehouse(
            $businessId,
            $filters,
            $warehouseIds->all(),
        );

        $items = collect($openings)->map(function ($rows, $warehouseId) {
            $first = collect($rows)->first();

            return [
                'warehouse_id' => (int) $warehouseId,
                'warehouse' => $first['warehouse']?->toArray(),
                'opening_date' => ! empty($first['opening_date'])
                    ? Carbon::parse($first['opening_date'])->format('Y-m-d')
                    : null,
                'total_quantity' => collect($rows)->sum(fn ($row) => (float) $row['quantity']),
                'total_cost' => collect($rows)->sum(fn ($row) => (float) $row['total_cost']),
                'details' => collect($rows)->map(fn ($row) => [
                    'id' => $row['id'],
                    'product_id' => $row['product_id'],
                    'product_name' => $row['product_name'],
                    'unit_id' => $row['unit_id'],
                    'unit_name' => $row['unit_name'],
                    'quantity' => $row['quantity'],
                    'unit_cost' => $row['unit_cost'],
                    'total_cost' => $row['total_cost'],
                    'note' => $row['note'],
                ])->values(),
            ];
        })->values();

        return [
            'items' => $items,
            'current_page' => $paginator->currentPage(),
            'last_page' => $paginator->lastPage(),
            'per_page' => $paginator->perPage(),
            'total' => $paginator->total(),
        ];
    }

    public function create(array $data): InventoryOpening
    {
        return DB::transaction(function () use ($data) {
            $businessId = $this->resolveBusinessId($data);
            $productId = $data['product_id'] ?? null;
            $warehouseId = $data['warehouse_id'] ?? null;
            $keys = [['warehouse_id' => $warehouseId, 'product_id' => $productId]];

            $stocks = $this->inventoryStockRepository->lockKeys($businessId, $keys, true);
            $this->inventoryOpeningRepository->lockForStockKeys($businessId, $keys);
            $stock = $stocks[$this->stockKey($keys[0])] ?? null;

            if ($this->inventoryStockMovementRepository->hasOperationalMovementForStockKeys($businessId, $keys)) {
                throw ValidationException::withMessages([
                    'product_id' => __('messages.inventory.opening_exists_movement'),
                ]);
            }

            $snapshot = $this->resolveProductSnapshot($businessId, (int) $productId);
            $payload = $this->payloadForSave($data, $businessId, false, null, $snapshot);

            $document = $this->inventoryOpeningRepository->createForBusiness($businessId, $payload);

            $convertDataInventoryStockMovement = $this->convertDataInventoryStockMovement($document);

            $movement = $this->inventoryStockMovementRepository->createForBusiness($businessId, $convertDataInventoryStockMovement);

            $this->syncSnapshot($businessId, $document->warehouse_id, $document->product_id, $stock, $movement);

            return $document->load($this->with);

        });

    }

    public function update(int $id, array $data): InventoryOpening
    {
        return DB::transaction(function () use ($id, $data) {
            $businessId = $this->resolveBusinessId($data);
            $model = $this->inventoryOpeningRepository->findForBusinessOrFail($businessId, $id);
            $oldKey = [
                'warehouse_id' => (int) $model->warehouse_id,
                'product_id' => (int) $model->product_id,
            ];
            $newKey = [
                'warehouse_id' => (int) ($data['warehouse_id'] ?? $model->warehouse_id),
                'product_id' => (int) ($data['product_id'] ?? $model->product_id),
            ];
            $keys = $this->sortStockKeys([$oldKey, $newKey]);

            $oldStockExisted = $this->inventoryStockRepository->findByWarehouseAndProduct(
                $businessId,
                $oldKey['product_id'],
                $oldKey['warehouse_id'],
            ) !== null;
            $stocks = $this->inventoryStockRepository->lockKeys($businessId, $keys, true);
            $this->inventoryOpeningRepository->lockForStockKeys($businessId, $keys);
            $lockedModel = $this->inventoryOpeningRepository->findForBusinessForUpdateOrFail($businessId, $id);

            if ((int) $lockedModel->warehouse_id !== $oldKey['warehouse_id']
                || (int) $lockedModel->product_id !== $oldKey['product_id']) {
                throw new \DomainException('Inventory opening changed concurrently. Please retry the request.');
            }
            $model = $lockedModel;

            if (! $oldStockExisted) {
                throw new \LogicException('Inventory stock snapshot is missing for inventory opening update.');
            }

            if ($this->inventoryStockMovementRepository->hasOperationalMovementForStockKeys($businessId, $keys)) {
                throw ValidationException::withMessages([
                    'product_id' => __('messages.inventory.opening_exists_movement'),
                ]);
            }

            $productChanged = $newKey['product_id'] !== $oldKey['product_id'];
            $snapshot = $productChanged
                ? $this->resolveProductSnapshot($businessId, $newKey['product_id'])
                : null;
            $payload = $this->payloadForSave($data, $businessId, true, $model, $snapshot);
            $document = $this->inventoryOpeningRepository->updateForBusiness($businessId, $payload, $id);

            $currentMovement = $this->inventoryStockMovementRepository->latestOpeningMovement($businessId, $document->id);
            if ($currentMovement === null) {
                throw new \LogicException('Inventory opening movement is missing.');
            }

            $changed = $this->openingMovementDiffers($document, $currentMovement);
            if ($changed) {
                $reversal = $this->inventoryStockMovementRepository->createForBusiness($businessId, [
                    'warehouse_id' => $currentMovement->warehouse_id,
                    'product_id' => $currentMovement->product_id,
                    'unit_id' => $currentMovement->unit_id,
                    'source_type' => InventoryStockMovement::SOURCE_INVENTORY_OPENING_REVERSAL,
                    'source_id' => $document->id,
                    'source_line_id' => $currentMovement->id,
                    'movement_type' => InventoryStockMovement::TYPE_OPENING_REVERSAL,
                    'movement_date' => $document->opening_date,
                    'posted_at' => now(),
                    'quantity_delta' => -((float) $currentMovement->quantity_delta),
                    'unit_cost' => $currentMovement->unit_cost,
                    'value_delta' => -((float) $currentMovement->value_delta),
                    'created_by' => auth()->id() ?? $document->created_by,
                ]);

                $movement = $this->inventoryStockMovementRepository->createForBusiness(
                    $businessId,
                    $this->convertDataInventoryStockMovement($document, $reversal->id),
                );

                $this->syncSnapshot(
                    $businessId,
                    $currentMovement->warehouse_id,
                    $currentMovement->product_id,
                    $stocks[$this->stockKey([
                        'warehouse_id' => $currentMovement->warehouse_id,
                        'product_id' => $currentMovement->product_id,
                    ])] ?? null,
                    $reversal,
                );
                $this->syncSnapshot(
                    $businessId,
                    $document->warehouse_id,
                    $document->product_id,
                    $stocks[$this->stockKey($newKey)] ?? null,
                    $movement,
                );
            } else {
                $this->syncSnapshot(
                    $businessId,
                    $document->warehouse_id,
                    $document->product_id,
                    $stocks[$this->stockKey($newKey)] ?? null,
                    $currentMovement,
                );
            }

            return $document->load($this->with);
        });
    }

    /**
     * @throws ValidationException
     */
    public function show(int $id, array $data): Model
    {
        $businessId = $this->businessContext->resolveBusinessId();

        return $this->inventoryOpeningRepository->findForBusinessOrFail($businessId, $id);
    }

    public function assertDeleteNotSupported(int $id, array $data): void
    {
        $businessId = $this->resolveBusinessId($data);

        $this->inventoryOpeningRepository->findForBusinessOrFail($businessId, $id);
    }

    protected function payloadForSave(
        array $data,
        int $businessId,
        bool $isUpdate = false,
        ?InventoryOpening $model = null,
        ?array $snapshot = null,
    ): array {
        $quantity = (float) ($data['quantity'] ?? $model?->quantity ?? 0);
        $unitCost = (float) ($data['unit_cost'] ?? $model?->unit_cost ?? 0);

        $payload = [
            'business_id' => $businessId,
            'warehouse_id' => $data['warehouse_id'] ?? $model->warehouse_id,
            'product_id' => $snapshot['product_id'] ?? $data['product_id'] ?? $model->product_id,
            'product_name' => $snapshot['product_name'] ?? $model?->product_name,
            'unit_id' => $snapshot['unit_id'] ?? $model?->unit_id,
            'unit_name' => $snapshot['unit_name'] ?? $model?->unit_name,
            'opening_date' => $data['opening_date'] ?? $model->opening_date,
            'quantity' => $quantity,
            'unit_cost' => $unitCost,
            'total_cost' => round($quantity * $unitCost, 2),
            'note' => $data['note'] ?? $model->note,
        ];

        if ($isUpdate) {
            $payload['updated_by'] = auth()->id();
        } else {
            $payload['created_by'] = auth()->id();
        }

        return $payload;
    }

    protected function resolveProductSnapshot(int $businessId, int $productId): array
    {
        $product = Product::query()
            ->where('business_id', $businessId)
            ->whereKey($productId)
            ->with('unit')
            ->first();

        if ($product === null) {
            throw ValidationException::withMessages([
                'product_id' => 'The selected product is invalid for the current business.',
            ]);
        }

        $unit = $product->unit;
        if ($unit === null || (int) $unit->business_id !== $businessId) {
            throw ValidationException::withMessages([
                'product_id' => 'The selected product does not have a valid default unit.',
            ]);
        }

        return [
            'product_id' => (int) $product->id,
            'product_name' => $product->name,
            'unit_id' => (int) $unit->id,
            'unit_name' => $unit->name,
        ];
    }

    protected function convertDataInventoryStockMovement(InventoryOpening $opening, ?int $sourceLineId = null): array
    {
        $quantity = (float) $opening->quantity;
        $unitCost = (float) ($opening->unit_cost ?? 0);

        return [
            'business_id' => $opening->business_id,
            'warehouse_id' => $opening->warehouse_id,
            'product_id' => $opening->product_id,
            'unit_id' => $opening->unit_id,
            'source_type' => InventoryStockMovement::SOURCE_INVENTORY_OPENING,
            'source_id' => $opening->id,
            'source_line_id' => $sourceLineId ?? $opening->id,
            'movement_type' => InventoryStockMovement::TYPE_OPENING,
            'movement_date' => $opening->opening_date,
            'posted_at' => now(),
            'quantity_delta' => $quantity,
            'unit_cost' => $unitCost,
            'value_delta' => $quantity * $unitCost,
            'created_by' => $opening->created_by,
        ];
    }

    protected function openingMovementDiffers(InventoryOpening $opening, InventoryStockMovement $movement): bool
    {
        return (int) $opening->warehouse_id !== (int) $movement->warehouse_id
            || (int) $opening->product_id !== (int) $movement->product_id
            || (int) $opening->unit_id !== (int) $movement->unit_id
            || $opening->opening_date?->toDateString() !== $movement->movement_date?->toDateString()
            || abs((float) $opening->quantity - (float) $movement->quantity_delta) > 0.0001
            || abs((float) $opening->unit_cost - (float) $movement->unit_cost) > 0.0001;
    }

    protected function syncSnapshot(
        int $businessId,
        int $warehouseId,
        int $productId,
        ?\App\Models\InventoryStock $stock,
        InventoryStockMovement $movement,
    ): void {
        $aggregate = $this->inventoryStockMovementRepository->aggregateForStock(
            $businessId,
            $warehouseId,
            $productId,
        );

        if ($stock === null) {
            throw new \LogicException('Inventory stock snapshot is missing before ledger synchronization.');
        }

        $quantity = $aggregate['quantity_on_hand'];
        $stock->quantity_on_hand = $quantity;
        $stock->inventory_value = $aggregate['inventory_value'];
        $stock->avg_unit_cost = $quantity > 0
            ? $aggregate['inventory_value'] / $quantity
            : 0;
        $stock->last_movement_id = $aggregate['last_movement_id'] ?? $movement->id;
        $stock->last_movement_at = $aggregate['last_movement_at'] ?? $movement->posted_at;
        $stock->save();
    }

    protected function sortStockKeys(array $keys): array
    {
        $unique = [];
        foreach ($keys as $key) {
            $unique[$this->stockKey($key)] = [
                'warehouse_id' => (int) $key['warehouse_id'],
                'product_id' => (int) $key['product_id'],
            ];
        }

        $keys = array_values($unique);
        usort($keys, fn (array $left, array $right): int => [$left['warehouse_id'], $left['product_id']] <=> [$right['warehouse_id'], $right['product_id']]
        );

        return $keys;
    }

    protected function stockKey(array $key): string
    {
        return $key['warehouse_id'].':'.$key['product_id'];
    }
}
