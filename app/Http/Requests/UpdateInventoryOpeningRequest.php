<?php

namespace App\Http\Requests;

use App\Models\InventoryOpening;
use Illuminate\Validation\Rule;

class UpdateInventoryOpeningRequest extends BaseBusinessRequest
{
    public function rules(): array
    {
        $openingId = (int) $this->route('id');
        $businessId = $this->integer('business_id');
        $opening = InventoryOpening::query()
            ->where('business_id', $businessId)
            ->find($openingId);
        $warehouseId = $this->integer('warehouse_id') ?: (int) ($opening?->warehouse_id ?? 0);

        return [
            'business_id' => $this->businessRules(),
            'warehouse_id' => [
                'sometimes',
                'required',
                'integer',
                Rule::exists('warehouses', 'id')->where(
                    fn ($query) => $query->where('business_id', $businessId)
                ),
            ],
            'product_id' => [
                'sometimes',
                'required',
                'integer',
                Rule::exists('products', 'id')->where(
                    fn ($query) => $query->where('business_id', $businessId)
                ),
                Rule::unique('inventory_openings', 'product_id')
                    ->ignore($openingId)
                    ->where(
                        fn ($query) => $query
                            ->where('business_id', $businessId)
                            ->where('warehouse_id', $warehouseId)
                    ),
            ],
            'opening_date' => ['sometimes', 'required', 'date'],
            'quantity' => ['sometimes', 'required', 'numeric', 'min:0'],
            'unit_cost' => ['nullable', 'numeric', 'min:0'],
            'note' => ['nullable', 'string'],
            'product_name' => ['sometimes', 'nullable', 'string'],
            'unit_id' => ['sometimes', 'nullable', 'integer'],
            'unit_name' => ['sometimes', 'nullable', 'string'],
        ];
    }

    public function messages(): array
    {
        return [
            'warehouse_id.exists' => 'The selected value is invalid for the current business.',
            'product_id.exists' => 'The selected value is invalid for the current business.',
            'product_id.unique' => 'An opening stock already exists for this business, warehouse, and product.',
        ];
    }
}
