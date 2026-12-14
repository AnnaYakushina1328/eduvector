<?php

use App\Http\Controllers\Api\{AuthController, DashboardController, CourseController, LearningController, AdaptiveController, TeachingController, WorkspaceController};
use App\Models\User;
use Illuminate\Support\Facades\Route;

Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:10,1');
Route::middleware('auth:sanctum')->group(function () {
    Route::get('/materials/{material}/workspace', [WorkspaceController::class,'show']);
    Route::post('/materials/{material}/attachments', [WorkspaceController::class,'upload']);
    Route::get('/materials/{material}/attachments/{id}', [WorkspaceController::class,'download']);
    Route::get('/materials/{material}/attachments/{id}/preview', [WorkspaceController::class,'preview']);
    Route::delete('/materials/{material}/attachments/{id}', [WorkspaceController::class,'remove']);
    Route::put('/materials/{material}/task', [WorkspaceController::class,'configure']);
    Route::post('/materials/{material}/run', [WorkspaceController::class,'run'])->middleware('throttle:10,1,practice-run:');
    Route::post('/materials/{material}/reference', [WorkspaceController::class,'reference'])->middleware('throttle:3,1,practice-reference:');
    Route::post('/materials/{material}/submissions', [WorkspaceController::class,'submit'])->middleware('throttle:6,1,practice-submit:');
    Route::post('/materials/{material}/submissions/{id}/recheck', [WorkspaceController::class,'recheck'])->middleware('throttle:3,1,practice-recheck:');
    Route::put('/materials/{material}/submissions/{id}', [WorkspaceController::class,'review']);
    Route::get('/user', [AuthController::class, 'me']);
    Route::post('/logout', [AuthController::class, 'logout']);
    Route::get('/courses', [CourseController::class, 'index']);
    Route::get('/courses/{course}', [CourseController::class, 'show']);
    Route::post('/materials/{material}/complete', [LearningController::class, 'complete']);
    Route::get('/quizzes/{quiz}', [LearningController::class, 'quiz']);
    Route::post('/quizzes/{quiz}/submit', [LearningController::class, 'submit']);
    Route::get('/adaptive', AdaptiveController::class)->middleware('role:student');
    Route::get('/practice-results', [LearningController::class, 'practiceHistory']);
    Route::get('/attempts', [LearningController::class, 'history']);
    Route::get('/dashboard', DashboardController::class)->middleware('role:student,teacher,admin');
    Route::get('/admin/users', fn () => User::with('group')->orderBy('name')->get())->middleware('role:admin');
});

Route::middleware(['auth:sanctum','role:teacher'])->prefix('teaching')->group(function () {
    Route::get('/', [TeachingController::class,'index']);
    Route::get('/reviews', [\App\Http\Controllers\Api\ReviewQueueController::class,'index']);
    Route::get('/judge-status', [\App\Http\Controllers\Api\ReviewQueueController::class,'judge']);
    Route::post('/content/{kind}', [TeachingController::class,'save']);
    Route::put('/content/{kind}/{id}', [TeachingController::class,'save']);
    Route::delete('/content/{kind}/{id}', [TeachingController::class,'remove']);
    Route::post('/quizzes/{quiz}/questions', [TeachingController::class,'question']);
    Route::put('/quizzes/{quiz}/questions/{question}', [TeachingController::class,'question']);
    Route::delete('/quizzes/{quiz}/questions/{question}', [TeachingController::class,'removeQuestion']);
    Route::put('/courses/{course}/enrollment', [TeachingController::class,'enroll']);
    Route::put('/topics/{topic}/prerequisite', [TeachingController::class,'prerequisite']);
});
