<?php

use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Auth;

Route::get('/', function () {
    return view('welcome');
});

// Language switcher route - works in both web and admin panel
Route::middleware(['web'])->group(function () {
    Route::get('/switch-language/{locale}', function ($locale) {
        if (in_array($locale, ['ar', 'en'])) {
            session()->put('locale', $locale);
            
            if (Auth::check()) {
                Auth::user()->update(['locale' => $locale]);
            }
        }
        
        // Get the referer URL or default to admin panel
        $redirectUrl = request()->header('Referer') ?? url('/admin');
        
        return redirect($redirectUrl);
    })->name('switch-language');
});

// Terms and Privacy routes
Route::view('/terms', 'pages.terms')->name('terms');
Route::view('/privacy', 'pages.privacy')->name('privacy');

// Group invite deep link fallback page
Route::get('/join/{code}', function (string $code) {
    $baseUrl = rtrim((string) config('app.season.invite_base_url', 'https://seasonksa.com'), '/');

    return view('join', [
        'code' => $code,
        'inviteUrl' => "{$baseUrl}/join/{$code}",
        'playStoreUrl' => (string) config('app.season.play_store_url', ''),
        'appStoreUrl' => (string) config('app.season.app_store_url', ''),
    ]);
})->name('groups.join');

// Apple App Site Association served with application/json Content-Type
Route::get('/.well-known/apple-app-site-association', function () {
    $path = public_path('.well-known/apple-app-site-association');

    abort_unless(is_file($path), 404);

    return response()->file($path, [
        'Content-Type' => 'application/json',
    ]);
});
