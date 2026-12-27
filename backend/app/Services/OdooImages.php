<?php

namespace App\Services;

use App\Models\Product;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;

final class OdooImages
{
    // Product images may be inherited from the template. Check both revisions
    // before reusing a local copy and never cache a failed image read.
    public function fetch(OdooClient $client, Collection $rows, array $context): array
    {
        $photos = array_fill_keys($rows->keys()->all(), false);
        $templates = $rows->pluck('product_tmpl_id.0')->filter()->unique()->values()->all();
        if (! $templates) {
            return $photos;
        }
        try {
            $revisions = collect($client->search('product.template', [['id', 'in', $templates]], ['id', 'write_date'], count($templates), $context))->pluck('write_date', 'id');
        } catch (OdooException) {
            $revisions = collect();
        }
        $keys = [];
        foreach ($rows as $id => $row) {
            $template = $row['product_tmpl_id'][0] ?? 0;
            $version = $revisions->get($template);
            $keys[$id] = $version && $row['write_date'] ? 'odoo:image:'.hash('sha256', json_encode([$client->source(), $id, $template, $row['write_date'], $version, config('filesystems.catalog_disk')])) : null;
            $saved = $keys[$id] ? Cache::get($keys[$id]) : null;
            if (is_array($saved) && (! $saved['url'] || config('filesystems.catalog_disk') || is_file(public_path($saved['url'])))) {
                $photos[$id] = $saved['url'];
                unset($keys[$id]);
            }
        }
        foreach (array_chunk(array_keys($keys), 6) as $ids) {
            try {
                $batch = $client->search('product.product', [['id', 'in', $ids], ['sale_ok', '=', true], ['active', '=', true]], ['id', 'image_1024'], count($ids), $context);
            } catch (OdooException) {
                continue;
            }
            foreach ($batch as $image) {
                $id = $image['id'];
                if (! in_array($id, $ids, true)) {
                    continue;
                }
                try {
                    $photos[$id] = $this->store($image['image_1024']);
                    if ($keys[$id]) {
                        Cache::put($keys[$id], ['url' => $photos[$id]], now()->addDay());
                    }
                } catch (\Exception) {
                    $photos[$id] = false;
                }
            }
        }

        return $photos;
    }

    // null means Odoo has no image. An invalid image must not remove a valid one.
    public function store(mixed $encoded): ?string
    {
        if (is_array($encoded)) {
            if (! is_string($encoded['content'] ?? null) || $encoded['content'] === '') {
                throw new OdooException('الصورة لا تحتوي بيانات صالحة.');
            }
            $encoded = $encoded['content'];
        }
        if ($encoded === false || $encoded === null || $encoded === '') {
            return null;
        }
        if (! is_string($encoded) || strlen($encoded) > 8_000_000 || ! ($bytes = base64_decode($encoded, true))) {
            throw new OdooException('ملف الصورة غير صالح.');
        }
        $info = @getimagesizefromstring($bytes);
        $ext = match ($info[2] ?? 0) {
            IMAGETYPE_JPEG => 'jpg',
            IMAGETYPE_PNG => 'png',
            IMAGETYPE_WEBP => 'webp',
            default => null,
        };
        if (! $ext || min($info[0], $info[1]) < 1 || max($info[0], $info[1]) > 1024) {
            throw new OdooException('صيغة الصورة أو أبعادها غير مناسبة.');
        }
        $name = 'odoo-'.hash('sha256', $bytes).'.'.$ext;
        if ($diskName = config('filesystems.catalog_disk')) {
            $disk = Storage::disk($diskName);
            $file = 'catalog/'.$name;
            if (! $disk->exists($file) && ! $disk->put($file, $bytes, ['ContentType' => $info['mime']])) {
                throw new OdooException('تعذّر حفظ الصورة.');
            }

            return $disk->url($file);
        }
        if (app()->isProduction()) {
            throw new OdooException('يلزم إعداد تخزين الصور.');
        }
        File::ensureDirectoryExists(public_path('images/uploads'));
        $url = '/images/uploads/'.$name;
        if (! is_file(public_path($url))) {
            File::replace(public_path($url), $bytes);
        }

        return $url;
    }

    public function apply(Product $product, ?string $path): bool
    {
        $remote = static fn ($url) => preg_match('~/odoo-[a-f0-9]{64}\.(?:png|jpg|webp)$~D', (string) $url);
        $previous = $product->main_image;
        if ($path === $previous || (! $path && ! $remote($previous))) {
            return false;
        }
        if ($previous && ! $remote($previous)) {
            $product->images()->firstOrCreate(['image_url' => $previous], ['sort_order' => 0]);
        }
        foreach ($product->images()->get() as $image) {
            if ($remote($image->image_url) && $image->image_url !== $path) {
                $image->delete();
            }
        }
        if ($path) {
            $product->images()->firstOrCreate(['image_url' => $path], ['sort_order' => 0]);
        }
        $product->update(['main_image' => $path ?: $product->images()->value('image_url')]);

        return true;
    }
}
