<?php

namespace App\Http\Controllers\Api;

use App\Http\Requests\InventoryReconciliationRequest;
use App\Services\InventoryReconciliationService;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;

class InventoryReconciliationController extends ApiController
{
    use ApiResponse;

    public function __construct(
        protected InventoryReconciliationService $reconciliationService,
    ) {}

    public function index(InventoryReconciliationRequest $request): JsonResponse
    {
        return $this->successResponse(
            'Inventory reconciliation report generated.',
            'inventory_reconciliation_success',
            self::HTTP_OK,
            $this->reconciliationService->report($request->validated()),
        );
    }
}
