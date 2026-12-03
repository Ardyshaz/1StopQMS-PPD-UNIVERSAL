<?php

namespace Tests\Unit;

use App\Services\VisitorUrl;
use InvalidArgumentException;
use Tests\TestCase;

class VisitorUrlTest extends TestCase
{
    public function test_valid_lan_origin_has_stable_url_with_encoded_token(): void
    {
        config(['qms.visitor_base_url' => '  https://qms.office.example:8443/  ']);
        $this->assertSame('https://qms.office.example:8443/checkin/test%2Ftoken', app(VisitorUrl::class)->checkin('test/token'));
    }

    public function test_origin_with_fragment_is_rejected(): void
    {
        config(['qms.visitor_base_url' => 'http://192.168.1.50/#token']);
        $this->expectException(InvalidArgumentException::class);
        app(VisitorUrl::class)->base();
    }
}
