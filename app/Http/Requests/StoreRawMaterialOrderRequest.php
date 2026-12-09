<?php

namespace App\Http\Requests;

use App\Models\Supplier;
use App\Support\RawMaterialOrderPriceBasis;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreRawMaterialOrderRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'order_unique_id'     => 'required|string|max:30',
            'supplier_broker_id'  => 'required|exists:supplier_brokers,id',
            'supplier_id'         => 'required|exists:suppliers,id',
            'supplier_order_id'   => 'nullable|string|max:100',
            'order_date'          => 'required|date',
            'price_basis'         => ['required', Rule::in(RawMaterialOrderPriceBasis::options())],
            'advance_payment'     => 'nullable|numeric|min:0',
            'raw_material_id'     => 'required|array|min:1',
            'raw_material_id.*'   => 'required|exists:raw_materials,id',
            'total_qty'           => 'required|array|min:1',
            'total_qty.*'         => 'required|numeric|min:0.001|decimal:0,3',
            'price'               => 'required|array|min:1',
            'price.*'             => 'required|numeric|gt:0|decimal:0,3',
            'tax_percent'         => 'required|array|min:1',
            'tax_percent.*'       => 'nullable|numeric|min:0|max:100',
            'other_expense'       => 'required|array|min:1',
            'other_expense.*'     => 'nullable|numeric|min:0',
            'tds_amount'          => 'required|array|min:1',
            'tds_amount.*'        => 'nullable|numeric|min:0',
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $supplier = Supplier::query()->find($this->input('supplier_id'));
            if (! $supplier || ! $supplier->belongsToBroker((int) $this->input('supplier_broker_id'))) {
                $validator->errors()->add('supplier_id', 'Selected supplier does not belong to the chosen supplier broker.');
            }
        });
    }
}
