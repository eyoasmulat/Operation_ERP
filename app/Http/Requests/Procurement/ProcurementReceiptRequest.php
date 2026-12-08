<?php

namespace App\Http\Requests\Procurement;

use App\Models\InventorySerial;
use App\Models\ProcurementOrderItem;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class ProcurementReceiptRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'received_date' => ['required', 'date'],
            'delivery_note_reference' => ['nullable', 'string', 'max:120'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.purchase_order_item_id' => ['required', 'integer', 'exists:procurement_order_items,id'],
            'items.*.quantity_received' => ['required', 'numeric', 'min:0'],
            'items.*.quantity_delivered' => ['nullable', 'numeric', 'min:0'],
            'items.*.quantity_rejected' => ['nullable', 'numeric', 'min:0'],
            'items.*.serial_units' => ['nullable', 'array'],
            'items.*.serial_units.*.serial_number' => ['nullable', 'string', 'max:150'],
            'items.*.serial_units.*.condition' => ['required', Rule::in(['new', 'good', 'fair', 'poor', 'damaged'])],
            'items.*.serial_units.*.notes' => ['nullable', 'string', 'max:1000'],
            'items.*.condition_notes' => ['nullable', 'string', 'max:500'],
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator): void {
            $rows = $this->input('items', []);
            $orderItemIds = collect($rows)
                ->filter(fn (mixed $row): bool => is_array($row))
                ->pluck('purchase_order_item_id')
                ->filter(fn (mixed $id): bool => is_numeric($id))
                ->unique()
                ->values();
            $orderItems = ProcurementOrderItem::query()
                ->with('inventoryItem:id,tracking_mode')
                ->whereKey($orderItemIds)
                ->get()
                ->keyBy('id');

            $serialValuesByItem = [];
            foreach ($rows as $index => $row) {
                if (! is_array($row)) {
                    continue;
                }

                $delivered = (float) ($row['quantity_delivered'] ?? $row['quantity_received'] ?? 0);
                $accepted = (float) ($row['quantity_received'] ?? 0);
                $rejected = (float) ($row['quantity_rejected'] ?? 0);
                if (abs($delivered - $accepted - $rejected) > 0.0001) {
                    $validator->errors()->add("items.{$index}.quantity_received", 'Delivered quantity must equal accepted plus rejected quantity.');
                }

                $orderItem = $orderItems->get((int) ($row['purchase_order_item_id'] ?? 0));
                $inventoryItem = $orderItem?->inventoryItem;
                $serialUnits = is_array($row['serial_units'] ?? null) ? $row['serial_units'] : [];
                foreach ($serialUnits as $serialIndex => $unit) {
                    if (! is_array($unit)) {
                        continue;
                    }

                    $serialNumber = trim((string) ($unit['serial_number'] ?? ''));
                    if ($serialNumber !== '' && $inventoryItem !== null) {
                        $serialNumberKey = mb_strtolower($serialNumber);
                        if (isset($serialValuesByItem[$inventoryItem->id][$serialNumberKey])) {
                            $validator->errors()->add("items.{$index}.serial_units.{$serialIndex}.serial_number", 'This serial number is already listed for this inventory item in the receipt.');
                        }

                        $serialValuesByItem[$inventoryItem->id][$serialNumberKey] = true;

                        if (InventorySerial::query()
                            ->where('item_id', $inventoryItem->id)
                            ->where('serial_number', $serialNumber)
                            ->exists()) {
                            $validator->errors()->add("items.{$index}.serial_units.{$serialIndex}.serial_number", 'This serial number is already registered for this inventory item.');
                        }
                    }
                }

                if ($inventoryItem?->tracking_mode === 'serial_number'
                    && (floor($accepted) !== $accepted || count($serialUnits) !== (int) $accepted)) {
                    $validator->errors()->add("items.{$index}.serial_units", 'Enter one identification row for each accepted unit.');
                }
                if ($inventoryItem?->tracking_mode !== 'serial_number' && $serialUnits !== []) {
                    $validator->errors()->add("items.{$index}.serial_units", 'Identification details are only used for serial tracked items.');
                }
            }
        }];
    }
}
