<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Password;

/**
 * Lupa password memakai fitur bawaan Laravel (tabel password_reset_tokens).
 * Email dikirim lewat MAIL_MAILER di .env. Saat demo lokal (MAIL_MAILER=log)
 * email ditulis ke storage/logs/laravel.log dan link-nya juga ditampilkan di layar.
 */
class PasswordResetController extends Controller
{
    private const MESSAGES = [
        Password::RESET_LINK_SENT => 'Jika email terdaftar, link untuk membuat password baru sudah dikirim. Cek kotak masuk atau folder spam.',
        Password::RESET_THROTTLED => 'Tunggu sebentar sebelum meminta link lagi.',
        Password::INVALID_TOKEN   => 'Link sudah kedaluwarsa atau sudah dipakai. Minta link baru.',
        Password::INVALID_USER    => 'Link tidak cocok dengan email ini.',
        Password::PASSWORD_RESET  => 'Password berhasil diganti. Silakan masuk dengan password baru.',
    ];

    public function showRequest()
    {
        return view('auth.forgot-password');
    }

    public function sendLink(Request $request)
    {
        $request->validate([
            'email' => 'required|email',
        ], [
            'email.required' => 'Email wajib diisi.',
            'email.email'    => 'Format email tidak valid.',
        ]);

        $demoLink = null;
        $status = Password::sendResetLink($request->only('email'), function (User $user, string $token) use (&$demoLink) {
            $user->sendPasswordResetNotification($token);
            $demoLink = route('password.reset', ['token' => $token, 'email' => $user->email]);
        });

        // Email tidak terdaftar tetap dijawab sama (tidak membocorkan email mana yang terdaftar)
        if ($status === Password::INVALID_USER) {
            $status = Password::RESET_LINK_SENT;
        }
        if ($status !== Password::RESET_LINK_SENT) {
            return back()->withInput()->withErrors(['email' => self::MESSAGES[$status] ?? 'Gagal mengirim link.']);
        }

        $redirect = back()->with('success', self::MESSAGES[$status]);

        // Mode demo lokal: email hanya masuk ke log, jadi tampilkan link-nya agar bisa diklik saat presentasi
        if ($demoLink && app()->isLocal() && config('mail.default') === 'log') {
            $redirect->with('demo_reset_link', $demoLink);
        }

        return $redirect;
    }

    public function showReset(Request $request, string $token)
    {
        return view('auth.reset-password', ['token' => $token, 'email' => $request->query('email')]);
    }

    public function reset(Request $request)
    {
        $request->validate([
            'token'    => 'required',
            'email'    => 'required|email',
            'password' => 'required|string|min:8|confirmed',
        ], [
            'email.required'     => 'Email wajib diisi.',
            'password.required'  => 'Password baru wajib diisi.',
            'password.min'       => 'Password minimal 8 karakter.',
            'password.confirmed' => 'Konfirmasi password tidak cocok.',
        ]);

        $status = Password::reset(
            $request->only('email', 'password', 'password_confirmation', 'token'),
            function (User $user, string $password) {
                $user->forceFill(['password' => $password])->save(); // cast "hashed" meng-hash otomatis
                event(new PasswordReset($user));
            }
        );

        if ($status !== Password::PASSWORD_RESET) {
            return back()->withInput($request->only('email'))->withErrors(['email' => self::MESSAGES[$status] ?? 'Gagal mengganti password.']);
        }

        return redirect()->route('login')->with('success', self::MESSAGES[$status]);
    }
}
