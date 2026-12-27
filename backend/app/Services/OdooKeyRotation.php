<?php

namespace App\Services;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Throwable;

final class OdooKeyRotation
{
    private const ERROR = 'odoo:rotation:warning';

    private const LEAD = 7 * 86400;

    public static function enabled(): bool
    {
        return OdooKeyStore::managed() && config('odoo.rotate_keys') === true;
    }

    public function run(bool $initialize = false): string
    {
        if (! self::enabled()) {
            throw new OdooException('التجديد غير مفعّل.');
        }

        return OdooKeyStore::locked(function () use ($initialize) {
            try {
                $result = $this->rotate(OdooKeyStore::read(), $initialize);
                Cache::forget(self::ERROR);

                return $result;
            } catch (Throwable $e) {
                $reason = match ($e->getCode()) {
                    401 => 'رفض أودو المفتاح. تحقّق من صلاحيته وأعد ربط الحساب عند الحاجة.',
                    403 => 'رفض أودو الصلاحية. راجع إعداد إدارة المفاتيح وصلاحيات الحساب.',
                    404 => 'لم يتوفر مسار إدارة المفاتيح في أودو.',
                    409 => 'تعذّر تحديد المفتاح بأمان. راجع مفاتيح حساب الربط في أودو.',
                    default => 'تعذّر إكمال فحص المفتاح أو تجديده. ستعاد المحاولة تلقائيًا.',
                };
                Cache::forever(self::ERROR, $reason);
                throw new OdooException($reason, (int) $e->getCode());
            }
        });
    }

    private function rotate(#[\SensitiveParameter] array $s, bool $initialize): string
    {
        $uid = config('odoo.quote_user_id');
        if (OdooKeyStore::database() && ! $s && $initialize) {
            // The provisioning token is never exposed to storefront requests or retired.
            $s = ['url' => 'https://najmsuhaill.odoo.com', 'database' => '',
                'key' => config('odoo.bootstrap_key'), 'expires' => 0];
        }
        if (! $uid || ($s['url'] ?? '') !== 'https://najmsuhaill.odoo.com'
            || ($s['database'] ?? '') !== '' || empty($s['key'])) {
            throw new OdooException('Connection mismatch', 409);
        }

        $active = new OdooClient($s);
        // A saved candidate can still be verified after the original token has expired.
        if (empty($s['pending']['key']) || ! isset($s['expires'])) {
            $active->verifyQuoteUser();
        }
        $now = CarbonImmutable::now('UTC');
        $time = $now->timestamp;

        // Only infer a manual key's expiry when the verified user has one RPC key.
        if (! isset($s['expires'])) {
            $s['expires'] = $this->expiry($active, $uid);
            OdooKeyStore::save($s);
        }

        // Only revoke keys previously issued by this worker. Manual keys expire naturally.
        $previous = $s['previous'] ?? null;
        if ($previous && ! isset($s['pending']) && $time >= $previous['retire']) {
            if ($time < $previous['expires'] && $s['expires'] > $time + self::LEAD) {
                $active->retireKey($previous['key']);
            }
            unset($s['previous']);
            OdooKeyStore::save($s);
        }

        if (! isset($s['pending']) && $s['expires'] > $time + self::LEAD && (! $initialize || isset($s['renewed']))) {
            $s['checked'] = $time;
            OdooKeyStore::save($s);

            return 'checked';
        }

        // Persist the operation name before sending a non-idempotent generation request.
        if (isset($s['pending']) && empty($s['pending']['key'])) {
            if ($this->records($active, $uid, $s['pending']['name'])) {
                throw new OdooException('Previous response lost', 409);
            }
            if ($time < $s['pending']['started'] + 900) {
                throw new OdooException('Retry later');
            }
            unset($s['pending']);
        }

        if (! isset($s['pending'])) {
            $name = (OdooKeyStore::database() ? 'Basateen Cloud ' : 'Basateen Store ').$now->format('Ymd').'-'.bin2hex(random_bytes(5));
            $date = $now->addDays(30)->toDateString();
            $s['pending'] = ['name' => $name, 'started' => $time];
            OdooKeyStore::save($s);
            $s['pending']['key'] = $active->generateKey($name, $date);
            OdooKeyStore::save($s);
        }

        // Resume verification of the same encrypted candidate after a network failure.
        $pending = $s['pending'];
        $candidate = new OdooClient(['key' => $pending['key']] + $s);
        $candidate->verifyQuoteUser();
        $expires = $this->expiry($candidate, $uid, $pending['name']);
        if ($expires <= $time + self::LEAD || $expires < $s['expires']) {
            throw new OdooException('Unexpected expiry', 409);
        }
        $candidate->search('product.product', [], ['id'], 1);
        if (isset($s['renewed']) && $s['expires'] > $time) {
            $s['previous'] = ['key' => $s['key'], 'expires' => $s['expires'], 'retire' => $time + 86400];
        }
        $s['key'] = $pending['key'];
        $s['expires'] = $expires;
        $s['renewed'] = $s['checked'] = $time;
        unset($s['pending']);
        OdooKeyStore::save($s);

        return 'renewed';
    }

    private function records(OdooClient $client, int $uid, ?string $name): array
    {
        $domain = [['user_id', '=', $uid], ['scope', '=', 'rpc']];
        if ($name !== null) {
            $domain[] = ['name', '=', $name];
        }

        return $client->search('res.users.apikeys', $domain, ['expiration_date'], 2);
    }

    private function expiry(OdooClient $client, int $uid, ?string $name = null): int
    {
        $rows = $this->records($client, $uid, $name);
        if (count($rows) !== 1 || ! is_string($rows[0]['expiration_date'])) {
            throw new OdooException('Ambiguous expiry', 409);
        }

        return CarbonImmutable::createFromFormat('Y-m-d H:i:s', $rows[0]['expiration_date'], 'UTC')->timestamp;
    }

    public static function status(): ?array
    {
        if (! self::enabled()) {
            return null;
        }
        try {
            $s = OdooKeyStore::read();
        } catch (OdooException $error) {
            return ['checked' => null, 'renewed' => null, 'expires' => null, 'due' => null, 'warning' => $error->getMessage()];
        }
        $expires = $s['expires'] ?? null;
        $checked = $s['checked'] ?? null;
        $warning = Cache::get(self::ERROR);
        if ($expires && $expires <= now()->timestamp) {
            $warning = 'انتهت صلاحية مفتاح أودو. أعد ربط حساب المتجر بمفتاح جديد.';
        } elseif (! $warning && (! $checked || $checked < now()->subHours(3)->timestamp)) {
            $warning = 'لم يكتمل فحص المفتاح مؤخرًا. تأكد من تشغيل مجدول المتجر.';
        }
        $format = fn ($value) => $value ? CarbonImmutable::createFromTimestamp($value, 'Asia/Riyadh')->format('Y-m-d H:i') : null;

        return [
            'checked' => $format($checked), 'renewed' => $format($s['renewed'] ?? null),
            'expires' => $format($expires), 'due' => $expires ? $format($expires - self::LEAD) : null,
            'warning' => $warning,
        ];
    }
}
