<?php

use App\Http\Controllers\Auth\AdminLoginController;
use App\Http\Controllers\Auth\TwoFactorController;
use App\Http\Controllers\Kasir\CatalogController;
use App\Http\Controllers\Kasir\OrderController as KasirOrderController;
use App\Http\Controllers\Kasir\PaymentController;
use App\Http\Controllers\Kasir\BarController;
use App\Http\Controllers\Kasir\PinController;

use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\DeviceController;
use App\Http\Controllers\Admin\ReportController;
use App\Http\Controllers\Admin\OrderController as AdminOrderController;
use App\Http\Controllers\Admin\BillController;
use App\Http\Controllers\Admin\MenuController;
use App\Http\Controllers\Admin\CategoryController;
use App\Http\Controllers\Admin\ModifierController;
use App\Http\Controllers\Admin\CrewController;
use App\Http\Controllers\Admin\SettingController;
use App\Http\Controllers\Admin\LogController;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

// ==== Root ====
Route::redirect('/', '/kasir');


// ==== Kasir ====
Route::view('/kasir', 'kasir.app')->name('kasir')->middleware('kasir.device');

Route::prefix('kasir/api')->middleware(['web', 'kasir.device'])->group(function () {
    Route::get('/catalog', [CatalogController::class, 'index']);
    Route::get('/unpaid',  [KasirOrderController::class, 'unpaid']);
    Route::get('/bar',     [BarController::class, 'index']);

    Route::post('/orders',     [KasirOrderController::class, 'store']);
    Route::post('/orders/now', [KasirOrderController::class, 'storeAndPay']);

    Route::post('/orders/{order:uuid}/pay', [PaymentController::class, 'pay']);
    Route::post('/orders/{order:uuid}/bar', [BarController::class, 'advance']);

    Route::post('/pin/verify', [PinController::class, 'verify']);
});

// ==== Auth Admin ====
Route::get('/admin/login',  [AdminLoginController::class, 'show'])->name('admin.login');
Route::post('/admin/login', [AdminLoginController::class, 'login'])->middleware('throttle:10,1');
Route::post('/admin/logout', [AdminLoginController::class, 'logout'])->middleware('auth')->name('admin.logout');

Route::get('/admin/2fa', [TwoFactorController::class, 'show']);
Route::post('/admin/2fa', [TwoFactorController::class, 'verify'])->middleware('throttle:10,1');

// ==== Panel Admin ====
Route::prefix('admin')->middleware(['admin.only'])->name('admin.')->group(function () {
    Route::get('/devices', [DeviceController::class, 'index'])->name('devices.index');
    Route::post('/devices', [DeviceController::class, 'store'])->name('devices.store');
    Route::post('/devices/{device}/unlock', [DeviceController::class, 'unlock'])->name('devices.unlock');
    Route::post('/devices/{device}/revoke', [DeviceController::class, 'revoke'])->name('devices.revoke');

    Route::redirect('/', '/admin/dashboard');
    Route::get('/dashboard',      [DashboardController::class, 'index'])->name('dashboard');
    Route::get('/dashboard/data', [DashboardController::class, 'data'])->name('dashboard.data');
    Route::get('/dashboard/top', [DashboardController::class, 'top'])->name('dashboard.top');

    Route::get('/reports',      [ReportController::class, 'index'])->name('reports');
    Route::get('/reports/data', [ReportController::class, 'data'])->name('reports.data');

    Route::get('/orders',                   [AdminOrderController::class, 'index'])->name('orders');
    Route::get('/orders/datatable',         [AdminOrderController::class, 'datatable'])->name('orders.dt');
    Route::get('/orders/{order:uuid}',      [AdminOrderController::class, 'show'])->name('orders.show');
    Route::post('/orders/{order:uuid}/close', [AdminOrderController::class, 'close'])->name('orders.close');

    Route::get('/bills', [BillController::class, 'index'])->name('bills');

    Route::resource('menus', MenuController::class)->except(['show'])->names('menus');
    Route::post('/menus/{menu:uuid}/restore', [MenuController::class, 'restore'])->name('menus.restore');
    Route::post('/menus/{menu:uuid}/toggle',  [MenuController::class, 'toggle'])->name('menus.toggle');

    Route::resource('categories', CategoryController::class)->except(['show'])->names('categories');
    Route::post('/categories/{category}/restore', [CategoryController::class, 'restore'])->name('categories.restore');

    Route::resource('modifiers', ModifierController::class)->except(['show'])->names('modifiers');
    Route::post('/modifiers/{modifier}/restore', [ModifierController::class, 'restore'])->name('modifiers.restore');

    Route::resource('users', CrewController::class)->except(['show'])->names('users');
    Route::post('/users/{user}/restore', [CrewController::class, 'restore'])->name('users.restore');

    Route::get('/settings',  [SettingController::class, 'index'])->name('settings');
    Route::post('/settings', [SettingController::class, 'update'])->name('settings.update');
    Route::post('/settings/sample',        [SettingController::class, 'generateSample'])->name('settings.sample');
    Route::post('/settings/sample/delete', [SettingController::class, 'deleteSample'])->name('settings.sample.delete');

    Route::get('/logs',          [LogController::class, 'index'])->name('logs');
    Route::get('/logs/datatable', [LogController::class, 'datatable'])->name('logs.dt');
});
