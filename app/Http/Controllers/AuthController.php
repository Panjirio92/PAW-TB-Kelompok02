<?php

namespace App\Http\Controllers;

use App\Rules\PersonName;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Hash;

class AuthController extends Controller
{
    /**
     * Menampilkan form login.
     */
    public function showLogin()
    {
        return view('auth.login');
    }

    /**
     * Memproses login lalu mengarahkan sesuai role.
     */
    public function login(Request $request)
    {
        $credentials = $request->validate([
            'email'    => 'required|email',
            'password' => 'required|string',
        ], [
            'email.required'    => 'Email wajib diisi.',
            'email.email'       => 'Format email tidak valid.',
            'password.required' => 'Password wajib diisi.',
        ]);

        if (! Auth::attempt($credentials, $request->boolean('remember'))) {
            return back()
                ->withErrors(['email' => 'Email atau password salah.'])
                ->onlyInput('email');
        }

        // Cegah session fixation
        $request->session()->regenerate();

        $welcome = 'Selamat datang, ' . Auth::user()->name . '!';
        $carried = $this->carryGuestCart(Auth::user());
        if ($carried > 0) {
            return redirect()->intended(route('cart.index'))
                ->with('success', $welcome . ' ' . $this->carriedMessage($carried));
        }

        return redirect()->intended($this->homeFor(Auth::user()))
            ->with('success', $welcome);
    }

    /**
     * Menampilkan form registrasi pelanggan.
     */
    public function showRegister()
    {
        return view('auth.register');
    }

    /**
     * Registrasi akun baru. Role SELALU pelanggan (staf/pemilik dibuat oleh pemilik).
     */
    public function register(Request $request)
    {
        $validated = $request->validate([
            'name'     => ['required', 'string', 'max:100', new PersonName],
            'email'    => 'required|email|max:100|unique:users,email',
            'phone'    => 'required|string|max:20',
            'password' => 'required|string|min:8|confirmed',
        ], [
            'name.required'      => 'Nama wajib diisi.',
            'email.required'     => 'Email wajib diisi.',
            'email.email'        => 'Format email tidak valid.',
            'email.unique'       => 'Email sudah terdaftar.',
            'phone.required'     => 'Nomor WhatsApp wajib diisi.',
            'password.required'  => 'Password wajib diisi.',
            'password.min'       => 'Password minimal 8 karakter.',
            'password.confirmed' => 'Konfirmasi password tidak cocok.',
        ]);

        $user = User::create($validated + ['role' => 'pelanggan']);

        Auth::login($user);
        $request->session()->regenerate();

        $carried = $this->carryGuestCart($user);
        if ($carried > 0) {
            return redirect()->route('cart.index')
                ->with('success', 'Akun berhasil dibuat. ' . $this->carriedMessage($carried));
        }

        return redirect()->route('products')
            ->with('success', 'Akun berhasil dibuat. Selamat berbelanja!');
    }

    /**
     * Logout & hapus sesi.
     */
    public function logout(Request $request)
    {
        Auth::logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('home')->with('success', 'Anda telah keluar.');
    }

    /**
     * Halaman awal setelah login sesuai role.
     */
    /**
     * Keranjang tamu disimpan di session, jadi otomatis ikut setelah login, supaya pembeli yang klik
     * "Masuk" di halaman checkout tidak kehilangan barangnya. Staf/pemilik tidak bisa belanja,
     * jadi keranjangnya dikosongkan (beserta file unggahan). Mengembalikan jumlah item yang dibawa.
     */
    private function carryGuestCart(User $user): int
    {
        $cart = session('cart', []);
        if ($user->role === 'pelanggan') {
            return count($cart);
        }
        foreach ($cart as $item) {
            if (! empty($item['file'])) {
                Storage::disk('public')->delete($item['file']);
            }
        }
        session()->forget('cart');

        return 0;
    }

    private function carriedMessage(int $count): string
    {
        return "{$count} item dari keranjang sebelum masuk ikut dipindahkan ke akun ini. Hapus yang tidak jadi dibeli.";
    }

    private function homeFor(User $user): string
    {
        return $user->role === 'pelanggan'
            ? route('products')
            : route('admin.dashboard');
    }
}
