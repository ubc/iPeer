<?php
App::import('Lib', 'CoursePurge');

/**
 * Deletes old courses and all their data. See app/libs/course_purge.php for
 * the rules.
 *
 *   cake purge_courses <year>                    report only (dry run)
 *   cake purge_courses <year> -limit 100         report only, at most 100 courses
 *   cake purge_courses <year> -limit 100 -execute    delete
 *
 * Put -execute last: a word after it would be read as its value.
 *
 * @package app.vendors.shells
 */
class PurgeCoursesShell extends Shell
{
    public $uses = [];

    /**
     * No welcome banner: Cake's banner clears the terminal first, which
     * wipes the earlier output (and needs TERM to be set).
     */
    function startup()
    {
    }

    function main()
    {
        $options = $this->options();
        if (is_string($options)) {
            $this->err($options);
            $this->help();
            $this->_stop(1);
            return;
        }
        [$year, $limit, $execute] = $options;

        $purge = new CoursePurge();
        // The header goes out with the first course, or after the run, so that
        // a refused year or limit does not print "DELETE:" first.
        $header = $execute
            ? sprintf('DELETE: courses closed by the end of %d, at most %d.', $year, $limit)
            : sprintf('DRY RUN (nothing changes): courses closed by the end of %d, at most %d.', $year, $limit);
        $headerShown = false;
        $showHeader = function () use ($header, &$headerShown) {
            if (!$headerShown) {
                $this->out($header);
                $headerShown = true;
            }
        };

        $summary = $purge->run($year, $execute, $limit, function (array $result) use ($showHeader) {
            $showHeader();
            $date = fn (?string $value) => substr($value ?? '-', 0, 10);
            // Long titles are cut, so each course stays on two or three lines.
            $this->out(sprintf(
                '%s course %d: %s, %s',
                $result['needsReview'] ? '! NEEDS REVIEW: skipped' : '* ' . $result['status'],
                $result['id'], $result['course'], mb_strimwidth($result['title'], 0, 60, '…')
            ));
            $this->out(sprintf(
                '  %s, last activity %s',
                $result['events'] > 0
                    ? 'last event closed ' . $date($result['closed'])
                    : 'no events, course last changed ' . $date($result['closed']),
                $date($result['lastActivity'])
            ));
            if ($result['reason'] !== '') {
                $this->out('  ' . $result['reason']);
            }
        });

        if ($summary['refused'] !== null) {
            $this->err($summary['refused']);
            $this->_stop(1);
            return;
        }
        $showHeader();

        $this->hr();
        $this->out(sprintf('Cutoff: %s', $summary['cutoff']));
        $this->out(sprintf('%s: %d courses', $execute ? 'Deleted' : 'Would delete', count($summary['done'])));
        $this->out(sprintf('Skipped: %d', count($summary['skipped'])));
        $review = array_filter($summary['skipped'], fn ($result) => $result['needsReview']);
        if ($review) {
            $this->out(sprintf(
                '! NEEDS REVIEW: %d courses closed by the cutoff but were used in the last %d years.',
                count($review), CoursePurge::SKIP_IF_ACTIVE_WITHIN_YEARS
            ));
            $this->out('  Check them, and delete them in the UI if they should go: '
                . implode(', ', array_map(fn ($result) => $result['id'], $review)));
        }
        $this->out(sprintf('Failed: %d', count($summary['failed'])));
        if ($summary['failed']) {
            $this->out('Run the purge again to retry the failed courses.');
            $this->_stop(1);
        }
    }

    /**
     * The year, the limit and whether to delete, or an error message.
     */
    private function options(): array|string
    {
        $known = ['limit', 'execute', 'app', 'root', 'working', 'webroot'];
        $unknown = array_diff(array_keys($this->params), $known);
        if ($unknown) {
            return 'Unknown option: -' . implode(', -', $unknown);
        }
        if (count($this->args) !== 1 || !preg_match('/^\d{4}$/', $this->args[0])) {
            return 'Give one year, such as 2015.';
        }
        $execute = $this->params['execute'] ?? false;
        if ($execute !== false && $execute !== true) {
            return 'Put -execute last, with no value after it.';
        }
        $limit = $this->params['limit'] ?? (string) CoursePurge::MAX_COURSES_PER_RUN;
        if (!is_string($limit) || !preg_match('/^\d+$/', $limit)) {
            return 'Give the limit as a number, such as -limit 100.';
        }
        return [(int) $this->args[0], (int) $limit, $execute];
    }

    function help()
    {
        $this->out('Deletes courses that closed (last event) by the end of <year>, and all their data.');
        $this->out('A course with any activity in the last ' . CoursePurge::SKIP_IF_ACTIVE_WITHIN_YEARS
            . ' years is skipped, for a person to review.');
        $this->out('The year must end at least ' . CoursePurge::CUTOFF_MIN_YEARS_AGO . ' years ago.');
        $this->out('');
        $this->out('  cake purge_courses <year> [-limit N] [-execute]');
        $this->out('');
        $this->out('  -limit N   at most N courses (1 to ' . CoursePurge::MAX_COURSES_PER_RUN . ', default ' . CoursePurge::MAX_COURSES_PER_RUN . ')');
        $this->out('  -execute   delete; without it, only report. Put it last.');
        $this->out('');
        $this->out('Take a database backup before a delete run.');
    }
}
