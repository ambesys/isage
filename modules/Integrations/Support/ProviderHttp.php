<?php

namespace Modules\Integrations\Support;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;

/** HTTP client for data providers. It says who is calling, from the site's settings. */
final class ProviderHttp
{
    public static function make(): PendingRequest
    {
        return Http::withUserAgent(sprintf(
            '%s/1.0 (+%s; mailto:%s)',
            preg_replace('/[^A-Za-z0-9._-]/', '', (string) brand('short_name')),
            config('app.url'),
            settings('contact.integration_contact_email'),
        ))->withOptions(['allow_redirects' => ['max' => 5, 'protocols' => ['https']]])->connectTimeout(15);
    }
}
