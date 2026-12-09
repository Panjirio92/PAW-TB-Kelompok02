<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\CartCheckoutController;
use App\Http\Controllers\CategoryController;
use App\Http\Controllers\DailyReportController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\OrderController;
use App\Http\Controllers\PasswordResetController;
use App\Http\Controllers\PrintServiceController;
use App\Http\Controllers\ProductController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\StatisticsController;
use App\Http\Controllers\UserController;
use Illuminate\Support\Facades\Route;

// ============================================================
// 1. RUTE PUBLIK (tanpa login)
// ============================================================
Route::get('/', [HomeController::class, 'index'])->name('home');
Route::get('/produk', [HomeController::class, 'products'])->name('products');
Route::get('/layanan', [HomeController::class, 'services'])->name('services');
Route::get('/layanan/{printService}', [HomeController::class, 'serviceOrder'])->name('services.order');
Route::get('/lacak', [HomeController::class, 'tracking'])->name('tracking');

// ============================================================
// 2. AUTENTIKASI
// ============================================================
Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
    Route::post('/login', [AuthController::class, 'login']);
    Route::get('/register', [AuthController::class, 'showRegister'])->name('register');
    Route::post('/register', [AuthController::class, 'register']);

    // Lupa password (nama route password.reset dipakai email bawaan Laravel)
    Route::get('/lupa-password', [PasswordResetController::class, 'showRequest'])->name('password.request');
    Route::post('/lupa-password', [PasswordResetController::class, 'sendLink'])->name('password.email');
    Route::get('/reset-password/{token}', [PasswordResetController::class, 'showReset'])->name('password.reset');
    Route::post('/reset-password', [PasswordResetController::class, 'reset'])->name('password.update');
});

Route::post('/logout', [AuthController::class, 'logout'])->name('logout')->middleware('auth');

// Profil (semua role)
Route::middleware('auth')->group(function () {
    Route::get('/profil', [ProfileController::class, 'edit'])->name('profile');
    Route::put('/profil', [ProfileController::class, 'update'])->name('profile.update');
    Route::put('/profil/password', [ProfileController::class, 'updatePassword'])->name('profile.password');
});

// Unduh hasil scan: pemilik pesanan (akun / tamu terverifikasi), staf, atau pemilik toko
Route::get('/hasil-scan/{orderItem}', [HomeController::class, 'downloadResult'])->name('scan.download');
Route::post('/bayar/{order:invoice_number}', [HomeController::class, 'uploadPayment'])->name('payment.upload');
Route::post('/pesanan/{order:invoice_number}/batal', [HomeController::class, 'cancelOwn'])->name('order.cancel-own');

// ============================================================
// 3. BELANJA: pelanggan terdaftar ATAU tamu tanpa login
//    (staf & pemilik ditolak oleh middleware role)
// ============================================================
Route::middleware('role:pelanggan,tamu')->group(function () {
    Route::get('/keranjang', [CartCheckoutController::class, 'index'])->name('cart.index');
    Route::post('/keranjang/produk/{product}', [CartCheckoutController::class, 'addProduct'])->name('cart.add-product');
    Route::post('/keranjang/layanan/{printService}', [CartCheckoutController::class, 'addService'])->name('cart.add-service');
    Route::patch('/keranjang/{key}', [CartCheckoutController::class, 'update'])->name('cart.update');
    Route::delete('/keranjang/{key}', [CartCheckoutController::class, 'remove'])->name('cart.remove');

    Route::get('/checkout', [CartCheckoutController::class, 'checkout'])->name('checkout');
    Route::post('/checkout', [CartCheckoutController::class, 'placeOrder'])->name('checkout.store');
});

// ============================================================
// 4. ADMIN: PEMILIK & STAF (operasional)
// ============================================================
Route::prefix('admin')->name('admin.')->middleware(['auth', 'role:pemilik,staf'])->group(function () {
    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');
    Route::get('/daily-report', [DailyReportController::class, 'index'])->name('daily-report');

    // Staf boleh melihat daftar produk & layanan + menambah stok masuk
    Route::get('/products', [ProductController::class, 'index'])->name('products.index');
    Route::patch('/products/{product}/stock', [ProductController::class, 'addStock'])->name('products.stock');
    Route::get('/services', [PrintServiceController::class, 'index'])->name('services.index');

    // Kelola pesanan
    Route::get('/orders', [OrderController::class, 'index'])->name('orders.index');
    Route::get('/orders/{order}', [OrderController::class, 'show'])->name('orders.show');
    Route::patch('/orders/{order}/status', [OrderController::class, 'updateStatus'])->name('orders.status');
    Route::get('/order-items/{orderItem}/document', [OrderController::class, 'downloadDocument'])->name('orders.document');
    Route::post('/order-items/{orderItem}/result', [OrderController::class, 'uploadResult'])->name('orders.result');
    Route::get('/orders/{order}/struk', [OrderController::class, 'receipt'])->name('orders.receipt');
    Route::patch('/orders/{order}/cancel', [OrderController::class, 'cancel'])->name('orders.cancel');
    Route::post('/orders/{order}/payments', [OrderController::class, 'storePayment'])->name('payments.store');
    Route::patch('/payments/{payment}/accept', [OrderController::class, 'acceptPayment'])->name('payments.accept');
    Route::patch('/payments/{payment}/reject', [OrderController::class, 'rejectPayment'])->name('payments.reject');
    Route::patch('/payments/{payment}/void', [OrderController::class, 'voidPayment'])->name('payments.void');
    Route::get('/payments/{payment}/proof', [OrderController::class, 'paymentProof'])->name('payments.proof');
    Route::patch('/order-items/{orderItem}', [OrderController::class, 'updateItem'])->name('orders.items.update');
    Route::delete('/order-items/{orderItem}', [OrderController::class, 'removeItem'])->name('orders.items.remove');
});

// ============================================================
// 5. ADMIN: KHUSUS PEMILIK (data master, pengguna, laporan)
// ============================================================
Route::prefix('admin')->name('admin.')->middleware(['auth', 'role:pemilik'])->group(function () {
    Route::resource('categories', CategoryController::class)->except('show');
    Route::resource('products', ProductController::class)->except(['index', 'show']);
    Route::resource('services', PrintServiceController::class)
        ->except(['index', 'show'])
        ->parameters(['services' => 'printService']);
    Route::resource('users', UserController::class)->except('show');

    Route::get('/statistics', [StatisticsController::class, 'index'])->name('statistics');
    Route::get('/reports', [ReportController::class, 'index'])->name('reports.index');
    Route::get('/reports/csv', [ReportController::class, 'exportCsv'])->name('reports.csv');
    Route::get('/reports/pdf', [ReportController::class, 'exportPdf'])->name('reports.pdf');
});
