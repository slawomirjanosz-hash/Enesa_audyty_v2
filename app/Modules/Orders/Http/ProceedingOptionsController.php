<?php

namespace App\Modules\Orders\Http;

use App\Http\Controllers\Controller;
use App\Modules\Orders\Services\CourtCatalog;
use App\Modules\Orders\Services\OrderAccess;
use Illuminate\Http\Request;

class ProceedingOptionsController extends Controller
{
    public function __invoke(Request $request, CourtCatalog $catalog)
    {
        abort_unless(app(OrderAccess::class)->allowed($request->user()), 403);
        $data = $request->validate(['kind' => 'required|in:court,type', 'q' => 'nullable|string|max:120']);

        return response()->json($catalog->search($data['kind'], $data['q'] ?? ''))->header('Cache-Control', 'private, max-age=300');
    }
}
