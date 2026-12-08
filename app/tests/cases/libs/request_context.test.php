<?php

require_once(APP . 'libs/request_context.php');

/**
 * Tests for RequestContext::clientIp(): which address logs and Caliper
 * events record, depending on IPEER_CLIENT_IP_HEADER and
 * IPEER_TRUSTED_PROXIES.
 *
 * @package app.tests.cases.libs
 */
class RequestContextTestCase extends CakeTestCase
{
    private $_savedServer;
    private $_savedEnv = [];

    function startTest($method)
    {
        $this->_savedServer = $_SERVER;
        foreach (['IPEER_CLIENT_IP_HEADER', 'IPEER_TRUSTED_PROXIES', 'HTTP_X_REAL_IP'] as $name) {
            $this->_savedEnv[$name] = getenv($name);
            putenv($name);
        }
        unset($_SERVER['HTTP_X_REAL_IP'], $_SERVER['HTTP_X_FORWARDED_FOR'],
            $_SERVER['HTTP_PC_REMOTE_ADDR']);
        $_SERVER['REMOTE_ADDR'] = '10.2.20.44';
        RequestContext::reset();
    }

    function endTest($method)
    {
        $_SERVER = $this->_savedServer;
        foreach ($this->_savedEnv as $name => $value) {
            putenv($value === false ? $name : "$name=$value");
        }
        RequestContext::reset();
    }

    private function _configure($header, $trusted)
    {
        putenv("IPEER_CLIENT_IP_HEADER=$header");
        putenv("IPEER_TRUSTED_PROXIES=$trusted");
    }

    function testUnconfiguredUsesRemoteAddrAndIgnoresHeaders()
    {
        $_SERVER['HTTP_X_REAL_IP'] = '203.0.113.7';
        $_SERVER['HTTP_X_FORWARDED_FOR'] = '203.0.113.7';
        $this->assertEqual(RequestContext::clientIp(), '10.2.20.44');
    }

    function testHeaderWithoutTrustedProxiesIsIgnored()
    {
        putenv('IPEER_CLIENT_IP_HEADER=X-Real-IP');
        $_SERVER['HTTP_X_REAL_IP'] = '203.0.113.7';
        $this->assertEqual(RequestContext::clientIp(), '10.2.20.44');
    }

    function testHeaderFromTrustedProxyIsUsed()
    {
        $this->_configure('X-Real-IP', '10.2.0.0/16');
        $_SERVER['HTTP_X_REAL_IP'] = ' 203.0.113.7 ';
        $this->assertEqual(RequestContext::clientIp(), '203.0.113.7');
    }

    function testHeaderFromUntrustedPeerIsIgnored()
    {
        $this->_configure('X-Real-IP', '10.2.0.0/16');
        $_SERVER['REMOTE_ADDR'] = '198.51.100.9';
        $_SERVER['HTTP_X_REAL_IP'] = '203.0.113.7';
        $this->assertEqual(RequestContext::clientIp(), '198.51.100.9');
    }

    function testOnlyTheConfiguredHeaderIsRead()
    {
        $this->_configure('X-Real-IP', '10.2.0.0/16');
        $_SERVER['HTTP_X_FORWARDED_FOR'] = '203.0.113.7';
        $this->assertEqual(RequestContext::clientIp(), '10.2.20.44');
    }

    function testForwardedForSkipsTrustedHopsFromTheRight()
    {
        // client-supplied 192.0.2.1 at the front must not win
        $this->_configure('X-Forwarded-For', '10.2.0.0/16, 172.16.5.4');
        $_SERVER['HTTP_X_FORWARDED_FOR'] = '192.0.2.1, 203.0.113.7, 172.16.5.4,10.2.9.9';
        $this->assertEqual(RequestContext::clientIp(), '203.0.113.7');
    }

    function testForwardedForStopsAtMalformedEntry()
    {
        $this->_configure('X-Forwarded-For', '10.2.0.0/16');
        $_SERVER['HTTP_X_FORWARDED_FOR'] = '203.0.113.7, not-an-ip';
        $this->assertEqual(RequestContext::clientIp(), '10.2.20.44');
    }

    function testForwardedForOfOnlyTrustedHopsUsesTheFirst()
    {
        $this->_configure('X-Forwarded-For', '10.0.0.0/8');
        $_SERVER['HTTP_X_FORWARDED_FOR'] = '10.9.0.1, 10.2.9.9';
        $this->assertEqual(RequestContext::clientIp(), '10.9.0.1');
    }

    function testMalformedHeaderFallsBackToRemoteAddr()
    {
        $this->_configure('X-Real-IP', '10.2.0.0/16');
        $_SERVER['HTTP_X_REAL_IP'] = '<script>';
        $this->assertEqual(RequestContext::clientIp(), '10.2.20.44');
    }

    function testSingleAddressAndPrefixBoundaries()
    {
        $this->_configure('X-Real-IP', '10.2.20.44');
        $_SERVER['HTTP_X_REAL_IP'] = '203.0.113.7';
        $this->assertEqual(RequestContext::clientIp(), '203.0.113.7');

        RequestContext::reset();
        $this->_configure('X-Real-IP', '10.2.20.0/23');
        $_SERVER['REMOTE_ADDR'] = '10.2.21.255';
        $this->assertEqual(RequestContext::clientIp(), '203.0.113.7');

        RequestContext::reset();
        $_SERVER['REMOTE_ADDR'] = '10.2.22.0';
        $this->assertEqual(RequestContext::clientIp(), '10.2.22.0');
    }

    function testIpv6Proxies()
    {
        $this->_configure('X-Real-IP', 'fd00::/8');
        $_SERVER['REMOTE_ADDR'] = 'fd12::1';
        $_SERVER['HTTP_X_REAL_IP'] = '2001:db8::5';
        $this->assertEqual(RequestContext::clientIp(), '2001:db8::5');

        RequestContext::reset();
        $_SERVER['REMOTE_ADDR'] = '2001:db8::9';
        $this->assertEqual(RequestContext::clientIp(), '2001:db8::9');
    }

    function testInvalidTrustedEntriesAreSkipped()
    {
        $this->_configure('X-Real-IP', 'nonsense, 10.2.0.0/99, 10.2.0.0/16');
        $_SERVER['HTTP_X_REAL_IP'] = '203.0.113.7';
        $this->assertEqual(RequestContext::clientIp(), '203.0.113.7');
    }

    /**
     * Whether a request from $remote counts as coming from a proxy in
     * $trusted, seen through whether its X-Real-IP header is used.
     */
    private function _isTrusted($trusted, $remote)
    {
        RequestContext::reset();
        $this->_configure('X-Real-IP', $trusted);
        $_SERVER['REMOTE_ADDR'] = $remote;
        $_SERVER['HTTP_X_REAL_IP'] = '203.0.113.7';
        return RequestContext::clientIp() === '203.0.113.7';
    }

    function testIpv4PrefixNotOnAByteBoundary()
    {
        $this->assertTrue($this->_isTrusted('172.16.0.0/12', '172.16.0.0'));
        $this->assertTrue($this->_isTrusted('172.16.0.0/12', '172.31.255.255'));
        $this->assertFalse($this->_isTrusted('172.16.0.0/12', '172.32.0.0'));
        $this->assertFalse($this->_isTrusted('172.16.0.0/12', '172.15.255.255'));
        $this->assertTrue($this->_isTrusted('10.2.20.40/30', '10.2.20.43'));
        $this->assertFalse($this->_isTrusted('10.2.20.40/30', '10.2.20.44'));
    }

    function testFullAndEmptyPrefixes()
    {
        $this->assertTrue($this->_isTrusted('10.2.20.44/32', '10.2.20.44'));
        $this->assertFalse($this->_isTrusted('10.2.20.44/32', '10.2.20.45'));
        $this->assertTrue($this->_isTrusted('0.0.0.0/0', '198.51.100.9'));
        $this->assertTrue($this->_isTrusted('2001:db8::1/128', '2001:db8::1'));
        $this->assertFalse($this->_isTrusted('2001:db8::1/128', '2001:db8::2'));
        $this->assertTrue($this->_isTrusted('::/0', '2001:db8::9'));
    }

    function testHostBitsInTheNetworkAreIgnored()
    {
        // 10.2.20.44/16 means 10.2.0.0/16
        $this->assertTrue($this->_isTrusted('10.2.20.44/16', '10.2.99.1'));
        $this->assertFalse($this->_isTrusted('10.2.20.44/16', '10.3.0.1'));
    }

    function testIpv6PrefixNotOnAByteBoundary()
    {
        $this->assertTrue($this->_isTrusted('2001:db8::/29', '2001:dbf:ffff::1'));
        $this->assertFalse($this->_isTrusted('2001:db8::/29', '2001:dc0::1'));
        $this->assertTrue($this->_isTrusted('fe80::/10', 'febf::1'));
        $this->assertFalse($this->_isTrusted('fe80::/10', 'fec0::1'));
    }

    function testAddressFamiliesDoNotMix()
    {
        $this->assertFalse($this->_isTrusted('0.0.0.0/0', '2001:db8::9'));
        $this->assertFalse($this->_isTrusted('::/0', '198.51.100.9'));
        // an IPv4-mapped IPv6 peer is not matched by an IPv4 block
        $this->assertFalse($this->_isTrusted('10.2.0.0/16', '::ffff:10.2.20.44'));
        $this->assertTrue($this->_isTrusted('::ffff:10.2.0.0/112', '::ffff:10.2.20.44'));
    }

    function testInvalidPrefixesAreRejected()
    {
        foreach (['10.2.0.0/33', '10.2.0.0/-1', '10.2.0.0/abc', '10.2.0.0/',
                '10.2.0.0/16/2', '10.2.0.0/1.5', '2001:db8::/129', '/16'] as $entry) {
            $this->assertFalse($this->_isTrusted($entry, '10.2.20.44'), $entry);
        }
    }

    function testInvalidAddressesAreRejected()
    {
        foreach (['10.2.0', '10.2.0.256/16', 'example.com/16', '10.2.0.0-10.2.255.255',
                '[2001:db8::]/32', '10.2.*.*', '*'] as $entry) {
            $this->assertFalse($this->_isTrusted($entry, '10.2.20.44'), $entry);
        }
    }

    function testListSpacingAndEmptyEntries()
    {
        $this->assertTrue($this->_isTrusted(' , 192.0.2.0/24 ,, 10.2.0.0/16 , ', '10.2.20.44'));
        $this->assertTrue($this->_isTrusted("192.0.2.1,\t10.2.20.44", '10.2.20.44'));
        $this->assertFalse($this->_isTrusted(' , , ', '10.2.20.44'));
    }

    function testHeaderNameIsCaseInsensitive()
    {
        $this->_configure('x-real-ip', '10.2.0.0/16');
        $_SERVER['HTTP_X_REAL_IP'] = '203.0.113.7';
        $this->assertEqual(RequestContext::clientIp(), '203.0.113.7');
    }

    function testHeaderValueWithPortOrBracketsIsRejected()
    {
        $this->_configure('X-Real-IP', '10.2.0.0/16');
        foreach (['203.0.113.7:443', '[2001:db8::5]', '203.0.113.7 198.51.100.9'] as $value) {
            RequestContext::reset();
            $_SERVER['HTTP_X_REAL_IP'] = $value;
            $this->assertEqual(RequestContext::clientIp(), '10.2.20.44', $value);
        }
    }

    function testInvalidRemoteAddrGivesNull()
    {
        $this->_configure('X-Real-IP', '0.0.0.0/0');
        $_SERVER['REMOTE_ADDR'] = 'unix:';
        $_SERVER['HTTP_X_REAL_IP'] = '203.0.113.7';
        $this->assertNull(RequestContext::clientIp());
    }

    function testClientSentRemoteAddrHeaderIsIgnored()
    {
        // CakePHP's env('REMOTE_ADDR') returns PC-Remote-Addr when
        // REMOTE_ADDR equals SERVER_ADDR; a client must not pick its peer
        $this->_configure('X-Real-IP', '10.2.0.0/16');
        $_SERVER['REMOTE_ADDR'] = '198.51.100.9';
        $_SERVER['SERVER_ADDR'] = '198.51.100.9';
        $_SERVER['HTTP_PC_REMOTE_ADDR'] = '10.2.20.44';
        $_SERVER['HTTP_X_REAL_IP'] = '203.0.113.7';
        $this->assertEqual(RequestContext::clientIp(), '198.51.100.9');
    }

    function testHeaderIsReadFromTheRequestOnly()
    {
        // env() would fall back to getenv(); this reads $_SERVER only.
        // (Under PHP-FPM with clear_env=no, $_SERVER also holds the
        // container's environment, so a container env var named like
        // the header would still be read; none is set.)
        $this->_configure('X-Real-IP', '10.2.0.0/16');
        putenv('HTTP_X_REAL_IP=203.0.113.7');
        $this->assertEqual(RequestContext::clientIp(), '10.2.20.44');
    }

    function testConfigChangeIsPickedUp()
    {
        $this->_configure('X-Real-IP', '192.0.2.0/24');
        $_SERVER['HTTP_X_REAL_IP'] = '203.0.113.7';
        $this->assertEqual(RequestContext::clientIp(), '10.2.20.44');

        RequestContext::reset();
        $this->_configure('X-Real-IP', '10.2.0.0/16');
        $this->assertEqual(RequestContext::clientIp(), '203.0.113.7');
    }

    function testNoRemoteAddrGivesNull()
    {
        unset($_SERVER['REMOTE_ADDR']);
        $this->assertNull(RequestContext::clientIp());
    }
}
