<?php
require_once dirname(__FILE__) . '/request_context.php';

/**
 * Audit lines: who did what to which record, the old and new value, and the
 * outcome. The log engines add who, from where and the request id, and keep
 * these lines at every IPEER_LOG_LEVEL.
 *
 * Use ids only, not people's names, emails or grades.
 */
class AuditLog
{
    /**
     * Log something that was done.
     *
     * @param string      $action what was done, such as 'user.role.change'
     * @param string      $target what it was done to, such as 'user 5'
     * @param string|null $old    the value before, if known
     * @param string|null $new    the value after, if the action has one
     */
    static function write(string $action, string $target, ?string $old = null, ?string $new = null): void
    {
        self::_write('success', $action, $target, $old, $new, null);
    }

    /**
     * Log something that was refused or that failed, as a warning.
     *
     * @param string $action what was tried, such as 'user.role.change'
     * @param string $target what it was tried on, such as 'user 5'
     * @param string $reason why it was refused or failed
     */
    static function failure(string $action, string $target, string $reason): void
    {
        self::_write('failure', $action, $target, null, null, $reason);
    }

    private static function _write(string $outcome, string $action, string $target, ?string $old, ?string $new,
        ?string $reason): void
    {
        $message = "Audit: $action $outcome, $target";
        if ($new !== null) {
            $message .= ': ' . ($old === null ? '' : "$old -> ") . $new;
        }
        if ($reason !== null) {
            $message .= " ($reason)";
        }

        try {
            CakeLog::write('audit', [
                'level' => $outcome === 'failure' ? 'warning' : 'info',
                'message' => $message,
                'fields' => array_filter([
                    'event.dataset' => 'ipeer.audit',
                    'event.action' => $action,
                    'event.outcome' => $outcome,
                    'event.reason' => $reason,
                    'ipeer.audit.target' => $target,
                    'ipeer.audit.old' => $old,
                    'ipeer.audit.new' => $new,
                ], fn($value) => $value !== null),
            ]);
        } catch (Throwable $e) {
            // A log problem must not stop the request.
            error_log('Audit line not written: ' . $e->getMessage());
        }
    }
}
