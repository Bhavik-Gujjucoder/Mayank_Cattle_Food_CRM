<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreRawMaterialReceiveRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'raw_material_order_id'      => 'required|exists:raw_material_orders,id',
            'raw_material_order_item_id' => 'required|exists:raw_material_order_items,id',
            'qty'                        => 'required|numeric|min:0.001|decimal:0,3',
            'freight'                    => 'nullable|numeric|min:0',
            'vehicle_number'             => 'nullable|string|max:30',
            'transport'                  => 'nullable|string|max:100',
            'bill_no'                    => 'nullable|string|max:50',
            'on_road_date'               => 'required|date',
            'received_date'              => 'nullable|date|required_if:status,1',
            'status'                     => 'required|in:0,1',
            'payment_status'             => 'nullable|in:0,1',
        ];
    }

    public function messages(): array
    {
        return [
            'on_road_date.required'     => 'On Road date is required.',
            'received_date.required_if' => 'Received date is required when status is Received.',
        ];
    }
}
