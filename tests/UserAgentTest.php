<?php

namespace Monitorio\Tests;

use Monitorio\Ingest;
use PHPUnit\Framework\TestCase;

class UserAgentTest extends TestCase
{
    public function testUserAgentFormat(): void
    {
        $this->assertSame(1, preg_match(
            '#^monitorio-php/' . preg_quote(Ingest::SDK_VERSION, '#') . ' \(php/\d+\.\d+\.\d+; [a-z]+/[a-z0-9_]+\)$#',
            Ingest::userAgent()
        ));
    }
}
