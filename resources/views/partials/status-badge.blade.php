{{-- Pemakaian: @include('partials.status-badge', ['status' => $order->status]) --}}
<span class="badge-status st-{{ $status }}">{{ \App\Models\Order::STATUSES[$status] ?? $status }}</span>
