<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class VerifyEmail extends Mailable
{
    use Queueable, SerializesModels;

    public $user; // المستخدم الذي سيتم إرسال الإيميل له
    public $verificationUrl; // رابط التحقق

    /**
     * Create a new message instance.
     */
    public function __construct($user)
    {
        $this->user = $user;
        // أنشئ رابط التحقق هنا (يستخدم التوكن الموجود في المستخدم)
        $this->verificationUrl = url('/verify-email/' . $this->user->verification_token);
    }

    /**
     * Get the message envelope.
     */
    public function envelope(): Envelope
    {
        return new Envelope(
            subject: 'تأكيد البريد الإلكتروني', // موضوع الرسالة بالعربي أو الإنجليزي
        );
    }

    /**
     * Get the message content definition.
     */
    public function content(): Content
    {
        return new Content(
            view: 'emails.verify-email', // نستخدم ملف عرض خاص للبريد الإلكتروني
        );
    }

    /**
     * Get the attachments for the message.
     */
    public function attachments(): array
    {
        return [];
    }
}
