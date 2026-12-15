<?php

use App\Http\Controllers\Api\{AuthController, DashboardController, CourseController, LearningController, AdaptiveController, TeachingController, WorkspaceController};
use App\Models\User;
use App\Http\Controllers\Api\{ProfileController, PasswordRecoveryController};
use Illuminate\Support\Facades\Route;

Route::post('/forgot-password', [PasswordRecoveryController::class, 'forgot'])->middleware('throttle:5,1,password-forgot:');
Route::post('/reset-password', [PasswordRecoveryController::class, 'reset'])->middleware('throttle:5,1,password-reset:');
Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:10,1');
Route::middleware(['auth:sanctum', \App\Http\Middleware\ActiveAccount::class])->group(function () {
    Route::get('/materials/{material}/draft', [\App\Http\Controllers\Api\LearningWorkflowController::class,'draft']);
    Route::put('/materials/{material}/draft', [\App\Http\Controllers\Api\LearningWorkflowController::class,'saveDraft']);
    Route::put('/materials/{material}/deadline', [\App\Http\Controllers\Api\LearningWorkflowController::class,'deadline']);
    Route::post('/materials/{material}/submissions/{id}/return', [\App\Http\Controllers\Api\LearningWorkflowController::class,'returnWork']);
    Route::get('/notices', [\App\Http\Controllers\Api\LearningWorkflowController::class,'notices']);
    Route::post('/notices/read', [\App\Http\Controllers\Api\LearningWorkflowController::class,'read']);
    Route::get('/calendar', [\App\Http\Controllers\Api\LearningWorkflowController::class,'calendar']);
    Route::post('/materials/{material}/attachments/{id}/run-notebook', [WorkspaceController::class,'runNotebook'])->middleware('throttle:10,1,notebook-run:');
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
    Route::put('/profile', [ProfileController::class, 'update'])->middleware('throttle:5,1,profile:');
    Route::put('/profile/password', [ProfileController::class, 'password'])->middleware('throttle:5,1,profile-password:');
    Route::post('/profile/avatar', [ProfileController::class, 'uploadAvatar'])->middleware('throttle:10,1,profile-avatar:');
    Route::get('/profile/avatar', [ProfileController::class, 'avatar']);
    Route::delete('/profile/avatar', [ProfileController::class, 'removeAvatar'])->middleware('throttle:10,1,profile-avatar:');
    Route::get('/user', [AuthController::class, 'me']);
    Route::post('/logout', [AuthController::class, 'logout']);
    Route::get('/courses', [CourseController::class, 'index']);
    Route::get('/courses/{course}', [CourseController::class, 'show']);
    Route::get('/materials/{material}/navigation', [LearningController::class, 'materialNavigation']);
    Route::get('/quizzes/{quiz}/navigation', [LearningController::class, 'quizNavigation']);
    Route::post('/materials/{material}/complete', [LearningController::class, 'complete']);
    Route::get('/quizzes/{quiz}', [LearningController::class, 'quiz']);
    Route::post('/quizzes/{quiz}/submit', [LearningController::class, 'submit']);
    Route::get('/learning-route', [\App\Http\Controllers\Api\LearningInsightsController::class,'route'])->middleware('role:student');
    Route::get('/adaptive', AdaptiveController::class)->middleware('role:student');
    Route::get('/practice-results', [LearningController::class, 'practiceHistory']);
    Route::get('/attempts', [LearningController::class, 'history']);
    Route::get('/dashboard', DashboardController::class)->middleware('role:student,teacher,admin');
    Route::get('/admin/users', fn () => User::with('group')->orderBy('name')->get())->middleware('role:admin');
});

Route::middleware(['auth:sanctum', \App\Http\Middleware\ActiveAccount::class,'role:teacher'])->prefix('teaching')->group(function () {
    Route::get('/', [TeachingController::class,'index']);
    Route::get('/analytics', [\App\Http\Controllers\Api\LearningInsightsController::class,'analytics']);
    Route::get('/graph', [TeachingController::class,'graph']);
    Route::get('/reviews', [\App\Http\Controllers\Api\ReviewQueueController::class,'index']);
    Route::get('/judge-status', [\App\Http\Controllers\Api\ReviewQueueController::class,'judge']);
    Route::post('/content/{kind}', [TeachingController::class,'save']);
    Route::put('/content/{kind}/{id}', [TeachingController::class,'save']);
    Route::delete('/content/{kind}/{id}', [TeachingController::class,'remove']);
    Route::post('/quizzes/{quiz}/copy-question', [TeachingController::class,'copyQuestion']);
    Route::post('/quizzes/{quiz}/questions', [TeachingController::class,'question']);
    Route::put('/quizzes/{quiz}/questions/{question}', [TeachingController::class,'question']);
    Route::delete('/quizzes/{quiz}/questions/{question}', [TeachingController::class,'removeQuestion']);
    Route::put('/courses/{course}/enrollment', [TeachingController::class,'enroll']);
    Route::put('/topics/{topic}/prerequisite', [TeachingController::class,'prerequisite']);
});

Route::middleware(['auth:sanctum', \App\Http\Middleware\ActiveAccount::class, 'role:admin'])->prefix('admin')->group(function () {
    Route::get('/system-status', \App\Http\Controllers\Api\SystemStatusController::class)->middleware('throttle:6,1,system-status:');
    Route::post('/import-students', [\App\Http\Controllers\Api\LearningWorkflowController::class,'importStudents']);
    Route::post('/enroll-batch', [\App\Http\Controllers\Api\AdminController::class,'enrollBatch']);
    Route::get('/options', [\App\Http\Controllers\Api\AdminController::class,'options']);
    Route::post('/users', [\App\Http\Controllers\Api\AdminController::class,'save']);
    Route::put('/users/{user}', [\App\Http\Controllers\Api\AdminController::class,'save']);
    Route::put('/users/{user}/status', [\App\Http\Controllers\Api\AdminController::class,'status']);
    Route::post('/groups', [\App\Http\Controllers\Api\AdminController::class,'group']);
    Route::post('/courses', [\App\Http\Controllers\Api\AdminController::class,'createCourse']);
    Route::put('/courses/{course}/teacher', [\App\Http\Controllers\Api\AdminController::class,'assign']);
    Route::put('/courses/{course}/enrollment', [\App\Http\Controllers\Api\AdminController::class,'enrollStudent']);
    Route::post('/courses/{course}/enroll-group', [\App\Http\Controllers\Api\AdminController::class,'enroll']);
});
