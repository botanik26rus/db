<?php

namespace Tests\Unit;

use App\Support\DomainName;
use PHPUnit\Framework\TestCase;

class DomainNameTest extends TestCase
{
    public function test_normalizes_domain_names(): void
    {
        $this->assertSame('example.ru', DomainName::normalize(' EXAMPLE.RU. '));
        $this->assertSame('xn--e1afmkfd.xn--p1ai', DomainName::normalize('пример.рф'));
        $this->assertSame('пример.рф', DomainName::display('xn--e1afmkfd.xn--p1ai'));
    }

    public function test_rejects_non_domain_names(): void
    {
        foreach (['', 'localhost', 'https://example.ru', 'example.ru/path', 'foo..ru', '-foo.ru', '127.0.0.1', str_repeat('a', 64) . '.ru'] as $name) {
            $this->assertNull(DomainName::normalize($name), $name);
        }
    }
}
