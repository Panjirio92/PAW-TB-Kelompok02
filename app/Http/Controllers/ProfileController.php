<?php

namespace App\Http\Controllers;

use App\Rules\PersonName;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Profil untuk semua role: ubah nama, email, nomor WA, dan password sendiri.
 */
class ProfileController extends Controller
{
    public function edit(Request $request)
    {
        return view('profile', ['user' => $request->user()]);
    }

    public function update(Request $request)
    {
        $user = $request->user();

        $validated = $request->validate([
            'name'  => ['required', 'string', 'max:100', new PersonName],
            'email' => ['required', 'email', 'max:100', Rule::unique('users', 'email')->ignore($user->id)],
            'phone' => [$user->role === 'pelanggan' ? 'required' : 'nullable', 'string', 'max:20'],
        ], [
            'name.required'  => 'Nama wajib diisi.',
            'email.required' => 'Email wajib diisi.',
            'email.email'    => 'Format email tidak valid.',
            'email.unique'   => 'Email sudah dipakai akun lain.',
            'phone.required' => 'Nomor WhatsApp wajib diisi agar toko bisa menghubungi Anda.',
        ]);

        $user->update($validated);

        return back()->with('success', 'Profil diperbarui.');
    }

    public function updatePassword(Request $request)
    {
        $request->validate([
            'current_password' => 'required|current_password',
            'password'         => 'required|string|min:8|confirmed|different:current_password',
        ], [
            'current_password.required'         => 'Isi password lama.',
            'current_password.current_password' => 'Password lama salah.',
            'password.required'                 => 'Isi password baru.',
            'password.min'                      => 'Password baru minimal 8 karakter.',
            'password.confirmed'                => 'Konfirmasi password baru tidak cocok.',
            'password.different'                => 'Password baru harus berbeda dari password lama.',
        ]);

        $request->user()->update(['password' => $request->password]);

        return back()->with('success', 'Password diganti.');
    }
}
