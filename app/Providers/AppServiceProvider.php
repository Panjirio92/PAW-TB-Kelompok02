<?php

namespace App\Providers;

use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Nama hari & bulan berbahasa Indonesia (mis. "1 Des") sesuai APP_LOCALE
        \Illuminate\Support\Carbon::setLocale(config('app.locale'));

        // Isi email lupa password dalam bahasa Indonesia
        \Illuminate\Auth\Notifications\ResetPassword::toMailUsing(function ($user, string $token) {
            $url = route('password.reset', ['token' => $token, 'email' => $user->email]);

            return (new \Illuminate\Notifications\Messages\MailMessage)
                ->subject('Buat password baru akun ' . config('yucopy.store.name'))
                ->greeting("Halo {$user->name},")
                ->line('Kami menerima permintaan untuk membuat password baru akun Anda.')
                ->action('Buat password baru', $url)
                ->line('Link ini berlaku ' . config('auth.passwords.users.expire') . ' menit.')
                ->line('Jika Anda tidak meminta ini, abaikan email ini. Password lama tetap berlaku.')
                ->salutation('Salam, ' . config('yucopy.store.name'));
        });
    }
}
