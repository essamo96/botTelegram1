<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Auth\TelegramBotController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\UserManagementController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\TelegramController;
use App\Models\User;

// صفحة البداية
Route::get('/', function () {
    return redirect()->route('dashboard');
});

// داشبورد
Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');

    // إدارة المستخدمين
    // Route::get('/users', [UserManagementController::class, 'index'])->name('users.index');
    // Route::get('/users/{user}', [UserManagementController::class, 'show'])->name('users.show');
    // Route::post('/users/{user}/toggle-role', [UserManagementController::class, 'toggleRole'])->name('users.toggleRole');

    // الملف الشخصي
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');
});
Route::get('/verify-email/{token}', function ($token) {
    $user = User::where('verification_token', $token)->first();
    if (!$user) {
        return "رابط التحقق غير صالح أو منتهي الصلاحية.";
    }
    $user->status = 'verified';
    $user->verification_token = null;
    $user->save();

    // بعد التأكيد، يمكن إرسال رسالة تلجرام تخبره بالتفعيل (اختياري)
    $telegram = new \Telegram\Bot\Api(config('services.telegram-bot-api.token'));
    $telegram->sendMessage([
        'chat_id' => $user->telegram_id,
        'text' => "تم تأكيد بريدك الإلكتروني بنجاح! يمكنك الآن استخدام الأوامر:\n/uploadfile\n/viewfiles"
    ]);

    // عرض صفحة تأكيد جميلة (اختياري)
    return view('verify-email-success');
});
Route::post('/telegram/webhook', [TelegramController::class, 'handle']);


require __DIR__.'/auth.php';
