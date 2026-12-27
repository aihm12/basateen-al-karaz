<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Throwable;

final class OdooKeyStore
{
    private const CONNECTION = 'basateen-store';

    public static function database(): bool
    {
        return app()->isProduction() && config('odoo.key_store') === 'database';
    }

    public static function managed(): bool
    {
        return self::local() || self::database();
    }

    public static function local(): bool
    {
        return app()->isLocal() && ! config('odoo.url') && ! config('odoo.key') && ! config('odoo.database');
    }

    public static function read(): array
    {
        if (! self::managed()) {
            return [];
        }
        try {
            $encrypted = self::database()
                ? DB::table('odoo_credentials')->where('connection', self::CONNECTION)->value('ciphertext')
                : Storage::disk('local')->get(OdooClient::LOCAL_FILE);

            return $encrypted ? json_decode(Crypt::decryptString($encrypted), true, flags: JSON_THROW_ON_ERROR) : [];
        } catch (Throwable) {
            if (self::database()) {
                throw new OdooException('تعذرت قراءة بيانات الربط السحابية. تحقق من الترحيل ومفتاح تشفير التطبيق.');
            }

            return [];
        }
    }

    public static function locked(callable $work): mixed
    {
        $lock = self::database() ? Cache::store('database')->lock('odoo:cloud-credentials', 300)
            : Cache::lock('odoo:local-credentials', 300);
        if (! self::managed() || ! $lock->get()) {
            throw new OdooException('تعذر حجز بيانات الربط. أعد المحاولة لاحقًا.');
        }
        try {
            return $work();
        } finally {
            $lock->release();
        }
    }

    // Call while holding the same lock for manual and scheduled changes.
    public static function save(#[\SensitiveParameter] array $settings): void
    {
        if (self::database()) {
            DB::table('odoo_credentials')->upsert([[
                'connection' => self::CONNECTION,
                'ciphertext' => Crypt::encryptString(json_encode($settings, JSON_THROW_ON_ERROR)),
                'created_at' => now(), 'updated_at' => now(),
            ]], ['connection'], ['ciphertext', 'updated_at']);

            return;
        }
        if (! self::local()) {
            throw new OdooException('التجديد متاح لملف الربط المحلي فقط.');
        }
        $disk = Storage::disk('local');
        $file = $disk->path(OdooClient::LOCAL_FILE);
        if (! is_dir(dirname($file))) {
            $disk->makeDirectory(dirname(OdooClient::LOCAL_FILE));
        }
        $data = Crypt::encryptString(json_encode($settings, JSON_THROW_ON_ERROR));
        $temp = $file.'.'.bin2hex(random_bytes(12)).'.tmp';
        try {
            if (file_put_contents($temp, $data, LOCK_EX) !== strlen($data)
                || file_get_contents($temp) !== $data || ! rename($temp, $file)) {
                throw new OdooException('تعذر حفظ إعدادات الربط.');
            }
        } finally {
            if (is_file($temp)) {
                unlink($temp);
            }
        }
    }
}
