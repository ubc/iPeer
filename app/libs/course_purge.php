<?php
/**
 * Deletes old courses and all their data. The purge_courses shell
 * (app/vendors/shells/purge_courses.php) runs it.
 *
 * Its job is to pick only courses that are old enough, with two separate
 * questions:
 * - Candidates: courses that closed by the cutoff, the end of a given year.
 *   A course closes with its last event (see closedExpr()).
 * - Check, just before each delete: nothing happened in the course in the
 *   last SKIP_IF_ACTIVE_WITHIN_YEARS years, counted from now (see
 *   lastActivity()). Activity after the cutoff but before that is fine. A
 *   course that closed but was used recently is skipped with a warning, for
 *   a person to review in the UI.
 * - The cutoff must be at least CUTOFF_MIN_YEARS_AGO years before now.
 *   Nothing overrides this rule.
 * - At most MAX_COURSES_PER_RUN courses in one run, deleted or failed.
 *   Skipped courses do not count.
 * - Without $execute, nothing changes: the run lists what it would delete.
 *
 * The delete itself is the course delete of the UI (Course->delete with its
 * cascade and callbacks). The purge only checks that the course row is gone.
 * A failed course is logged and the run goes on; running it again retries
 * it.
 *
 * The log gets course ids, course codes and dates, never names.
 *
 * @package app.libs
 */
class CoursePurge
{
    const CUTOFF_MIN_YEARS_AGO = 5;

    // A candidate with any activity in this many years before now is skipped.
    const SKIP_IF_ACTIVE_WITHIN_YEARS = 2;

    // Do a gradual deletion of a few courses per batch
    const MAX_COURSES_PER_RUN = 300;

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
            'SELECT c.id, c.course, %s AS closed %s
             WHERE COALESCE(c.modified, c.created) IS NOT NULL
             HAVING closed <= %s
             ORDER BY closed, c.id',
            $this->closedExpr(), $this->coursesWithEvents(), $this->db->value($cutoff, 'string')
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
     *               course, title, events (count), closed, lastActivity, reason,
     *               needsReview (skipped for a person to check)
     */
    public function purgeCourse(int $id, string $cutoff, bool $execute): array
    {
        $rows = $this->select(sprintf(
            'SELECT c.id, c.course, c.title, COALESCE(ev.events, 0) AS events, %s AS closed %s WHERE c.id = %d',
            $this->closedExpr(), $this->coursesWithEvents($id), $id
        ));
        $result = [
            'status' => 'skipped', 'id' => $id, 'course' => '', 'title' => '', 'events' => 0,
            'closed' => null, 'lastActivity' => null, 'reason' => '', 'needsReview' => false,
        ];
        if (!$rows) {
            $result['reason'] = 'not found';
            return $result;
        }
        $result['course'] = (string) $rows[0]['course'];
        $result['title'] = (string) $rows[0]['title'];
        $result['events'] = (int) $rows[0]['events'];
        $result['closed'] = $closed = $rows[0]['closed'];
        $result['lastActivity'] = $last = $this->lastActivity($id);

        if ($closed > $cutoff) {
            $result['reason'] = 'closed after the cutoff';
            return $result;
        }
        $activeSince = $this->now->modify('-' . self::SKIP_IF_ACTIVE_WITHIN_YEARS . ' years')->format('Y-m-d H:i:s');
        if ($last > $activeSince) {
            $result['needsReview'] = true;
            $result['reason'] = sprintf(
                'closed by the cutoff, but had activity in the last %d years; review it in the UI',
                self::SKIP_IF_ACTIVE_WITHIN_YEARS
            );
            if ($execute) {
                CakeLog::write('warning', sprintf(
                    'Course purge: skipped course %d (%s), closed %s, last activity %s: %s',
                    $id, $result['course'], $closed, $last, $result['reason']
                ));
            }
            return $result;
        }
        if (!$execute) {
            $result['status'] = 'would delete';
            return $result;
        }

        // A course whose delete threw is failed, even if its row is gone:
        // the rest of its data may be left. The log has the error.
        try {
            $this->Course->delete($id, true);
            $exists = $this->courseExists($id);
        } catch (Throwable $e) {
            $result['status'] = 'failed';
            $result['reason'] = sprintf('%s: %s', get_class($e), $e->getMessage());
            CakeLog::write('error', sprintf(
                'Course purge: course %d delete threw at %s:%d: %s', $id, $e->getFile(), $e->getLine(), $result['reason']
            ));
            AuditLog::failure('course.delete', 'course ' . (int) $id, 'an error stopped the delete, see the error log');
            return $result;
        }
        if ($exists) {
            $result['status'] = 'failed';
            $result['reason'] = 'the course is still there';
            CakeLog::write('error', sprintf('Course purge: course %d not deleted: %s', $id, $result['reason']));
            AuditLog::failure('course.delete', 'course ' . (int) $id, $result['reason']);
            return $result;
        }
        $result['status'] = 'deleted';
        AuditLog::write('course.delete', 'course ' . (int) $id);
        CakeLog::write('info', sprintf(
            'Course purge: deleted course %d (%s), closed %s, last activity %s', $id, $result['course'], $closed, $last
        ));
        return $result;
    }

    /**
     * "FROM courses c LEFT JOIN ev", where ev has, for each course, the
     * number of events and the latest due or release date of its events
     * (`last_close`). One pass over events: events has no index on course_id.
     *
     * @param int|null $courseId only this course (null: all courses)
     */
    private function coursesWithEvents(?int $courseId = null): string
    {
        $none = $this->db->value(self::NO_DATE, 'string');
        return sprintf(
            'FROM %s c LEFT JOIN (
                SELECT course_id, COUNT(*) AS events,
                       MAX(GREATEST(COALESCE(due_date, %2$s), COALESCE(release_date_end, %2$s),
                                    COALESCE(result_release_date_end, %2$s))) AS last_close
                  FROM %3$s %4$s GROUP BY course_id
             ) ev ON ev.course_id = c.id',
            $this->db->fullTableName('courses'), $none, $this->db->fullTableName('events'),
            $courseId === null ? '' : 'WHERE course_id = ' . $courseId
        );
    }

    /**
     * When the course `c` closed: the latest due or release date of its
     * events (ev.last_close, see coursesWithEvents()). A course with no events
     * closed when it was last changed.
     */
    private function closedExpr(): string
    {
        $none = $this->db->value(self::NO_DATE, 'string');
        return "COALESCE(ev.last_close, GREATEST(COALESCE(c.created, $none), COALESCE(c.modified, $none)))";
    }

    /**
     * The newest activity date of a course: the course itself; its events
     * (changes, due and release dates); the submissions, group events
     * (marking, releases) and evaluations of its events; its groups,
     * instructors, tutors and enrolments; its scheduled emails; and the
     * TeamMaker group sets of its survey events.
     *
     * One small query per table. The tables of evaluation data are read by
     * the course's event ids, so that each query can use its event_id index.
     */
    private function lastActivity(int $courseId): string
    {
        $none = $this->db->value(self::NO_DATE, 'string');
        $newest = function (string $table, array $columns, string $where) use ($none): ?string {
            $dates = array_map(fn ($column) => "COALESCE($column, $none)", $columns);
            $rows = $this->select(sprintf(
                'SELECT MAX(%s) AS d FROM %s WHERE %s',
                count($dates) > 1 ? 'GREATEST(' . implode(', ', $dates) . ')' : $dates[0],
                $this->db->fullTableName($table), $where
            ));
            return $rows[0]['d'] ?? null;
        };
        $course = 'course_id = ' . $courseId;
        $eventIds = array_map(
            fn ($row) => (int) $row['id'],
            $this->select('SELECT id FROM ' . $this->db->fullTableName('events') . ' WHERE ' . $course)
        );
        $idList = implode(',', $eventIds);

        $dates = [
            $newest('courses', ['created', 'modified'], 'id = ' . $courseId),
            $newest('events', ['created', 'modified', 'due_date', 'release_date_end', 'result_release_date_end'], $course),
            $newest('groups', ['modified'], $course),
            $newest('user_courses', ['modified'], $course),
            $newest('user_tutors', ['modified'], $course),
            $newest('user_enrols', ['modified'], $course),
            $newest('email_schedules', ['`date`'], $course),
        ];
        if ($eventIds) {
            $byEvent = "event_id IN ($idList)";
            $dates[] = $newest('evaluation_submissions', ['date_submitted', 'modified'], $byEvent);
            foreach (['group_events', 'evaluation_simples', 'evaluation_rubrics', 'evaluation_mixevals'] as $table) {
                $dates[] = $newest($table, ['modified'], $byEvent);
            }
            // A group set's date is a unix timestamp; 0 means none.
            $dates[] = $newest(
                'survey_group_sets', ['FROM_UNIXTIME(NULLIF(`date`, 0))'], "survey_id IN ($idList)"
            );
        }
        return max(array_filter($dates) ?: [self::NO_DATE]);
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
