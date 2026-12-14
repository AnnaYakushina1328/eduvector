<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\RecommendationEngine;
use Illuminate\Http\Request;

class AdaptiveController extends Controller
{
    public function __invoke(Request $request, RecommendationEngine $engine)
    {
        abort_unless($request->user()->role === 'student', 403);
        return response()->json($engine->build($request->user(), automaticGraph: true));
    }
}
