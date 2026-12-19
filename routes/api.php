<?php

use App\Http\Controllers;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::post('/register', [Controllers\AuthController::class, 'register'])->name('register')->middleware('throttle:6,1');
Route::post('/login', [Controllers\AuthController::class, 'login'])->name('login')->middleware('throttle:6,1');
Route::post('/forgot-password', [Controllers\AuthController::class, 'forgotPassword'])->name('password.email')->middleware('throttle:6,1');
Route::post('/reset-password', [Controllers\AuthController::class, 'resetPassword'])->name('password.store')->middleware('throttle:6,1');

Route::middleware('auth:sanctum')->group(function () {
    Route::post('/logout', [Controllers\AuthController::class, 'logout'])->name('logout');

    Route::get('/user', function (Request $request) {
        return $request->user()->makeVisible('email')->toResource();
    });

    Route::apiResources([
        'admin' => Controllers\AdminController::class,
        'staff' => Controllers\StaffController::class,
        'trainer' => Controllers\TrainerController::class,
        'trainee' => Controllers\TraineeController::class,
        'internship' => Controllers\InternshipController::class,
        'training' => Controllers\TrainingController::class,
        'academic-period' => Controllers\AcademicPeriodController::class,
        'session' => Controllers\SessionController::class,
        'batch-type' => Controllers\BatchTypeController::class,
        'batch' => Controllers\BatchController::class,
    ]);

    Route::apiResource('setting', Controllers\SettingController::class)
        ->only(['index', 'show', 'update']);
    Route::apiResource('training.quiz', Controllers\QuizController::class)->scoped();
    Route::apiResource('training.trainee', Controllers\TrainingTraineeController::class)
        ->only(['index', 'store', 'show'])
        ->scoped();
    Route::apiResource('trainee.enrollment', Controllers\TraineeEnrollmentController::class)->scoped();
    Route::apiResource('enrollment.payment', Controllers\EnrollmentPaymentController::class)
        ->only(['index', 'store', 'show'])
        ->scoped();
    Route::apiResource('payment', Controllers\PaymentController::class)
        ->except(['store']);
    Route::apiResource('trainee.payment', Controllers\TraineePaymentController::class)
        ->only(['index', 'show']);
});
