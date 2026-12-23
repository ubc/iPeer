<?php
/**
 * A log engine that keeps the audit lines of a test:
 *
 *     AuditRecorder::start();
 *     ... the request ...
 *     $lines = AuditRecorder::stop();
 */
class AuditRecorder
{
    private static array $messages = [];
    private static array $warnings = [];

    public static function start(): void
    {
        self::$messages = [];
        self::$warnings = [];
        CakeLog::config('audit_recorder', ['engine' => 'AuditRecorder']);
    }

    /**
     * @return string[] the messages, without the "Audit: " in front
     */
    public static function stop(): array
    {
        CakeLog::drop('audit_recorder');
        return self::$messages;
    }

    /**
     * @return string[] the ordinary warnings logged in the same time
     */
    public static function warnings(): array
    {
        return self::$warnings;
    }

    public function write($type, $message)
    {
        if ($type === 'warning') {
            self::$warnings[] = $message;
        }
        if ($type === 'audit') {
            self::$messages[] = preg_replace('/^Audit: /', '', $message['message']);
        }
        return true;
    }
}
