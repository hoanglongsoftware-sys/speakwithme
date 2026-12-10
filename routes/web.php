<?php

use App\Http\Controllers\SpeakController as Speak;
use Illuminate\Support\Facades\Route;

Route::view('/', 'speak');
Route::view('/admin', 'speak');
Route::prefix('api')->middleware('cache.headers:private;no_store')->group(function () {
    Route::get('session', fn () => ['token' => csrf_token()]);
    Route::post('login', [Speak::class, 'login'])->middleware('throttle:8,1');
    Route::post('register', [Speak::class, 'register'])->middleware('throttle:5,1');
    Route::get('public/workspace', [Speak::class, 'publicWorkspace']);
    Route::post('public/lessons/{lesson}/attempts', [Speak::class, 'publicAttempt'])->middleware('throttle:60,1');
    Route::get('cards/{card}/media/{type}', [Speak::class, 'media']);
    Route::middleware('auth')->group(function () {
        Route::post('logout', [Speak::class, 'logout']);
        Route::get('workspace', [Speak::class, 'workspace']);
        Route::post('children', [Speak::class, 'createChild']);
        Route::patch('children/{child}', [Speak::class, 'editChild']);
        Route::put('children/{child}/teacher', [Speak::class, 'teacher']);
        Route::get('children/{child}/progress', [Speak::class, 'progress']);
        Route::post('children/{child}/speech', [Speak::class, 'speech']);
        Route::post('children/{child}/lessons/{lesson}/attempts', [Speak::class, 'attempt']);
        Route::get('children/{child}/schedule', [Speak::class, 'schedule']);
        Route::post('children/{child}/schedule', [Speak::class, 'addSchedule']);
        Route::patch('children/{child}/schedule/{item}', [Speak::class, 'toggleSchedule']);
        Route::delete('children/{child}/schedule/{item}', [Speak::class, 'removeSchedule']);
        Route::put('children/{child}/favorites/{card}', [Speak::class, 'favorite']);
        Route::post('cards', [Speak::class, 'saveCard']);
        Route::post('cards/{card}', [Speak::class, 'saveCard']);
        Route::get('admin', [Speak::class, 'admin']);
        Route::patch('admin/cards/{card}', [Speak::class, 'review']);
        Route::post('admin/categories', [Speak::class, 'category']);
        Route::patch('admin/categories/{category}', [Speak::class, 'category']);
        Route::post('admin/lessons', [Speak::class, 'lesson']);
        Route::patch('admin/lessons/{lesson}', [Speak::class, 'lesson']);
        Route::post('admin/users', [Speak::class, 'account']);
        Route::patch('admin/users/{user}', [Speak::class, 'account']);
    });
});

