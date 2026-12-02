<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\JejakFaunaAssistantService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class JejakFaunaAssistantController extends Controller
{
    public function store(Request $request, JejakFaunaAssistantService $assistant): JsonResponse
    {
        $validated = $request->validate([
            'question' => ['required', 'string', 'min:2', 'max:500'],
        ]);

        return response()->json($assistant->answer($validated['question']));
    }
}
