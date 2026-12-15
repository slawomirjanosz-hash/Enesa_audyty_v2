<?php

namespace App\Services;

use App\Models\ProjectRequirement;
use App\Models\WarehouseItem;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class ProjectRequirementWarehouseService
{
    public function add(ProjectRequirement $requirement): WarehouseItem
    {
        return DB::transaction(function () use ($requirement) {
            $source = ProjectRequirement::whereKey($requirement->id)->lockForUpdate()->firstOrFail();
            if ($source->warehouse_item_id) {
                return WarehouseItem::findOrFail($source->warehouse_item_id);
            }
            $snapshot = $source->only(['id', 'project_id', 'type', 'name', 'group_name', 'technology', 'description', 'quantity', 'unit', 'estimated_cost', 'supplier', 'supplier_company_id', 'status', 'responsible_id', 'created_by']);
            $snapshot += [
                'needed_by' => $source->needed_by?->toDateString(),
                'unit_cost' => $source->unitCost(),
                'responsible_name' => $source->responsible?->name,
                'supplier_name' => $source->supplierCompany?->name ?? $source->supplier,
                'project_number' => $source->project->number,
                'project_name' => $source->project->name,
            ];
            $item = new WarehouseItem;
            $item->forceFill([
                'sku' => 'MAT-'.Str::ulid(), 'name' => $source->name, 'category' => $source->group_name,
                'unit' => $source->displayUnit(), 'description' => $source->description,
                'quantity' => 0, 'minimum_stock' => 0, 'unit_cost' => $source->unitCost() ?? 0,
                'project_requirement_data' => $snapshot,
            ])->save();
            // This changes only the catalogue link, without firing purchase/finance events.
            $source->newQuery()->whereKey($source->id)->update(['warehouse_item_id' => $item->id]);

            return $item;
        }, 3);
    }
}
