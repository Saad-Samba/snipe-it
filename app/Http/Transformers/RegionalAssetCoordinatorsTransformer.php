<?php

namespace App\Http\Transformers;

use Illuminate\Support\Collection;

class RegionalAssetCoordinatorsTransformer
{
    public function transformAssignments(Collection $assignments, int $total): array
    {
        $rows = $assignments->map(function ($assignment) {
            return [
                'id' => (int) $assignment->id,
                'coordinator' => e($this->name($assignment)),
                'company' => e($assignment->company),
                'discipline' => e($assignment->discipline),
                'email' => $assignment->email ? e($assignment->email) : null,
                'phone' => $assignment->phone ? e($assignment->phone) : null,
            ];
        })->values()->all();

        return (new DatatablesTransformer)->transformDatatables($rows, $total);
    }

    public function transformAssetFunctionManagers(Collection $categories, int $total): array
    {
        $rows = $categories->map(fn ($category) => [
            'id' => (int) $category->id,
            'manager' => e($this->name($category)),
            'category' => e($category->category),
            'email' => $category->email ? e($category->email) : null,
            'phone' => $category->phone ? e($category->phone) : null,
        ])->values()->all();

        return (new DatatablesTransformer)->transformDatatables($rows, $total);
    }

    private function name($row): string
    {
        return $row->display_name
            ?: trim($row->first_name.' '.$row->last_name)
            ?: (string) $row->username;
    }
}
