<?php

use App\Http\Controllers\OfficeController;
use App\Http\Controllers\SaleNoteController;
use App\Http\Controllers\ServiceController;
use App\Http\Controllers\SessionController;
use App\Http\Middleware\NotifyRestaurant;
use Illuminate\Support\Facades\Route;
use Spatie\Permission\Middleware\RoleMiddleware;

Route::view('/', 'restaurant')->name('login');
Route::post('/login', [SessionController::class, 'login'])->middleware(['guest', 'throttle:10,1']);
Route::post('/logout', [SessionController::class, 'logout'])->middleware('auth');
Route::get('/notas/compartida/{visit}', [SaleNoteController::class, 'show'])->whereNumber('visit')->middleware(['signed', 'throttle:30,1'])->name('receipt.shared');

Route::prefix('api/v1')->middleware(['auth', RoleMiddleware::using('mesero|cocinero|gerente|administrador'), NotifyRestaurant::class])->group(function () {
    Route::get('board', [ServiceController::class, 'board']);
    Route::post('visits/{visit}/payments', [ServiceController::class, 'payAtTable'])->whereNumber('visit')->middleware(RoleMiddleware::using('mesero|gerente|administrador'));
    Route::post('visits/{visit}/register', [ServiceController::class, 'sendToRegister'])->whereNumber('visit')->middleware(RoleMiddleware::using('mesero|gerente|administrador'));
    Route::middleware(RoleMiddleware::using('mesero|administrador'))->group(function () {
        Route::post('visits', [ServiceController::class, 'open']);
        Route::post('visits/{visit}/join', [ServiceController::class, 'join']);
        Route::post('visits/{visit}/tickets', [ServiceController::class, 'ticket']);
        Route::put('visits/{visit}/tickets/{ticket}', [ServiceController::class, 'ticket']);
        Route::post('tickets/{ticket}/{action}', [ServiceController::class, 'advance'])->where('action', 'serve');
    });
    Route::post('kitchen/{ticket}/{action}', [ServiceController::class, 'advance'])->where('action', 'claim|ready')->middleware(RoleMiddleware::using('cocinero|administrador'));
    Route::middleware(RoleMiddleware::using('gerente|administrador'))->group(function () {
        Route::post('visits/{visit}/checkout', [ServiceController::class, 'checkout']);
        Route::get('finance', [OfficeController::class, 'finance']);
        Route::post('shifts', [OfficeController::class, 'openShift']);
        Route::get('shifts/{shift}', [OfficeController::class, 'shift'])->whereNumber('shift');
        Route::post('shifts/{shift}/close', [OfficeController::class, 'closeShift'])->whereNumber('shift');
        Route::get('receipts/{visit}', [SaleNoteController::class, 'show'])->whereNumber('visit')->middleware('throttle:60,1')->name('receipt.print');
        Route::post('receipts/{visit}/send', [SaleNoteController::class, 'send'])->whereNumber('visit')->middleware('throttle:10,1');
        Route::post('cash', [OfficeController::class, 'cash']);
        Route::get('staff', [OfficeController::class, 'staff']);
        Route::put('staff/{employee}/terms', [OfficeController::class, 'terms']);
        Route::post('staff/{employee}/pay', [OfficeController::class, 'pay']);
        Route::post('staff/{employee}/leave', [OfficeController::class, 'leave']);
    });
    Route::middleware(RoleMiddleware::using('administrador'))->group(function () {
        Route::get('inventory', [ServiceController::class, 'inventory']);
        Route::post('tables', [ServiceController::class, 'addTable']);
        Route::post('ingredients', [ServiceController::class, 'ingredient']);
        Route::post('ingredients/{ingredient}/stock', [ServiceController::class, 'stock']);
        Route::post('products', [ServiceController::class, 'product']);
        Route::post('staff', [OfficeController::class, 'employee']);
    });
});
