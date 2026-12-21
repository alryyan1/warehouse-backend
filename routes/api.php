<?php

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\CategoryController;
use App\Http\Controllers\Api\DashboardController;
use App\Http\Controllers\Api\DepartmentController;
use App\Http\Controllers\Api\ItemController;
use App\Http\Controllers\Api\MovementController;
use App\Http\Controllers\Api\PurchaseController;
use App\Http\Controllers\Api\RequisitionController;
use App\Http\Controllers\Api\StockBatchController;
use App\Http\Controllers\Api\StockController;
use App\Http\Controllers\Api\SupplierController;
use App\Http\Controllers\Api\UserController;
use App\Http\Controllers\Api\WarehouseController;
use App\Http\Controllers\Api\WhatsAppController;
use App\Http\Controllers\Api\WhatsAppSettingsController;
use Illuminate\Support\Facades\Route;

Route::post('/login', [AuthController::class, 'login']);

Route::middleware('auth:sanctum')->group(function () {
    Route::post('/logout', [AuthController::class, 'logout']);
    Route::get('/user', [AuthController::class, 'me']);
    Route::put('/profile', [AuthController::class, 'updateProfile']);

    Route::get('/dashboard/stats', [DashboardController::class, 'stats']);

    Route::get('/warehouses', [WarehouseController::class, 'index']);
    Route::get('/warehouses/{warehouse}', [WarehouseController::class, 'show']);

    Route::get('/items', [ItemController::class, 'index']);
    Route::get('/items/{item}', [ItemController::class, 'show']);

    Route::get('/categories', [CategoryController::class, 'index']);

    Route::get('/stocks', [StockController::class, 'index']);
    Route::get('/stock-batches', [StockBatchController::class, 'index']);

    Route::get('/movements', [MovementController::class, 'index']);
    Route::post('/movements/in', [MovementController::class, 'in']);
    Route::post('/movements/out', [MovementController::class, 'out']);
    Route::post('/movements/transfer', [MovementController::class, 'transfer']);

    Route::get('/suppliers', [SupplierController::class, 'index']);
    Route::get('/suppliers/{supplier}', [SupplierController::class, 'show']);

    Route::get('/purchases', [PurchaseController::class, 'index']);
    Route::get('/purchases/{purchase}', [PurchaseController::class, 'show']);
    Route::post('/purchases', [PurchaseController::class, 'store']);
    Route::post('/purchases/{purchase}/items', [PurchaseController::class, 'addItem']);
    Route::put('/purchases/{purchase}/items/{item}', [PurchaseController::class, 'updateItem']);
    Route::delete('/purchases/{purchase}/items/{item}', [PurchaseController::class, 'destroyItem']);
    Route::post('/purchases/{purchase}/confirm', [PurchaseController::class, 'confirm']);

    Route::get('/departments', [DepartmentController::class, 'index']);

    Route::get('/requisitions', [RequisitionController::class, 'index']);
    Route::get('/requisitions/{requisition}', [RequisitionController::class, 'show']);
    Route::post('/requisitions', [RequisitionController::class, 'store']);

    Route::get('/whatsapp/status', [WhatsAppSettingsController::class, 'status']);

    Route::middleware('admin')->group(function () {
        Route::post('/suppliers', [SupplierController::class, 'store']);
        Route::put('/suppliers/{supplier}', [SupplierController::class, 'update']);
        Route::delete('/suppliers/{supplier}', [SupplierController::class, 'destroy']);

        Route::post('/warehouses', [WarehouseController::class, 'store']);
        Route::put('/warehouses/{warehouse}', [WarehouseController::class, 'update']);
        Route::delete('/warehouses/{warehouse}', [WarehouseController::class, 'destroy']);

        Route::post('/items', [ItemController::class, 'store']);
        Route::put('/items/{item}', [ItemController::class, 'update']);

        Route::apiResource('users', UserController::class);

        Route::post('/departments', [DepartmentController::class, 'store']);
        Route::put('/departments/{department}', [DepartmentController::class, 'update']);
        Route::delete('/departments/{department}', [DepartmentController::class, 'destroy']);

        Route::post('/categories', [CategoryController::class, 'store']);
        Route::put('/categories/{category}', [CategoryController::class, 'update']);
        Route::delete('/categories/{category}', [CategoryController::class, 'destroy']);

        Route::post('/requisitions/{requisition}/approve', [RequisitionController::class, 'approve']);
        Route::post('/requisitions/{requisition}/reject', [RequisitionController::class, 'reject']);

        Route::post('/whatsapp/send-message', [WhatsAppController::class, 'sendMessage']);
        Route::post('/whatsapp/send-template', [WhatsAppController::class, 'sendTemplate']);
        Route::get('/whatsapp/settings', [WhatsAppSettingsController::class, 'show']);
        Route::put('/whatsapp/settings', [WhatsAppSettingsController::class, 'update']);
        Route::get('/whatsapp/templates', [WhatsAppSettingsController::class, 'templates']);
    });
});
