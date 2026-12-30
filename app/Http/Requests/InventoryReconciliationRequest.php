<?php

namespace App\Http\Requests;

class InventoryReconciliationRequest extends BaseBusinessRequest
{
    public function rules(): array
    {
        return [
            'business_id' => $this->businessRules(),
            'warehouse_id' => ['nullable', 'integer', 'min:1'],
            'product_id' => ['nullable', 'integer', 'min:1'],
            'movement_date_from' => ['nullable', 'date'],
            'movement_date_to' => ['nullable', 'date', 'after_or_equal:movement_date_from'],
            'limit' => ['nullable', 'integer', 'min:1', 'max:100'],
        ];
    }
}
