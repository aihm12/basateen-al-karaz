<?php

namespace App\Console\Commands;

use App\Services\OdooClient;
use App\Services\OdooException;
use App\Services\OdooKeyStore;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;
use Throwable;

class OdooConnect extends Command
{
    protected $signature = 'odoo:connect {--local-stdin : Read the copied key from a private pipe for najmsuhaill.odoo.com}
        {--replace-store-key : Replace only the local store key using hidden input}';

    protected $description = 'Set up an encrypted Odoo connection for the local preview only';

    public function handle(): int
    {
        if (! app()->isLocal() || config('odoo.url') || config('odoo.key') || config('odoo.database')) {
            $this->error('Use this wizard only for local previews without existing Odoo environment settings.');

            return self::FAILURE;
        }
        $this->line('Basateen Al Karaz | Odoo JSON-2 | Local preview only');
        $pipe = $this->option('local-stdin');
        $replace = $this->option('replace-store-key');
        if ($replace && ($pipe || ! config('odoo.quote_user_id') ||
            app(OdooClient::class)->source() !== hash('sha256', "https://najmsuhaill.odoo.com\n"))) {
            $this->error('Check the existing store connection and expected user ID before replacement.');

            return self::FAILURE;
        }
        if ($pipe && (stream_isatty(STDIN) || Storage::disk('local')->exists(OdooClient::LOCAL_FILE))) {
            $this->error('Requires piped input and no existing saved credentials.');

            return self::FAILURE;
        }
        $url = ($pipe || $replace) ? 'https://najmsuhaill.odoo.com' : rtrim(trim((string) $this->ask('Odoo HTTPS origin (e.g. https://company.odoo.com)')), '/');
        if (! filter_var($url, FILTER_VALIDATE_URL) || ! preg_match('~\Ahttps://[a-z0-9.-]+(?::[0-9]+)?\z~iD', $url)
            || preg_match('/^https:\/\/(?:www\.)?odoo\.com$/i', $url)) {
            $this->error('Enter your own Odoo server address without a path or query.');

            return self::FAILURE;
        }
        $database = ($pipe || $replace) ? '' : trim((string) $this->ask('Database name (optional)'));
        if (! $pipe && ! $this->confirm('Check the key with '.$url.' and save locally only on success?')) {
            return self::FAILURE;
        }
        try {
            $key = trim((string) ($pipe ? fgets(STDIN, 128) : $this->secret('Odoo API key (hidden)', false)));
            if ($pipe && ! preg_match('/\A(?:ro_)?[a-f0-9]{40}(?:_oak)?\z/', $key)) {
                $this->error('No matching Odoo key. Nothing was sent.');

                return self::FAILURE;
            }
            $settings = compact('url', 'database', 'key');
            OdooKeyStore::locked(function () use ($settings, $pipe) {
                if ($pipe && Storage::disk('local')->exists(OdooClient::LOCAL_FILE)) {
                    throw new OdooException('A connection already exists.');
                }
                $client = new OdooClient($settings);
                if (config('odoo.quote_user_id')) {
                    $client->verifyQuoteUser();
                } else {
                    $client->check();
                }
                OdooKeyStore::save($settings);
            });
        } catch (OdooException $error) {
            $this->error($error->getMessage());

            return self::FAILURE;
        } catch (Throwable) {
            $this->error('Unable to complete secure local setup. Check your console and storage.');

            return self::FAILURE;
        }
        $this->info('Connected. Open http://127.0.0.1:8000/admin/odoo to select a warehouse.');

        return self::SUCCESS;
    }
}
