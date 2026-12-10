<?php

namespace Tests\Unit;

use app\components\UrlHelper;
use app\models\http\{RedirectResponse, SafeUrl};
use app\models\settings\AntragsgruenApp;
use Tests\Support\Helper\TestBase;
use Yii;

class UrlHelperIsLocalUrlTest extends TestBase
{
    private ?string $originalHttpHost;

    protected function setUp(): void
    {
        parent::setUp();

        /** @var AntragsgruenApp $params */
        $params = Yii::$app->params;
        $params->domainPlain = 'https://www.antragsgruen.local/';
        $params->domainSubdomain = 'https://<subdomain:[\w_-]+>.antragsgruen.local/';

        $this->originalHttpHost = $_SERVER['HTTP_HOST'] ?? null;
        $_SERVER['HTTP_HOST'] = 'current.example.org';
    }

    protected function tearDown(): void
    {
        if ($this->originalHttpHost === null) {
            unset($_SERVER['HTTP_HOST']);
        } else {
            $_SERVER['HTTP_HOST'] = $this->originalHttpHost;
        }
        parent::tearDown();
    }

    public function testAcceptsLocalUrls(): void
    {
        $this->assertTrue(UrlHelper::isLocalUrl('/'));
        $this->assertTrue(UrlHelper::isLocalUrl('/std-parteitag/search?query=test'));
        $this->assertTrue(UrlHelper::isLocalUrl('https://current.example.org/std-parteitag/motion/1'));
        $this->assertTrue(UrlHelper::isLocalUrl('https://www.antragsgruen.local/'));
        $this->assertTrue(UrlHelper::isLocalUrl('https://stdparteitag.antragsgruen.local/std-parteitag'));
        $this->assertTrue(UrlHelper::isLocalUrl('HTTPS://STDPARTEITAG.antragsgruen.local/'));
    }

    public function testRejectsDangerousSchemes(): void
    {
        $this->assertFalse(UrlHelper::isLocalUrl('javascript:alert(1)'));
        $this->assertFalse(UrlHelper::isLocalUrl('JavaScript:alert(1)'));
        $this->assertFalse(UrlHelper::isLocalUrl(" javascript:alert(1)"));
        $this->assertFalse(UrlHelper::isLocalUrl("java\tscript:alert(1)"));
        $this->assertFalse(UrlHelper::isLocalUrl('data:text/html,<script>alert(1)</script>'));
        $this->assertFalse(UrlHelper::isLocalUrl('vbscript:msgbox(1)'));
        $this->assertFalse(UrlHelper::isLocalUrl(''));
    }

    public function testRejectsForeignHosts(): void
    {
        $this->assertFalse(UrlHelper::isLocalUrl('https://evil.example/'));
        $this->assertFalse(UrlHelper::isLocalUrl('//evil.example/'));
        $this->assertFalse(UrlHelper::isLocalUrl('/\\evil.example/'));
        $this->assertFalse(UrlHelper::isLocalUrl('\\\\evil.example/'));
        $this->assertFalse(UrlHelper::isLocalUrl('https://www.antragsgruen.local@evil.example/'));
        $this->assertFalse(UrlHelper::isLocalUrl('https://antragsgruen.local.evil.example/'));
        $this->assertFalse(UrlHelper::isLocalUrl('https://evil.example/?https://www.antragsgruen.local/'));
        $this->assertFalse(UrlHelper::isLocalUrl('https://evil.example#.antragsgruen.local/'));
    }

    public function testSanitize(): void
    {
        $this->assertSame('/motion/1', UrlHelper::sanitizeLocalUrl('/motion/1', '/'));
        $this->assertSame('/', UrlHelper::sanitizeLocalUrl('https://evil.example/', '/'));
    }

    public function testConfiguredDomainsWithPathsAndPorts(): void
    {
        /** @var AntragsgruenApp $params */
        $params = Yii::$app->params;
        $params->domainPlain = 'http://localhost:8080/index-test.php';
        $params->domainSubdomain = 'https://<subdomain:[\w_-]+>.antragsgruen.local/subdir/';

        $this->assertTrue(UrlHelper::isLocalUrl('http://localhost:8080/index-test.php/std/motion/1'));
        $this->assertFalse(UrlHelper::isLocalUrl('http://localhost/'));
        $this->assertFalse(UrlHelper::isLocalUrl('http://localhost:8081/'));
        $this->assertTrue(UrlHelper::isLocalUrl('https://std.antragsgruen.local/'));
        $this->assertTrue(UrlHelper::isLocalUrl('https://std.antragsgruen.local/subdir/std/motion/1'));
        $this->assertFalse(UrlHelper::isLocalUrl('https://std.evil.antragsgruen.local.example/'));
        $this->assertFalse(UrlHelper::isLocalUrl('https://antragsgruen.local/'));
    }

    public function testRedirectResponse(): void
    {
        $this->assertSame('/motion/1', (new RedirectResponse('/motion/1'))->getUrl());
        $this->assertSame('https://std.antragsgruen.local/x', (new RedirectResponse('https://std.antragsgruen.local/x'))->getUrl());
        $this->assertSame('https://current.example.org/x', (new RedirectResponse('https://current.example.org/x'))->getUrl());
        $this->assertSame('/', (new RedirectResponse('https://evil.example/'))->getUrl());
        $this->assertSame('/', (new RedirectResponse('//evil.example/'))->getUrl());
        $this->assertSame('/', (new RedirectResponse('/\\evil.example/'))->getUrl());
        $this->assertSame('/', (new RedirectResponse('javascript:alert(1)'))->getUrl());
        $this->assertSame('/', (new RedirectResponse(''))->getUrl());
        $this->assertSame('https://evil.example/', (new RedirectResponse(new SafeUrl('https://evil.example/')))->getUrl());
    }
}
