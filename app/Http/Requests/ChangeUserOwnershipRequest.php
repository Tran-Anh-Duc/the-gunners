<?php

namespace App\Http\Requests;

class ChangeUserOwnershipRequest extends BaseBusinessRequest
{
    public function rules(): array
    {
        return [
            'business_id' => $this->businessRules(),
            'is_owner' => ['required', 'boolean'],
        ];
    }
}
