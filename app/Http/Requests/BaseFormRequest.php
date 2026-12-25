<?php

namespace App\Http\Requests;

use App\Traits\ApiResponse;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException; // nếu ApiResponse ở đây

abstract class BaseFormRequest extends FormRequest
{
    use ApiResponse;

    protected function failedValidation(Validator $validator)
    {
        throw new HttpResponseException(
            $this->errorResponse(

                $validator->errors()->first() ?: __('messages.validation_error'),
                'error_failed',
                422,
                $validator->errors()
            )
        );
    }
}
