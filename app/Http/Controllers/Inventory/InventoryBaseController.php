<?php

namespace App\Http\Controllers\Inventory;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;

abstract class InventoryBaseController extends Controller
{
    /**
     * Extract search value from DataTables request.
     *
     * Handles both direct string input and DataTables array format.
     */
    protected function tableSearch(Request $request): ?string
    {
        $search = $request->input('search');

        if (is_array($search)) {
            $search = $search['value'] ?? null;
        }

        return is_string($search) && trim($search) !== '' ? trim($search) : null;
    }
}
