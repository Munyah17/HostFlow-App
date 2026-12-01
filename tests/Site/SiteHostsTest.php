<?php

declare(strict_types=1);

namespace Tests\Site;

use App\Core\Env;
use App\Core\Request;
use App\Services\Site\SiteCms;
use App\Services\Site\SiteHosts;
use PHPUnit\Framework\TestCase;

final class SiteHostsTest extends TestCase
{
    protected function setUp(): void
    {
        Env::set('SITE_HOST', 'globalspaceweb.co.zw');
        Env::set('ADMIN_HOST', 'admin.globalspaceweb.co.zw');
        Env::set('CLIENT_HOST', 'clientzone.globalspaceweb.co.zw');
        Request::setBasePath('');
    }

    protected function tearDown(): void
    {
        Env::set('SITE_HOST', '');
        Env::set('ADMIN_HOST', '');
        Env::set('CLIENT_HOST', '');
        $_SERVER['HTTP_HOST'] = '127.0.0.1:8080';
        $_SERVER['HTTPS'] = '';
    }

    public function testLoopbackIsAlwaysUnified(): void
    {
        $_SERVER['HTTP_HOST'] = '127.0.0.1:8080';
        $this->assertSame(SiteHosts::UNIFIED, SiteHosts::role());
        $_SERVER['HTTP_HOST'] = 'localhost';
        $this->assertSame(SiteHosts::UNIFIED, SiteHosts::role());
    }

    public function testProductionHostsMapToRoles(): void
    {
        $_SERVER['HTTP_HOST'] = 'globalspaceweb.co.zw';
        $this->assertSame(SiteHosts::SITE, SiteHosts::role());
        $_SERVER['HTTP_HOST'] = 'www.admin.globalspaceweb.co.zw';
        $this->assertSame(SiteHosts::ADMIN, SiteHosts::role());
        $_SERVER['HTTP_HOST'] = 'clientzone.globalspaceweb.co.zw';
        $this->assertSame(SiteHosts::CLIENT, SiteHosts::role());
    }

    public function testRewriteRootOnPortals(): void
    {
        $_SERVER['HTTP_HOST'] = 'admin.globalspaceweb.co.zw';
        $this->assertSame('/login', SiteHosts::rewritePath('/'));
        $this->assertSame('/dashboard', SiteHosts::rewritePath('/dashboard'));
        $_SERVER['HTTP_HOST'] = 'clientzone.globalspaceweb.co.zw';
        $this->assertSame('/login', SiteHosts::rewritePath('/'));
        $_SERVER['HTTP_HOST'] = 'globalspaceweb.co.zw';
        $this->assertSame('/', SiteHosts::rewritePath('/'));
        $_SERVER['HTTP_HOST'] = '127.0.0.1:8080';
        $this->assertSame('/', SiteHosts::rewritePath('/'));
    }

    public function testCookieDomainOnSplitHosts(): void
    {
        $_SERVER['HTTP_HOST'] = 'admin.globalspaceweb.co.zw';
        $this->assertSame('.globalspaceweb.co.zw', SiteHosts::cookieDomain());
        $_SERVER['HTTP_HOST'] = '127.0.0.1:8080';
        $this->assertNull(SiteHosts::cookieDomain());
    }

    public function testPortalForPath(): void
    {
        $this->assertSame(SiteHosts::CLIENT, SiteHosts::portalForPath('/client/invoices/3'));
        $this->assertSame(SiteHosts::ADMIN, SiteHosts::portalForPath('/dashboard'));
        $this->assertSame(SiteHosts::ADMIN, SiteHosts::portalForPath('/website/pages/edit/1'));
        $this->assertSame(SiteHosts::SITE, SiteHosts::portalForPath('/web-hosting'));
        $this->assertSame(SiteHosts::CLIENT, SiteHosts::portalForPath('/register'));
    }

    public function testReservedSlugs(): void
    {
        $this->assertTrue(SiteCms::isReservedSlug('login'));
        $this->assertTrue(SiteCms::isReservedSlug('dashboard'));
        $this->assertTrue(SiteCms::isReservedSlug('client'));
        $this->assertFalse(SiteCms::isReservedSlug('web-hosting'));
        $this->assertFalse(SiteCms::isReservedSlug('home'));
        $this->assertSame('web-hosting', SiteCms::slugify('Web Hosting'));
    }

    public function testSanitizeHtmlStripsScripts(): void
    {
        $html = SiteCms::sanitizeHtml('<p>Hello</p><script>alert(1)</script><a href="javascript:alert(1)">x</a>');
        $this->assertStringContainsString('<p>Hello</p>', $html);
        $this->assertStringNotContainsString('script', strtolower($html));
        $this->assertStringNotContainsString('javascript:', strtolower($html));
    }

    public function testParseItemLines(): void
    {
        $items = SiteCms::parseItemLines("One | First\nTwo\n\nThree | Third");
        $this->assertCount(3, $items);
        $this->assertSame('One', $items[0]['title']);
        $this->assertSame('First', $items[0]['body']);
        $this->assertSame('Two', $items[1]['title']);
    }

    public function testNormalizeHost(): void
    {
        $this->assertSame('globalspaceweb.co.zw', SiteHosts::normalize('https://www.globalspaceweb.co.zw/path'));
        $this->assertSame('admin.globalspaceweb.co.zw', SiteHosts::normalize('ADMIN.globalspaceweb.co.zw:443'));
    }
}
