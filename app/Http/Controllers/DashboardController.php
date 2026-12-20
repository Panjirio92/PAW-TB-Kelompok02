<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Models\Product;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    /**
     * Dashboard ringkas untuk Pemilik & Staf.
     * Kartu "Total Pendapatan" hanya dikirim ke view untuk pemilik.
     */
    public function index(Request $request)
    {
        $isOwner = $request->user()->role === 'pemilik';

        $stats = [
            'total_revenue'   => $isOwner ? Order::counted()->sum('total_amount') : null,
            'total_orders'    => Order::counted()->count(),
            'orders_today'    => Order::whereDate('created_at', today())->count(),
            'need_process'    => Order::whereIn('status', ['menunggu', 'diproses'])->count(),
            'active_delivery' => Order::where('delivery_method', 'delivery')
                                    ->whereIn('status', Order::OPEN_STATUSES)
                                    ->count(),
        ];

        // Peringatan stok menipis (stock < 10)
        $lowStockProducts = Product::with('category')->lowStock()->orderBy('stock')->get();

        // Pesanan yang masih perlu ditangani
        $pendingOrders = Order::with('customer')
            ->whereIn('status', Order::OPEN_STATUSES)
            ->oldest()
            ->take(8)
            ->get();

        return view('admin.dashboard', compact('isOwner', 'stats', 'lowStockProducts', 'pendingOrders'));
    }
}
