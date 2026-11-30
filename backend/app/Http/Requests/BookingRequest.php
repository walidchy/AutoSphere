<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class BookingRequest extends FormRequest
{
    public const VEHICLE_SELECTION = [
        'vehicle_id' => ['required_without:class_category_id', 'prohibits:class_category_id', 'nullable', 'integer', 'min:1'],
        'class_category_id' => ['required_without:vehicle_id', 'prohibits:vehicle_id', 'nullable', 'integer', 'min:1'],
    ];

    public function rules(): array
    {
        return [
            ...self::VEHICLE_SELECTION,
            'branch_id' => ['required', 'integer', 'min:1'],
            'return_branch_id' => ['required', 'integer', 'min:1'],
            'starts_at' => ['required', 'string', 'size:16'],
            'ends_at' => ['required', 'string', 'size:16'],
            'options' => ['sometimes', 'array', 'list', 'max:12'],
            'options.*' => ['required', 'integer', 'min:1', 'distinct'],
            'phone' => ['required', 'string', 'min:7', 'max:32', 'regex:/^[+0-9 ().-]+$/'],
            'payment_method' => ['required', 'in:at_agency,bank_transfer'],
            'request_key' => ['required', 'uuid'],
            'terms_accepted' => ['accepted'],
            'coupon' => ['nullable', 'alpha_dash:ascii', 'max:32'],
            'expected_total' => ['required', 'integer', 'min:0'],
            'expected_deposit' => ['required', 'integer', 'min:0'],
            'customer_id' => ['sometimes', 'integer', 'min:1'],
            'customer_email' => ['nullable', 'email', 'max:254'],
        ];
    }
}
