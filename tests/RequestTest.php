<?php

use Pebble\Http\Request;
use PHPUnit\Framework\TestCase;

class RequestTest extends TestCase
{
    private array $backup = [];

    protected function setUp(): void
    {
        $this->backup = [$_SERVER, $_GET, $_POST, $_COOKIE, $_FILES];
        $_GET = $_POST = $_COOKIE = $_FILES = [];
    }

    protected function tearDown(): void
    {
        [$_SERVER, $_GET, $_POST, $_COOKIE, $_FILES] = $this->backup;
    }

    private static function invokePrivate(string $method, ...$args)
    {
        $ref = new ReflectionMethod(Request::class, $method);
        $ref->setAccessible(true);
        return $ref->invoke(null, ...$args);
    }

    // -------------------------------------------------------------------------
    // createFromServer
    // -------------------------------------------------------------------------

    public function testCreateFromServerReadsSuperglobals()
    {
        $_SERVER['REQUEST_URI'] = '//users//42?page=2';
        $_SERVER['REQUEST_METHOD'] = 'POST';
        $_POST = ['name' => 'Ada'];
        $_COOKIE = ['sid' => 'abc'];

        $req = Request::createFromServer();

        self::assertSame('/users/42', $req->uri());
        self::assertSame(['page' => '2'], $req->queryParams());
        self::assertSame('Ada', $req->bodyParam('name'));
        self::assertSame('abc', $req->cookie('sid'));
        self::assertTrue($req->isPost());
        self::assertNull($req->queryParam('missing'));
    }

    public function testSuperglobalsAreReadOnceByValue()
    {
        $_SERVER['REQUEST_URI'] = '/';
        $_GET = ['a' => '1'];

        $req = Request::createFromServer();
        $_GET['a'] = '2';

        self::assertSame('1', $req->queryParam('a'));
    }

    public function testMultiUploadIsRestructuredButSingleUploadIsNot()
    {
        $_SERVER['REQUEST_URI'] = '/';
        $_FILES = [
            'avatar' => ['name' => 'a.png', 'tmp_name' => '/tmp/a', 'error' => 0],
            'docs' => [
                'name' => ['x.pdf', 'y.pdf'],
                'tmp_name' => ['/tmp/x', '/tmp/y'],
                'error' => [0, 0],
            ],
        ];

        $req = Request::createFromServer();

        self::assertSame('a.png', $req->attachement('avatar')['name']);
        self::assertSame(
            [
                ['name' => 'x.pdf', 'tmp_name' => '/tmp/x', 'error' => 0],
                ['name' => 'y.pdf', 'tmp_name' => '/tmp/y', 'error' => 0],
            ],
            $req->attachement('docs')
        );
    }

    // -------------------------------------------------------------------------
    // Server data
    // -------------------------------------------------------------------------

    public function testMethodDefaultsToCli()
    {
        $req = Request::create();

        self::assertSame('CLI', $req->method());
        self::assertTrue($req->isClient());
        self::assertFalse($req->isGet());
    }

    public function testIsSecureOnlyReadsHttps()
    {
        $proxied = Request::create()->setServers([
            'HTTP_HOST' => 'example.com',
            'HTTP_X_FORWARDED_PROTO' => 'https',
        ]);
        self::assertFalse($proxied->isSecure());
        self::assertSame('http://example.com', $proxied->baseUrl());

        self::assertFalse(Request::create()->setServers(['HTTPS' => 'off'])->isSecure());

        $secure = Request::create()
            ->setServers(['HTTPS' => 'on', 'HTTP_HOST' => 'example.com'])
            ->setUri('/a')
            ->setQueryParams(['q' => 'x y']);
        self::assertTrue($secure->isSecure());
        self::assertSame('https://example.com/a?q=x%20y', $secure->currentUrl());
        self::assertSame('https://example.com/a', $secure->currentUrl(false));
    }

    public function testIpOnlyReadsRemoteAddr()
    {
        $req = Request::create()->setServers([
            'REMOTE_ADDR' => '10.0.0.1',
            'HTTP_X_FORWARDED_FOR' => '203.0.113.7',
        ]);
        self::assertSame('10.0.0.1', $req->ip());

        self::assertSame('0.0.0.0', Request::create()->ip());
        self::assertSame('0.0.0.0', Request::create()->setServers(['REMOTE_ADDR' => 'nope'])->ip());
    }

    public function testIsAjax()
    {
        $req = Request::create()->setServers(['HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest']);

        self::assertTrue($req->isAjax());
        self::assertFalse(Request::create()->isAjax());
    }

    // -------------------------------------------------------------------------
    // Body parsing
    // -------------------------------------------------------------------------

    public function testJsonBodyIsParsedWithExactContentType()
    {
        $_SERVER['CONTENT_TYPE'] = 'application/json';

        self::assertSame(['a' => 1], self::invokePrivate('parseJson', '{"a":1}'));
    }

    // -------------------------------------------------------------------------
    // Known bugs (see TODO.md)
    // -------------------------------------------------------------------------

    public function testJsonBodyWithCharsetIsNotParsedAsJson()
    {
        // BUG: parseJson() compares Content-Type with '!==' 'application/json',
        // so a charset parameter makes it give up and parseBodyParams() falls
        // back to mb_parse_str() on the raw JSON.
        $_SERVER['CONTENT_TYPE'] = 'application/json; charset=utf-8';

        self::assertNull(self::invokePrivate('parseJson', '{"a":1}'));
        self::assertSame(['{"a":1}' => ''], self::invokePrivate('parseQueryString', '{"a":1}'));
    }
}
