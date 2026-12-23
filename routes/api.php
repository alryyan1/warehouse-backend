<?php

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\CategoryController;
use App\Http\Controllers\Api\DashboardController;
use App\Http\Controllers\Api\DepartmentController;
use App\Http\Controllers\Api\ItemController;
use App\Http\Controllers\Api\MovementController;
use App\Http\Controllers\Api\PurchaseController;
use App\Http\Controllers\Api\PurchaseOrderController;
use App\Http\Controllers\Api\PurchaseRequestController;
use App\Http\Controllers\Api\RequisitionController;
use App\Http\Controllers\Api\RoleController;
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

    // Reference lists that every signed-in user needs to fill in forms.
    Route::get('/warehouses', [WarehouseController::class, 'index']);
    Route::get('/warehouses/{warehouse}', [WarehouseController::class, 'show']);
    Route::get('/categories', [CategoryController::class, 'index']);
    Route::get('/departments', [DepartmentController::class, 'index']);
    Route::get('/whatsapp/status', [WhatsAppSettingsController::class, 'status']);

    Route::get('/dashboard/stats', [DashboardController::class, 'stats'])->middleware('permission:dashboard.view');

    // Items
    Route::middleware('permission:items.view')->group(function () {
        Route::get('/items', [ItemController::class, 'index']);
        Route::get('/items/{item}', [ItemController::class, 'show']);
    });
    Route::middleware('permission:items.manage')->group(function () {
        Route::post('/items', [ItemController::class, 'store']);
        Route::put('/items/{item}', [ItemController::class, 'update']);
    });

    Route::middleware('permission:categories.manage')->group(function () {
        Route::post('/categories', [CategoryController::class, 'store']);
        Route::put('/categories/{category}', [CategoryController::class, 'update']);
        Route::delete('/categories/{category}', [CategoryController::class, 'destroy']);
    });

    // Stock
    Route::middleware('permission:stocks.view')->group(function () {
        Route::get('/stocks', [StockController::class, 'index']);
        Route::get('/stock-batches', [StockBatchController::class, 'index']);
    });

    // Movements
    Route::get('/movements', [MovementController::class, 'index'])->middleware('permission:movements.view');
    Route::post('/movements/in', [MovementController::class, 'in'])->middleware('permission:movements.in');
    Route::post('/movements/out', [MovementController::class, 'out'])->middleware('permission:movements.out');
    Route::post('/movements/transfer', [MovementController::class, 'transfer'])->middleware('permission:movements.transfer');

    // Suppliers
    Route::middleware('permission:suppliers.view')->group(function () {
        Route::get('/suppliers', [SupplierController::class, 'index']);
        Route::get('/suppliers/{supplier}', [SupplierController::class, 'show']);
    });
    Route::middleware('permission:suppliers.manage')->group(function () {
        Route::post('/suppliers', [SupplierController::class, 'store']);
        Route::put('/suppliers/{supplier}', [SupplierController::class, 'update']);
        Route::delete('/suppliers/{supplier}', [SupplierController::class, 'destroy']);
    });

    // Purchases
    Route::middleware('permission:purchases.view')->group(function () {
        Route::get('/purchases', [PurchaseController::class, 'index']);
        Route::get('/purchases/{purchase}', [PurchaseController::class, 'show']);
    });
    Route::middleware('permission:purchases.create')->group(function () {
        Route::post('/purchases', [PurchaseController::class, 'store']);
        Route::post('/purchases/{purchase}/items', [PurchaseController::class, 'addItem']);
        Route::put('/purchases/{purchase}/items/{item}', [PurchaseController::class, 'updateItem']);
        Route::delete('/purchases/{purchase}/items/{item}', [PurchaseController::class, 'destroyItem']);
    });
    Route::post('/purchases/{purchase}/confirm', [PurchaseController::class, 'confirm'])->middleware('permission:purchases.confirm');

    // Purchase cycle: request -> order -> receipt (a purchase invoice linked to the order)
    Route::middleware('permission:purchase_requests.view')->group(function () {
        Route::get('/purchase-requests', [PurchaseRequestController::class, 'index']);
        Route::get('/purchase-requests/{purchaseRequest}', [PurchaseRequestController::class, 'show']);
    });
    Route::middleware('permission:purchase_requests.create')->group(function () {
        Route::post('/purchase-requests', [PurchaseRequestController::class, 'store']);
    });
    // The requester may cancel their own request; reviewers may cancel any (checked in the controller).
    Route::post('/purchase-requests/{purchaseRequest}/cancel', [PurchaseRequestController::class, 'cancel'])
        ->middleware('permission:purchase_requests.create|purchase_requests.approve');
    Route::middleware('permission:purchase_requests.approve')->group(function () {
        Route::post('/purchase-requests/{purchaseRequest}/approve', [PurchaseRequestController::class, 'approve']);
        Route::post('/purchase-requests/{purchaseRequest}/reject', [PurchaseRequestController::class, 'reject']);
    });

    Route::middleware('permission:purchase_orders.view')->group(function () {
        Route::get('/purchase-orders', [PurchaseOrderController::class, 'index']);
        Route::get('/purchase-orders/{purchaseOrder}', [PurchaseOrderController::class, 'show']);
    });
    Route::middleware('permission:purchase_orders.create')->group(function () {
        Route::post('/purchase-orders', [PurchaseOrderController::class, 'store']);
        Route::put('/purchase-orders/{purchaseOrder}', [PurchaseOrderController::class, 'update']);
        Route::post('/purchase-orders/{purchaseOrder}/cancel', [PurchaseOrderController::class, 'cancel']);
    });
    Route::post('/purchase-orders/{purchaseOrder}/approve', [PurchaseOrderController::class, 'approve'])->middleware('permission:purchase_orders.approve');
    Route::post('/purchase-orders/{purchaseOrder}/receive', [PurchaseOrderController::class, 'receive'])->middleware('permission:purchases.create');

    // Department requisitions (which departments a user may see is decided in the controller)
    Route::middleware('permission:requisitions.view.own|requisitions.view.all')->group(function () {
        Route::get('/requisitions', [RequisitionController::class, 'index']);
        Route::get('/requisitions/{requisition}', [RequisitionController::class, 'show']);
    });
    Route::middleware('permission:requisitions.create')->group(function () {
        Route::post('/requisitions', [RequisitionController::class, 'store']);
        Route::post('/requisitions/{requisition}/items', [RequisitionController::class, 'addItem']);
        Route::delete('/requisitions/{requisition}/items/{item}', [RequisitionController::class, 'destroyItem']);
        Route::post('/requisitions/{requisition}/submit', [RequisitionController::class, 'submit']);
    });
    Route::post('/requisitions/{requisition}/approve', [RequisitionController::class, 'approve'])->middleware('permission:requisitions.approve');
    Route::post('/requisitions/{requisition}/reject', [RequisitionController::class, 'reject'])->middleware('permission:requisitions.reject');

    // Administration
    Route::middleware('permission:warehouses.manage')->group(function () {
        Route::post('/warehouses', [WarehouseController::class, 'store']);
        Route::put('/warehouses/{warehouse}', [WarehouseController::class, 'update']);
        Route::delete('/warehouses/{warehouse}', [WarehouseController::class, 'destroy']);
    });

    Route::middleware('permission:departments.manage')->group(function () {
        Route::post('/departments', [DepartmentController::class, 'store']);
        Route::put('/departments/{department}', [DepartmentController::class, 'update']);
        Route::delete('/departments/{department}', [DepartmentController::class, 'destroy']);
    });

    Route::get('/roles', [RoleController::class, 'index'])->middleware('permission:users.manage|roles.manage');
    Route::middleware('permission:roles.manage')->group(function () {
        Route::post('/roles', [RoleController::class, 'store']);
        Route::put('/roles/{role}', [RoleController::class, 'update']);
        Route::delete('/roles/{role}', [RoleController::class, 'destroy']);
    });

    Route::apiResource('users', UserController::class)->middleware('permission:users.manage');

    Route::middleware('permission:whatsapp.send')->group(function () {
        Route::post('/whatsapp/send-message', [WhatsAppController::class, 'sendMessage']);
        Route::post('/whatsapp/send-template', [WhatsAppController::class, 'sendTemplate']);
    });
    Route::middleware('permission:whatsapp.settings')->group(function () {
        Route::get('/whatsapp/settings', [WhatsAppSettingsController::class, 'show']);
        Route::put('/whatsapp/settings', [WhatsAppSettingsController::class, 'update']);
        Route::get('/whatsapp/templates', [WhatsAppSettingsController::class, 'templates']);
    });
});
