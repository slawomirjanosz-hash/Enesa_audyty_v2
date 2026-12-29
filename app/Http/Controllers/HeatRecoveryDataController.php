<?php

namespace App\Http\Controllers;

use App\Models\InternalApplication;
use App\Services\HeatRecoveryExternalData;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Throwable;

class HeatRecoveryDataController extends Controller
{
    public function weather(Request $request, InternalApplication $internalApplication, HeatRecoveryExternalData $data): JsonResponse
    {
        abort_unless(InternalApplication::canView($request->user()), 403);
        $input = $request->validate([
            'latitude' => ['required', 'numeric', 'between:-85,85'],
            'longitude' => ['required', 'numeric', 'between:-180,180'],
            'year' => ['required', 'integer', 'between:2001,'.(now('Europe/Warsaw')->year - 1)],
        ]);
        try {
            return response()->json($data->weather((float) $input['latitude'], (float) $input['longitude'], (int) $input['year']));
        } catch (Throwable $e) {
            report($e);

            return response()->json(['message' => 'Nie udało się pobrać kompletnej pogody. Spróbuj ponownie lub wczytaj JSON z zapisanymi danymi.'], 502);
        }
    }

    public function price(Request $request, InternalApplication $internalApplication, HeatRecoveryExternalData $data): JsonResponse
    {
        abort_unless(InternalApplication::canView($request->user()), 403);
        try {
            return response()->json($data->price());
        } catch (Throwable $e) {
            report($e);

            return response()->json(['message' => 'Brak potwierdzonej ceny TGE. Ostatnia cena zapisana w symulacji pozostaje bez zmian.'], 502);
        }
    }
}
