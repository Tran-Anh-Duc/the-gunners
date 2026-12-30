<?php

namespace App\Services;

use App\Jobs\ProcessWarehouseDocumentInventory;
use App\Models\InventoryStockMovement;
use App\Models\WarehouseDocument;
use App\Repositories\InventoryOpeningRepository;
use App\Repositories\InventoryStockMovementRepository;
use App\Repositories\InventoryStockRepository;
use App\Repositories\WarehouseDocumentDetailRepository;
use App\Repositories\WarehouseDocumentRepository;
use App\Support\BusinessContext;
use App\Traits\ApiResponse;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class WarehouseDocumentService extends BaseBusinessCrudService
{
    use ApiResponse;

    protected array $with = [
        'business',
        'warehouse',
        'creator',
        'updater',
        'approver',
        'details.product',
        'details.unit',
    ];

    protected array $searchable = [
        'keyword',
        'document_type',
        'status',
        'warehouse_id',
        'created_by',
        'document_date_from',
        'document_date_to',
    ];

    public function __construct(
        private readonly WarehouseDocumentRepository $warehouseDocumentRepository,
        private readonly WarehouseDocumentDetailRepository $warehouseDocumentDetailRepository,
        protected BusinessContext $businessContext,
        private readonly InventoryOpeningRepository $inventoryOpeningRepository,
        private readonly InventoryStockRepository $inventoryStockRepository,
        private readonly InventoryStockMovementRepository $inventoryStockMovementRepository,
    ) {
        parent::__construct($businessContext);
        $this->repository = $warehouseDocumentRepository;
    }

    /**
     * Tạo query danh sách warehouse trong business.
     *
     * @param  array<string, mixed>  $filters
     * @return Builder
     *
     * Query trả về chưa paginate vì controller sẽ quyết định cách phân trang.
     * Các filter membership như role hoặc status được đẩy xuống repository.
     */
    public function listQuery(array $filters): Builder
    {
        $businessId = $this->businessContext->resolveBusinessId($filters['business_id'] ?? null);

        return $data = $this->warehouseDocumentRepository->queryForBusiness($businessId, $filters);
    }

    /**
     * Lấy thông tin chi tiết một warehouse trong business hiện tại.
     *
     * @param  array<string, mixed>  $data
     */
    public function show(int $id, array $data): Model
    {
        $businessId = $this->businessContext->resolveBusinessId();

        return $this->warehouseDocumentRepository->findForBusinessOrFail($id, $businessId);
    }

    public function create(array $data): Model
    {
        return DB::transaction(function () use ($data) {
            $businessId = $this->resolveBusinessId($data);

            $prepared = $this->prepareDocumentPayloadAndRows($data, $businessId, false);
            $this->warehouseDocumentRepository->assertReferencesBelongToBusiness(
                $businessId,
                $prepared['payload']['warehouse_id'] ?? null,
                $prepared['rows'] ?? [],
            );

            $document = $this->warehouseDocumentRepository->createForBusiness(
                $businessId,
                $prepared['payload'],
                $prepared['rows'] ?? [],
            );

            if (! empty($prepared['rows'])) {
                $rows = $this->attachDocumentIdToRows($prepared['rows'], $document->id);

                $this->warehouseDocumentDetailRepository->insertRows($rows);
            }

            return $document->load($this->with);
        });
    }

    public function update(int $id, array $data): Model
    {
        return DB::transaction(function () use ($id, $data) {
            $businessId = $this->resolveBusinessId($data);

            // Lấy phiếu và khóa bản ghi trong transaction.
            $document = $this->warehouseDocumentRepository->findForBusinessOrFail($id, $businessId, true);

            $prepared = $this->prepareDocumentPayloadAndRows($data, $businessId, true, $document);
            $this->warehouseDocumentRepository->assertReferencesBelongToBusiness(
                $businessId,
                $prepared['payload']['warehouse_id'] ?? $document->warehouse_id,
                $prepared['rows'] ?? [],
            );

            $document = $this->warehouseDocumentRepository->updateForBusiness(
                $businessId,
                $prepared['payload'],
                $id,
                $prepared['rows'] ?? [],
            );

            if ($prepared['rows'] !== null) {
                $rows = $this->attachDocumentIdToRows($prepared['rows'], $document->id);

                $this->warehouseDocumentDetailRepository->replaceRowsForDocument($document->id, $rows);
            }

            return $document->load($this->with);
        });
    }

    public function deleteDraft(int $id, array $data): ?WarehouseDocument
    {
        $businessId = $this->resolveBusinessId($data);

        return DB::transaction(function () use ($id, $businessId): ?WarehouseDocument {
            $document = $this->warehouseDocumentRepository->findForBusinessOrFail(
                $id,
                $businessId,
                true,
            );

            if ($document->status !== WarehouseDocument::STATUS_DRAFT
                || in_array($document->inventory_status, ['processing', 'completed'], true)) {
                return null;
            }

            // Details have no SoftDeletes; retain them for audit when the draft parent is soft-deleted.
            $document->delete();

            return $document;
        });
    }

    protected function payloadForSave(
        array $data,
        int $businessId,
        bool $isUpdate = false,
        ?WarehouseDocument $document = null
    ): array {
        if (! $isUpdate) {
            $status = $data['status'] ?? WarehouseDocument::STATUS_DRAFT;
            $isConfirmed = $status === WarehouseDocument::STATUS_CONFIRMED;

            return [
                'business_id' => $businessId,
                'document_type' => $data['document_type'] ?? null,
                'warehouse_id' => $data['warehouse_id'] ?? null,
                'document_date' => $data['document_date'] ?? null,
                'status' => $status,
                'reference_code' => $data['reference_code'] ?? null,
                'note' => $data['note'] ?? null,
                'subtotal_amount' => $data['subtotal_amount'] ?? 0,
                'tax_amount' => $data['tax_amount'] ?? 0,
                'total_amount' => $data['total_amount'] ?? 0,
                'created_by' => auth()->id(),
                'approved_by' => $isConfirmed ? auth()->id() : null,
                'approved_at' => $isConfirmed ? now() : null,
            ];
        }

        $payload = [
            'updated_by' => auth()->id(),
        ];

        $fields = [
            'document_type',
            'warehouse_id',
            'document_date',
            'reference_code',
            'note',
            'subtotal_amount',
            'tax_amount',
            'total_amount',
        ];

        foreach ($fields as $field) {
            if (array_key_exists($field, $data)) {
                $payload[$field] = $data[$field];
            }
        }

        if (array_key_exists('status', $data)) {
            $payload['status'] = $data['status'];

            if ($data['status'] === WarehouseDocument::STATUS_CONFIRMED) {
                $payload['approved_by'] = auth()->id();
                $payload['approved_at'] = now();
            } else {
                $payload['approved_by'] = null;
                $payload['approved_at'] = null;
            }
        }

        return $payload;
    }

    protected function calculateDetailAmounts(
        float $quantity,
        float $unitPrice,
        float $taxRate,
        bool $priceIncludesTax = false
    ): array {
        $quantity = (float) $quantity;
        $unitPrice = (float) $unitPrice;
        $taxRate = (float) $taxRate;

        if ($priceIncludesTax) {
            // Giá đã bao gồm thuế
            $total = round($quantity * $unitPrice, 2);

            $subtotal = round($total / (1 + $taxRate / 100), 2);
            $tax = round($total - $subtotal, 2);
        } else {
            // Giá chưa bao gồm thuế
            $subtotal = round($quantity * $unitPrice, 2);

            $tax = round($subtotal * $taxRate / 100, 2);
            $total = round($subtotal + $tax, 2);
        }

        return [
            'subtotal' => $subtotal,
            'tax_price' => $tax,
            'total_price' => $total,
        ];
    }

    protected function prepareDetailRowsAndTotals(array $details, bool $priceIncludesTax = false): array
    {
        $now = now();
        $rows = [];

        $subtotalAmount = 0;
        $taxAmount = 0;
        $totalAmount = 0;

        foreach ($details as $detail) {
            $amounts = $this->calculateDetailAmounts(
                (float) ($detail['quantity'] ?? 0),
                (float) ($detail['unit_price'] ?? 0),
                (float) ($detail['tax_rate'] ?? 0),
                $priceIncludesTax
            );

            $row = [
                'product_id' => $detail['product_id'] ?? null,
                'product_name' => $detail['product_name'] ?? null,
                'unit_id' => $detail['unit_id'] ?? null,
                'unit_name' => $detail['unit_name'] ?? null,
                'quantity' => (float) ($detail['quantity'] ?? 0),
                'unit_price' => (float) ($detail['unit_price'] ?? 0),
                'subtotal' => $amounts['subtotal'],
                'tax_rate' => (float) ($detail['tax_rate'] ?? 0),
                'tax_price' => $amounts['tax_price'],
                'total_price' => $amounts['total_price'],
                'note' => $detail['note'] ?? null,
                'created_at' => $now,
                'updated_at' => $now,
            ];

            $subtotalAmount += $row['subtotal'];
            $taxAmount += $row['tax_price'];
            $totalAmount += $row['total_price'];

            $rows[] = $row;
        }

        return [
            'rows' => $rows,
            'totals' => [
                'subtotal_amount' => round($subtotalAmount, 2),
                'tax_amount' => round($taxAmount, 2),
                'total_amount' => round($totalAmount, 2),
            ],
        ];
    }

    protected function prepareDocumentPayloadAndRows(
        array $data,
        int $businessId,
        bool $isUpdate = false,
        ?WarehouseDocument $document = null
    ): array {
        $hasDetails = array_key_exists('details', $data);
        $rows = null;
        $isPriceIncludesTax = (bool) ($data['is_price_includes_tax'] ?? false);

        $payloadData = $data;

        if ($hasDetails) {
            $details = $data['details'];
            $prepared = $this->prepareDetailRowsAndTotals($details, $isPriceIncludesTax);
            $rows = $prepared['rows'];
            unset($payloadData['details']);
            $payloadData = array_merge($payloadData, $prepared['totals']);
        }

        return [
            'payload' => $this->payloadForSave($payloadData, $businessId, $isUpdate, $document),
            'rows' => $rows,
        ];
    }

    protected function attachDocumentIdToRows(array $rows, int $documentId): array
    {
        return array_map(function ($row) use ($documentId) {
            $row['warehouse_document_id'] = $documentId;

            return $row;
        }, $rows);
    }

    public function confirm(int $id): Model
    {
        $businessId = $this->businessContext->resolveBusinessId();

        return DB::transaction(function () use ($id, $businessId) {
            // Khóa phiếu để tránh hai request xác nhận cùng lúc.
            $document = $this->warehouseDocumentRepository->findForBusinessOrFail($id, $businessId, true);

            // Chỉ cho phép xác nhận phiếu Draft.
            if ($document->status !== WarehouseDocument::STATUS_DRAFT) {
                throw new \DomainException(
                    'Chỉ được xác nhận phiếu ở trạng thái nháp.'
                );
            }

            // Không xác nhận phiếu chưa có chi tiết.
            if (! $document->details()->exists()) {
                throw new \DomainException(
                    'Không thể xác nhận phiếu chưa có sản phẩm.'
                );
            }

            // Chuyển trạng thái phiếu, chưa cập nhật tồn kho.
            $document->status = WarehouseDocument::STATUS_CONFIRMED;
            $document->approved_by = auth()->id();
            $document->approved_at = now();
            $document->updated_by = auth()->id();
            $document->inventory_status = 'pending';
            $document->inventory_processing_started_at = null;
            $document->inventory_processed_at = null;
            $document->inventory_processing_token = null;
            $document->inventory_error = null;

            $document->save();

            // Job sẽ được tạo ở bước tiếp theo.
            // Chỉ dispatch sau khi transaction commit.
            ProcessWarehouseDocumentInventory::dispatch($document->id)->afterCommit();

            return $document->load($this->with);
        });
    }

    public function cancel(int $id): Model
    {
        $businessId = $this->businessContext->resolveBusinessId();

        return DB::transaction(function () use ($id, $businessId) {
            $document = $this->warehouseDocumentRepository->findForBusinessOrFail($id, $businessId, true);

            if ($document->status !== WarehouseDocument::STATUS_CONFIRMED) {
                throw new \DomainException(
                    'Chỉ được hủy phiếu ở trạng thái đã xác nhận.'
                );
            }

            if ($document->inventory_status === 'processing') {
                throw new \DomainException(
                    'Không thể hủy phiếu đang được xử lý tồn kho.'
                );
            }

            if ($document->inventory_status === 'completed') {
                $this->reverseInventoryForCancellation($document);
            }

            $document->status = WarehouseDocument::STATUS_CANCELLED;
            $document->approved_by = null;
            $document->approved_at = null;
            $document->inventory_status = null;
            $document->inventory_processing_started_at = null;
            $document->inventory_processed_at = null;
            $document->inventory_error = null;
            $document->updated_by = auth()->id();
            $document->save();

            return $document->load($this->with);
        });
    }

    private function reverseInventoryForCancellation(WarehouseDocument $document): void
    {
        $movements = InventoryStockMovement::query()
            ->where('business_id', $document->business_id)
            ->where('source_type', InventoryStockMovement::SOURCE_WAREHOUSE_DOCUMENT)
            ->where('source_id', $document->id)
            ->get();

        $keys = $movements
            ->map(fn (InventoryStockMovement $movement): array => [
                'warehouse_id' => (int) $movement->warehouse_id,
                'product_id' => (int) $movement->product_id,
            ])
            ->unique(fn (array $key): string => $key['warehouse_id'].':'.$key['product_id'])
            ->values()
            ->all();
        $stocks = $this->inventoryStockRepository->lockKeys($document->business_id, $keys);
        $this->inventoryOpeningRepository->lockForStockKeys($document->business_id, $keys);

        foreach ($movements as $movement) {
            $reversal = InventoryStockMovement::query()
                ->where('business_id', $document->business_id)
                ->where('source_type', InventoryStockMovement::SOURCE_WAREHOUSE_DOCUMENT_REVERSAL)
                ->where('source_id', $document->id)
                ->where('source_line_id', $movement->source_line_id)
                ->where('warehouse_id', $movement->warehouse_id)
                ->where('product_id', $movement->product_id)
                ->first();

            if ($reversal !== null) {
                continue;
            }

            $stockKey = $movement->warehouse_id.':'.$movement->product_id;
            $stock = $stocks[$stockKey] ?? null;
            if ($stock === null) {
                throw new \LogicException('Inventory stock snapshot is missing for warehouse cancellation.');
            }

            $reversal = InventoryStockMovement::query()->create([
                'business_id' => $document->business_id,
                'warehouse_id' => $movement->warehouse_id,
                'product_id' => $movement->product_id,
                'unit_id' => $movement->unit_id,
                'source_type' => InventoryStockMovement::SOURCE_WAREHOUSE_DOCUMENT_REVERSAL,
                'source_id' => $document->id,
                'source_line_id' => $movement->source_line_id,
                'movement_type' => $movement->quantity_delta < 0
                    ? InventoryStockMovement::TYPE_IMPORT
                    : InventoryStockMovement::TYPE_EXPORT,
                'movement_date' => $document->document_date,
                'posted_at' => now(),
                'quantity_delta' => -(float) $movement->quantity_delta,
                'unit_cost' => $movement->unit_cost,
                'value_delta' => -(float) $movement->value_delta,
                'created_by' => auth()->id(),
            ]);

        }

        foreach ($keys as $key) {
            $aggregate = $this->inventoryStockMovementRepository->aggregateForStock(
                $document->business_id,
                $key['warehouse_id'],
                $key['product_id'],
            );
            if ($aggregate['quantity_on_hand'] < 0) {
                throw new \DomainException('Không thể hoàn tác vì tồn kho hiện tại không đủ.');
            }

            $stock = $stocks[$key['warehouse_id'].':'.$key['product_id']];
            $stock->quantity_on_hand = $aggregate['quantity_on_hand'];
            $stock->inventory_value = $aggregate['inventory_value'];
            $stock->avg_unit_cost = $aggregate['quantity_on_hand'] > 0
                ? $aggregate['inventory_value'] / $aggregate['quantity_on_hand']
                : 0;
            $stock->last_movement_id = $aggregate['last_movement_id'];
            $stock->last_movement_at = $aggregate['last_movement_at'];
            $stock->save();
        }
    }
}
