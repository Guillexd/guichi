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

Route::prefix('api/v1')->middleware(['auth', RoleMiddleware::using('mesero|cocinero|gerente|administrador')])->group(function () {
    Route::get('board', [ServiceController::class, 'board']);
    Route::post('visits/{visit}/payments', [ServiceController::class, 'payAtTable'])->whereNumber('visit')->middleware([RoleMiddleware::using('mesero|gerente|administrador'), NotifyRestaurant::class.':service,finance']);
    Route::post('visits/{visit}/register', [ServiceController::class, 'sendToRegister'])->whereNumber('visit')->middleware([RoleMiddleware::using('mesero|gerente|administrador'), NotifyRestaurant::class.':service']);
    Route::middleware(RoleMiddleware::using('mesero|administrador'))->group(function () {
        Route::post('visits', [ServiceController::class, 'open'])->middleware(NotifyRestaurant::class.':service');
        Route::post('visits/{visit}/join', [ServiceController::class, 'join'])->middleware(NotifyRestaurant::class.':service');
        Route::post('visits/{visit}/split', [ServiceController::class, 'split'])->whereNumber('visit')->middleware(NotifyRestaurant::class.':service');
        Route::post('visits/{visit}/tickets', [ServiceController::class, 'ticket'])->middleware(NotifyRestaurant::class.':service,catalog,inventory');
        Route::put('visits/{visit}/tickets/{ticket}', [ServiceController::class, 'ticket'])->middleware(NotifyRestaurant::class.':service,catalog,inventory');
        Route::post('tickets/{ticket}/{action}', [ServiceController::class, 'advance'])->where('action', 'serve')->middleware(NotifyRestaurant::class.':service');
    });
    Route::post('kitchen/{ticket}/{action}', [ServiceController::class, 'advance'])->where('action', 'claim|ready|release')->middleware([RoleMiddleware::using('cocinero|administrador'), NotifyRestaurant::class.':service']);
    Route::middleware(RoleMiddleware::using('gerente|administrador'))->group(function () {
        Route::post('visits/{visit}/checkout', [ServiceController::class, 'checkout'])->middleware(NotifyRestaurant::class.':service,finance');
        Route::get('finance', [OfficeController::class, 'finance']);
        Route::post('shifts', [OfficeController::class, 'openShift'])->middleware(NotifyRestaurant::class.':shift,finance,staff');
        Route::get('shifts/{shift}', [OfficeController::class, 'shift'])->whereNumber('shift');
        Route::post('shifts/{shift}/close', [OfficeController::class, 'closeShift'])->whereNumber('shift')->middleware(NotifyRestaurant::class.':shift,finance,staff');
        Route::get('receipts/{visit}', [SaleNoteController::class, 'show'])->whereNumber('visit')->middleware('throttle:60,1')->name('receipt.print');
        Route::post('receipts/{visit}/send', [SaleNoteController::class, 'send'])->whereNumber('visit')->middleware('throttle:10,1');
        Route::post('cash', [OfficeController::class, 'cash'])->middleware(NotifyRestaurant::class.':finance');
        Route::get('cash/{entry}/edits', [OfficeController::class, 'cashEdits'])->whereNumber('entry');
        Route::get('staff', [OfficeController::class, 'staff']);
        Route::get('staff/payments', [OfficeController::class, 'salaryHistory']);
        Route::put('staff/{employee}/terms', [OfficeController::class, 'terms'])->middleware(NotifyRestaurant::class.':payroll,staff');
        Route::get('staff/{employee}/pay', [OfficeController::class, 'payPreview']);
        Route::post('staff/{employee}/pay', [OfficeController::class, 'pay'])->middleware(NotifyRestaurant::class.':payroll,finance,staff');
        Route::post('staff/{employee}/leave', [OfficeController::class, 'leave'])->middleware(NotifyRestaurant::class.':staff');
        Route::put('staff/{employee}/leave/{leave}', [OfficeController::class, 'leave'])->whereNumber(['employee', 'leave'])->middleware(NotifyRestaurant::class.':staff');
    });
    Route::middleware(RoleMiddleware::using('administrador'))->group(function () {
        Route::put('cash/{entry}', [OfficeController::class, 'editCash'])->whereNumber('entry')->middleware(NotifyRestaurant::class.':finance');
        Route::get('inventory', [ServiceController::class, 'inventory']);
        Route::post('menu-categories', [ServiceController::class, 'menuCategory'])->middleware(NotifyRestaurant::class.':inventory');
        Route::put('menu-categories/{category}', [ServiceController::class, 'menuCategory'])->whereNumber('category')->middleware(NotifyRestaurant::class.':catalog,inventory');
        Route::delete('menu-categories/{category}', [ServiceController::class, 'deleteMenuCategory'])->whereNumber('category')->middleware(NotifyRestaurant::class.':catalog,inventory');
        Route::post('tables', [ServiceController::class, 'saveTable'])->middleware(NotifyRestaurant::class.':service');
        Route::put('tables/{table}', [ServiceController::class, 'saveTable'])->whereNumber('table')->middleware(NotifyRestaurant::class.':service');
        Route::patch('tables/{table}/status', [ServiceController::class, 'tableStatus'])->whereNumber('table')->middleware(NotifyRestaurant::class.':service');
        Route::delete('tables/{table}', [ServiceController::class, 'deleteTable'])->whereNumber('table')->middleware(NotifyRestaurant::class.':service');
        Route::post('ingredients', [ServiceController::class, 'ingredient'])->middleware(NotifyRestaurant::class.':inventory');
        Route::put('ingredients/{ingredient}', [ServiceController::class, 'ingredient'])->whereNumber('ingredient')->middleware(NotifyRestaurant::class.':catalog,inventory');
        Route::patch('ingredients/{ingredient}/status', [ServiceController::class, 'ingredientStatus'])->whereNumber('ingredient')->middleware(NotifyRestaurant::class.':catalog,inventory');
        Route::post('ingredients/{ingredient}/stock', [ServiceController::class, 'stock'])->whereNumber('ingredient')->middleware(NotifyRestaurant::class.':catalog,inventory');
        Route::post('products', [ServiceController::class, 'product'])->middleware(NotifyRestaurant::class.':catalog,inventory');
        Route::put('products/{product}', [ServiceController::class, 'product'])->whereNumber('product')->middleware(NotifyRestaurant::class.':catalog,inventory');
        Route::patch('products/{product}/status', [ServiceController::class, 'productStatus'])->whereNumber('product')->middleware(NotifyRestaurant::class.':catalog,inventory');
        Route::post('staff', [OfficeController::class, 'employee'])->middleware(NotifyRestaurant::class.':staff');
        Route::put('staff/{employee}', [OfficeController::class, 'updateEmployee'])->whereNumber('employee')->middleware(NotifyRestaurant::class.':staff,service');
        Route::patch('staff/{employee}/status', [OfficeController::class, 'employeeStatus'])->whereNumber('employee')->middleware(NotifyRestaurant::class.':staff,service,payroll');
    });
});
