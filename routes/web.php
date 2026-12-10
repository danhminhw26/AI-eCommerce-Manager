<?php

use App\Http\Controllers\AiController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\CategoryController;
use App\Http\Controllers\CustomerController;
use App\Http\Controllers\ExpenseController;
use App\Http\Controllers\IntegrationController;
use App\Http\Controllers\InventoryController;
use App\Http\Controllers\OrderController;
use App\Http\Controllers\ProductImageController;
use App\Http\Controllers\PageController;
use App\Http\Controllers\ProductController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\SetupController;
use App\Http\Controllers\UserController;
use App\Http\Controllers\WebhookController;
use App\Support\Menu;
use Illuminate\Support\Facades\Route;

Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
    Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:5,1');
    Route::get('/setup', [SetupController::class, 'show']);
    Route::post('/setup', [SetupController::class, 'store'])->middleware('throttle:10,1');
});
Route::post('/logout', [AuthController::class, 'logout'])->middleware('auth')->name('logout');

// Webhook từ sàn: không có session/CSRF (đã loại trừ trong bootstrap/app.php), xác thực bằng chữ ký.
Route::post('webhooks/{platform}', [WebhookController::class, 'handle'])->middleware('throttle:120,1');

// Sàn chuyển hướng trình duyệt về đây sau khi người bán ủy quyền.
Route::get('integrations/callback/{platform}', [IntegrationController::class, 'callback'])
    ->middleware(['auth', 'permission:integrations.manage']);

// Các trang giao diện. Quyền xem trang lấy từ App\Support\Menu; dữ liệu do JS tải qua /api/v1 (có kiểm quyền riêng).
Route::middleware('auth')->group(function () {
    Route::get('/', [PageController::class, 'home']);
    foreach (Menu::ITEMS as $key => $item) {
        Route::get($item['path'], [PageController::class, 'show'])
            ->defaults('page', $key)->middleware('permission:' . implode(',', $item['perms']))->name('page.' . $key);
    }
});

// Ảnh sản phẩm: phục vụ qua controller để kiểm quyền (không có thư mục công khai).
Route::get('media/products/{image}', [ProductImageController::class, 'show'])
    ->middleware(['auth', 'permission:products.view,products.manage'])->name('media.product');

// API nội bộ dùng session + CSRF (gửi header X-CSRF-TOKEN từ frontend).
Route::prefix('api/v1')->middleware('auth')->group(function () {
    Route::get('me', [AuthController::class, 'me']);

    Route::middleware('permission:products.view,products.manage')->group(function () {
        Route::get('products', [ProductController::class, 'index']);
        Route::get('products/{product}', [ProductController::class, 'show']);
    });
    Route::middleware('permission:products.manage')->group(function () {
        Route::post('products', [ProductController::class, 'store']);
        Route::put('products/{product}', [ProductController::class, 'update']);
        Route::delete('products/{product}', [ProductController::class, 'destroy']);
        Route::delete('variants/{variant}', [ProductController::class, 'destroyVariant']);
        Route::post('products/{product}/images', [ProductImageController::class, 'store']);
        Route::put('images/{image}/primary', [ProductImageController::class, 'primary']);
        Route::delete('images/{image}', [ProductImageController::class, 'destroy']);
    });

    Route::middleware('permission:orders.view')->group(function () {
        Route::get('orders', [OrderController::class, 'index']);
        Route::get('orders/{order}', [OrderController::class, 'show']);
    });

    Route::middleware('permission:inventory.view,inventory.manage')->group(function () {
        Route::get('inventory', [InventoryController::class, 'index']);
        Route::get('inventory/shortages', [InventoryController::class, 'shortages']);
        Route::get('inventory/{inventory}/history', [InventoryController::class, 'history']);
    });
    Route::post('inventory/adjust', [InventoryController::class, 'adjust'])->middleware('permission:inventory.manage');

    Route::middleware('permission:customers.view')->group(function () {
        Route::get('customers/stats', [CustomerController::class, 'stats']);
        Route::get('customers', [CustomerController::class, 'index']);
        Route::get('customers/{customer}', [CustomerController::class, 'show']);
    });
    Route::middleware('permission:reports.view')->prefix('reports')->group(function () {
        Route::get('summary', [ReportController::class, 'summary']);
        Route::get('daily', [ReportController::class, 'daily']);
        Route::get('products', [ReportController::class, 'products']);
        Route::get('export/daily.csv', [ReportController::class, 'exportDaily']);
        Route::get('export/orders.csv', [ReportController::class, 'exportOrders']);
        Route::get('export/daily.xlsx', [ReportController::class, 'exportDailyXlsx']);
        Route::get('export/orders.xlsx', [ReportController::class, 'exportOrdersXlsx']);
    });

    Route::middleware('permission:finance.view')->group(function () {
        Route::get('finance/reconciliation', [ReportController::class, 'reconciliation']);
        Route::get('finance/reconciliation.xlsx', [ReportController::class, 'reconciliationXlsx']);
        Route::get('expenses', [ExpenseController::class, 'index']);
    });
    Route::middleware('permission:finance.manage')->group(function () {
        Route::post('expenses', [ExpenseController::class, 'store']);
        Route::delete('expenses/{expense}', [ExpenseController::class, 'destroy']);
    });
    Route::middleware('permission:integrations.manage')->group(function () {
        Route::get('integrations', [IntegrationController::class, 'index']);
        Route::post('integrations/{shop}/connect', [IntegrationController::class, 'connect']);
        Route::post('integrations/{shop}/test', [IntegrationController::class, 'test']);
        Route::post('integrations/{shop}/disconnect', [IntegrationController::class, 'disconnect']);
        Route::post('integrations/{shop}/sync', [IntegrationController::class, 'syncNow']);
        Route::get('integrations/{shop}/sync-logs', [IntegrationController::class, 'syncLogs']);
    });
    Route::post('shops/{shop}/inventory-tracking', [IntegrationController::class, 'inventoryTracking'])
        ->middleware('permission:inventory.manage');
    Route::middleware('permission:ai.use')->prefix('ai')->group(function () {
        Route::get('status', [AiController::class, 'status']);
        Route::post('chat', [AiController::class, 'chat'])->middleware('throttle:20,1');
        Route::get('conversations', [AiController::class, 'conversations']);
        Route::get('conversations/{conversation}', [AiController::class, 'show'])->whereNumber('conversation');
        Route::delete('conversations/{conversation}', [AiController::class, 'destroy'])->whereNumber('conversation');
    });
    Route::middleware('permission:users.manage')->group(function () {
        Route::get('users', [UserController::class, 'index']);
        Route::get('roles', [UserController::class, 'roles']);
        Route::post('users', [UserController::class, 'store']);
        Route::put('users/{user}', [UserController::class, 'update']);
    });

    Route::get('categories', [CategoryController::class, 'index'])->middleware('permission:products.view,products.manage');
    Route::middleware('permission:products.manage')->group(function () {
        Route::post('categories', [CategoryController::class, 'store']);
        Route::put('categories/{category}', [CategoryController::class, 'update']);
        Route::delete('categories/{category}', [CategoryController::class, 'destroy']);
    });
});
