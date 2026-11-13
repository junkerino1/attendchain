<?php

use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return response()->json(['message' => 'AttendChain API is running.']);
});

Route::get('/up', fn () => response()->json(['message' => 'Application is healthy.']));
