<?php

namespace App\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

final class OdooClient
{
    public const LOCAL_FILE = 'integrations/odoo.enc';

    private string $url;

    private string $key;

    private string $database;

    public function __construct(#[\SensitiveParameter] ?array $settings = null)
    {
        if ($settings === null && OdooKeyStore::managed()) {
            try {
                $settings = OdooKeyStore::read();
                if (OdooKeyStore::database() && empty($settings['renewed'])) {
                    $settings = [];
                }
            } catch (OdooException) {
                $settings = [];
            }
        }
        $settings ??= config('odoo');
        $this->url = rtrim(trim((string) ($settings['url'] ?? '')), '/');
        $this->key = trim((string) ($settings['key'] ?? ''));
        $this->database = trim((string) ($settings['database'] ?? ''));
    }

    public function configured(): bool
    {
        $url = $this->url;
        $key = $this->key;

        return filter_var($url, FILTER_VALIDATE_URL)
            && preg_match('~\Ahttps://[a-z0-9.-]+(?::[0-9]+)?\z~iD', $url)
            && $key !== '' && ! preg_match('/[\x00-\x20\x7f]/', $key)
            && ! preg_match('/[\r\n]/', $this->database);
    }

    public function check(): int
    {
        $context = $this->request('res.users/context_get', []);
        if (! is_array($context) || ! is_int($context['uid'] ?? null) || $context['uid'] < 1) {
            throw new OdooException('لم يُرجع النظام هوية مستخدم الربط. تحقق من الإصدار وقاعدة البيانات.');
        }

        return $context['uid'];
    }

    public function verifyQuoteUser(): void
    {
        $expected = config('odoo.quote_user_id');
        if ($expected && $this->check() !== $expected) {
            throw new OdooException('مفتاح Odoo يخص مستخدمًا آخر. استخدم مفتاح حساب المبيعات المحدد للمتجر.');
        }
    }

    public function source(): string
    {
        return hash('sha256', strtolower($this->url)."\n".$this->database);
    }

    public function createQuotation(array $values, int $company): int
    {
        if (! config('odoo.send_quotes') || ! config('odoo.partner_id') || ($values['partner_id'] ?? null) !== config('odoo.partner_id')) {
            throw new OdooException('إرسال عروض الأسعار معطل.');
        }
        $ids = $this->request('sale.order/create', ['vals_list' => [$values], 'context' => [
            'allowed_company_ids' => [$company], 'mail_create_nosubscribe' => true, 'tracking_disable' => true,
        ]]);
        if (! is_array($ids) || count($ids) !== 1 || ! is_int($ids[0] ?? null) || $ids[0] < 1) {
            throw new OdooException('تعذر التأكد من إنشاء عرض السعر. راجع Odoo قبل أي محاولة أخرى.');
        }

        return $ids[0];
    }

    public function search(string $model, array $domain, array $fields, int $limit, array $context = []): array
    {
        $rows = $this->request($model.'/search_read', compact('domain', 'fields', 'limit', 'context') + ['order' => 'id asc']);
        if (! is_array($rows) || ! array_is_list($rows)) {
            throw new OdooException('تعذرت قراءة سجلات النظام.');
        }
        foreach ($rows as $row) {
            if (! is_array($row) || ! is_int($row['id'] ?? null) || $row['id'] < 1 || array_diff($fields, array_keys($row))) {
                throw new OdooException('بعض الحقول المطلوبة غير متاحة في النظام.');
            }
        }

        return $rows;
    }

    public function generateKey(string $name, string $date): string
    {
        $key = $this->request('res.users.apikeys/generate', [
            'key' => $this->key, 'name' => $name, 'scope' => 'rpc', 'expiration_date' => $date,
        ]);
        if (! is_string($key) || ! preg_match('/\A[a-f0-9]{40}(?:_oak)?\z/', $key) || hash_equals($this->key, $key)) {
            throw new OdooException('تعذر التحقق من صيغة المفتاح الجديد.');
        }

        return $key;
    }

    public function retireKey(#[\SensitiveParameter] string $previous): void
    {
        if ($previous === '' || hash_equals($this->key, $previous)) {
            throw new OdooException('لا يمكن إلغاء المفتاح النشط.');
        }
        $this->request('res.users.apikeys/revoke', ['key' => $previous]);
    }

    private function request(string $path, #[\SensitiveParameter] array $body): mixed
    {
        if (! $this->configured()) {
            throw new OdooException('أكمل إعداد عنوان Odoo الآمن ومفتاح الربط على الخادم أولًا.');
        }
        $url = $this->url;
        $db = $this->database;
        $client = Http::asJson()->acceptJson()->withoutRedirecting()
            ->withUserAgent('Basateen-Al-Karaz/1.0')->connectTimeout(8)->timeout(in_array('image_1024', $body['fields'] ?? [], true) ? 40 : 15)
            ->withToken($this->key);
        $localCa = 'C:/Program Files/Git/mingw64/etc/ssl/certs/ca-bundle.crt';
        if (app()->isLocal() && PHP_OS_FAMILY === 'Windows' && ! ini_get('curl.cainfo') && is_readable($localCa)) {
            $client->withOptions(['verify' => $localCa]);
        }
        if ($db !== '') {
            $client->withHeaders(['X-Odoo-Database' => $db]);
        }
        if (array_key_exists('context', $body)) {
            $body['context'] = (object) $body['context'];
        }
        try {
            $response = $client->withBody(json_encode((object) $body, JSON_THROW_ON_ERROR), 'application/json')
                ->post($url.'/json/2/'.$path);
        } catch (ConnectionException) {
            throw new OdooException('تعذر الاتصال بخادم Odoo. تحقق من العنوان والشبكة.');
        }
        if (! $response->ok()) {
            $exception = $response->json('name');
            if ($exception === 'odoo.exceptions.AccessError') {
                if ($path === 'sale.order/create' && $response->status() === 403) {
                    throw new OdooException('رفض Odoo إنشاء المسودة. راجع صلاحيات المبيعات لمستخدم الربط.', 403);
                }
                throw new OdooException('لا يملك مستخدم الربط صلاحية قراءة هذه البيانات.', 403);
            }
            if ($response->status() === 404 && $path === 'stock.warehouse/search_read') {
                $message = $response->json('message');
                if (is_string($message) && str_contains($message, "the model 'stock.warehouse' does not exist")) {
                    throw new OdooException('نموذج المستودعات غير موجود في قاعدة Odoo المتصلة.', 404);
                }
                throw new OdooException(match ($exception) {
                    'odoo.exceptions.MissingError' => 'تعذّر العثور على سجل المستودع.',
                    'werkzeug.exceptions.NotFound' => 'لم يُتح Odoo مسار قراءة المستودعات لهذا الحساب.',
                    default => 'طلب المستودعات غير متاح (HTTP 404).',
                }, 404);
            }
            throw new OdooException(match ($response->status()) {
                401 => 'رفض Odoo مفتاح الربط. تحقق من صلاحيته واسم القاعدة.',
                403 => 'مستخدم الربط لا يملك الصلاحية المطلوبة.',
                404 => 'مسار JSON-2 غير متاح. راجع العنوان وإصدار Odoo والتطبيقات المثبتة.',
                429 => 'تم بلوغ حد الطلبات. حاول لاحقًا.',
                default => 'تعذر تنفيذ الطلب في Odoo (HTTP '.$response->status().').',
            }, $response->status());
        }

        return $response->json();
    }
}
