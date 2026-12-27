<!doctype html>
<html lang="ar" dir="rtl">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex"><title>متابعة الدفع — بساتين الكرز</title>
<style>body{margin:0;background:#fffcf6;color:#302b2a;font-family:Tahoma,Arial,sans-serif;line-height:1.9}main{max-width:480px;margin:10vh auto;padding:32px;text-align:center}img{width:100px}a{display:block;background:#781337;color:white;padding:14px;border-radius:16px;text-decoration:none;margin:24px 0}p{color:#665d58}</style></head>
<body><main><img src="{{ asset('images/brand/symbol.png') }}" alt="بساتين الكرز"><h1>لنراجع حالة طلبك</h1><p>الرجوع من صفحة الدفع لا يعني تأكيد الدفع. افتح طلبك للتحقق من النتيجة لدى بوابة الدفع.</p>
<a href="{{ route('shop', $orderId ? ['order' => $orderId] : []) }}">العودة إلى الطلب في الموقع</a>
<p>إذا بدأت الطلب من تطبيق الهاتف، يمكنك العودة إليه واختيار «التحقق من نتيجة الدفع» من تفاصيل الطلب.</p></main></body></html>
