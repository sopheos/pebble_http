<?php

use Pebble\Http\Exceptions\ExpiredException;
use Pebble\Http\Exceptions\UserException;
use Pebble\Http\Response;
use PHPUnit\Framework\TestCase;

class ResponseTest extends TestCase
{
    private array $server = [];

    protected function setUp(): void
    {
        $this->server = $_SERVER;
    }

    protected function tearDown(): void
    {
        $_SERVER = $this->server;
    }

    private static function reason(Response $res): string
    {
        return (fn() => $this->statusReason)->call($res);
    }

    // -------------------------------------------------------------------------
    // Status & headers
    // -------------------------------------------------------------------------

    public function testBuilderIsMutable()
    {
        $res = Response::create();

        self::assertSame($res, $res->setStatusCode(Response::HTTP_CREATED));
        self::assertSame(201, $res->getStatusCode());
        self::assertSame('Created', self::reason($res));
    }

    public function testUnknownStatusCodeGetsUnknownStatusReason()
    {
        self::assertSame('Unknown Status', self::reason(Response::create()->setStatusCode(299)));
        self::assertSame('Custom', self::reason(Response::create()->setStatusCode(299, 'Custom')));
    }

    public function testProtocolVersionStripsHttpPrefix()
    {
        $_SERVER['SERVER_PROTOCOL'] = 'HTTP/2.0';

        self::assertSame('2.0', Response::createFromServer()->getProtocolVersion());
    }

    public function testHeaderNamesAreNormalized()
    {
        $res = Response::create()->addHeader('x-custom-header', 'a')->addHeader('X-CUSTOM-HEADER', 'b');

        self::assertSame(['a', 'b'], $res->getHeader('X-Custom-Header'));
        self::assertSame(['c'], $res->addHeader('x-custom-header', 'c', true)->getHeader('x-custom-header'));
        self::assertFalse($res->removeHeader('X-Custom-Header')->hasHeader('X-Custom-Header'));
    }

    public function testSetContentTypeLooksUpTheMimeMapThenFallsBackToTheLiteral()
    {
        $res = Response::create();

        self::assertSame(['image/jpeg; charset=UTF-8'], $res->setContentType('jpg')->getHeader('Content-Type'));
        self::assertSame(['jsn; charset=UTF-8'], $res->setContentType('jsn')->getHeader('Content-Type'));
        self::assertSame(['application/pdf'], $res->setContentType('pdf', '')->getHeader('Content-Type'));
    }

    // -------------------------------------------------------------------------
    // Cookies & redirect
    // -------------------------------------------------------------------------

    public function testAddCookieUrlEncodesTheValue()
    {
        $res = Response::create()->addCookie('name', 'a b&c');

        self::assertSame(['name=a+b%26c; path=/; secure; HttpOnly'], $res->getHeader('Set-Cookie'));
    }

    public function testSamesiteOnlyAcceptsLaxOrStrict()
    {
        $res = Response::create()
            ->addCookie('a', '1', 0, ['samesite' => 'Strict'])
            ->addCookie('b', '1', 0, ['samesite' => 'None']);

        self::assertSame(
            ['a=1; path=/; secure; HttpOnly; SameSite=Strict', 'b=1; path=/; secure; HttpOnly'],
            $res->getHeader('Set-Cookie')
        );
    }

    public function testRedirectResetsEverythingButCookies()
    {
        $res = Response::create()
            ->setJson(['a' => 1])
            ->addHeader('X-Foo', 'bar')
            ->addCookie('token', 'abc')
            ->redirect('/login');

        self::assertSame(302, $res->getStatusCode());
        self::assertSame(['/login'], $res->getHeader('Location'));
        self::assertSame(['token=abc; path=/; secure; HttpOnly'], $res->getHeader('Set-Cookie'));
        self::assertFalse($res->hasHeader('X-Foo'));
        self::assertFalse($res->hasHeader('Content-Type'));
        self::assertSame('', (string) $res->getBody());
        self::assertSame(301, $res->redirect('/', false)->getStatusCode());
    }

    // -------------------------------------------------------------------------
    // CORS
    // -------------------------------------------------------------------------

    public function testCreateFromServerReadsCorsHeadersButDoesNotEmitThem()
    {
        $_SERVER['HTTP_ORIGIN'] = 'https://app.example';
        $_SERVER['HTTP_ACCESS_CONTROL_REQUEST_METHOD'] = 'PUT';

        $res = Response::createFromServer();
        self::assertSame([], $res->getHeaders());

        $res->cors();
        self::assertSame(['https://app.example'], $res->getHeader('Access-Control-Allow-Origin'));
        self::assertSame(['PUT'], $res->getHeader('Access-Control-Allow-Methods'));
    }

    // -------------------------------------------------------------------------
    // Rendering
    // -------------------------------------------------------------------------

    public function testEmitSkipsHeadersSilentlyOnceOutputHasStarted()
    {
        if (!headers_sent()) {
            self::markTestSkipped('Output has not started yet in this run.');
        }

        $res = Response::create()->setStatusCode(500)->addHeader('X-Foo', 'bar')->setText('body');

        ob_start();
        $res->emit();
        self::assertSame('body', ob_get_clean());
    }

    public function testSetJsonException()
    {
        $res = Response::create()->setJsonException(UserException::create('invalid'));

        self::assertSame(400, $res->getStatusCode());
        self::assertSame(
            '{"status":400,"error":"invalid","errors":null,"extra":null}',
            (string) $res->getBody()
        );
    }

    // -------------------------------------------------------------------------
    // Known bugs (see TODO.md)
    // -------------------------------------------------------------------------

    public function testCookiePrefixIsNeverApplied()
    {
        // BUG: setCookiePrefix() stores cookieSettings['prefix'] but addCookie()
        // never reads it.
        $res = Response::create()->setCookiePrefix('app_')->addCookie('sid', 'x');

        self::assertSame(['sid=x; path=/; secure; HttpOnly'], $res->getHeader('Set-Cookie'));
    }

    public function testCorsReflectsAnyOriginWithCredentials()
    {
        // BUG: createFromServer() copies the request Origin as-is and cors()
        // always adds Allow-Credentials: true, so any site gets credentialed access.
        $_SERVER['HTTP_ORIGIN'] = 'https://evil.example';

        $res = Response::createFromServer()->cors();

        self::assertSame(['https://evil.example'], $res->getHeader('Access-Control-Allow-Origin'));
        self::assertSame(['true'], $res->getHeader('Access-Control-Allow-Credentials'));
    }

    public function testCorsDefaultCombinesWildcardOriginWithCredentials()
    {
        // BUG: '*' together with Allow-Credentials: true is rejected by browsers.
        $res = Response::create()->cors();

        self::assertSame(['*'], $res->getHeader('Access-Control-Allow-Origin'));
        self::assertSame(['true'], $res->getHeader('Access-Control-Allow-Credentials'));
    }

    public function testStatus419HasNoReasonPhrase()
    {
        // BUG: HTTP_PAGE_EXPIRED is declared but missing from $statusReasons,
        // so ExpiredException responses go out as "419 Unknown Status".
        $res = Response::create()->setJsonException(ExpiredException::create());

        self::assertSame(419, $res->getStatusCode());
        self::assertSame('Unknown Status', self::reason($res));
    }
}
