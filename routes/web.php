<?php

use App\Http\Controllers\AdminController;
use App\Http\Controllers\GuestController;
use App\Http\Controllers\InstallController;
use App\Http\Controllers\InvoiceController;
use App\Http\Controllers\TeamController;
use App\Http\Middleware\Team;
use App\Models\Workspace;
use App\Support\Installer;
use Illuminate\Support\Facades\Route;

Route::pattern('id', '[0-9]+');
Route::middleware('throttle:20,1,install')->group(function () {
    Route::get('/install', [InstallController::class, 'show']);
    Route::post('/install/requirements', [InstallController::class, 'requirements']);
    Route::post('/install/database', [InstallController::class, 'database']);
    Route::post('/install/site', [InstallController::class, 'site']);
    Route::post('/install/mail', [InstallController::class, 'mail']);
    Route::post('/install/finish', [InstallController::class, 'finish']);
});
Route::middleware('throttle:40,1,public')->group(function () {
    Route::get('/login', [TeamController::class, 'loginPage'])->name('login');
    Route::post('/login', [TeamController::class, 'login'])->middleware('throttle:6,1,login');
    Route::match(['get', 'post'], '/join/{token}', [TeamController::class, 'join']);
    Route::get('/request', [GuestController::class, 'form'])->name('request');
    Route::post('/request', [GuestController::class, 'store'])->middleware('throttle:8,1');
    Route::get('/w/{slug}/request', [GuestController::class, 'legacyForm']);
    Route::post('/w/{slug}/request', [GuestController::class, 'legacyStore'])->middleware('throttle:8,1');
    Route::get('/w/{slug}/verify/{id}', [GuestController::class, 'verify'])->middleware('signed')->name('verify');
});
Route::get('/favicon.ico', function () {
    abort_if(Installer::guarding(), 404);
    $favicon = Workspace::faviconHref();
    $parts = [];
    abort_unless(is_string($favicon) && preg_match('#^data:([^;,]+);base64,(.+)$#', $favicon, $parts) === 1, 404);
    $image = base64_decode($parts[2], true);
    abort_unless(is_string($image), 404);

    return response($image, 200, ['Content-Type' => $parts[1]]);
});
Route::get('/', fn () => redirect()->route('request'));
Route::middleware(['auth', Team::class])->group(function () {
    Route::post('/logout', [TeamController::class, 'logout']);
    Route::get('/dashboard', [InvoiceController::class, 'dashboard']);
    Route::get('/invoices/new', [InvoiceController::class, 'edit']);
    Route::post('/invoices/new', [InvoiceController::class, 'save']);
    Route::get('/invoices/{id}', [InvoiceController::class, 'show'])->whereNumber('id');
    Route::get('/invoices/{id}/edit', [InvoiceController::class, 'edit']);
    Route::post('/invoices/{id}/edit', [InvoiceController::class, 'save']);
    Route::get('/invoices/{id}/pdf', [InvoiceController::class, 'pdf']);
    Route::post('/invoices/{id}/{action}', [InvoiceController::class, 'action'])->whereIn('action', ['send', 'pay', 'void', 'duplicate']);
    Route::get('/requests/{id}', [InvoiceController::class, 'review']);
    Route::post('/requests/{id}', [InvoiceController::class, 'updateRequest']);
    Route::get('/{page}', [InvoiceController::class, 'index'])->whereIn('page', ['clients', 'payments', 'invoices', 'requests', 'search']);
    Route::post('/clients/{id?}', [InvoiceController::class, 'client']);
    Route::get('/settings', [AdminController::class, 'settings']);
    Route::post('/settings', [AdminController::class, 'save']);
    Route::post('/settings/token', [AdminController::class, 'rotate']);
    Route::post('/settings/turnstile', [AdminController::class, 'turnstile']);
    Route::get('/services', [AdminController::class, 'services']);
    Route::post('/services/{id?}', [AdminController::class, 'service']);
    Route::get('/users', [TeamController::class, 'index']);
    Route::post('/users', [TeamController::class, 'invite']);
    Route::post('/users/{id}', [TeamController::class, 'change']);
    Route::post('/invitations/{id}', [TeamController::class, 'manage']);
});
