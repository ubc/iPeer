<?php
App::import('Lib', 'caliper');
require_once(APP . 'libs/request_context.php');
use caliper\CaliperEntity;

/**
 * Tests that Caliper events carry the client IP that RequestContext
 * resolves, not a raw forwarding header.
 *
 * @package app.tests.cases.caliper
 */
class CaliperClientIpTestCase extends CakeTestCase
{
    private $_savedServer;
    private $_savedEnv = [];

    function startTest($method)
    {
        $this->_savedServer = $_SERVER;
        foreach (['IPEER_CLIENT_IP_HEADER', 'IPEER_TRUSTED_PROXIES'] as $name) {
            $this->_savedEnv[$name] = getenv($name);
            putenv($name);
        }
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

    function testUsesTheResolvedAddressNotTheForwardedChain()
    {
        $_SERVER['REMOTE_ADDR'] = '10.2.20.44';
        $_SERVER['HTTP_X_FORWARDED_FOR'] = '192.0.2.1, 203.0.113.7';
        $this->assertEqual(CaliperEntity::client('hash')->getIpAddress(), '10.2.20.44');

        RequestContext::reset();
        putenv('IPEER_CLIENT_IP_HEADER=X-Forwarded-For');
        putenv('IPEER_TRUSTED_PROXIES=10.2.0.0/16');
        $this->assertEqual(CaliperEntity::client('hash')->getIpAddress(), '203.0.113.7');
    }

    function testNoAddressWhenThereIsNone()
    {
        unset($_SERVER['REMOTE_ADDR']);
        $_SERVER['HTTP_CLIENT_IP'] = '203.0.113.7';
        $this->assertNull(CaliperEntity::client('hash')->getIpAddress());
    }
}
