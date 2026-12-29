<?php

namespace App\Http\Controllers;

use App\Services\SiteSearchService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class SiteSearchController extends Controller
{
    public function __invoke(Request $request, SiteSearchService $search): JsonResponse
    {
        $validator = Validator::make($request->query(), [
            'q' => ['nullable', 'string', 'max:120'],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);

        if ($validator->fails()) {
            return response()->json([
                'message' => 'Invalid search.',
            ], 422);
        }

        $validated = $validator->validated();

        return response()->json($search->search(
            $validated['q'] ?? null,
            (int) ($validated['page'] ?? 1),
        ));
    }
}
