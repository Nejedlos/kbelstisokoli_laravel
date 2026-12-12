<?php

namespace Tests\Feature\Stats;

use App\Services\Stats\Fetchers\CzBasketballFetcher;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class CzBasketballFetcherTest extends TestCase
{
    public function test_fetch_uses_default_tls_verification_and_no_custom_curl_options(): void
    {
        $url = 'https://cz.basketball/hrac/123';
        Http::fake(function (Request $request, array $options) use ($url) {
            $this->assertSame($url, $request->url());
            $this->assertTrue($options['verify'] ?? true);
            $this->assertSame([], $options['curl'] ?? []);

            return Http::response('<html>Profil hráče</html>', 200, ['Content-Type' => 'text/html; charset=UTF-8']);
        });

        $this->assertSame('<html>Profil hráče</html>', app(CzBasketballFetcher::class)->fetch($url));
        Http::assertSentCount(1);
    }
}
