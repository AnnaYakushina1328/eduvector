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
        $sequence=app(\App\Services\StudySequence::class);
        $data=$engine->build($request->user(), automaticGraph: true);
        return response()->json($sequence->decorate($data,$sequence->all($request->user())))->header('Cache-Control','private, no-store');
    }
}
