<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8" />
    <title>تأكيد البريد الإلكتروني</title>
    <style>
        a.confirm-button {
            display: inline-block;
            padding: 12px 25px;
            background-color: #3498db;
            color: white !important;
            text-decoration: none;
            border-radius: 5px;
            font-weight: bold;
        }
        a.confirm-button:hover {
            background-color: #2980b9;
        }
    </style>
</head>
<body>
    <h2>مرحباً، {{ $user->email }}</h2>
    <p>شكراً لتسجيلك. الرجاء الضغط على الزر أدناه لتأكيد بريدك الإلكتروني:</p>
    <p><a href="{{ $verificationUrl }}" class="confirm-button" target="_blank">تأكيد البريد الإلكتروني</a></p>
    <p>إذا لم تقم بطلب هذا التسجيل، يمكنك تجاهل هذه الرسالة.</p>
</body>
</html>
