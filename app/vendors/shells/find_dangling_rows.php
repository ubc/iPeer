<?php
App::import('Lib', 'DanglingRowFinder');

/**
 * Reports dangling rows: rows that point to a parent row that does not exist.
 * With -execute, it also deletes the dangling rows of the "clean" links. See
 * app/libs/dangling_row_finder.php for the links and their kinds.
 *
 *   cake find_dangling_rows                  counts for each link (report only)
 *   cake find_dangling_rows -ids 10          also the first 10 dangling row ids of each link
 *   cake find_dangling_rows -execute         delete the dangling rows of the clean links
 *
 * Put -execute last: a word after it would be read as its value.
 *
 * @package app.vendors.shells
 */
class FindDanglingRowsShell extends Shell
{
    public $uses = [];

    function main()
    {
        $unknown = array_diff(array_keys($this->params), ['ids', 'execute', 'app', 'root', 'working', 'webroot']);
        if ($unknown || $this->args) {
            $this->err($unknown ? 'Unknown option: -' . implode(', -', $unknown) : 'This shell takes no arguments.');
            $this->help();
            $this->_stop(1);
            return;
        }
        $sample = $this->params['ids'] ?? '0';
        if (!is_string($sample) || !preg_match('/^\d+$/', $sample)) {
            $this->err('Give the number of ids as a number, such as -ids 10.');
            $this->_stop(1);
            return;
        }
        $execute = $this->params['execute'] ?? false;
        if ($execute !== false && $execute !== true) {
            $this->err('Put -execute last, with no value after it.');
            $this->_stop(1);
            return;
        }

        $finder = new DanglingRowFinder();
        $totals = [DanglingRowFinder::CLEAN => 0, DanglingRowFinder::REPORT => 0, DanglingRowFinder::INFO => 0];
        try {
            $results = $finder->find((int) $sample);
        } catch (RuntimeException $e) {
            $this->err('Stopped: ' . $e->getMessage());
            $this->_stop(1);
            return;
        }
        foreach ($results as $result) {
            if ($result['skipped'] !== null) {
                $this->out(sprintf('%8s %-6s %s: %s', 'skipped', '', $result['link'], $result['skipped']));
                continue;
            }
            $totals[$result['kind']] += $result['count'];
            if ($result['count'] > 0) {
                $this->out(sprintf('%8d %-6s %s', $result['count'], $result['kind'], $result['link']));
                if ($result['ids']) {
                    $this->out('                ids: ' . implode(', ', $result['ids']));
                }
            }
        }
        $this->hr();
        $this->out('Links with no dangling rows are not listed.');
        $this->out(sprintf('clean:  %d rows; nothing uses them. -execute deletes them.', $totals[DanglingRowFinder::CLEAN]));
        $this->out(sprintf('report: %d rows; kept, they need a decision first.', $totals[DanglingRowFinder::REPORT]));
        $this->out(sprintf('info:   %d rows; kept on purpose.', $totals[DanglingRowFinder::INFO]));

        if (!$execute) {
            return;
        }
        $this->hr();
        $this->out('DELETE: the dangling rows of the clean links.');
        try {
            $deleted = $finder->clean(function (array $result) {
                $this->out(sprintf('%8d deleted %s', $result['deleted'], $result['link']));
            });
        } catch (RuntimeException $e) {
            $this->err('Stopped: ' . $e->getMessage());
            $this->_stop(1);
            return;
        }
        // Deleting a parent can leave more dangling rows (its children), and the
        // clean links run parents first, so the total can be more than the
        // count above.
        $this->out(sprintf('Deleted %d rows.', $deleted));
    }

    function help()
    {
        $this->out('Reports rows that point to a parent row that does not exist.');
        $this->out('');
        $this->out('  cake find_dangling_rows [-ids N] [-execute]');
        $this->out('');
        $this->out('  -ids N     also give the first N dangling row ids of each link');
        $this->out('  -execute   delete the dangling rows of the clean links; without it, only report.');
        $this->out('             Take a database backup first. Put it last.');
    }
}
