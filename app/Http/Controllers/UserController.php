<?php

namespace App\Http\Controllers;

use App\Rules\PersonName;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class UserController extends Controller
{
    /**
     * Daftar pengguna (khusus pemilik) + pencarian, filter role, urutan.
     */
    public function index(Request $request)
    {
        $query = User::withCount('orders');

        if ($request->filled('search')) {
            $search = $request->input('search');
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                  ->orWhere('email', 'like', "%{$search}%")
                  ->orWhere('phone', 'like', "%{$search}%");
            });
        }

        if ($request->filled('role')) {
            $query->where('role', $request->input('role'));
        }

        switch ($request->input('sort')) {
            case 'name_asc':
                $query->orderBy('name');
                break;
            case 'oldest':
                $query->oldest();
                break;
            default:
                $query->latest();
                break;
        }

        $users = $query->paginate(10)->withQueryString();

        return view('admin.users.index', compact('users'));
    }

    public function create()
    {
        return view('admin.users.create');
    }

    public function store(Request $request)
    {
        User::create($this->validateUser($request));

        return redirect()->route('admin.users.index')
            ->with('success', 'Pengguna berhasil ditambahkan!');
    }

    public function edit(User $user)
    {
        return view('admin.users.edit', compact('user'));
    }

    public function update(Request $request, User $user)
    {
        $validated = $this->validateUser($request, $user);

        // Password kosong → tidak diubah
        if (empty($validated['password'])) {
            unset($validated['password']);
        }

        // Pemilik tidak boleh menurunkan role dirinya sendiri (agar tidak terkunci dari menu pemilik)
        if ($user->id === $request->user()->id && $validated['role'] !== 'pemilik') {
            return back()->withInput()->with('error', 'Anda tidak bisa mengubah role akun Anda sendiri.');
        }

        $user->update($validated);

        return redirect()->route('admin.users.index')
            ->with('success', 'Data pengguna berhasil diperbarui!');
    }

    public function destroy(Request $request, User $user)
    {
        if ($user->id === $request->user()->id) {
            return back()->with('error', 'Anda tidak bisa menghapus akun Anda sendiri.');
        }

        // Riwayat pesanan tetap ada (customer_id / staff_id menjadi NULL)
        $user->delete();

        return redirect()->route('admin.users.index')
            ->with('success', 'Pengguna berhasil dihapus!');
    }

    private function validateUser(Request $request, ?User $user = null): array
    {
        return $request->validate([
            'name'     => ['required', 'string', 'max:100', new PersonName],
            'email'    => ['required', 'email', 'max:100', Rule::unique('users', 'email')->ignore($user?->id)],
            'phone'    => 'nullable|string|max:20',
            'role'     => ['required', Rule::in(User::ROLES)],
            // Wajib saat tambah, opsional saat edit
            'password' => [$user ? 'nullable' : 'required', 'string', 'min:8', 'confirmed'],
        ], [
            'name.required'      => 'Nama wajib diisi.',
            'email.required'     => 'Email wajib diisi.',
            'email.email'        => 'Format email tidak valid.',
            'email.unique'       => 'Email sudah dipakai pengguna lain.',
            'role.required'      => 'Role wajib dipilih.',
            'role.in'            => 'Role tidak valid.',
            'password.required'  => 'Password wajib diisi.',
            'password.min'       => 'Password minimal 8 karakter.',
            'password.confirmed' => 'Konfirmasi password tidak cocok.',
        ]);
    }
}
