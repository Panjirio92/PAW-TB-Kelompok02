<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Models\Product;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class ProductController extends Controller
{
    /**
     * Daftar produk ATK (pemilik & staf) dengan pencarian, filter, dan urutan.
     */
    public function index(Request $request)
    {
        $query = Product::with('category');

        // 1. Pencarian nama / kode
        if ($request->filled('search')) {
            $search = $request->input('search');
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                  ->orWhere('code', 'like', "%{$search}%");
            });
        }

        // 2. Filter kategori
        if ($request->filled('category')) {
            $query->where('category_id', $request->input('category'));
        }

        // 3. Filter status stok
        if ($request->input('stock') === 'low') {
            $query->lowStock();
        } elseif ($request->input('stock') === 'empty') {
            $query->where('stock', '<=', 0);
        }

        // 4. Urutan
        switch ($request->input('sort')) {
            case 'price_asc':
                $query->orderBy('price');
                break;
            case 'price_desc':
                $query->orderByDesc('price');
                break;
            case 'stock_asc':
                $query->orderBy('stock');
                break;
            case 'stock_desc':
                $query->orderByDesc('stock');
                break;
            case 'code_asc':
                $query->orderBy('code');
                break;
            default:
                $query->latest();
                break;
        }

        $products = $query->paginate(10)->withQueryString();
        $categories = Category::orderBy('name')->get();

        return view('admin.products.index', compact('products', 'categories'));
    }

    public function create()
    {
        $categories = Category::orderBy('name')->get();

        return view('admin.products.create', compact('categories'));
    }

    public function store(Request $request)
    {
        $validated = $this->validateProduct($request);

        // Simpan gambar ke storage/app/public/products
        if ($request->hasFile('image')) {
            $validated['image'] = $request->file('image')->store('products', 'public');
        }

        Product::create($validated);

        return redirect()->route('admin.products.index')
            ->with('success', 'Produk berhasil ditambahkan!');
    }

    public function edit(Product $product)
    {
        $categories = Category::orderBy('name')->get();

        return view('admin.products.edit', compact('product', 'categories'));
    }

    public function update(Request $request, Product $product)
    {
        $validated = $this->validateProduct($request, $product);

        if ($request->hasFile('image')) {
            // Ganti gambar: hapus file lama dulu
            if ($product->image) {
                Storage::disk('public')->delete($product->image);
            }
            $validated['image'] = $request->file('image')->store('products', 'public');
        } elseif ($request->boolean('remove_image') && $product->image) {
            Storage::disk('public')->delete($product->image);
            $validated['image'] = null;
        } else {
            unset($validated['image']); // pertahankan gambar lama
        }

        $product->update($validated);

        return redirect()->route('admin.products.index')
            ->with('success', 'Produk berhasil diperbarui!');
    }

    /**
     * Produk yang sudah pernah dipesan tidak boleh dihapus (riwayat transaksi harus utuh).
     */
    public function destroy(Product $product)
    {
        if ($product->orderItems()->exists()) {
            return back()->with('error', "Produk \"{$product->name}\" sudah ada di riwayat pesanan sehingga tidak bisa dihapus. Ubah stoknya menjadi 0 saja.");
        }

        if ($product->image) {
            Storage::disk('public')->delete($product->image);
        }

        $product->delete();

        return redirect()->route('admin.products.index')
            ->with('success', 'Produk berhasil dihapus!');
    }

    /**
     * Tambah stok masuk (bisa dilakukan pemilik & staf).
     */
    public function addStock(Request $request, Product $product)
    {
        $request->validate([
            'added_stock' => 'required|integer|min:1|max:10000',
        ], [
            'added_stock.required' => 'Jumlah stok masuk wajib diisi.',
            'added_stock.integer'  => 'Jumlah stok masuk harus berupa angka.',
            'added_stock.min'      => 'Jumlah stok masuk minimal 1.',
            'added_stock.max'      => 'Jumlah stok masuk maksimal 10.000 sekali input.',
        ]);

        $product->increment('stock', $request->added_stock);

        return back()->with('success', "Stok {$product->name} bertambah {$request->added_stock}. Stok sekarang: {$product->stock}.");
    }

    private function validateProduct(Request $request, ?Product $product = null): array
    {
        return $request->validate([
            'category_id' => 'required|exists:categories,id',
            'code'        => 'required|string|max:30|unique:products,code,' . ($product->id ?? 'NULL'),
            'name'        => 'required|string|max:150',
            'price'       => 'required|numeric|min:0',
            'stock'       => 'required|integer|min:0',
            'unit'        => 'required|string|max:30',
            'image'       => 'nullable|image|mimes:jpg,jpeg,png,webp|max:2048',
        ], [
            'category_id.required' => 'Kategori wajib dipilih.',
            'category_id.exists'   => 'Kategori tidak ditemukan.',
            'code.required'        => 'Kode produk wajib diisi.',
            'code.unique'          => 'Kode produk sudah dipakai.',
            'code.max'             => 'Kode produk maksimal 30 karakter.',
            'name.required'        => 'Nama produk wajib diisi.',
            'name.max'             => 'Nama produk maksimal 150 karakter.',
            'price.required'       => 'Harga wajib diisi.',
            'price.numeric'        => 'Harga harus berupa angka.',
            'price.min'            => 'Harga tidak boleh negatif.',
            'stock.required'       => 'Stok wajib diisi.',
            'stock.integer'        => 'Stok harus berupa angka bulat.',
            'stock.min'            => 'Stok tidak boleh negatif.',
            'unit.required'        => 'Satuan wajib diisi.',
            'image.image'          => 'File harus berupa gambar.',
            'image.mimes'          => 'Format gambar harus JPG, PNG, atau WEBP.',
            'image.max'            => 'Ukuran gambar maksimal 2 MB.',
        ]);
    }
}
