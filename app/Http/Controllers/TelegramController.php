<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Telegram\Bot\Api;
use App\Models\User;
use App\Models\UserFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use App\Mail\VerifyEmail;
use Illuminate\Support\Facades\Cache;
use Smalot\PdfParser\Parser as PdfParser;
use PhpOffice\PhpWord\IOFactory as WordIOFactory;
use Illuminate\Support\Facades\Storage;

class TelegramController extends Controller
{
    private $telegram;

    public function __construct()
    {
        $this->telegram = new Api(config('services.telegram-bot-api.token'));
    }

    private function sendBotMessage(User $user, string $text, string $type = 'info', string $defaultName = 'مستخدم')
    {
        $icons = [
            'info'    => 'ℹ️',
            'success' => '✅',
            'warning' => '⚠️',
            'error'   => '❌',
            'upload'  => '📤',
            'files'   => '📂',
        ];

        $icon = $icons[$type] ?? 'ℹ️';
        $displayName = $user->name ?: $user->email ?: $defaultName;

        if ($user->status === 'verified') {
            $message = "💚 <b>مرحباً {$displayName}</b>\n{$icon} {$text}";
        } else {
            $message = "👋 <b>{$displayName}</b>\n{$icon} {$text}";
        }

        $this->telegram->sendMessage([
            'chat_id' => $user->telegram_id,
            'text' => $message,
            'parse_mode' => 'HTML'
        ]);
    }

    public function handle(Request $request)
    {
        $update = $this->telegram->getWebhookUpdate();

        if (!$update->getMessage()) {
            return response('ok', 200);
        }

        $chat    = $update->getMessage()->getChat();
        $chatId  = $chat->getId();
        $from    = $update->getMessage()->getFrom();
        $telegramName = trim(($from->getFirstName() ?? '') . ' ' . ($from->getLastName() ?? '')) ?: ($from->getUsername() ?? 'مستخدم');
        $text = trim($update->getMessage()->getText() ?? '');

        $user = User::firstOrCreate(
            ['telegram_id' => $chatId],
            ['status' => 'new', 'email' => '', 'name' => $telegramName]
        );

        $cacheKey = "bot_user_{$chatId}_awaiting";

        // -- معالجة أوامر التسجيل --

        if ($text === '/start') {
            if ($user->status === 'verified') {
                $this->sendBotMessage($user, "الأوامر المتاحة:\n/uploadfile\n/viewfiles\n/translate", 'info', $telegramName);
            } else {
                Cache::forget($cacheKey);
                $this->sendBotMessage($user, "أهلاً بك! الرجاء إدخال بريدك الإلكتروني:", 'info', $telegramName);
                Cache::put($cacheKey, 'awaiting_email', now()->addMinutes(10));
            }
            return response('ok', 200);
        }

        if (Cache::get($cacheKey) === 'awaiting_email') {
            if (!filter_var($text, FILTER_VALIDATE_EMAIL)) {
                $this->sendBotMessage($user, "البريد الإلكتروني غير صحيح، الرجاء إدخال بريد صحيح:", 'error', $telegramName);
                return response('ok', 200);
            }
            $user->email = $text;
            $user->save();

            Cache::put($cacheKey, 'awaiting_password', now()->addMinutes(10));
            $this->sendBotMessage($user, "شكرًا. الآن الرجاء إدخال كلمة المرور:", 'info', $telegramName);
            return response('ok', 200);
        }

        if (Cache::get($cacheKey) === 'awaiting_password') {
            $user->password = Hash::make($text);
            $user->verification_token = User::createVerificationToken();
            $user->status = 'pending_verification';
            $user->save();

            Mail::to($user->email)->send(new VerifyEmail($user));

            Cache::forget($cacheKey);
            $this->sendBotMessage($user, "تم تسجيل بياناتك ✅\nتم إرسال رسالة تحقق على بريدك الإلكتروني. يرجى تأكيد البريد للمتابعة.", 'success', $telegramName);
            return response('ok', 200);
        }

        // -- التأكد من حالة التحقق --
        if ($user->status !== 'verified') {
            $this->sendBotMessage($user, "يرجى تأكيد بريدك الإلكتروني أولاً. إذا لم تستلم البريد، اكتب /start لإعادة المحاولة.", 'warning', $telegramName);
            return response('ok', 200);
        }

        // -- أوامر رفع الملفات --

        if ($text === '/uploadfile') {
            Cache::put($cacheKey, 'awaiting_file', now()->addMinutes(10));
            $this->sendBotMessage($user, "يرجى إرسال ملف PDF أو Word لا يزيد عن 20 صفحة وحجمه أقل من 5 ميجابايت.", 'upload', $telegramName);
            return response('ok', 200);
        }

        // استقبال الملف (document) أثناء انتظار رفع الملف
        if ($update->getMessage()->getDocument() && Cache::get($cacheKey) === 'awaiting_file') {
            $document = $update->getMessage()->getDocument();
            $fileName = $document->getFileName();
            $fileId = $document->getFileId();
            $extension = strtolower(pathinfo($fileName, PATHINFO_EXTENSION));
            $allowedExtensions = ['pdf', 'docx', 'doc'];

            if (!in_array($extension, $allowedExtensions)) {
                $this->sendBotMessage($user, "نوع الملف غير مدعوم. يرجى إرسال ملف PDF أو Word فقط.", 'error', $telegramName);
                return response('ok', 200);
            }

            // تحميل الملف من تيليجرام
            $file = $this->telegram->getFile(['file_id' => $fileId]);
            $filePath = $file->getFilePath();
            $fileUrl = "https://api.telegram.org/file/bot" . config('services.telegram-bot-api.token') . "/" . $filePath;

            $tempFilePath = storage_path('app/temp/' . uniqid() . '_' . $fileName);
            @mkdir(dirname($tempFilePath), 0777, true);
            file_put_contents($tempFilePath, file_get_contents($fileUrl));

            $fileSizeMB = round(filesize($tempFilePath) / 1024 / 1024, 2);

            if ($fileSizeMB > 5) {
                unlink($tempFilePath);
                $this->sendBotMessage($user, "حجم الملف كبير جداً (أكبر من 5 ميجابايت). الرجاء إرسال ملف أصغر.", 'error', $telegramName);
                return response('ok', 200);
            }

            $pageCount = 0;
            if ($extension === 'pdf') {
                $parser = new PdfParser();
                $pdf = $parser->parseFile($tempFilePath);
                $details = $pdf->getDetails();
                $pageCount = $details['Pages'] ?? 0;
            } elseif (in_array($extension, ['doc', 'docx'])) {
                $phpWord = WordIOFactory::load($tempFilePath);
                $pageCount = method_exists($phpWord, 'getSections') ? count($phpWord->getSections()) : 0;
            }

            if ($pageCount > 20) {
                unlink($tempFilePath);
                $this->sendBotMessage($user, "عدد صفحات الملف أكبر من 20 صفحة. يرجى إرسال ملف أصغر.", 'error', $telegramName);
                return response('ok', 200);
            }

            // حفظ الملف في التخزين الدائم
            $storedPath = 'user_files/' . $chatId . '/' . uniqid() . '_' . $fileName;
            Storage::put($storedPath, file_get_contents($tempFilePath));
            unlink($tempFilePath);

            // تخزين بيانات الملف في DB
            UserFile::create([
                'user_id' => $user->id,
                'file_name' => $fileName,
                'file_path' => $storedPath,
                'file_size' => $fileSizeMB . ' MB',
                'page_count' => $pageCount,
            ]);

            Cache::forget($cacheKey);
            $this->sendBotMessage($user, "تم رفع الملف بنجاح!\nالاسم: {$fileName}\nعدد الصفحات: {$pageCount}\nالحجم: {$fileSizeMB} ميجابايت", 'success', $telegramName);
            return response('ok', 200);
        }

        // -- عرض الملفات --
        if ($text === '/viewfiles') {
            $files = $user->files()->get();
            if ($files->isEmpty()) {
                $this->sendBotMessage($user, "لا توجد ملفات محفوظة.", 'info', $telegramName);
            } else {
                $message = "ملفاتك:\n";
                foreach ($files as $file) {
                    $message .= "• {$file->file_name} - {$file->page_count} صفحات - {$file->file_size}\n";
                }
                $this->sendBotMessage($user, $message, 'files', $telegramName);
            }
            return response('ok', 200);
        }

        // الأوامر غير المعروفة
        $this->sendBotMessage($user, "أمر غير معروف.", 'warning', $telegramName);
        return response('ok', 200);
    }
}
