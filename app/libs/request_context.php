<?php

/**
 * Request-scoped context. Generally PHP runtimes reset state
 * for every request, but to be safe, the `reset()` function
 * should be called early in each request's lifecycle to
 * prevent data leakage across requests.
 */
class RequestContext
{

    static $_correlationId = null;
    static $_userId = null;
    static $_username = null;
    static $_clientIp = null;
    static $_clientIpResolved = false;
    private static $_trustedProxiesKey = null;
    private static $_trustedProxies = [];

    static function reset()
    {
        self::$_correlationId = null;
        self::$_userId = null;
        self::$_username = null;
        self::$_clientIp = null;
        self::$_clientIpResolved = false;
    }

    static function correlationId()
    {
        if (self::$_correlationId === null) {
            self::$_correlationId = self::_generateUuidV4();
        }
        return self::$_correlationId;
    }

    static function setUserId($userId)
    {
        self::$_userId = $userId;
    }

    static function userId()
    {
        return self::$_userId;
    }

    static function setUsername($username)
    {
        self::$_username = $username;
    }

    static function username()
    {
        return self::$_username;
    }

    /**
     * Find the client's IP address for logs and Caliper events.
     *
     * By default this is REMOTE_ADDR: the peer address the web server
     * (nginx) reports, i.e. whatever connected to nginx. Behind a proxy,
     * set both:
     * - IPEER_CLIENT_IP_HEADER: the header the proxy puts the client
     *   address in, e.g. X-Real-IP or X-Forwarded-For.
     * - IPEER_TRUSTED_PROXIES: comma-separated IPs or CIDR blocks of the
     *   proxies that connect to nginx (e.g. the ingress, 10.2.0.0/16).
     *   The header is read only when REMOTE_ADDR is in one of these.
     * A list header (X-Forwarded-For) is read from the right, skipping
     * trusted proxies, so addresses a client puts at the front are ignored.
     *
     * Reads $_SERVER directly: CakePHP's env() substitutes a client-sent
     * PC-Remote-Addr header for REMOTE_ADDR in some setups.
     */
    static function resolveClientIp()
    {
        self::$_clientIpResolved = true;
        $remote = self::_validIp($_SERVER['REMOTE_ADDR'] ?? null);
        self::$_clientIp = $remote;

        $header = mb_trim((string) getenv('IPEER_CLIENT_IP_HEADER'));
        $trusted = self::_trustedProxies((string) getenv('IPEER_TRUSTED_PROXIES'), $header);
        if ($remote === null || $header === '' || $trusted === []
            || !self::_inCidrs($remote, $trusted)) {
            return;
        }

        $value = $_SERVER['HTTP_' . strtoupper(str_replace('-', '_', $header))] ?? null;
        if (!is_string($value) || mb_trim($value) === '') {
            return;
        }

        $client = null;
        foreach (array_reverse(explode(',', $value)) as $entry) {
            $ip = self::_validIp($entry);
            if ($ip === null) {
                // a malformed hop: nothing left of it can be trusted
                break;
            }
            $client = $ip;
            if (!self::_inCidrs($ip, $trusted)) {
                break;
            }
        }
        if ($client !== null) {
            self::$_clientIp = $client;
        }
    }

    /**
     * The parsed IPEER_TRUSTED_PROXIES list. Parsed, and any setup
     * warning logged, once per request (PHP-FPM resets statics between
     * requests; a long-running CLI process parses once).
     */
    private static function _trustedProxies(string $list, string $header): array
    {
        $key = $header . "\n" . $list;
        if (self::$_trustedProxiesKey === $key) {
            return self::$_trustedProxies;
        }
        self::$_trustedProxiesKey = $key;
        self::$_trustedProxies = self::_parseCidrs($list);
        if (($header === '') !== (self::$_trustedProxies === [])) {
            CakeLog::write('warning', 'Client IP: IPEER_CLIENT_IP_HEADER and IPEER_TRUSTED_PROXIES '
                . 'must both be set (and the list valid); using REMOTE_ADDR');
        }
        return self::$_trustedProxies;
    }

    static function clientIp()
    {
        if (!self::$_clientIpResolved) {
            self::resolveClientIp();
        }
        return self::$_clientIp;
    }

    private static function _validIp($value)
    {
        if (!is_string($value)) {
            return null;
        }
        $ip = mb_trim($value);
        return filter_var($ip, FILTER_VALIDATE_IP) === false ? null : $ip;
    }

    /**
     * @return list<array{string, int}> packed network address and prefix length
     */
    private static function _parseCidrs(string $list): array
    {
        $cidrs = [];
        foreach (explode(',', $list) as $item) {
            $item = mb_trim($item);
            if ($item === '') {
                continue;
            }
            [$address, $prefix] = array_pad(explode('/', $item, 2), 2, null);
            $packed = self::_validIp($address) === null ? false : inet_pton(mb_trim($address));
            if ($packed === false) {
                CakeLog::write('warning', "Ignoring invalid IPEER_TRUSTED_PROXIES entry: $item");
                continue;
            }
            $maxBits = strlen($packed) * 8;
            $bits = $prefix === null ? $maxBits : filter_var($prefix, FILTER_VALIDATE_INT,
                ['options' => ['min_range' => 0, 'max_range' => $maxBits]]);
            if ($bits === false) {
                CakeLog::write('warning', "Ignoring invalid IPEER_TRUSTED_PROXIES entry: $item");
                continue;
            }
            $cidrs[] = [$packed, $bits];
        }
        return $cidrs;
    }

    private static function _inCidrs(string $ip, array $cidrs): bool
    {
        $packed = inet_pton($ip);
        foreach ($cidrs as [$network, $bits]) {
            if (strlen($network) !== strlen($packed)) {
                continue;
            }
            $bytes = intdiv($bits, 8);
            if (substr($packed, 0, $bytes) !== substr($network, 0, $bytes)) {
                continue;
            }
            $rest = $bits % 8;
            if ($rest === 0) {
                return true;
            }
            $mask = (0xff << (8 - $rest)) & 0xff;
            if ((ord($packed[$bytes]) & $mask) === (ord($network[$bytes]) & $mask)) {
                return true;
            }
        }
        return false;
    }

    private static function _generateUuidV4()
    {
        # Adapted from https://stackoverflow.com/questions/2040240/php-function-to-generate-v4-uuid
        try {
            $bytes = random_bytes(16);
        } catch (\Random\RandomException $e) {
            return null;
        }
        $bytes[6] = chr((ord($bytes[6]) & 0x0f) | 0x40);
        $bytes[8] = chr((ord($bytes[8]) & 0x3f) | 0x80);
        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($bytes), 4));
    }
}
