<?php

namespace App\Repositories;

use App\Models\Product;
use App\Models\Unit;
use App\Models\Warehouse;
use App\Models\WarehouseDocument;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class WarehouseDocumentRepository extends BaseBusinessRepository
{
    private const INVENTORY_PROCESSING_TIMEOUT_MINUTES = 15;

    public function __construct(WarehouseDocument $warehouseDocument)
    {
        $this->model = $warehouseDocument;
    }

    protected function modelClass(): string
    {
        return WarehouseDocument::class;
    }

    public function queryForBusiness(int $businessId, array $filters = []): Builder
    {
        $query = $this->model->newQuery()->with([
            'business',
            'warehouse',
            'creator',
            'updater',
            'approver',
        ]);

        $query->where('business_id', $businessId);
        $query->select('warehouse_documents.*');
        if (! empty($filters['document_code'])) {
            $query->where('document_code', 'like', '%'.$filters['document_code'].'%');
        }

        if (! empty($filters['document_type'])) {
            $query->where('document_type', $filters['document_type']);
        }

        if (! empty($filters['warehouse_id'])) {
            $query->where('warehouse_id', $filters['warehouse_id']);
        }
        if (! empty($filters['status'])) {
            $query->where('status', $filters['status']);
        }
        if (! empty($filters['document_date_from'])) {
            $query->whereDate('document_date', '>=', $filters['document_date_from']);
        }

        if (! empty($filters['document_date_to'])) {
            $query->whereDate('document_date', '<=', $filters['document_date_to']);
        }

        return $query->orderByDesc('warehouse_documents.id');
    }

    public function findForBusinessOrFail(
        int $id,
        int $businessId,
        bool $lockForUpdate = false
    ): WarehouseDocument {
        $query = $this->model->newQuery()->with([
            'business',
            'warehouse',
            'creator',
            'updater',
            'approver',
            'details.product',
            'details.unit',
        ]);

        $query->where('business_id', $businessId);
        $query->select('warehouse_documents.*');

        if ($lockForUpdate) {
            $query->lockForUpdate();
        }

        return $query->findOrFail($id);
    }

    public function createForBusiness(int $businessId, array $attributes, array $rows = []): Model
    {
        $this->assertReferencesBelongToBusiness(
            $businessId,
            $attributes['warehouse_id'] ?? null,
            $rows,
        );

        $query = $this->model->newQuery();

        $data = array_merge($attributes, [
            'business_id' => $businessId,
        ]);

        return $query->create($data);
    }

    public function updateForBusiness(int $businessId, array $attributes, int $id, array $rows = [])
    {
        $document = $this->model->newQuery()
            ->where('business_id', $businessId)
            ->findOrFail($id);

        unset(
            $attributes['business_id'],
            $attributes['document_code'],
            $attributes['created_by']
        );
        $attributes['updated_by'] = auth()->id();
        $this->assertReferencesBelongToBusiness(
            $businessId,
            $attributes['warehouse_id'] ?? $document->warehouse_id,
            $rows,
        );

        $document->update($attributes);

        return $document->refresh();
    }

    public function assertReferencesBelongToBusiness(
        int $businessId,
        ?int $warehouseId,
        array $rows,
    ): void {
        if ($warehouseId !== null && ! Warehouse::query()
            ->whereKey($warehouseId)
            ->where('business_id', $businessId)
            ->exists()) {
            throw ValidationException::withMessages([
                'warehouse_id' => 'The selected value is invalid for the current business.',
            ]);
        }

        $productIds = collect($rows)->pluck('product_id')->filter()->unique()->values();
        if ($productIds->isNotEmpty() && Product::query()
            ->whereIn('id', $productIds)
            ->where('business_id', $businessId)
            ->count() !== $productIds->count()) {
            throw ValidationException::withMessages([
                'details' => 'One or more products are invalid for the current business.',
            ]);
        }

        $unitIds = collect($rows)->pluck('unit_id')->filter()->unique()->values();
        if ($unitIds->isNotEmpty() && Unit::query()
            ->whereIn('id', $unitIds)
            ->where('business_id', $businessId)
            ->count() !== $unitIds->count()) {
            throw ValidationException::withMessages([
                'details' => 'One or more units are invalid for the current business.',
            ]);
        }
    }

    public function existsConfirmedDocumentForProductInWarehouse(int $businessId, int $warehouseId, int $productId): bool
    {
        $query = $this->model->newQuery();
        $query->where('business_id', $businessId)
            ->where('warehouse_id', $warehouseId)
            ->where('status', WarehouseDocument::STATUS_CONFIRMED)
            ->wherehas('details', function (Builder $query) use ($productId) {
                $query->where('product_id', $productId);
            });

        return $query->exists();
    }

    public function claimInventoryProcessing(int $documentId): ?string
    {
        $staleProcessingAt = Carbon::now()->subMinutes(self::INVENTORY_PROCESSING_TIMEOUT_MINUTES);
        $token = (string) Str::uuid();

        $claimed = $this->model->newQuery()
            ->where('id', $documentId)
            ->where('status', WarehouseDocument::STATUS_CONFIRMED)
            ->where(function (Builder $query) use ($staleProcessingAt): void {
                $query
                    ->whereIn('inventory_status', ['pending', 'failed'])
                    ->orWhere(function (Builder $processingQuery) use ($staleProcessingAt): void {
                        $processingQuery
                            ->where('inventory_status', 'processing')
                            ->where('inventory_processing_started_at', '<=', $staleProcessingAt);
                    });
            })
            ->update([
                'inventory_status' => 'processing',
                'inventory_processing_started_at' => now(),
                'inventory_processing_token' => $token,
                'inventory_error' => null,
                'updated_at' => now(),
            ]);

        return $claimed === 1 ? $token : null;
    }

    public function lockClaimedInventoryProcessing(int $documentId, string $token): WarehouseDocument
    {
        return $this->model->newQuery()
            ->with('details')
            ->whereKey($documentId)
            ->where('status', WarehouseDocument::STATUS_CONFIRMED)
            ->where('inventory_status', 'processing')
            ->where('inventory_processing_token', $token)
            ->lockForUpdate()
            ->firstOrFail();
    }

    public function assertInventoryProcessingLease(int $documentId, string $token): void
    {
        $valid = $this->model->newQuery()
            ->whereKey($documentId)
            ->where('inventory_status', 'processing')
            ->where('inventory_processing_token', $token)
            ->exists();

        if (! $valid) {
            throw new \RuntimeException('Inventory processing lease is no longer valid.');
        }
    }

    public function markInventoryProcessingFailed(int $documentId, string $token): bool
    {
        return $this->model->newQuery()
            ->whereKey($documentId)
            ->where('inventory_status', 'processing')
            ->where('inventory_processing_token', $token)
            ->update([
                'inventory_status' => 'failed',
                'inventory_processing_started_at' => null,
                'inventory_processing_token' => null,
                'inventory_error' => 'Inventory processing failed.',
                'updated_at' => now(),
            ]) === 1;
    }
}
