<?php
/**
 * Deletes old courses and all their data. The purge_courses shell
 * (app/vendors/shells/purge_courses.php) runs it.
 *
 * Its job is to pick only courses that are old enough, with two separate
 * questions:
 * - Candidates: courses that closed by the cutoff, the end of a given year.
 *   A course closes with its last event (see lastEventCloseExpr()).
 * - Check, just before each delete: nothing happened in the course after the
 *   cutoff (see lastActivityExpr()). A course that closed but had activity
 *   later is skipped with a warning, for a person to review in the UI.
 * - The cutoff must be at least CUTOFF_MIN_YEARS_AGO years before now.
 *   Nothing overrides this rule.
 * - At most MAX_COURSES_PER_RUN courses in one run, deleted or failed.
 *   Skipped courses do not count.
 * - Without $execute, nothing changes: the run lists what it would delete.
 *
 * The delete itself is the course delete of the UI (Course->delete with its
 * cascade and callbacks). The purge only checks that the course row is gone.
 * A failed course is logged and the run goes on; running it again retries
 * it. Rows a delete leaves behind are for the find_dangling_rows shell.
 *
 * The log gets course ids, course codes and dates, never names.
 *
 * @package app.libs
 */
class CoursePurge
{
    const CUTOFF_MIN_YEARS_AGO = 5;

    // Do a gradual deletion of a few courses per batch
    const MAX_COURSES_PER_RUN = 100;

    // The date for "no date", so that GREATEST() ignores a NULL.
    const NO_DATE = '1000-01-01 00:00:00';

    private $Course;
    private $db;
    private DateTimeImmutable $now;

    /**
     * @param DateTimeImmutable|null $now the time of the run (tests set it)
     */
    public function __construct(?DateTimeImmutable $now = null)
    {
        $this->now = $now ?? new DateTimeImmutable();
        $this->Course = ClassRegistry::init('Course');
        $this->db = ConnectionManager::getDataSource($this->Course->useDbConfig);
    }

    /**
     * The cutoff for a year: the last second of that year. Null when it is
     * later than CUTOFF_MIN_YEARS_AGO before now.
     */
    public function cutoff(int $year): ?string
    {
        $end = new DateTimeImmutable(sprintf('%04d-12-31 23:59:59', $year));
        $floor = $this->now->modify('-' . self::CUTOFF_MIN_YEARS_AGO . ' years');
        return $end <= $floor ? $end->format('Y-m-d H:i:s') : null;
    }

    /**
     * Runs the purge.
     *
     * @param int           $year     delete courses with no activity after this year
     * @param bool          $execute  false: report only, change nothing
     * @param int           $limit    the most courses to delete (1 to MAX_COURSES_PER_RUN)
     * @param callable|null $onCourse called with each course result as it is done
     *
     * @return array the summary: refused, cutoff, done, skipped, failed
     */
    public function run(int $year, bool $execute, int $limit = self::MAX_COURSES_PER_RUN, ?callable $onCourse = null): array
    {
        $summary = [
            'refused' => null, 'cutoff' => null, 'done' => [], 'skipped' => [], 'failed' => [],
        ];
        $cutoff = $this->cutoff($year);
        if ($cutoff === null) {
            $summary['refused'] = sprintf(
                'The year %d is too recent: the cutoff must be at least %d years ago.', $year, self::CUTOFF_MIN_YEARS_AGO
            );
            return $summary;
        }
        if ($limit < 1 || $limit > self::MAX_COURSES_PER_RUN) {
            $summary['refused'] = sprintf('The limit must be from 1 to %d.', self::MAX_COURSES_PER_RUN);
            return $summary;
        }
        $summary['cutoff'] = $cutoff;

        if ($execute) {
            CakeLog::write('info', sprintf('Course purge: start, cutoff %s, limit %d', $cutoff, $limit));
        }
        foreach ($this->candidates($cutoff) as $candidate) {
            // A failed course counts too, so a run stays small when deletes fail.
            if (count($summary['done']) + count($summary['failed']) >= $limit) {
                break;
            }
            $result = $this->purgeCourse($candidate['id'], $cutoff, $execute);
            $key = match ($result['status']) {
                'deleted', 'would delete' => 'done',
                'skipped' => 'skipped',
                default => 'failed',
            };
            $summary[$key][] = $result;
            if ($onCourse) {
                $onCourse($result);
            }
        }
        if ($execute) {
            CakeLog::write('info', sprintf(
                'Course purge: end, %d deleted, %d skipped, %d failed',
                count($summary['done']), count($summary['skipped']), count($summary['failed'])
            ));
        }
        return $summary;
    }

    /**
     * The courses that closed by the cutoff, oldest first. A course with no
     * created and no modified date is not a candidate.
     *
     * @return array of ['id' => int, 'course' => string, 'closed' => string]
     */
    public function candidates(string $cutoff): array
    {
        $rows = $this->select(sprintf(
            'SELECT c.id, c.course, %s AS closed FROM %s c
             WHERE COALESCE(c.modified, c.created) IS NOT NULL
             HAVING closed <= %s
             ORDER BY closed, c.id',
            $this->lastEventCloseExpr(), $this->db->fullTableName('courses'), $this->db->value($cutoff, 'string')
        ));
        return array_map(fn ($row) => [
            'id' => (int) $row['id'], 'course' => (string) $row['course'], 'closed' => $row['closed'],
        ], $rows);
    }

    /**
     * Checks one course again and deletes it (or, without $execute, only
     * says that it would).
     *
     * @return array status (deleted, would delete, skipped, failed), id,
     *               course, title, events (count), closed, lastActivity, reason
     */
    public function purgeCourse(int $id, string $cutoff, bool $execute): array
    {
        $rows = $this->select(sprintf(
            'SELECT c.id, c.course, c.title, (SELECT COUNT(*) FROM %s e WHERE e.course_id = c.id) AS events,
                    %s AS closed, %s AS last_activity FROM %s c WHERE c.id = %d',
            $this->db->fullTableName('events'), $this->lastEventCloseExpr(), $this->lastActivityExpr(),
            $this->db->fullTableName('courses'), $id
        ));
        $result = [
            'status' => 'skipped', 'id' => $id, 'course' => '', 'title' => '', 'events' => 0,
            'closed' => null, 'lastActivity' => null, 'reason' => '',
        ];
        if (!$rows) {
            $result['reason'] = 'not found';
            return $result;
        }
        $result['course'] = (string) $rows[0]['course'];
        $result['title'] = (string) $rows[0]['title'];
        $result['events'] = (int) $rows[0]['events'];
        $result['closed'] = $closed = $rows[0]['closed'];
        $result['lastActivity'] = $last = $rows[0]['last_activity'];

        if ($closed > $cutoff) {
            $result['reason'] = 'closed after the cutoff';
            return $result;
        }
        if ($last > $cutoff) {
            $result['reason'] = 'closed by the cutoff, but had activity after it; review it in the UI';
            CakeLog::write('warning', sprintf(
                'Course purge: skipped course %d (%s), closed %s, last activity %s: %s',
                $id, $result['course'], $closed, $last, $result['reason']
            ));
            return $result;
        }
        if (!$execute) {
            $result['status'] = 'would delete';
            return $result;
        }

        try {
            $this->Course->delete($id, true);
        } catch (Throwable $e) {
            $result['reason'] = get_class($e);
        }
        if ($this->courseExists($id)) {
            $result['status'] = 'failed';
            $result['reason'] = $result['reason'] ?: 'the course is still there';
            CakeLog::write('error', sprintf('Course purge: course %d not deleted: %s', $id, $result['reason']));
            return $result;
        }
        $result['status'] = 'deleted';
        CakeLog::write('info', sprintf(
            'Course purge: deleted course %d (%s), closed %s, last activity %s', $id, $result['course'], $closed, $last
        ));
        return $result;
    }

    /**
     * When the course `c` closed: the latest due or release date of its
     * events. A course with no events closed when it was last changed.
     */
    private function lastEventCloseExpr(): string
    {
        $none = $this->db->value(self::NO_DATE, 'string');
        $date = fn (string $column) => "COALESCE($column, $none)";
        return sprintf(
            'COALESCE((SELECT MAX(GREATEST(%s, %s, %s)) FROM %s e WHERE e.course_id = c.id), GREATEST(%s, %s))',
            $date('e.due_date'), $date('e.release_date_end'), $date('e.result_release_date_end'),
            $this->db->fullTableName('events'), $date('c.created'), $date('c.modified')
        );
    }

    /**
     * The newest activity date of the course `c`: the course itself; its
     * events (changes, due and release dates); the submissions, group events
     * (marking, releases) and evaluations of its events; its groups,
     * instructors, tutors and enrolments; and its scheduled emails.
     */
    private function lastActivityExpr(): string
    {
        $none = $this->db->value(self::NO_DATE, 'string');
        $date = fn (string $column) => "COALESCE($column, $none)";
        $newest = fn (array $columns) => count($columns) > 1
            ? 'GREATEST(' . implode(', ', array_map($date, $columns)) . ')'
            : $date($columns[0]);
        // The newest of the columns over the rows of the course.
        $byCourse = fn (string $table, array $columns) => $date(sprintf(
            '(SELECT MAX(%s) FROM %s x WHERE x.course_id = c.id)', $newest($columns), $this->db->fullTableName($table)
        ));
        // The same over the rows of the course's events.
        $byEvent = fn (string $table, array $columns) => $date(sprintf(
            '(SELECT MAX(%s) FROM %s x JOIN %s e ON e.id = x.event_id WHERE e.course_id = c.id)',
            $newest($columns), $this->db->fullTableName($table), $this->db->fullTableName('events')
        ));
        return 'GREATEST(' . implode(', ', [
            $newest(['c.modified', 'c.created']),
            $byCourse('events', ['x.created', 'x.modified', 'x.due_date', 'x.release_date_end', 'x.result_release_date_end']),
            $byEvent('evaluation_submissions', ['x.date_submitted', 'x.modified']),
            $byEvent('group_events', ['x.modified']),
            $byEvent('evaluation_simples', ['x.modified']),
            $byEvent('evaluation_rubrics', ['x.modified']),
            $byEvent('evaluation_mixevals', ['x.modified']),
            $byCourse('groups', ['x.modified']),
            $byCourse('user_courses', ['x.modified']),
            $byCourse('user_tutors', ['x.modified']),
            $byCourse('user_enrols', ['x.modified']),
            $byCourse('email_schedules', ['x.date']),
        ]) . ')';
    }

    private function courseExists(int $id): bool
    {
        $rows = $this->select(sprintf('SELECT COUNT(*) AS n FROM %s WHERE id = %d', $this->db->fullTableName('courses'), $id));
        return (int) $rows[0]['n'] > 0;
    }

    /**
     * Runs a SELECT without the query cache (rows change during a run) and
     * gives each row as one flat array.
     */
    private function select(string $sql): array
    {
        $rows = $this->db->fetchAll($sql, false);
        if ($rows === false) {
            throw new RuntimeException('query failed');
        }
        return array_map(fn ($row) => array_merge(...array_values($row)), $rows ?: []);
    }
}
