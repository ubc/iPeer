<?php
App::import('Model', 'EventTemplateType');

/**
 * Finds dangling rows: rows that point to a parent row that does not exist,
 * such as a penalty of a deleted event. The find_dangling_rows shell
 * (app/vendors/shells/find_dangling_rows.php) runs it.
 *
 * Each link has a kind:
 * - clean: nothing uses these rows. clean() deletes them.
 * - report: reported only; deleting them needs a decision first.
 * - info: kept on purpose, reported for information.
 *
 * A link with the value NULL or 0 is "no parent", not dangling. A link
 * whose table or column is not in the database is skipped, so the finder
 * also works on an older schema.
 *
 * @package app.libs
 */
class DanglingRowFinder
{
    const CLEAN = 'clean';
    const REPORT = 'report';
    const INFO = 'info';

    private $db;

    public function __construct()
    {
        // A model with no table and no associations, only to get the
        // datasource of the app (in tests, the test datasource).
        $source = ClassRegistry::init(array('class' => 'AppModel', 'alias' => 'DanglingRowFinderSource', 'table' => false));
        $this->db = ConnectionManager::getDataSource($source->useDbConfig);
    }

    /**
     * The links to check. Keep this list in step with the schema
     * (app/config/sql/ipeer.sql and the delta files).
     *
     * clean() deletes in this order, so a clean link must come after the
     * clean link of its parent: the rows of a deleted parent are then
     * dangling in the same run.
     *
     * @return array of ['child', 'column', 'parent', 'kind', 'where' (on the
     *               child row or null), 'parentWhere' (on the parent row or null),
     *               'label' (null: the parent table name)]
     */
    public static function links(): array
    {
        $link = fn (string $child, string $column, string $parent, string $kind = self::REPORT,
            ?string $where = null, ?string $parentWhere = null, ?string $label = null) =>
            compact('child', 'column', 'parent', 'kind', 'where', 'parentWhere', 'label');
        $template = fn (int $type) => 'event_template_type_id = ' . $type;
        return [
            // Courses and what belongs to them.
            $link('events', 'course_id', 'courses'),
            $link('groups', 'course_id', 'courses'),
            $link('user_courses', 'course_id', 'courses'),
            $link('user_tutors', 'course_id', 'courses'),
            $link('user_enrols', 'course_id', 'courses'),
            $link('course_departments', 'course_id', 'courses'),
            $link('email_schedules', 'course_id', 'courses', self::CLEAN),
            $link('email_schedules', 'event_id', 'events', self::CLEAN),
            // A group email also has the course id, so it goes with the
            // course. The `to` column holds user ids, so the email still works.
            $link('email_schedules', 'grp_id', 'groups', self::INFO),
            $link('groups_members', 'group_id', 'groups'),
            $link('group_events', 'group_id', 'groups'),
            $link('group_events', 'event_id', 'events'),
            $link('evaluation_submissions', 'event_id', 'events'),
            $link('evaluation_submissions', 'grp_event_id', 'group_events'),
            $link('evaluation_simples', 'event_id', 'events'),
            $link('evaluation_simples', 'grp_event_id', 'group_events'),
            $link('evaluation_rubrics', 'event_id', 'events'),
            $link('evaluation_rubrics', 'grp_event_id', 'group_events', self::CLEAN),
            $link('evaluation_rubric_details', 'evaluation_rubric_id', 'evaluation_rubrics', self::CLEAN),
            $link('evaluation_mixevals', 'event_id', 'events'),
            $link('evaluation_mixevals', 'grp_event_id', 'group_events', self::CLEAN),
            $link('evaluation_mixeval_details', 'evaluation_mixeval_id', 'evaluation_mixevals', self::CLEAN),
            $link('penalties', 'event_id', 'events'),
            $link('survey_inputs', 'event_id', 'events'),
            // A group set belongs to a survey event. Sets made before 2013
            // hold a survey template id instead, so they point to no event
            // or to an event of another type: nothing shows or uses them.
            $link('survey_group_sets', 'survey_id', 'events', self::CLEAN,
                null, $template(EventTemplateType::SURVEY), 'survey events'),
            $link('survey_groups', 'group_set_id', 'survey_group_sets', self::CLEAN),
            $link('survey_group_members', 'group_set_id', 'survey_group_sets', self::CLEAN),
            $link('survey_group_members', 'group_id', 'survey_groups', self::CLEAN),

            // The template of an event: the table depends on the event type.
            $link('events', 'template_id', 'simple_evaluations', self::REPORT, $template(EventTemplateType::SIMPLE)),
            $link('events', 'template_id', 'rubrics', self::REPORT, $template(EventTemplateType::RUBRIC)),
            $link('events', 'template_id', 'surveys', self::REPORT, $template(EventTemplateType::SURVEY)),
            $link('events', 'template_id', 'mixevals', self::REPORT, $template(EventTemplateType::MIXEVAL)),

            // The parts of the templates.
            $link('rubrics_loms', 'rubric_id', 'rubrics'),
            $link('rubrics_criterias', 'rubric_id', 'rubrics'),
            $link('rubrics_criteria_comments', 'criteria_id', 'rubrics_criterias'),
            $link('rubrics_criteria_comments', 'rubrics_loms_id', 'rubrics_loms'),
            $link('mixeval_questions', 'mixeval_id', 'mixevals'),
            $link('mixeval_question_descs', 'question_id', 'mixeval_questions'),
            $link('survey_questions', 'survey_id', 'surveys'),
            $link('survey_questions', 'question_id', 'questions'),
            $link('responses', 'question_id', 'questions'),

            // Users: the rows of a deleted user.
            $link('user_courses', 'user_id', 'users'),
            $link('user_tutors', 'user_id', 'users'),
            $link('user_enrols', 'user_id', 'users'),
            $link('groups_members', 'user_id', 'users'),
            $link('survey_group_members', 'user_id', 'users'),
            $link('roles_users', 'user_id', 'users'),
            $link('user_faculties', 'user_id', 'users'),
            $link('personalizes', 'user_id', 'users'),
            $link('user_oauths', 'user_id', 'users'),
            $link('evaluation_submissions', 'submitter_id', 'users'),
            $link('evaluation_simples', 'evaluator', 'users'),
            $link('evaluation_simples', 'evaluatee', 'users'),
            $link('evaluation_rubrics', 'evaluator', 'users'),
            $link('evaluation_rubrics', 'evaluatee', 'users'),
            $link('evaluation_mixevals', 'evaluator', 'users'),
            $link('evaluation_mixevals', 'evaluatee', 'users'),
            $link('survey_inputs', 'user_id', 'users'),
        ];
    }

    /**
     * The name of a link, such as "groups_members.group_id -> groups".
     */
    public static function name(array $link): string
    {
        return sprintf('%s.%s -> %s', $link['child'], $link['column'], $link['label'] ?? $link['parent'])
            . ($link['where'] ? " ({$link['where']})" : '');
    }

    /**
     * Counts the dangling rows of each link, and the group sets with no members
     * (info: repeated or unfinished group formation).
     *
     * @param int $sample how many dangling row ids to give for each link
     *
     * @return array of ['link' => name, 'kind' => clean|report|info,
     *               'count' => int|null, 'ids' => int[], 'skipped' => reason or null]
     */
    public function find(int $sample = 0): array
    {
        $results = [];
        foreach (self::links() as $link) {
            $result = ['link' => self::name($link), 'kind' => $link['kind'], 'count' => null, 'ids' => [], 'skipped' => null];
            $result['skipped'] = $this->missing($link['child'], $link['parent'], $link['column']);
            if ($result['skipped'] === null) {
                $from = $this->danglingFrom($link);
                $result['count'] = (int) $this->select('SELECT COUNT(*) AS n ' . $from)[0]['n'];
                if ($sample > 0 && $result['count'] > 0) {
                    $result['ids'] = $this->ids(sprintf('SELECT c.id %s ORDER BY c.id LIMIT %d', $from, $sample));
                }
            }
            $results[] = $result;
        }
        $results[] = $this->emptyGroupSets($sample);
        return $results;
    }

    /**
     * Deletes the dangling rows of the clean links, in the order of links().
     *
     * @param callable|null $onLink called with ['link' => name, 'deleted' => int]
     *                              after each link that had dangling rows
     *
     * @return int the number of rows deleted
     */
    public function clean(?callable $onLink = null): int
    {
        CakeLog::write('info', 'Dangling row cleanup: start');
        $total = 0;
        foreach (self::links() as $link) {
            if ($link['kind'] !== self::CLEAN
                || $this->missing($link['child'], $link['parent'], $link['column']) !== null) {
                continue;
            }
            if ($this->db->execute('DELETE c ' . $this->danglingFrom($link)) === false) {
                CakeLog::write('error', 'Dangling row cleanup: failed at ' . self::name($link) . ', stopped');
                throw new RuntimeException('delete failed at ' . self::name($link));
            }
            $deleted = (int) $this->db->affected;
            if ($deleted > 0) {
                $total += $deleted;
                CakeLog::write('info', sprintf('Dangling row cleanup: deleted %d rows of %s', $deleted, self::name($link)));
                if ($onLink) {
                    $onLink(['link' => self::name($link), 'deleted' => $deleted]);
                }
            }
        }
        CakeLog::write('info', sprintf('Dangling row cleanup: end, %d rows deleted', $total));
        return $total;
    }

    /**
     * "FROM ... WHERE ..." for the dangling rows of a link, with the child
     * table as `c`.
     */
    private function danglingFrom(array $link): string
    {
        $column = $this->db->name($link['column']);
        return sprintf(
            'FROM %s c LEFT JOIN %s p ON p.id = c.%s%s WHERE c.%s IS NOT NULL AND c.%s <> 0 AND p.id IS NULL%s',
            $this->db->fullTableName($link['child']), $this->db->fullTableName($link['parent']), $column,
            $link['parentWhere'] ? " AND p.{$link['parentWhere']}" : '',
            $column, $column,
            $link['where'] ? " AND c.{$link['where']}" : ''
        );
    }

    private function emptyGroupSets(int $sample): array
    {
        $result = ['link' => 'survey_group_sets with no members', 'kind' => self::INFO, 'count' => null, 'ids' => [], 'skipped' => null];
        $result['skipped'] = $this->missing('survey_group_sets', 'survey_group_members', 'id');
        if ($result['skipped'] === null) {
            $from = sprintf(
                'FROM %s c WHERE NOT EXISTS (SELECT 1 FROM %s m WHERE m.group_set_id = c.id)',
                $this->db->fullTableName('survey_group_sets'), $this->db->fullTableName('survey_group_members')
            );
            $result['count'] = (int) $this->select('SELECT COUNT(*) AS n ' . $from)[0]['n'];
            if ($sample > 0 && $result['count'] > 0) {
                $result['ids'] = $this->ids(sprintf('SELECT c.id %s ORDER BY c.id LIMIT %d', $from, $sample));
            }
        }
        return $result;
    }

    /**
     * Why a link cannot be checked on this database, or null when it can.
     */
    private function missing(string $child, string $parent, string $column): ?string
    {
        $tables = array_filter([$child, $parent], fn ($table) => !$this->tableExists($table));
        if ($tables) {
            return 'no table ' . implode(', ', $tables);
        }
        return $this->columnExists($child, $column) ? null : "no column $child.$column";
    }

    private function tableExists(string $table): bool
    {
        $name = $this->db->fullTableName($table, false);
        return (bool) $this->select('SHOW TABLES LIKE ' . $this->db->value(addcslashes($name, '%_'), 'string'));
    }

    private function columnExists(string $table, string $column): bool
    {
        return (bool) $this->select(sprintf(
            'SHOW COLUMNS FROM %s LIKE %s',
            $this->db->fullTableName($table), $this->db->value(addcslashes($column, '%_'), 'string')
        ));
    }

    private function ids(string $sql): array
    {
        return array_map(fn ($row) => (int) $row['id'], $this->select($sql));
    }

    /**
     * Runs a SELECT without the query cache and gives each row as one flat
     * array.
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
