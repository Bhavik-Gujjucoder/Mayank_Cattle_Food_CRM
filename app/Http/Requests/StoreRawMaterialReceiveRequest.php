<?php

namespace App\Http\Requests;

use App\Models\RawMaterialOrderItem;
use App\Models\RawMaterialReceive;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class StoreRawMaterialReceiveRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $line = [
            'raw_material_order_id'      => 'required|exists:raw_material_orders,id',
            'raw_material_order_item_id' => 'required|exists:raw_material_order_items,id',
            'qty'                        => 'required|numeric|min:0.001|decimal:0,3',
            'freight'                    => 'nullable|numeric|min:0',
        ];
        $shared = [
            'vehicle_number'             => 'nullable|string|max:30',
            'transport'                  => 'nullable|string|max:100',
            'bill_no'                    => 'nullable|string|max:50',
            'on_road_date'               => 'required|date',
            'received_date'              => 'nullable|date|required_if:status,1',
            'status'                     => 'required|in:0,1',
            'payment_status'             => 'nullable|in:0,1',
        ];

        if (! $this->hasLines()) {
            return $line + $shared;
        }

        $rules = [
            'lines'            => 'required|array|min:1',
            'lines.*'          => 'array',
            'lines.*.id'       => 'nullable|integer',
            'removed_lines'    => 'nullable|array',
            'removed_lines.*'  => 'integer',
        ];
        foreach ($line as $field => $rule) {
            $rules['lines.*.' . $field] = $rule;
        }

        return $rules + $shared;
    }

    public function messages(): array
    {
        return [
            'on_road_date.required'     => 'On Road date is required.',
            'received_date.required_if' => 'Received date is required when status is Received.',
            'lines.required'            => 'Add at least one product.',
        ];
    }

    public function attributes(): array
    {
        return [
            'lines.*.raw_material_order_id'      => 'purchase order',
            'lines.*.raw_material_order_item_id' => 'order item',
            'lines.*.qty'                        => 'quantity',
            'lines.*.freight'                    => 'freight',
        ];
    }

    /** @return list<callable> */
    public function after(): array
    {
        return [function (Validator $validator) {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $lines = $this->receiveLines();
            $items = RawMaterialOrderItem::with('order')
                ->whereIn('id', array_column($lines, 'raw_material_order_item_id'))->get()->keyBy('id');
            $entryIds = $this->editedEntry()?->entryLines()->pluck('id')->all() ?? [];
            $used = [];
            $firstOrder = null;

            foreach ($lines as $index => $line) {
                $prefix = $this->hasLines() ? 'lines.' . $index . '.' : '';
                $item = $items->get((int) $line['raw_material_order_item_id']);
                $order = $item?->order;
                $firstOrder ??= $order;

                if (! $order || (int) $order->id !== (int) $line['raw_material_order_id']) {
                    $validator->errors()->add($prefix . 'raw_material_order_id', 'This product does not belong to the selected purchase order.');
                } elseif (isset($used[$item->id])) {
                    $validator->errors()->add($prefix . 'raw_material_order_id', 'This purchase order item is already added. Change its quantity instead.');
                } elseif ((int) $order->supplier_id !== (int) $firstOrder->supplier_id
                    || (int) $order->supplier_broker_id !== (int) $firstOrder->supplier_broker_id) {
                    $validator->errors()->add($prefix . 'raw_material_order_id', 'All products must be from the same supplier broker and supplier.');
                } elseif ($line['id'] && ! in_array($line['id'], $entryIds, true)) {
                    $validator->errors()->add($prefix . 'raw_material_order_id', 'This product was removed from the entry. Open the entry again.');
                }

                if ($item) {
                    $used[$item->id] = true;
                }
            }
        }];
    }

    /**
     * Products of the entry, keyed as they were sent.
     *
     * @return array<int|string, array<string, mixed>>
     */
    public function receiveLines(): array
    {
        $entry = $this->editedEntry();
        $lines = $this->hasLines()
            ? $this->input('lines')
            : [$this->only(['raw_material_order_id', 'raw_material_order_item_id', 'qty', 'freight']) + ['id' => $entry?->id]];

        return array_map(fn (array $line) => ['id' => $entry ? (int) ($line['id'] ?? 0) : 0] + $line, $lines);
    }

    /** @return list<int> */
    public function removedLineIds(): array
    {
        return array_map('intval', array_values((array) $this->input('removed_lines', [])));
    }

    private function hasLines(): bool
    {
        return $this->has('lines');
    }

    private function editedEntry(): ?RawMaterialReceive
    {
        $entry = $this->route('raw_material_receive');

        return $entry instanceof RawMaterialReceive ? $entry : null;
    }
}
