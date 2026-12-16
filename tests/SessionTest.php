<?php

use Pebble\Http\Session;
use PHPUnit\Framework\TestCase;

/**
 * Relies on session.use_cookies=0 and session.cache_limiter="" (phpunit.xml),
 * so that session_start() works after PHPUnit has printed its banner.
 */
class SessionTest extends TestCase
{
    private string $id;

    protected function setUp(): void
    {
        $this->id = 'pebblehttptest' . bin2hex(random_bytes(8));
        $_SESSION = [];
    }

    protected function tearDown(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_destroy();
        }
        $_SESSION = [];
    }

    /**
     * Simulates a new HTTP request on the same session.
     */
    private function request(): Session
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();
        }
        $_SESSION = [];

        return (new Session())->start($this->id);
    }

    // -------------------------------------------------------------------------
    // Without start()
    // -------------------------------------------------------------------------

    public function testIdIsNullBeforeStart()
    {
        self::assertNull((new Session())->id());
    }

    public function testGetSetHasDelete()
    {
        $session = (new Session())->set('a', 1);

        self::assertTrue($session->has('a'));
        self::assertSame(1, $session->get('a'));
        self::assertSame('x', $session->get('missing', 'x'));
        self::assertFalse($session->delete('a')->has('a'));
    }

    public function testMarkFlashOnMissingKeyIsANoOp()
    {
        (new Session())->markFlash('nope')->markTemp('nope');

        self::assertSame([], $_SESSION);
    }

    // -------------------------------------------------------------------------
    // Across requests
    // -------------------------------------------------------------------------

    public function testIdIsSetAfterStart()
    {
        self::assertSame($this->id, $this->request()->id());
    }

    public function testSetOptionsArePassedToSessionStart()
    {
        // read_and_close is not an ini setting, so it works after PHPUnit's output
        $session = (new Session())->setOptions(['read_and_close' => true])->start($this->id);

        self::assertSame($this->id, $session->id());
        self::assertSame(PHP_SESSION_NONE, session_status());
    }

    public function testSetOptionsAfterStartIsIgnored()
    {
        $this->request()->setOptions(['read_and_close' => true])->start();

        self::assertSame(PHP_SESSION_ACTIVE, session_status());
    }

    public function testFlashSurvivesExactlyOneMoreRequest()
    {
        $this->request()->setFlash('msg', 'Saved');

        self::assertSame('Saved', $this->request()->get('msg'));
        self::assertFalse($this->request()->has('msg'));
    }

    public function testTempExpiresAfterItsDuration()
    {
        $this->request()->setTemp('code', '1234', 60)->setTemp('old', 'x', -1);

        $session = $this->request();
        self::assertSame('1234', $session->get('code'));
        self::assertFalse($session->has('old'));
    }

    public function testMarkTempTreatsLargeValuesAsTimestamps()
    {
        $session = $this->request()->set('a', 1)->set('b', 1);
        $session->markTemp('a', 100)->markTemp('b', 2592000);

        self::assertSame(time() + 100, $_SESSION['__cache__']['a']);
        self::assertSame(2592000, $_SESSION['__cache__']['b']);
        self::assertFalse($this->request()->has('b'));
    }

    public function testFlashLingersWhenStartIsSkipped()
    {
        $this->request()->setFlash('msg', 'Saved');

        // A request that opens the session without Session::start()
        session_write_close();
        session_id($this->id);
        session_start();
        self::assertSame('new', $_SESSION['__cache__']['msg']);

        // Third request: still readable, one request later than expected
        self::assertSame('Saved', $this->request()->get('msg'));
        self::assertFalse($this->request()->has('msg'));
    }
}
