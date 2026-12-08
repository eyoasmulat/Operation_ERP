import type { YajraColumn } from '@/components/common/yajra-table';

export type InventoryCatalogOption = {
    id: number;
    code: string;
    name: string;
    label: string;
    sublabel?: string;
    unit: string;
    warehouse_id: number;
    warehouse_name: string;
    quantity: number;
    reserved_quantity: number;
    available_quantity: number;
    reorder_level: number;
    max_stock_level: number | null;
    tracking_mode: 'quantity' | 'serial_number';
};

export type WarehouseOption = {
    id: number;
    code: string;
    name: string;
};

export const inventoryMovementColumns: YajraColumn[] = [
    { data: 'moved_at', title: 'Date & Time' },
    { data: 'movement_no', title: 'Movement #' },
    { data: 'item_label', title: 'Item', orderable: false, searchable: false },
    { data: 'warehouse_name', title: 'Warehouse', orderable: false, searchable: false },
    { data: 'direction_badge', title: 'Dir', orderable: false, searchable: false },
    { data: 'type_badge', title: 'Type', orderable: false, searchable: false },
    { data: 'reference', title: 'Reference' },
    { data: 'qty_in', title: 'Stock IN', orderable: false, searchable: false, className: 'text-right' },
    { data: 'qty_out', title: 'Stock OUT', orderable: false, searchable: false, className: 'text-right' },
    { data: 'balance_after', title: 'Balance', className: 'text-right' },
    { data: 'performer_name', title: 'User', orderable: false, searchable: false },
    { data: 'notes', title: 'Reason / Notes', orderable: false },
];
