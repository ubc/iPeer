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

    public static function start(): void
    {
        self::$messages = [];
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

    public function write($type, $message)
    {
        if ($type === 'audit') {
            self::$messages[] = preg_replace('/^Audit: /', '', $message['message']);
        }
        return true;
    }
}
