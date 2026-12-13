<?php

use App\Http\Controllers\Api\{AuthController, DashboardController, CourseController, LearningController, AdaptiveController};
use App\Models\User;
use Illuminate\Support\Facades\Route;

Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:10,1');
Route::middleware('auth:sanctum')->group(function () {
    Route::get('/user', [AuthController::class, 'me']);
    Route::post('/logout', [AuthController::class, 'logout']);
    Route::get('/courses', [CourseController::class, 'index']);
    Route::get('/courses/{course}', [CourseController::class, 'show']);
    Route::post('/materials/{material}/complete', [LearningController::class, 'complete']);
    Route::get('/quizzes/{quiz}', [LearningController::class, 'quiz']);
    Route::post('/quizzes/{quiz}/submit', [LearningController::class, 'submit']);
    Route::get('/adaptive', AdaptiveController::class)->middleware('role:student');
    Route::get('/attempts', [LearningController::class, 'history']);
    Route::get('/dashboard', DashboardController::class)->middleware('role:student,teacher,admin');
    Route::get('/admin/users', fn () => User::with('group')->orderBy('name')->get())->middleware('role:admin');
});
