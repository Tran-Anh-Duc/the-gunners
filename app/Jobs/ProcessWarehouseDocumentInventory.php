<?php

namespace App\Jobs;

use App\Models\InventoryStockMovement;
use App\Models\WarehouseDocument;
use App\Repositories\InventoryOpeningRepository;
use App\Repositories\InventoryStockMovementRepository;
use App\Repositories\InventoryStockRepository;
use App\Repositories\WarehouseDocumentRepository;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

class ProcessWarehouseDocumentInventory implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $timeout = 120;

    public function __construct(
        public readonly int $documentId
    ) {}

    public function handle(
        WarehouseDocumentRepository $warehouseDocumentRepository,
        InventoryOpeningRepository $inventoryOpeningRepository,
        InventoryStockRepository $inventoryStockRepository,
        InventoryStockMovementRepository $inventoryStockMovementRepository,
    ): void {
        $token = $warehouseDocumentRepository->claimInventoryProcessing($this->documentId);

        if ($token === null) {
            return;
        }

        try {
            DB::transaction(function () use (
                $inventoryOpeningRepository,
                $inventoryStockRepository,
                $inventoryStockMovementRepository,
                $warehouseDocumentRepository,
                $token,
            ): void {
                $document = $warehouseDocumentRepository->lockClaimedInventoryProcessing(
                    $this->documentId,
                    $token,
                );

                $keys = $document->details
                    ->map(fn ($detail): array => [
                        'warehouse_id' => (int) $document->warehouse_id,
                        'product_id' => (int) $detail->product_id,
                    ])
                    ->unique(fn (array $key): string => $key['warehouse_id'].':'.$key['product_id'])
                    ->sortBy(fn (array $key): string => sprintf('%010d:%010d', $key['warehouse_id'], $key['product_id']))
                    ->values()
                    ->all();

                // Posting and cancellation both lock the document first, then stock and opening rows.
                $stocks = $inventoryStockRepository->lockKeys(
                    $document->business_id,
                    $keys,
                    $document->document_type === WarehouseDocument::TYPE_IMPORT,
                );
                $inventoryOpeningRepository->lockForStockKeys($document->business_id, $keys);
                $warehouseDocumentRepository->assertInventoryProcessingLease($this->documentId, $token);

                foreach ($document->details as $detail) {
                    $quantityDelta = $document->document_type === WarehouseDocument::TYPE_EXPORT
                        ? -(float) $detail->quantity
                        : (float) $detail->quantity;
                    $stockKey = $document->warehouse_id.':'.$detail->product_id;
                    $stock = $stocks[$stockKey] ?? null;
                    if ($stock === null) {
                        throw new \LogicException('Inventory stock snapshot is missing for warehouse document processing.');
                    }

                    $movement = InventoryStockMovement::query()
                        ->where('business_id', $document->business_id)
                        ->where('source_type', InventoryStockMovement::SOURCE_WAREHOUSE_DOCUMENT)
                        ->where('source_id', $document->id)
                        ->where('source_line_id', $detail->id)
                        ->where('warehouse_id', $document->warehouse_id)
                        ->where('product_id', $detail->product_id)
                        ->first();

                    if ($movement === null) {
                        $warehouseDocumentRepository->assertInventoryProcessingLease($this->documentId, $token);
                        $movement = InventoryStockMovement::query()->create([
                            'business_id' => $document->business_id,
                            'warehouse_id' => $document->warehouse_id,
                            'product_id' => $detail->product_id,
                            'unit_id' => $detail->unit_id,
                            'source_type' => InventoryStockMovement::SOURCE_WAREHOUSE_DOCUMENT,
                            'source_id' => $document->id,
                            'source_line_id' => $detail->id,
                            'movement_type' => $document->document_type === WarehouseDocument::TYPE_EXPORT
                                ? InventoryStockMovement::TYPE_EXPORT
                                : InventoryStockMovement::TYPE_IMPORT,
                            'movement_date' => $document->document_date,
                            'posted_at' => now(),
                            'quantity_delta' => $quantityDelta,
                            'unit_cost' => $detail->unit_price,
                            'value_delta' => $quantityDelta * (float) $detail->unit_price,
                            'created_by' => $document->approved_by ?? $document->created_by,
                        ]);
                    } else {
                        continue;
                    }
                }

                foreach ($keys as $key) {
                    $warehouseDocumentRepository->assertInventoryProcessingLease($this->documentId, $token);
                    $aggregate = $inventoryStockMovementRepository->aggregateForStock(
                        $document->business_id,
                        $key['warehouse_id'],
                        $key['product_id'],
                    );
                    if ($aggregate['quantity_on_hand'] < 0) {
                        throw new \DomainException('Không đủ tồn kho để xuất hàng.');
                    }

                    $stockKey = $key['warehouse_id'].':'.$key['product_id'];
                    $stock = $stocks[$stockKey] ?? null;
                    if ($stock === null) {
                        throw new \LogicException('Inventory stock snapshot is missing after movement processing.');
                    }
                    $stock->quantity_on_hand = $aggregate['quantity_on_hand'];
                    $stock->inventory_value = $aggregate['inventory_value'];
                    $stock->avg_unit_cost = $aggregate['quantity_on_hand'] > 0
                        ? $aggregate['inventory_value'] / $aggregate['quantity_on_hand']
                        : 0;
                    $stock->last_movement_id = $aggregate['last_movement_id'];
                    $stock->last_movement_at = $aggregate['last_movement_at'];
                    $stock->save();
                }

                $warehouseDocumentRepository->assertInventoryProcessingLease($this->documentId, $token);
                $document->inventory_status = 'completed';
                $document->inventory_processed_at = now();
                $document->inventory_processing_token = null;
                $document->inventory_processing_started_at = null;
                $document->inventory_error = null;
                $document->save();
            });
        } catch (Throwable $exception) {
            Log::error('Warehouse document inventory processing failed.', [
                'document_id' => $this->documentId,
                'exception' => $exception,
            ]);

            $warehouseDocumentRepository->markInventoryProcessingFailed($this->documentId, $token);

            throw $exception;
        }
    }
}
