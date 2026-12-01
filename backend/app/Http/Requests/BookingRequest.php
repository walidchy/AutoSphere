<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class BookingRequest extends FormRequest
{
    public const VEHICLE_SELECTION = [
        'vehicle_id' => ['required_without:class_category_id', 'prohibits:class_category_id', 'nullable', 'integer', 'min:1'],
        'class_category_id' => ['required_without:vehicle_id', 'prohibits:vehicle_id', 'nullable', 'integer', 'min:1'],
    ];

    public const TRANSPORT_RULES = [
        'delivery' => 'sometimes|array:zone_id,address,postcode|required_array_keys:zone_id,address,postcode',
        'delivery.zone_id' => 'required_with:delivery|integer|min:1',
        'delivery.address' => 'required_with:delivery|string|min:6|max:200',
        'delivery.postcode' => 'required_with:delivery|string|regex:/^\d{5}$/D',
        'collection' => 'sometimes|array:zone_id,address,postcode|required_array_keys:zone_id,address,postcode',
        'collection.zone_id' => 'required_with:collection|integer|min:1',
        'collection.address' => 'required_with:collection|string|min:6|max:200',
        'collection.postcode' => 'required_with:collection|string|regex:/^\d{5}$/D',
    ];

    public function rules(): array
    {
        return [
            ...self::VEHICLE_SELECTION,
            ...self::TRANSPORT_RULES,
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
