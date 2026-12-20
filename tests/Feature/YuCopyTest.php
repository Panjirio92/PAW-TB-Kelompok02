<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\PrintService;
use App\Models\Product;
use App\Models\User;
use App\Support\PrintCalculator;
use Database\Seeders\DemoSalesSeeder;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Pengujian 10 fitur wajib Tugas Besar PAW.
 * Jalankan: php artisan test
 */
class YuCopyTest extends TestCase
{
    use RefreshDatabase;

    private User $pemilik;
    private User $staf;
    private User $pelanggan;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        // Toko dianggap buka sepanjang hari, supaya hasil test tidak tergantung jam saat dijalankan
        config(['yucopy.hours.open' => '00:00', 'yucopy.hours.close' => '23:59', 'yucopy.hours.closed_days' => []]);
        $this->seed();

        $this->pemilik = User::where('role', 'pemilik')->first();
        $this->staf = User::where('role', 'staf')->first();
        $this->pelanggan = User::where('role', 'pelanggan')->first();
    }

    /** Buat file PDF sungguhan dengan N halaman (pakai dompdf). */
    private function pdfWithPages(int $pages, string $name = 'dokumen.pdf'): UploadedFile
    {
        $html = implode('<div style="page-break-after:always">Halaman</div>', array_fill(0, $pages, ''));
        $html = collect(range(1, $pages))->map(fn ($i) => "<p>Halaman {$i}</p>")->implode('<div style="page-break-before:always"></div>');
        $path = tempnam(sys_get_temp_dir(), 'pdf');
        file_put_contents($path, Pdf::loadHTML($html)->output());

        return new UploadedFile($path, $name, 'application/pdf', null, true);
    }

    // 1. Autentikasi ----------------------------------------------------------

    public function test_login_redirects_by_role_and_logout_works(): void
    {
        $this->post('/login', ['email' => 'pemilik@yunusfotokopi.test', 'password' => 'password'])
            ->assertRedirect(route('admin.dashboard'));
        $this->post('/logout')->assertRedirect(route('home'));
        $this->assertGuest();

        $this->post('/login', ['email' => 'pelanggan@yunusfotokopi.test', 'password' => 'password'])
            ->assertRedirect(route('products'));
    }

    public function test_wrong_password_shows_error(): void
    {
        $this->post('/login', ['email' => 'staf@yunusfotokopi.test', 'password' => 'salah'])
            ->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_register_always_creates_pelanggan(): void
    {
        $this->post('/register', [
            'name' => 'Budi', 'email' => 'budi@test.id', 'phone' => '0812',
            'password' => 'rahasia123', 'password_confirmation' => 'rahasia123',
            'role' => 'pemilik', // percobaan menyusup → diabaikan
        ])->assertRedirect(route('products'));

        $this->assertDatabaseHas('users', ['email' => 'budi@test.id', 'role' => 'pelanggan']);
    }

    // 2. Hak akses per role ---------------------------------------------------

    public function test_role_middleware_blocks_routes(): void
    {
        // Tamu → diarahkan ke login
        $this->get('/admin/dashboard')->assertRedirect('/login');

        // Pelanggan tidak bisa masuk admin
        $this->actingAs($this->pelanggan)->get('/admin/dashboard')->assertForbidden();

        // Staf: boleh operasional, DILARANG laporan / pengguna / CRUD master
        $this->actingAs($this->staf);
        $this->get('/admin/dashboard')->assertOk()->assertDontSee('Total pendapatan');
        $this->get('/admin/orders')->assertOk();
        $this->get('/admin/products')->assertOk();
        $this->get('/admin/reports')->assertForbidden();
        $this->get('/admin/reports/csv')->assertForbidden();
        $this->get('/admin/users')->assertForbidden();
        $this->get('/admin/categories')->assertForbidden();
        $this->get('/admin/products/create')->assertForbidden();
        $this->delete('/admin/products/1')->assertForbidden();

        // Staf & pemilik tidak bisa belanja (keranjang khusus pelanggan)
        $this->get('/keranjang')->assertForbidden();

        // Pemilik: akses penuh
        $this->actingAs($this->pemilik);
        $this->get('/admin/dashboard')->assertOk()->assertSee('Total pendapatan');
        foreach (['/admin/reports', '/admin/users', '/admin/categories', '/admin/products/create', '/admin/services/create', '/admin/users/create'] as $url) {
            $this->get($url)->assertOk();
        }
    }

    // 3. CRUD data master -----------------------------------------------------

    public function test_owner_crud_category_product_service(): void
    {
        $this->actingAs($this->pemilik);

        $this->post('/admin/categories', ['name' => 'Tinta', 'description' => 'Tinta printer'])
            ->assertRedirect(route('admin.categories.index'));
        $categoryId = \App\Models\Category::where('name', 'Tinta')->value('id');

        $this->post('/admin/products', [
            'category_id' => $categoryId, 'code' => 'ATK-099', 'name' => 'Tinta Epson Hitam',
            'price' => 85000, 'stock' => 5, 'unit' => 'botol',
        ])->assertRedirect(route('admin.products.index'));

        $product = Product::where('code', 'ATK-099')->first();
        $this->put("/admin/products/{$product->id}", [
            'category_id' => $categoryId, 'code' => 'ATK-099', 'name' => 'Tinta Epson Hitam 70ml',
            'price' => 90000, 'stock' => 5, 'unit' => 'botol',
        ])->assertRedirect();
        $this->assertSame('Tinta Epson Hitam 70ml', $product->fresh()->name);

        // Kategori yang masih dipakai tidak boleh dihapus
        $this->delete("/admin/categories/{$categoryId}")->assertSessionHas('error');
        $this->delete("/admin/products/{$product->id}")->assertSessionHas('success');
        $this->delete("/admin/categories/{$categoryId}")->assertSessionHas('success');

        $this->post('/admin/services', ['service_name' => 'Laminating', 'service_type' => 'finishing', 'paper_size' => 'A4', 'price_per_unit' => 4000])
            ->assertRedirect(route('admin.services.index'));
        $this->assertDatabaseHas('print_services', ['service_name' => 'Laminating']);
    }

    public function test_owner_manages_users_but_not_self_delete(): void
    {
        $this->actingAs($this->pemilik);

        $this->post('/admin/users', [
            'name' => 'Staf Baru', 'email' => 'staf2@test.id', 'phone' => '08',
            'role' => 'staf', 'password' => 'password1', 'password_confirmation' => 'password1',
        ])->assertRedirect(route('admin.users.index'));
        $this->assertDatabaseHas('users', ['email' => 'staf2@test.id', 'role' => 'staf']);

        $this->delete("/admin/users/{$this->pemilik->id}")->assertSessionHas('error');
        $this->assertDatabaseHas('users', ['id' => $this->pemilik->id]);
    }

    // 4 & 5. Transaksi, upload, delivery, perhitungan & stok -------------------

    public function test_full_checkout_with_upload_delivery_and_stock_reduction(): void
    {
        $this->actingAs($this->pelanggan);

        $pulpen = Product::where('code', 'ATK-001')->first(); // Rp 3.000, stok 120
        $print = PrintService::where('service_name', 'Print Hitam Putih')->first(); // Rp 500

        $this->post("/keranjang/produk/{$pulpen->id}", ['quantity' => 4])->assertSessionHas('success');
        $this->post("/keranjang/layanan/{$print->id}", [
            'document' => $this->pdfWithPages(20, 'skripsi.pdf'),
            'page_mode' => 'all',
            'copies' => 1,
        ])->assertSessionHas('success');

        // Delivery tanpa titik peta & tanpa alamat → ditolak
        $this->post('/checkout', ['delivery_method' => 'delivery'])
            ->assertSessionHasErrors('delivery_address');

        // Titik peta ±0,5 km dari toko → ongkir dasar Rp 5.000
        $this->post('/checkout', [
            'delivery_method'   => 'delivery',
            'delivery_lat'      => config('yucopy.store.lat') + 0.0043,
            'delivery_lng'      => config('yucopy.store.lng') + 0.0027,
            'delivery_landmark' => 'Gang sebelah masjid',
        ])->assertRedirect();

        $order = Order::latest('id')->first();
        $this->assertMatchesRegularExpression('/^YC-\d{8}-\d{3}$/', $order->invoice_number);
        $this->assertEquals(5000, $order->shipping_cost);
        $this->assertEquals('Gang sebelah masjid', $order->delivery_landmark);
        $this->assertEquals(4 * 3000 + 20 * 500 + 5000, $order->total_amount); // 27.000
        $this->assertSame('menunggu', $order->status);
        $this->assertEquals(116, $pulpen->fresh()->stock);

        $doc = $order->items()->whereNotNull('document_file')->first();
        Storage::disk('public')->assertExists($doc->document_file);
        $this->assertNull(session('cart'));

        // Pelacakan tanpa login
        auth()->logout();
        $this->get('/lacak?invoice=' . $order->invoice_number)->assertOk()->assertSee($order->invoice_number);
        $this->get('/lacak?invoice=YC-00000000-000')->assertOk()->assertSee('Invoice ini tidak ada');
    }

    public function test_pickup_has_zero_shipping(): void
    {
        $this->actingAs($this->pelanggan);
        $this->post('/keranjang/produk/2', ['quantity' => 1]);
        $this->post('/checkout', ['delivery_method' => 'pickup']);

        $order = Order::latest('id')->first();
        $this->assertEquals(0, $order->shipping_cost);
        $this->assertEquals(5000, $order->total_amount);
    }

    public function test_cannot_buy_more_than_stock(): void
    {
        $this->actingAs($this->pelanggan);
        $binder = Product::where('code', 'ATK-005')->first(); // stok 8

        $this->post("/keranjang/produk/{$binder->id}", ['quantity' => 9])->assertSessionHas('error');
        $this->post("/keranjang/produk/{$binder->id}", ['quantity' => 8])->assertSessionHas('success');

        // Stok berubah sebelum checkout → transaksi dibatalkan, stok tidak berkurang
        $binder->update(['stock' => 3]);
        $this->post('/checkout', ['delivery_method' => 'pickup'])->assertSessionHasErrors('cart');
        $this->assertEquals(3, $binder->fresh()->stock);
        $this->assertSame(5, Order::count()); // tetap 5 pesanan seed
    }

    public function test_upload_rejects_wrong_file_type(): void
    {
        $this->actingAs($this->pelanggan)
            ->post('/keranjang/layanan/1', [
                'copies'   => 1,
                'document' => UploadedFile::fake()->create('virus.exe', 10),
            ])->assertSessionHasErrors('document');
    }

    public function test_status_flow_follows_delivery_method(): void
    {
        $this->actingAs($this->staf);
        $order = Order::where('status', 'menunggu')->first(); // pickup

        // Tidak boleh lompat langsung ke selesai
        $this->patch("/admin/orders/{$order->id}/status", ['status' => 'selesai'])->assertSessionHas('error');

        $this->patch("/admin/orders/{$order->id}/status", ['status' => 'diproses'])->assertSessionHas('success');
        $this->patch("/admin/orders/{$order->id}/status", ['status' => 'siap_diambil'])->assertSessionHas('success');
        $this->post("/admin/orders/{$order->id}/payments", ['method' => 'tunai', 'amount' => $order->fresh()->balance])->assertSessionHas('success'); // lunasi dulu
        $this->patch("/admin/orders/{$order->id}/status", ['status' => 'selesai'])->assertSessionHas('success');
        $this->assertSame('selesai', $order->fresh()->status);
        $this->assertSame($this->staf->id, $order->fresh()->staff_id);

        // Pesanan delivery: diproses → sedang_diantar (bukan siap_diambil)
        $delivery = Order::where('delivery_method', 'delivery')->first();
        $delivery->update(['status' => 'diproses']);
        $this->patch("/admin/orders/{$delivery->id}/status", ['status' => 'siap_diambil'])->assertSessionHas('error');
        $this->patch("/admin/orders/{$delivery->id}/status", ['status' => 'sedang_diantar'])->assertSessionHas('success');
    }

    public function test_staff_can_download_document_and_add_stock(): void
    {
        $this->actingAs($this->staf);

        $item = \App\Models\OrderItem::whereNotNull('document_file')->first();
        $this->get("/admin/order-items/{$item->id}/document")->assertOk()->assertDownload();

        $binder = Product::where('code', 'ATK-005')->first();
        $this->patch("/admin/products/{$binder->id}/stock", ['added_stock' => 12])->assertSessionHas('success');
        $this->assertEquals(20, $binder->fresh()->stock);

        $this->patch("/admin/products/{$binder->id}/stock", ['added_stock' => 0])->assertSessionHasErrors('added_stock');
    }

    // 6. Laporan + export -----------------------------------------------------

    public function test_report_totals_and_exports(): void
    {
        $this->actingAs($this->pemilik);

        $range = ['start_date' => '2026-11-28', 'end_date' => '2026-11-30'];
        $response = $this->get('/admin/reports?' . http_build_query($range))->assertOk();
        // Seed: 21.000 + 63.000 + 23.000 + 15.000 + 5.000 (scan)
        $response->assertSee(rupiah(127000));

        $csv = $this->get('/admin/reports/csv?' . http_build_query($range));
        $csv->assertOk()->assertDownload();
        $this->assertStringContainsString('YC-20261129-002', $csv->streamedContent());

        $this->get('/admin/reports/pdf?' . http_build_query($range))
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');

        $this->get('/admin/reports?start_date=2026-11-30&end_date=2026-11-01')->assertSessionHasErrors('end_date');
    }

    // 7. Pencarian, filter, sort ----------------------------------------------

    public function test_search_filter_sort(): void
    {
        $this->get('/produk?search=pensil')->assertSee('Pensil 2B')->assertDontSee('Kertas HVS A4');
        $this->get('/produk?category=3')->assertSee('Binder Clip')->assertDontSee('Pulpen Standard');

        $this->actingAs($this->staf);
        $this->get('/admin/products?stock=low')->assertSee('Binder Clip')->assertDontSee('Pulpen Standard');
        $this->get('/admin/orders?status=menunggu')->assertSee('YC-20261130-001')->assertDontSee('YC-20261128-001');
        $this->get('/admin/orders?method=delivery')->assertSee('YC-20261129-002')->assertDontSee('YC-20261129-001');
    }

    // 9 & 10. Halaman tampil tanpa error ---------------------------------------

    public function test_all_pages_render(): void
    {
        foreach (['/', '/produk', '/layanan', '/lacak', '/login', '/register'] as $url) {
            $this->get($url)->assertOk();
        }

        $this->actingAs($this->pelanggan);
        $this->get('/keranjang')->assertOk();
        $this->get('/lacak')->assertOk()->assertSee('Pesanan saya');
        $this->get('/checkout')->assertRedirect(route('cart.index')); // keranjang kosong

        $this->actingAs($this->pemilik);
        $order = Order::first();
        foreach ([
            '/admin/dashboard', '/admin/orders', "/admin/orders/{$order->id}", '/admin/products', '/admin/services',
            '/admin/categories', '/admin/categories/1/edit', '/admin/products/1/edit', '/admin/services/1/edit',
            '/admin/users', "/admin/users/{$this->staf->id}/edit", '/admin/reports',
        ] as $url) {
            $this->get($url)->assertOk();
        }
    }

    // Fitur tambahan: kalkulator cetak ------------------------------------------

    public function test_page_range_parser_and_sheet_math(): void
    {
        $this->assertSame([1, 2, 3, 5], PrintCalculator::parsePageRange('1-3, 5', 10));
        $this->assertSame([2, 3, 4], PrintCalculator::parsePageRange('3,2-4', 10)); // duplikat dibuang
        $this->assertSame(5, PrintCalculator::sheets(9, 1, true));   // 9 halaman bolak-balik = 5 lembar
        $this->assertSame(27, PrintCalculator::sheets(9, 3, false));

        foreach (['0-2', '5-3', '1-20', 'a-b', '1,,2'] as $wrong) {
            try {
                PrintCalculator::parsePageRange($wrong, 10);
                $this->fail("\"{$wrong}\" seharusnya ditolak");
            } catch (\InvalidArgumentException) {
                $this->assertTrue(true);
            }
        }
    }

    public function test_wholesale_price_tiers(): void
    {
        $fotokopi = PrintService::with('priceTiers')->where('service_type', 'fotokopi')->first();

        $this->assertEquals(300, $fotokopi->priceFor(99));
        $this->assertEquals(250, $fotokopi->priceFor(100));
        $this->assertEquals(200, $fotokopi->priceFor(500));
        $this->assertEquals(500, $fotokopi->priceFor(10, true));  // bolak-balik per lembar
        $this->assertEquals(400, $fotokopi->priceFor(150, true));
    }

    public function test_print_detects_pdf_pages_with_range_copies_duplex(): void
    {
        $this->actingAs($this->pelanggan);
        $print = PrintService::where('service_name', 'Print Hitam Putih')->first(); // 500, BB 800

        // 12 halaman, cetak "1-5, 8" (6 hal.) × 3 rangkap bolak-balik → ceil(6/2) × 3 = 9 lembar × Rp800
        $this->post("/keranjang/layanan/{$print->id}", [
            'document'   => $this->pdfWithPages(12),
            'page_mode'  => 'range',
            'page_range' => '1-5,8',
            'copies'     => 3,
            'duplex'     => 1,
        ])->assertRedirect(route('cart.index'))->assertSessionHas('success');

        $this->get('/keranjang')->assertSee('Hal. 1-5, 8 dari 12')->assertSee(rupiah(7200));

        $this->post('/checkout', ['delivery_method' => 'pickup']);
        $item = Order::latest('id')->first()->items->first();

        $this->assertSame(12, $item->page_count);
        $this->assertSame('1-5, 8', $item->page_range);
        $this->assertSame(3, $item->copies);
        $this->assertTrue($item->duplex);
        $this->assertSame(9, $item->quantity);
        $this->assertEquals(7200, $item->subtotal);
    }

    public function test_name_must_be_letters_not_numbers(): void
    {
        $register = fn (string $name, string $email) => $this->post('/register', [
            'name' => $name, 'email' => $email, 'phone' => '081234567890',
            'password' => 'rahasia123', 'password_confirmation' => 'rahasia123',
        ]);

        foreach (['Budi123', '08123456789', '@@@', 'A', '-Rina'] as $i => $bad) {
            $register($bad, "x{$i}@test.id")->assertSessionHasErrors('name');
        }
        $this->assertGuest();

        $register("Siti Nur'aini", 'siti@test.id')->assertSessionDoesntHaveErrors();
        $this->assertSame("Siti Nur'aini", User::where('email', 'siti@test.id')->value('name'));
        $this->post('/logout');

        // Tamu saat checkout
        $this->post('/keranjang/produk/1', ['quantity' => 1]);
        $this->post('/checkout', ['delivery_method' => 'pickup', 'guest_name' => '12345', 'guest_phone' => '081234567890'])
            ->assertSessionHasErrors('guest_name');
        $this->post('/checkout', ['delivery_method' => 'pickup', 'guest_name' => 'M. Rizky', 'guest_phone' => '081234567890'])
            ->assertSessionDoesntHaveErrors();
        $this->assertSame('M. Rizky', Order::latest('id')->value('guest_name'));

        // Profil & kelola pengguna
        $this->actingAs($this->pelanggan)->put('/profil', ['name' => 'Rina 2', 'email' => $this->pelanggan->email, 'phone' => '0857'])
            ->assertSessionHasErrors('name');
        $this->actingAs($this->pemilik)->post('/admin/users', [
            'name' => 'Staf01', 'email' => 'staf01@test.id', 'phone' => '08', 'role' => 'staf',
            'password' => 'rahasia123', 'password_confirmation' => 'rahasia123',
        ])->assertSessionHasErrors('name');
    }

    public function test_zero_or_negative_copies_are_rejected(): void
    {
        $this->actingAs($this->pelanggan);
        $print = PrintService::where('service_name', 'Print Hitam Putih')->first();

        foreach ([0, -2, 501] as $copies) {
            $this->post("/keranjang/layanan/{$print->id}", [
                'document' => $this->pdfWithPages(2), 'page_mode' => 'all', 'copies' => $copies,
            ])->assertSessionHasErrors('copies');
        }
        $this->assertEmpty(session('cart', []));

        // Ubah jumlah di keranjang menjadi 0 juga ditolak
        $this->post("/keranjang/layanan/{$print->id}", [
            'document' => $this->pdfWithPages(2), 'page_mode' => 'all', 'copies' => 1,
        ])->assertSessionHas('success');
        $key = array_key_first(session('cart'));
        $this->patch("/keranjang/{$key}", ['quantity' => 0])->assertSessionHasErrors('quantity');
        $this->assertSame(1, session("cart.{$key}.copies"));
    }

    public function test_page_range_beyond_document_is_rejected(): void
    {
        $this->actingAs($this->pelanggan)
            ->post('/keranjang/layanan/1', [
                'document'   => $this->pdfWithPages(3),
                'page_mode'  => 'range',
                'page_range' => '2-5',
                'copies'     => 1,
            ])->assertSessionHasErrors(['page_range' => 'Halaman 5 tidak ada, dokumen hanya 3 halaman.']);

        $this->assertEmpty(session('cart', []));
    }

    public function test_word_file_needs_manual_page_count(): void
    {
        $this->actingAs($this->pelanggan);
        $docx = fn () => UploadedFile::fake()->create('makalah.docx', 50);

        $this->post('/keranjang/layanan/1', ['document' => $docx(), 'copies' => 1])
            ->assertSessionHasErrors('manual_pages');

        $this->post('/keranjang/layanan/1', ['document' => $docx(), 'manual_pages' => 15, 'copies' => 2])
            ->assertSessionHas('success');
        $this->get('/keranjang')->assertSee(rupiah(15 * 2 * 500));
    }

    public function test_fotokopi_uses_wholesale_price_automatically(): void
    {
        $this->actingAs($this->pelanggan);
        $fotokopi = PrintService::where('service_type', 'fotokopi')->first();

        // 75 halaman × 2 rangkap = 150 lembar → harga grosir Rp250
        $this->post("/keranjang/layanan/{$fotokopi->id}", ['pages' => 75, 'copies' => 2])->assertSessionHas('success');
        $this->post('/checkout', ['delivery_method' => 'pickup']);

        $item = Order::latest('id')->first()->items->first();
        $this->assertSame(150, $item->quantity);
        $this->assertEquals(250, $item->unit_price);
        $this->assertEquals(37500, $item->subtotal);
    }

    // Fitur tambahan: ongkir berdasarkan jarak -----------------------------------

    public function test_shipping_cost_by_distance_and_max_range(): void
    {
        $this->actingAs($this->pelanggan);

        // Koordinat dihitung dari lokasi toko di .env, jadi test tetap benar di mana pun tokonya
        $storeLat = config('yucopy.store.lat');
        $storeLng = config('yucopy.store.lng');

        // 0,05° ke utara ≈ 5,56 km → 5.000 + ceil(5,56 - 2) × 2.000 = 13.000
        $this->post('/keranjang/produk/1', ['quantity' => 1]);
        $this->post('/checkout', ['delivery_method' => 'delivery', 'delivery_lat' => $storeLat + 0.05, 'delivery_lng' => $storeLng]);
        $order = Order::latest('id')->first();
        $this->assertEqualsWithDelta(5.56, $order->delivery_distance_km, 0.05);
        $this->assertEquals(13000, $order->shipping_cost);

        // > 10 km → ditolak
        $this->post('/keranjang/produk/1', ['quantity' => 1]);
        $this->post('/checkout', ['delivery_method' => 'delivery', 'delivery_lat' => $storeLat + 0.15, 'delivery_lng' => $storeLng])
            ->assertSessionHasErrors('delivery_lat');

        // Tanpa peta (offline) tapi ada alamat → tarif dasar
        $this->post('/checkout', ['delivery_method' => 'delivery', 'delivery_address' => 'Jl. Sukapura No. 9'])
            ->assertRedirect();
        $this->assertEquals(5000, Order::latest('id')->first()->shipping_cost);
    }

    // Fitur tambahan: hasil scan ------------------------------------------------

    public function test_scan_result_upload_and_download(): void
    {
        $this->actingAs($this->pelanggan);
        $scan = PrintService::where('service_type', 'scan')->first();
        $this->post("/keranjang/layanan/{$scan->id}", ['pages' => 4, 'copies' => 1])->assertSessionHas('success');
        $this->post('/checkout', ['delivery_method' => 'pickup']);
        $order = Order::latest('id')->first();
        $item = $order->items->first();

        // Staf memproses, tapi belum bisa "selesai" sebelum hasil diunggah
        $this->actingAs($this->staf);
        $order->update(['status' => 'siap_diambil']);
        $this->patch("/admin/orders/{$order->id}/status", ['status' => 'selesai'])->assertSessionHas('error');

        $this->post("/admin/order-items/{$item->id}/result", [
            'result_file' => UploadedFile::fake()->create('scan.pdf', 300, 'application/pdf'),
        ])->assertSessionHas('success');
        Storage::disk('public')->assertExists($item->fresh()->result_file);
        $this->post("/admin/orders/{$order->id}/payments", ['method' => 'tunai', 'amount' => $order->fresh()->balance])->assertSessionHas('success'); // lunasi dulu
        $this->patch("/admin/orders/{$order->id}/status", ['status' => 'selesai'])->assertSessionHas('success');

        // Pemilik pesanan bisa unduh, pelanggan lain tidak
        $this->actingAs($this->pelanggan)->get("/hasil-scan/{$item->id}")->assertOk()->assertDownload();
        $this->flushSession(); // pelanggan lain = browser lain (sesi baru)
        $lain = User::create(['name' => 'Lain', 'email' => 'lain@test.id', 'password' => 'password', 'role' => 'pelanggan']);
        $this->actingAs($lain)->get("/hasil-scan/{$item->id}")->assertForbidden();
        auth()->logout();
        $this->get("/hasil-scan/{$item->id}")->assertForbidden(); // tamu tanpa verifikasi
    }

    // Fitur tambahan: gambar produk & harga grosir di admin -----------------------

    public function test_product_image_upload_and_replace(): void
    {
        $this->actingAs($this->pemilik);
        $product = Product::first();
        $data = $product->only(['category_id', 'code', 'name', 'price', 'stock', 'unit']);

        $this->put("/admin/products/{$product->id}", $data + ['image' => UploadedFile::fake()->image('pulpen.jpg')])
            ->assertSessionHas('success');
        $first = $product->fresh()->image;
        Storage::disk('public')->assertExists($first);

        $this->put("/admin/products/{$product->id}", $data + ['image' => UploadedFile::fake()->image('pulpen2.png')]);
        Storage::disk('public')->assertMissing($first); // gambar lama dihapus

        $this->put("/admin/products/{$product->id}", $data + ['image' => UploadedFile::fake()->create('bukan.pdf', 10)])
            ->assertSessionHasErrors('image');

        $this->get('/produk')->assertSee($product->fresh()->image_url);
    }

    public function test_owner_manages_service_tiers(): void
    {
        $this->actingAs($this->pemilik);

        $this->post('/admin/services', [
            'service_name' => 'Print A3', 'service_type' => 'print', 'paper_size' => 'A3',
            'price_per_unit' => 2000, 'duplex_price_per_unit' => 3500,
            'tiers' => [['min_qty' => 50, 'price_per_unit' => 1700, 'duplex_price_per_unit' => 3000], ['min_qty' => '', 'price_per_unit' => '']],
        ])->assertSessionHas('success');

        $service = PrintService::with('priceTiers')->where('service_name', 'Print A3')->first();
        $this->assertCount(1, $service->priceTiers);
        $this->assertEquals(1700, $service->priceFor(60));

        // Min. jumlah kembar ditolak
        $this->put("/admin/services/{$service->id}", [
            'service_name' => 'Print A3', 'service_type' => 'print', 'paper_size' => 'A3', 'price_per_unit' => 2000,
            'tiers' => [['min_qty' => 50, 'price_per_unit' => 1700], ['min_qty' => 50, 'price_per_unit' => 1500]],
        ])->assertSessionHasErrors('tiers');

        // Finishing tidak punya harga bolak-balik
        $this->put("/admin/services/{$service->id}", [
            'service_name' => 'Laminating', 'service_type' => 'finishing', 'paper_size' => 'A4',
            'price_per_unit' => 4000, 'duplex_price_per_unit' => 9999,
        ]);
        $this->assertNull($service->fresh()->duplex_price_per_unit);
    }

    public function test_new_pages_render(): void
    {
        foreach (PrintService::all() as $service) {
            $this->get("/layanan/{$service->id}")->assertOk()->assertSee($service->service_name);
        }

        $this->actingAs($this->pelanggan);
        $this->post('/keranjang/produk/1', ['quantity' => 1]);
        $this->get('/checkout')->assertOk()->assertSee('Titik antar');
        $this->get('/lacak?invoice=YC-20261128-002')->assertOk()->assertSee('Unduh hasil scan');

        $this->actingAs($this->pemilik);
        $delivery = Order::where('invoice_number', 'YC-20261129-002')->first();
        $this->get("/admin/orders/{$delivery->id}")->assertOk()->assertSee('Rute di Google Maps')->assertSee('wa.me/6285711223344', false);
        $this->get('/admin/services/create')->assertOk()->assertSee('Harga grosir');
    }

    // Belanja tanpa login (tamu) ------------------------------------------------

    public function test_guest_can_checkout_without_account(): void
    {
        $this->assertGuest();
        $this->post('/keranjang/produk/1', ['quantity' => 2])->assertSessionHas('success');

        // Nama & nomor WA wajib untuk tamu
        $this->post('/checkout', ['delivery_method' => 'pickup'])
            ->assertSessionHasErrors(['guest_name', 'guest_phone']);
        $this->post('/checkout', ['delivery_method' => 'pickup', 'guest_name' => 'Dimas', 'guest_phone' => '12345'])
            ->assertSessionHasErrors('guest_phone');

        $this->post('/checkout', [
            'delivery_method' => 'delivery',
            'delivery_address' => 'Jl. Payakumbuh No. 3',
            'guest_name' => 'Dimas',
            'guest_phone' => '0812-3456-7890',
        ])->assertRedirect();

        $order = Order::latest('id')->first();
        $this->assertNull($order->customer_id);
        $this->assertSame('Dimas', $order->contact_name);
        $this->assertSame('081234567890', $order->guest_phone);   // dirapikan
        $this->assertSame('6281234567890', $order->whatsapp_number);
        $this->assertEquals(118, Product::find(1)->stock);

        // Browser yang memesan langsung bisa melihat alamatnya
        $this->get('/lacak?invoice=' . $order->invoice_number)->assertSee('Jl. Payakumbuh No. 3');
    }

    public function test_guest_tracking_requires_last_four_digits_for_details(): void
    {
        $order = Order::where('invoice_number', 'YC-20261129-002')->first(); // milik Rina, WA ...3344

        $this->get('/lacak?invoice=YC-20261129-002')
            ->assertSee('Sedang Diantar')                       // status selalu terlihat
            ->assertDontSee('Kost Putri Melati');               // alamat tidak

        $this->get('/lacak?invoice=YC-20261129-002&phone4=9999')
            ->assertSee('Tidak cocok dengan nomor pemesan')
            ->assertDontSee('Kost Putri Melati');

        $this->get('/lacak?invoice=YC-20261129-002&phone4=3344')->assertSee('Kost Putri Melati');

        // Hasil scan tamu terverifikasi bisa diunduh
        $scanItem = Order::where('invoice_number', 'YC-20261128-002')->first()->items->first();
        $this->get("/hasil-scan/{$scanItem->id}")->assertForbidden();
        $this->get('/lacak?invoice=YC-20261128-002&phone4=3344');
        $this->get("/hasil-scan/{$scanItem->id}")->assertOk()->assertDownload();
    }

    public function test_staff_cannot_shop(): void
    {
        $this->actingAs($this->staf)->get('/keranjang')->assertForbidden();
        $this->actingAs($this->staf)->post('/keranjang/produk/1', ['quantity' => 1])->assertForbidden();
    }

    // Statistik ---------------------------------------------------------------

    public function test_statistics_page_for_owner_only(): void
    {
        $this->seed(DemoSalesSeeder::class);
        $this->assertGreaterThan(150, Order::count());
        $this->assertSame(Order::count(), Order::distinct('invoice_number')->count('invoice_number'));

        $this->actingAs($this->pemilik)->get('/admin/statistics?days=30')
            ->assertOk()->assertSee('Jam ramai')->assertSee('Jasa paling laku');
        $this->actingAs($this->pemilik)->get('/admin/statistics?days=13')->assertSessionHasErrors('days');
        $this->actingAs($this->staf)->get('/admin/statistics')->assertForbidden();
    }

    // Batal pesanan, edit belanjaan, koreksi jumlah --------------------------------

    /** Buat pesanan baru sebagai pelanggan, kembalikan Order-nya. */
    private function placeOrderAsCustomer(array $cart): Order
    {
        $this->actingAs($this->pelanggan);
        foreach ($cart as [$url, $data]) {
            $this->post($url, $data)->assertSessionHas('success');
        }
        $this->post('/checkout', ['delivery_method' => 'pickup']);

        return Order::latest('id')->first();
    }

    public function test_staff_cancels_order_and_stock_returns(): void
    {
        $order = $this->placeOrderAsCustomer([['/keranjang/produk/1', ['quantity' => 5]]]);
        $this->assertEquals(115, Product::find(1)->stock);
        $revenueBefore = Order::counted()->sum('total_amount');

        $this->actingAs($this->staf);
        $this->patch("/admin/orders/{$order->id}/cancel", [])->assertSessionHasErrors('cancel_reason');
        $this->patch("/admin/orders/{$order->id}/cancel", ['cancel_reason' => 'Pelanggan minta batal'])->assertSessionHas('success');

        $order->refresh();
        $this->assertSame('dibatalkan', $order->status);
        $this->assertNotNull($order->cancelled_at);
        $this->assertEquals(120, Product::find(1)->stock);              // stok kembali
        $this->assertEquals($revenueBefore - $order->total_amount, Order::counted()->sum('total_amount'));
        $this->assertStringContainsString('Pelanggan minta batal', $order->logs()->first()->message);

        // Tidak bisa dibatalkan dua kali / dilanjutkan
        $this->patch("/admin/orders/{$order->id}/cancel", ['cancel_reason' => 'Lagi-lagi batal'])->assertSessionHas('error');
        $this->patch("/admin/orders/{$order->id}/status", ['status' => 'diproses'])->assertSessionHas('error');

        // Pelanggan melihat alasan pembatalan
        $this->actingAs($this->pelanggan)->get('/lacak?invoice=' . $order->invoice_number)
            ->assertSee('Pesanan ini dibatalkan')->assertSee('Pelanggan minta batal');

        // Pesanan selesai tidak bisa dibatalkan
        $done = Order::where('status', 'selesai')->first();
        $this->actingAs($this->staf)->patch("/admin/orders/{$done->id}/cancel", ['cancel_reason' => 'Coba batal'])->assertSessionHas('error');
    }

    public function test_staff_edits_items_when_stock_runs_out(): void
    {
        $order = $this->placeOrderAsCustomer([
            ['/keranjang/produk/1', ['quantity' => 5]],   // pulpen 5 × 3.000
            ['/keranjang/produk/2', ['quantity' => 2]],   // pensil 2 × 5.000
        ]);
        $pulpen = $order->items->firstWhere('product_id', 1);
        $pensil = $order->items->firstWhere('product_id', 2);
        $this->actingAs($this->staf);

        // Di rak cuma ada 3 pulpen → jumlah diturunkan, 2 dikembalikan ke stok
        $this->patch("/admin/order-items/{$pulpen->id}", ['quantity' => 3])->assertSessionHas('success');
        $this->assertEquals(117, Product::find(1)->stock);
        $this->assertEquals(3 * 3000 + 2 * 5000, $order->fresh()->total_amount);

        // Minta lebih dari stok → ditolak
        $this->patch("/admin/order-items/{$pulpen->id}", ['quantity' => 999])->assertSessionHasErrors('quantity');

        // Pensil habis → dihapus, stok kembali, total dihitung ulang
        $this->delete("/admin/order-items/{$pensil->id}")->assertSessionHas('success');
        $this->assertEquals(80, Product::find(2)->stock);
        $this->assertEquals(9000, $order->fresh()->total_amount);

        // Item terakhir tidak bisa dihapus (pakai batalkan pesanan)
        $this->delete("/admin/order-items/{$pulpen->id}")->assertSessionHas('error');
        $this->assertCount(2, $order->logs);

        // Setelah siap diambil, isi pesanan terkunci
        $order->update(['status' => 'siap_diambil']);
        $this->patch("/admin/order-items/{$pulpen->id}", ['quantity' => 2])->assertSessionHas('error');
    }

    public function test_correct_quantity_only_for_estimated_services(): void
    {
        $fotokopi = PrintService::where('service_type', 'fotokopi')->first();
        $order = $this->placeOrderAsCustomer([
            ["/keranjang/layanan/{$fotokopi->id}", ['pages' => 20, 'copies' => 2]],                         // 40 lembar × 300
            ['/keranjang/layanan/1', ['document' => $this->pdfWithPages(4), 'page_mode' => 'all', 'copies' => 1]], // print PDF
        ]);
        $fc = $order->items->firstWhere('print_service_id', $fotokopi->id);
        $printPdf = $order->items->firstWhere('print_service_id', 1);
        $this->assertTrue($fc->isCorrectable());
        $this->assertFalse($printPdf->isCorrectable());

        // Ternyata dokumennya 60 halaman → 120 lembar → harga grosir Rp250
        $this->actingAs($this->staf)->patch("/admin/order-items/{$fc->id}", ['pages' => 60, 'copies' => 2])->assertSessionHas('success');
        $fc->refresh();
        $this->assertSame(120, $fc->quantity);
        $this->assertEquals(250, $fc->unit_price);
        $this->assertEquals(30000 + 2000, $order->fresh()->total_amount);
        $this->assertStringContainsString('dari 40 menjadi 120 lembar', $order->logs()->first()->message);

        // Print PDF sudah pasti → tidak bisa dikoreksi
        $this->patch("/admin/order-items/{$printPdf->id}", ['pages' => 9, 'copies' => 1])->assertSessionHas('error');
    }

    public function test_scan_upload_checks_page_count(): void
    {
        $scan = PrintService::where('service_type', 'scan')->first();
        $order = $this->placeOrderAsCustomer([["/keranjang/layanan/{$scan->id}", ['pages' => 1, 'copies' => 1]]]);
        $item = $order->items->first();
        $this->actingAs($this->staf);

        // File 3 halaman untuk pesanan 1 lembar → ditahan
        $this->post("/admin/order-items/{$item->id}/result", ['result_file' => $this->pdfWithPages(3, 'scan.pdf')])
            ->assertSessionHas('error')->assertSessionHas('scan_mismatch');
        $this->assertNull($item->fresh()->result_file);

        // Staf setuju menyesuaikan tagihan
        $this->post("/admin/order-items/{$item->id}/result", ['result_file' => $this->pdfWithPages(3, 'scan.pdf'), 'adjust_quantity' => 1])
            ->assertSessionHas('success');
        $item->refresh();
        $this->assertNotNull($item->result_file);
        $this->assertSame(3, $item->quantity);
        $this->assertEquals(3000, $order->fresh()->total_amount);

        // Jumlah sama → langsung diterima
        $this->post("/admin/order-items/{$item->id}/result", ['result_file' => $this->pdfWithPages(3, 'ulang.pdf')])->assertSessionHas('success');
    }

    // Struk siap cetak ----------------------------------------------------------

    public function test_receipt_can_only_be_printed_by_staff_and_owner(): void
    {
        $order = Order::where('invoice_number', 'YC-20261129-002')->first();

        foreach ([$this->staf, $this->pemilik] as $user) {
            $this->actingAs($user)->get("/admin/orders/{$order->id}/struk")
                ->assertOk()->assertSee('YC-20261129-002')->assertSee('size: 80mm 200mm', false);
        }
        $this->get("/admin/orders/{$order->id}/struk?w=58")->assertSee('size: 58mm 200mm', false);

        // Pelanggan pemilik pesanan & tamu terverifikasi: tidak ada tombol, alamat struk tidak tersedia
        $this->actingAs($this->pelanggan)->get("/admin/orders/{$order->id}/struk")->assertForbidden();
        auth()->logout();
        $this->flushSession();
        $this->get("/admin/orders/{$order->id}/struk")->assertRedirect('/login');
        $this->get('/lacak?invoice=YC-20261129-002&phone4=3344')->assertOk()->assertDontSee('Cetak struk');
        $this->get('/struk/YC-20261129-002')->assertNotFound();
    }

    // Laporan harian ------------------------------------------------------------

    public function test_daily_report_for_staff(): void
    {
        $this->actingAs($this->staf)->get('/admin/daily-report?date=2026-11-28')
            ->assertOk()
            ->assertSee('YC-20261128-001')
            ->assertSee(rupiah(23000 + 5000));              // dua pesanan lunas 28 Nov

        $this->actingAs($this->staf)->get('/admin/daily-report?date=' . now()->addDay()->toDateString())
            ->assertSessionHasErrors('date');
        $this->actingAs($this->pelanggan)->get('/admin/daily-report')->assertForbidden();
        $this->actingAs($this->staf)->get('/admin/reports')->assertForbidden(); // laporan keuangan tetap khusus pemilik
    }

    // Pembayaran ----------------------------------------------------------------

    public function test_prepayment_flow_with_proof_verification(): void
    {
        // Print 50 halaman = Rp25.000 jasa → wajib bayar di muka
        $order = $this->placeOrderAsCustomer([
            ['/keranjang/layanan/1', ['document' => $this->pdfWithPages(50), 'page_mode' => 'all', 'copies' => 1]],
        ]);
        $this->assertTrue($order->requires_prepayment);
        $this->assertSame('belum_bayar', $order->payment_status);

        // Staf belum bisa memproses
        $this->actingAs($this->staf)->patch("/admin/orders/{$order->id}/status", ['status' => 'diproses'])->assertSessionHas('error');

        // Pelanggan unggah bukti → menunggu verifikasi; tidak bisa unggah dua kali
        $this->actingAs($this->pelanggan);
        $this->post("/bayar/{$order->invoice_number}", ['method' => 'qris'])->assertSessionHasErrors('proof');
        $this->post("/bayar/{$order->invoice_number}", ['method' => 'qris', 'proof' => UploadedFile::fake()->image('bukti.jpg')])->assertSessionHas('success');
        $this->assertSame('menunggu_verifikasi', $order->fresh()->payment_status);
        $this->post("/bayar/{$order->invoice_number}", ['method' => 'qris', 'proof' => UploadedFile::fake()->image('lagi.jpg')])->assertSessionHas('error');

        // Staf menolak dengan alasan → pelanggan melihat alasan & bisa unggah ulang
        $payment = $order->payments()->first();
        $this->actingAs($this->staf);
        $this->get("/admin/payments/{$payment->id}/proof")->assertOk();
        $this->patch("/admin/payments/{$payment->id}/reject", [])->assertSessionHasErrors('note');
        $this->patch("/admin/payments/{$payment->id}/reject", ['note' => 'Nominal kurang Rp 5.000'])->assertSessionHas('success');
        $this->actingAs($this->pelanggan)->get('/lacak?invoice=' . $order->invoice_number)->assertSee('Nominal kurang Rp 5.000');
        $this->post("/bayar/{$order->invoice_number}", ['method' => 'transfer', 'proof' => UploadedFile::fake()->image('ulang.jpg')])->assertSessionHas('success');

        // Diterima → lunas → bisa diproses dengan perkiraan jadi
        $second = $order->payments()->where('status', 'menunggu')->first();
        // Tanpa centang "uang sudah masuk" → ditolak
        $this->actingAs($this->staf)->patch("/admin/payments/{$second->id}/accept")->assertSessionHas('error');
        $this->assertSame('menunggu', $second->fresh()->status);
        $this->patch("/admin/payments/{$second->id}/accept", ['confirm_received' => 1])->assertSessionHas('success');
        $this->assertSame('lunas', $order->fresh()->payment_status);
        $ready = now()->addHours(3)->format('Y-m-d\\TH:i');
        $this->patch("/admin/orders/{$order->id}/status", ['status' => 'diproses', 'estimated_ready_at' => $ready])->assertSessionHas('success');
        $this->assertNotNull($order->fresh()->estimated_ready_at);
        $this->actingAs($this->pelanggan)->get('/lacak?invoice=' . $order->invoice_number)->assertSee('Perkiraan jadi');
    }

    public function test_pay_later_must_be_settled_before_done_and_daily_report_by_method(): void
    {
        $order = $this->placeOrderAsCustomer([['/keranjang/produk/1', ['quantity' => 2]]]); // Rp6.000, bayar nanti
        $this->assertFalse($order->requires_prepayment);
        $this->actingAs($this->staf);
        $this->patch("/admin/orders/{$order->id}/status", ['status' => 'diproses'])->assertSessionHas('success');
        $this->patch("/admin/orders/{$order->id}/status", ['status' => 'siap_diambil'])->assertSessionHas('success');

        // Belum bayar → tidak bisa selesai
        $this->patch("/admin/orders/{$order->id}/status", ['status' => 'selesai'])->assertSessionHas('error');
        $this->post("/admin/orders/{$order->id}/payments", ['method' => 'tunai', 'amount' => 99999])->assertSessionHasErrors('amount');
        $this->post("/admin/orders/{$order->id}/payments", ['method' => 'tunai', 'amount' => 2000])->assertSessionHas('success');
        $this->assertSame('kurang_bayar', $order->fresh()->payment_status);
        $this->post("/admin/orders/{$order->id}/payments", ['method' => 'qris', 'amount' => 4000])->assertSessionHasErrors('confirm_received');
        $this->post("/admin/orders/{$order->id}/payments", ['method' => 'qris', 'amount' => 4000, 'confirm_received' => 1])->assertSessionHas('success');
        $this->patch("/admin/orders/{$order->id}/status", ['status' => 'selesai'])->assertSessionHas('success');

        $this->get('/admin/daily-report')->assertSee(rupiah(6000))->assertSee(rupiah(2000))->assertSee(rupiah(4000));
    }

    public function test_cancelling_paid_order_records_refund(): void
    {
        $order = Order::where('invoice_number', 'YC-20261129-001')->first(); // sudah transfer Rp21.000
        $this->assertSame('lunas', $order->payment_status);

        $this->actingAs($this->staf)->get("/admin/orders/{$order->id}")->assertSee('sudah membayar ' . rupiah(21000), false);
        // Sudah dibayar → cara pengembalian wajib dipilih
        $this->patch("/admin/orders/{$order->id}/cancel", ['cancel_reason' => 'Mesin jilid rusak'])->assertSessionHasErrors('refund_method');
        $this->assertSame('siap_diambil', $order->fresh()->status);

        $this->patch("/admin/orders/{$order->id}/cancel", ['cancel_reason' => 'Mesin jilid rusak', 'refund_method' => 'tunai'])
            ->assertSessionHas('success', fn ($msg) => str_contains($msg, 'Kembalikan ' . rupiah(21000) . ' tunai'));
        $order->refresh();
        $this->assertSame('dibatalkan', $order->status);
        $this->assertEquals(0, $order->paid_amount);
        $refund = $order->payments()->where('amount', '<', 0)->first();
        $this->assertEquals(-21000, $refund->amount);
        $this->assertSame('tunai', $refund->method);
        $this->assertTrue($order->logs()->where('message', 'like', '%dikembalikan via Tunai%')->exists());
        $this->get("/admin/orders/{$order->id}")->assertSee('Dana dikembalikan')->assertDontSee('Belum bayar');
        $this->get('/admin/daily-report')->assertSee('pengembalian');
    }

    public function test_reduced_total_after_payment_is_refunded_on_completion(): void
    {
        $order = $this->placeOrderAsCustomer([['/keranjang/produk/1', ['quantity' => 2]], ['/keranjang/produk/2', ['quantity' => 1]]]); // 6.000 + 5.000
        $this->actingAs($this->staf);
        $this->post("/admin/orders/{$order->id}/payments", ['method' => 'tunai', 'amount' => 11000]);
        $this->delete('/admin/order-items/' . $order->items->firstWhere('product_id', 2)->id)->assertSessionHas('success');
        $this->assertEquals(-5000, $order->fresh()->balance);   // kelebihan bayar

        foreach (['diproses', 'siap_diambil', 'selesai'] as $status) {
            $this->patch("/admin/orders/{$order->id}/status", ['status' => $status])->assertSessionHas('success');
        }
        $this->assertEquals(0, $order->fresh()->balance);
        $this->assertEquals(-5000, $order->payments()->first()->amount); // kembalian dicatat
    }

    public function test_staff_can_void_wrongly_accepted_payment(): void
    {
        $order = $this->placeOrderAsCustomer([['/keranjang/produk/1', ['quantity' => 2]]]); // Rp6.000
        $this->actingAs($this->staf);
        $this->post("/admin/orders/{$order->id}/payments", ['method' => 'tunai', 'amount' => 6000])->assertSessionHas('success');
        $payment = $order->payments()->first();
        $this->assertSame('lunas', $order->fresh()->payment_status);

        // Alasan wajib
        $this->patch("/admin/payments/{$payment->id}/void", [])->assertSessionHasErrors('void_reason');

        // Staf lain tidak boleh, staf yang menerima boleh
        $stafLain = User::create(['name' => 'Dewi', 'email' => 'dewi@test.id', 'password' => 'password', 'role' => 'staf']);
        $this->actingAs($stafLain)->patch("/admin/payments/{$payment->id}/void", ['void_reason' => 'Coba batalkan'])->assertSessionHas('error');
        $this->assertSame('diterima', $payment->fresh()->status);

        $this->actingAs($this->staf)->get("/admin/orders/{$order->id}")->assertSee('Batalkan pembayaran');
        $this->patch("/admin/payments/{$payment->id}/void", ['void_reason' => 'Salah catat, uang belum diterima'])->assertSessionHas('success');

        $payment->refresh();
        $order->refresh();
        $this->assertSame('dibatalkan', $payment->status);
        $this->assertSame($this->staf->id, $payment->voided_by);
        $this->assertSame('belum_bayar', $order->payment_status);
        $this->assertEquals(6000, $order->balance);
        $this->assertTrue($order->logs()->where('message', 'like', '%dibatalkan: Salah catat%')->exists());

        // Tidak dihitung lagi sebagai uang masuk, tapi tercatat di laporan harian
        $this->get('/admin/daily-report')->assertSee('Pembayaran dibatalkan')->assertSee('Salah catat, uang belum diterima');
        // Tidak bisa dibatalkan dua kali
        $this->patch("/admin/payments/{$payment->id}/void", ['void_reason' => 'Batal lagi'])->assertSessionHas('error');

        // Pemesan melihat alasannya dan bisa membayar ulang
        $this->actingAs($this->pelanggan)->get("/lacak?invoice={$order->invoice_number}")
            ->assertSee('dibatalkan toko: Salah catat, uang belum diterima');
        $this->assertTrue($order->canUploadPayment());
    }

    public function test_payment_void_limits_for_old_and_finished_orders(): void
    {
        $order = $this->placeOrderAsCustomer([['/keranjang/produk/1', ['quantity' => 2]]]);
        $this->actingAs($this->staf)->post("/admin/orders/{$order->id}/payments", ['method' => 'qris', 'amount' => 6000, 'confirm_received' => 1]);
        $payment = $order->payments()->first();

        // Diterima kemarin → staf tidak bisa (sudah disetor), pemilik bisa
        $payment->update(['verified_at' => now()->subDay()]);
        $this->patch("/admin/payments/{$payment->id}/void", ['void_reason' => 'Salah metode'])->assertSessionHas('error');
        $this->actingAs($this->pemilik)->patch("/admin/payments/{$payment->id}/void", ['void_reason' => 'Salah metode'])->assertSessionHas('success');

        // Pesanan selesai → tidak bisa dibatalkan siapa pun
        $this->actingAs($this->staf)->post("/admin/orders/{$order->id}/payments", ['method' => 'tunai', 'amount' => 6000]);
        foreach (['diproses', 'siap_diambil', 'selesai'] as $status) {
            $this->patch("/admin/orders/{$order->id}/status", ['status' => $status])->assertSessionHas('success');
        }
        $last = $order->payments()->where('status', 'diterima')->first();
        $this->actingAs($this->pemilik)->patch("/admin/payments/{$last->id}/void", ['void_reason' => 'Coba batalkan'])->assertSessionHas('error');

        // Baris pengembalian dana tidak bisa dibatalkan
        $paid = Order::where('invoice_number', 'YC-20261129-001')->first();
        $paid->cancel('Mesin rusak', $this->pemilik);
        $refund = $paid->payments()->where('amount', '<', 0)->first();
        $this->patch("/admin/payments/{$refund->id}/void", ['void_reason' => 'Coba batalkan'])->assertSessionHas('error');
    }

    public function test_staff_sends_invoice_to_customer_whatsapp(): void
    {
        $order = Order::where('invoice_number', 'YC-20261130-001')->first(); // QRIS menunggu dicek
        $text = $order->whatsappInvoiceText();

        $this->assertStringContainsString('No. YC-20261130-001', $text);
        $this->assertStringContainsString('Print Warna Standar', $text);
        $this->assertStringContainsString('*Total: Rp15.000*', $text);
        $this->assertStringContainsString('*Sisa tagihan: Rp15.000*', $text);
        $this->assertStringContainsString('sedang dicek', $text);
        $this->assertStringNotContainsString(config('yucopy.payment.bank_account'), $text);
        $order->payments()->update(['status' => 'ditolak']);
        $this->assertStringContainsString(config('yucopy.payment.bank_account'), $order->fresh()->whatsappInvoiceText());
        $this->assertStringContainsString(route('tracking', ['invoice' => $order->invoice_number]), $text);

        $this->actingAs($this->staf)->get("/admin/orders/{$order->id}")
            ->assertSee('Kirim nota ke WA')
            ->assertSee('https://wa.me/' . $order->whatsapp_number . '?text=', false);

        // Lunas → tidak ada instruksi bayar
        $paid = Order::where('invoice_number', 'YC-20261129-001')->first();
        $this->assertStringContainsString('(lunas)', $paid->whatsappInvoiceText());
        $this->assertStringNotContainsString('Sisa tagihan', $paid->whatsappInvoiceText());
    }

    public function test_payment_reference_cannot_be_used_twice(): void
    {
        Storage::fake('public');
        $first  = $this->placeOrderAsCustomer([['/keranjang/produk/1', ['quantity' => 2]]]);
        $second = $this->placeOrderAsCustomer([['/keranjang/produk/1', ['quantity' => 1]]]);

        // Pemesan mengirim bukti dengan no. ref → tampil di halaman staf
        $this->actingAs($this->pelanggan)->post("/bayar/{$first->invoice_number}", [
            'method' => 'qris', 'reference' => '7781 20044', 'proof' => UploadedFile::fake()->image('bukti.jpg'),
        ])->assertSessionHas('success');
        $this->assertSame('778120044', $first->payments()->first()->reference_key);

        // Nomor yang sama (ditulis dengan 000 di depan, gaya BCA) untuk pesanan lain → ditolak
        $this->post("/bayar/{$second->invoice_number}", [
            'method' => 'qris', 'reference' => '000778120044', 'proof' => UploadedFile::fake()->image('bukti.jpg'),
        ])->assertSessionHasErrors('reference');
        $this->assertSame(0, $second->payments()->count());

        // Huruf/angka saja
        $this->post("/bayar/{$second->invoice_number}", [
            'method' => 'qris', 'reference' => 'abc<script>', 'proof' => UploadedFile::fake()->image('bukti.jpg'),
        ])->assertSessionHasErrors('reference');

        $this->actingAs($this->staf)->get("/admin/orders/{$first->id}")
            ->assertSee('7781 20044')->assertSee('sudah saya lihat masuk');
        $this->get('/admin/orders?search=20044')->assertSee($first->invoice_number);

        // Staf mencatat QRIS di toko dengan nomor yang sama → ditolak, menyebut invoice yang memakai
        $this->post("/admin/orders/{$second->id}/payments", [
            'method' => 'qris', 'amount' => 3000, 'reference' => '778120044', 'confirm_received' => 1,
        ])->assertSessionHasErrors('reference');
        $this->assertStringContainsString($first->invoice_number, session('errors')->first('reference'));

        // Bukti pertama ditolak → nomor boleh dipakai lagi (mis. uang baru masuk belakangan)
        $first->payments()->first()->update(['status' => 'ditolak']);
        $this->post("/admin/orders/{$second->id}/payments", [
            'method' => 'transfer', 'amount' => 3000, 'reference' => '778120044', 'confirm_received' => 1,
        ])->assertSessionHas('success');

        // Tunai tidak butuh konfirmasi & no. ref
        $this->post("/admin/orders/{$first->id}/payments", ['method' => 'tunai', 'amount' => 6000])->assertSessionHas('success');
    }

    public function test_add_to_cart_counts_what_is_already_in_cart(): void
    {
        $product = Product::first();
        $product->update(['stock' => 125]);

        $this->post("/keranjang/produk/{$product->id}", ['quantity' => 10])->assertSessionHas('success');
        $this->get('/produk')->assertSee("10 {$product->unit} di keranjang")->assertSee('bisa tambah 115 lagi')->assertSee('max="115"', false);

        // 10 + 120 > 125 → ditolak, pesannya menyebut isi keranjang & sisa yang bisa ditambah
        $this->post("/keranjang/produk/{$product->id}", ['quantity' => 120])
            ->assertSessionHas('error', fn ($m) => str_contains($m, 'sudah ada 10') && str_contains($m, '115'));
        $this->assertSame(10, session("cart.p{$product->id}.qty"));

        $this->post("/keranjang/produk/{$product->id}", ['quantity' => 115])->assertSessionHas('success');
        $this->get('/produk')->assertSee('Semua stok sudah di keranjang');
    }

    public function test_unverified_visitor_is_told_proof_was_rejected_and_can_unlock(): void
    {
        Storage::fake('public');
        // Tamu memesan & mengunggah bukti
        $this->post('/keranjang/produk/1', ['quantity' => 1]);
        $this->post('/checkout', ['delivery_method' => 'pickup', 'guest_name' => 'Budi Santoso', 'guest_phone' => '081298765432']);
        $order = Order::latest('id')->first();
        $this->post("/bayar/{$order->invoice_number}", ['method' => 'qris', 'proof' => UploadedFile::fake()->image('b.jpg')]);

        // Staf menolak
        $this->actingAs($this->staf)->patch('/admin/payments/' . $order->payments()->first()->id . '/reject', ['note' => 'Dana belum masuk ke rekening toko']);
        $this->post('/logout');
        $this->flushSession();

        // Browser yang sudah lupa: tahu ada penolakan, tapi alasannya tetap tersembunyi
        $this->get("/lacak?invoice={$order->invoice_number}")
            ->assertSee('Bukti bayar ditolak toko.')
            ->assertSee('Buka detail')
            ->assertDontSee('Dana belum masuk ke rekening toko');

        // Isi 4 digit di panel itu → alasan & form unggah ulang terlihat
        $this->get("/lacak?invoice={$order->invoice_number}&phone4=5432")
            ->assertSee('Dana belum masuk ke rekening toko')
            ->assertSee('Kirim bukti bayar')
            ->assertDontSee('Buka detail');
    }

    public function test_guest_cart_follows_customer_login_but_not_staff(): void
    {
        // Tamu isi keranjang lalu masuk sebagai pelanggan: barang ikut, diberi tahu, diarahkan ke keranjang
        $this->post('/keranjang/produk/2', ['quantity' => 1]);
        $this->post('/login', ['email' => 'pelanggan@yunusfotokopi.test', 'password' => 'password'])
            ->assertRedirect(route('cart.index'))
            ->assertSessionHas('success', fn ($m) => str_contains($m, '1 item dari keranjang sebelum masuk ikut dipindahkan'));
        $this->assertCount(1, session('cart'));

        // Staf tidak bisa belanja: keranjang tamu dikosongkan saat staf masuk
        $this->post('/logout');
        $this->post('/keranjang/produk/2', ['quantity' => 1]);
        $this->post('/login', ['email' => 'staf@yunusfotokopi.test', 'password' => 'password'])
            ->assertRedirect(route('admin.dashboard'));
        $this->assertEmpty(session('cart', []));
    }

    public function test_payment_panel_offers_pay_now_or_at_store(): void
    {
        // YC-20261129-002: milik akun pelanggan demo, belum bayar, tidak wajib bayar dulu
        $order = Order::where('invoice_number', 'YC-20261129-002')->first();
        $this->actingAs($order->customer);

        $this->get('/lacak?invoice=YC-20261129-002')->assertOk()
            ->assertSee('Mau bayar dengan cara apa?')
            ->assertSee('Bayar sekarang')
            ->assertSee('Bayar saat pesanan tiba')
            ->assertSee('saat kurir datang');

        $order->update(['delivery_method' => 'pickup']);
        $this->get('/lacak?invoice=YC-20261129-002')
            ->assertSee('Bayar saat ambil di toko')
            ->assertSee('di kasir dan bayar', false);
    }

    public function test_status_change_after_hours_needs_confirmation_and_is_logged(): void
    {
        config(['yucopy.hours.open' => '07:00', 'yucopy.hours.close' => '21:00']);
        \Illuminate\Support\Carbon::setTestNow(now()->setTime(22, 30));

        $order = $this->placeOrderAsCustomer([['/keranjang/produk/1', ['quantity' => 1]]]);
        $this->actingAs($this->staf)->get("/admin/orders/{$order->id}")
            ->assertSee('Toko sedang tutup.')->assertSee('Saya sedang bekerja di luar jam buka');

        // Tanpa konfirmasi → ditolak, status tetap
        $this->patch("/admin/orders/{$order->id}/status", ['status' => 'diproses'])->assertSessionHas('error');
        $this->assertSame('menunggu', $order->fresh()->status);

        // Dengan konfirmasi → boleh, tercatat
        $this->patch("/admin/orders/{$order->id}/status", ['status' => 'diproses', 'after_hours' => 1])->assertSessionHas('success');
        $this->assertSame('diproses', $order->fresh()->status);
        $this->assertTrue($order->logs()->where('message', 'like', '%(di luar jam buka)%')->exists());

        // Saat buka → tanpa konfirmasi, tanpa banner
        \Illuminate\Support\Carbon::setTestNow(now()->setTime(10, 0));
        $this->get("/admin/orders/{$order->id}")->assertDontSee('Toko sedang tutup.');
        $this->patch("/admin/orders/{$order->id}/status", ['status' => 'siap_diambil'])->assertSessionHas('success');
        \Illuminate\Support\Carbon::setTestNow();
    }

    // Batal oleh pemesan ----------------------------------------------------------

    public function test_customer_can_cancel_own_waiting_order_only(): void
    {
        $order = $this->placeOrderAsCustomer([['/keranjang/produk/1', ['quantity' => 3]]]);
        $this->post("/pesanan/{$order->invoice_number}/batal", ['reason' => 'Salah pesan'])->assertSessionHas('success');
        $this->assertSame('dibatalkan', $order->fresh()->status);
        $this->assertEquals(120, Product::find(1)->stock);

        // Sudah diproses → tidak bisa
        $other = $this->placeOrderAsCustomer([['/keranjang/produk/1', ['quantity' => 1]]]);
        $other->update(['status' => 'diproses']);
        $this->post("/pesanan/{$other->invoice_number}/batal")->assertSessionHas('error');

        // Sudah kirim bukti bayar → tidak bisa (hubungi toko)
        $paid = $this->placeOrderAsCustomer([['/keranjang/produk/1', ['quantity' => 1]]]);
        $this->post("/bayar/{$paid->invoice_number}", ['method' => 'qris', 'proof' => UploadedFile::fake()->image('b.jpg')]);
        $this->post("/pesanan/{$paid->invoice_number}/batal")->assertSessionHas('error');

        // Orang lain tanpa verifikasi → 403
        $this->flushSession();
        auth()->logout();
        $this->post("/pesanan/{$other->invoice_number}/batal")->assertForbidden();
    }

    // Akun: lupa password & profil -------------------------------------------------

    public function test_forgot_password_flow(): void
    {
        \Illuminate\Support\Facades\Notification::fake();

        $this->post('/lupa-password', ['email' => 'tidakada@test.id'])->assertSessionHas('success'); // tidak membocorkan
        $this->post('/lupa-password', ['email' => 'pelanggan@yunusfotokopi.test'])->assertSessionHas('success');

        $token = null;
        \Illuminate\Support\Facades\Notification::assertSentTo($this->pelanggan, \Illuminate\Auth\Notifications\ResetPassword::class,
            function ($notification) use (&$token) { $token = $notification->token; return true; });

        $this->get("/reset-password/{$token}?email=pelanggan@yunusfotokopi.test")->assertOk()->assertSee('Buat password baru');
        $this->post('/reset-password', ['token' => 'salah', 'email' => 'pelanggan@yunusfotokopi.test', 'password' => 'passwordbaru', 'password_confirmation' => 'passwordbaru'])
            ->assertSessionHasErrors('email');
        $this->post('/reset-password', ['token' => $token, 'email' => 'pelanggan@yunusfotokopi.test', 'password' => 'passwordbaru', 'password_confirmation' => 'passwordbaru'])
            ->assertRedirect(route('login'));

        $this->post('/login', ['email' => 'pelanggan@yunusfotokopi.test', 'password' => 'passwordbaru'])->assertRedirect(route('products'));
    }

    public function test_profile_update_and_change_password(): void
    {
        $this->actingAs($this->pelanggan);
        $this->get('/profil')->assertOk()->assertSee('Ganti password');
        $this->put('/profil', ['name' => 'Rina Ayu', 'email' => 'staf@yunusfotokopi.test', 'phone' => '0857'])->assertSessionHasErrors('email');
        $this->put('/profil', ['name' => 'Rina Ayu', 'email' => 'rina@test.id', 'phone' => '081299998888'])->assertSessionHas('success');
        $this->assertSame('081299998888', $this->pelanggan->fresh()->phone);

        $this->put('/profil/password', ['current_password' => 'salah', 'password' => 'baru12345', 'password_confirmation' => 'baru12345'])
            ->assertSessionHasErrors('current_password');
        $this->put('/profil/password', ['current_password' => 'password', 'password' => 'baru12345', 'password_confirmation' => 'baru12345'])
            ->assertSessionHas('success');
        $this->assertTrue(\Illuminate\Support\Facades\Hash::check('baru12345', $this->pelanggan->fresh()->password));

        $this->actingAs($this->staf)->get('/profil')->assertOk(); // staf juga punya profil
    }

    // Jam buka & perkiraan jadi -----------------------------------------------------

    public function test_store_hours_and_ready_estimate(): void
    {
        config(['yucopy.hours' => ['open' => '07:00', 'close' => '21:00', 'closed_days' => [7]]]);
        $sat = \Illuminate\Support\Carbon::parse('2026-12-05 22:30'); // Sabtu malam, toko tutup
        $this->assertFalse(\App\Support\StoreHours::isOpenAt($sat));
        // Minggu tutup → buka Senin 07.00 → perkiraan jadi 09.00
        $this->assertSame('2026-12-07 07:00', \App\Support\StoreHours::nextOpening($sat)->format('Y-m-d H:i'));
        $this->assertSame('2026-12-07 09:00', \App\Support\StoreHours::suggestReady($sat)->format('Y-m-d H:i'));
        // Senin 20.00: 2 jam melewati jam tutup → Selasa 09.00
        $this->assertSame('2026-12-08 09:00', \App\Support\StoreHours::suggestReady(\Illuminate\Support\Carbon::parse('2026-12-07 20:00'))->format('Y-m-d H:i'));

        $this->travelTo($sat);
        $this->actingAs($this->pelanggan)->post('/keranjang/produk/1', ['quantity' => 1]);
        $this->get('/checkout')->assertSee('Toko sedang tutup');
    }
}
