<?php

use App\Http\Controllers\AnalyticsAndParentPortalViewController;
use App\Http\Controllers\AuditPortalViewController;
use App\Http\Controllers\SwaggerController;
use Illuminate\Support\Facades\Route;

Route::get('/analytics-portal', [AnalyticsAndParentPortalViewController::class, 'analytics'])->name('analytics.portal');
Route::get('/parent-portal', [AnalyticsAndParentPortalViewController::class, 'parentPortal'])->name('parent.portal');
Route::get('/audit-portal', [AuditPortalViewController::class, 'index'])->name('audit.portal');
Route::get('/swagger', [SwaggerController::class, 'ui'])->name('swagger.ui');
Route::get('/swagger/swagger.json', [SwaggerController::class, 'spec'])->name('swagger.json');
Route::redirect('/api/documentation', '/swagger')->name('swagger.docs.redirect');
Route::redirect('/api/swagger', '/swagger')->name('swagger.api.redirect');
Route::redirect('/api/swagger/swagger.json', '/swagger/swagger.json')->name('swagger.api.spec.redirect');

Route::get('/', function () {
    return response()->json(['message' => 'AttendChain API is running.']);
});

Route::get('/up', fn () => response()->json(['message' => 'Application is healthy.']));
