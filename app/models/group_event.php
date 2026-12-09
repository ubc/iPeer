<?php
/**
 * GroupEvent
 *
 * @uses AppModel
 * @package   CTLT.iPeer
 * @author    Pan Luo <pan.luo@ubc.ca>
 * @copyright 2012 All rights reserved.
 * @license   MIT {@link http://www.opensource.org/licenses/MIT}
 */
class GroupEvent extends AppModel
{
    public $name = 'GroupEvent';
    public $actsAs = array('Traceable', 'Containable');

    public $belongsTo= array(
        'Group' =>
        array(
            'className' => 'Group',
            'conditions' => '',
            'order' => '',
            'dependent' => true,
            'foreignKey' => 'group_id'
        ),
        'Event' =>
        array(
            'className' => 'Event',
            'conditions' => '',
            'order' => '',
            'dependent' => true,
            'foreignKey' => 'event_id'
        ),
    );

    public $hasMany = array(
        'EvaluationSubmission' => array(
            'className' => 'EvaluationSubmission',
            'conditions' => '',
            'order' => '',
            'dependent' => true,
            // One DELETE for all rows, not one delete per row (no delete callbacks).
            'exclusive' => true,
            'foreignKey' => 'grp_event_id'
        ),
        'EvaluationSimple' => array(
            'className' => 'EvaluationSimple',
            'conditions' => '',
            'order' => '',
            'dependent' => true,
            // One DELETE for all rows, not one delete per row (no delete callbacks).
            'exclusive' => true,
            'foreignKey' => 'grp_event_id'
        ),
    );


    /**
     * insertGroups inserts all members into the groups_events table
     *
     * @param int   $id   id
     * @param array $data data
     *
     * @access public
     * @return void
     */
    function insertGroups($id=null, $data=null)
    {
        for ($i=0; $i<count($data['Member']); $i++) {
            if (!empty($id) && !empty($data['Member'][$i])) {
                $tmp = array( 'group_id'=>$data['Member'][$i],'event_id'=>$id, 'marked'=>'not reviewed' );
                $this->save($tmp);
                //reset the id field
                $this->id = null;
            }
        }
    }


    /**
     * Updates all the group events: adds the new groups and deletes the
     * group events of the groups that are not in the list (with their
     * submissions and evaluations, see afterDelete()).
     *
     * @param int       $eventId   Event id
     * @param array|int $newGroups the groups of the event; an empty array
     *                             removes them all. A value that is not a
     *                             group id, such as '' or 0, is left out.
     *
     * @access public
     * @return boolean false when $newGroups is null (nothing changes)
     */
    function updateGroups($eventId, $newGroups)
    {
        if ($newGroups === null) {
            return false;
        }

        // Keep the group ids only: a value such as '' or 0 is no group.
        $newGroups = array_filter(
            is_array($newGroups) ? $newGroups : array($newGroups),
            fn ($groupId) => filter_var($groupId, FILTER_VALIDATE_INT, array('options' => array('min_range' => 1))) !== false
        );
        //get old groupid's
        $tmp = $this->getGroupIDsByEventId($eventId);
        $oldGroups = Set::extract($tmp, '/GroupEvent/group_id');
        $mapping = Set::combine($tmp, '{n}.GroupEvent.group_id', '{n}.GroupEvent.id');
        $insertGroups = array();
        $deleteGroups = array();

        //compare
        $insertGroups = array_diff($newGroups, $oldGroups);
        $deleteGroups = array_diff($oldGroups, $newGroups);

        //insert
        foreach ($insertGroups as $groupId) {
            $tmp = array('event_id' => $eventId, 'group_id' => $groupId, 'marked'=>'not reviewed');
            $this->save($tmp);
            $this->id = null;
        }

        // delete
        foreach ($deleteGroups as $groupId) {
            $this->delete($mapping[$groupId]);
            $this->id = null;
        }

        return true;
    }

    /**
     * Returns list of group id within the selected Event
     *
     * @param int $eventId event id
     *
     * @return array of group ids associated with the event
     */

    function getGroupIDsByEventId($eventId)
    {
        if (empty($eventId) || is_null($eventId)) {
            return;
        }
        return $this->find('all', array(
            'conditions' => array('event_id'=>$eventId),
            'fields' => array('id', 'group_id'),
            'contain' => false,
        ));
    }

    /**
     * Returns list of group events for the correspoding eventId input
     *
     * @param int $eventId event id
     *
     * @return array of grops associated with the event
     */

    function getGroupsByEventId($eventId)
    {
        if (empty($eventId) || is_null($eventId)) {
            return;
        }
        return $this->find('all', array('conditions'=>array('event_id'=>$eventId)));
    }
    /**
     * Returns list of group id within the selected Event
     *
     * @param int $eventId event id
     *
     * @return list of groups by event id
     */

    function getGroupListByEventId($eventId=null, $lazy=false)
    {
        if (empty($eventId) || is_null($eventId)) {
            return;
        }
        $params = [
            'conditions' => ['event_id' => $eventId],
            'fields' => ['id', 'group_id'],
        ];
        if ($lazy) {
            $params['recursive'] = -1;
        }
        $tmp = $this->find('all', $params);
        return $tmp;
    }

    /**
     * returns list of Group Event
     *
     * @param int $eventId event id
     * @param int $groupId group id
     *
     * @return GroupEvent
     */

    function getGroupEventByEventIdGroupId($eventId=null, $groupId=null)
    {
        if (empty($groupId)||is_null($groupId)) {
            return;
        }
        $tmp = $this->find('first', array(
            'conditions' => array('event_id' => $eventId, 'group_id' => $groupId)
        ));
        return $tmp;
    }

    /**
     * Get GroupEvent by user id
     *
     * @param int $userId  user id
     * @param int $eventId event id
     *
     * @return GroupEvents associated with the member
     */

    function getGroupEventByUserId($userId=null, $eventId=null)
    {
        return $this->find('all', array(
            'conditions' => array('GroupEvent.event_id'=>$eventId, 'GroupMember.user_id'=>$userId),
            'fields' => array('GroupEvent.id', 'GroupEvent.group_id', 'GroupEvent.event_id'),
            'joins' => array(
                array(
                    'table' => 'groups_members',
                    'alias' => 'GroupMember',
                    'type' => 'RIGHT',
                    'conditions' => array('GroupMember.group_id = GroupEvent.group_id')
                )
            )
        ));
    }

    /**
     * getLowMark
     *
     * @param bool $eventId     event id
     * @param bool $eventTypeId event type id
     * @param int  $maxPercent  max percent
     * @param int  $minPercent  min percent
     *
     * @access public
     * @return void
     */
    function getLowMark($eventId=null, $eventTypeId=null, $maxPercent=1, $minPercent=0)
    {
        $eventId = $this->castOrFail($eventId, FILTER_VALIDATE_INT);
        $eventTypeId = $this->castOrFail($eventTypeId, FILTER_VALIDATE_INT);
        $maxPercent = $this->castOrFail($maxPercent, FILTER_VALIDATE_FLOAT);
        $minPercent = $this->castOrFail($minPercent, FILTER_VALIDATE_FLOAT);
        $eventTypeEval = array(EventTemplateType::SIMPLE => 'evaluation_simples', EventTemplateType::RUBRIC => 'evaluation_rubrics', EventTemplateType::MIXEVAL => 'evaluation_mixevals');
        $eventType = array(EventTemplateType::SIMPLE => 'simple_evaluations', EventTemplateType::RUBRIC => 'rubrics', EventTemplateType::MIXEVAL => 'mixevals');
        switch ($eventTypeId) {
        case EventTemplateType::SIMPLE:
            return $this->query('SELECT GroupEvent.id,GroupEvent.group_id,GroupEvent.marked
                FROM group_events AS GroupEvent
                WHERE GroupEvent.event_id='.$eventId.'
                AND GroupEvent.id IN (SELECT DISTINCT grp_event_id
                FROM '.$eventTypeEval[$eventTypeId].'
                WHERE event_id='.$eventId.'
                GROUP BY grp_event_id, evaluatee
                HAVING (SUM(score)/COUNT(evaluatee)) < '.$maxPercent.'*(SELECT point_per_member
                FROM '.$eventType[$eventTypeId].'
                WHERE id IN (SELECT template_id AS id
                FROM events WHERE id=GroupEvent.event_id)
            )
            AND (SUM(score)/COUNT(evaluatee)) > '.$minPercent.'*COUNT(evaluatee)*(SELECT point_per_member
            FROM '.$eventType[$eventTypeId].'
            WHERE id IN (SELECT template_id AS id
            FROM events
            WHERE id=GroupEvent.event_id)
        )
    )
    ORDER BY GroupEvent.group_id');
            break;
        case EventTemplateType::RUBRIC:
        case EventTemplateType::MIXEVAL:
            //echo $eventId.' '.$eventTypeId.' '.$maxPercent;
            return $this->query('SELECT GroupEvent.id,GroupEvent.group_id,GroupEvent.marked
                FROM group_events AS GroupEvent
                WHERE GroupEvent.event_id='.$eventId.' AND GroupEvent.id
                IN (SELECT DISTINCT grp_event_id
                FROM '.$eventTypeEval[$eventTypeId].'
                WHERE event_id='.$eventId.'
                GROUP BY grp_event_id, evaluatee
                HAVING (SUM(score)/COUNT(evaluatee)) < '.$maxPercent.'*(SELECT (SELECT sum(multiplier) as sum FROM rubrics_criterias as rc WHERE rc.rubric_id = id )
                FROM '.$eventType[$eventTypeId].'
                WHERE id IN (SELECT template_id AS id
                FROM events
                WHERE id = GroupEvent.event_id)
            )
            AND    (SUM(score)/COUNT(evaluatee)) > '.$minPercent.'*(SELECT (SELECT sum(multiplier) as sum FROM rubrics_criterias as rc WHERE rc.rubric_id = id )
            FROM '.$eventType[$eventTypeId].'
            WHERE id IN (SELECT template_id AS id
            FROM events
            WHERE id=GroupEvent.event_id)
        )
    )
    ORDER BY GroupEvent.group_id');
            break;
        default:
            return null;
        }
    }


    /**
     * Get all not reviewed GroupEvents
     *
     * @param int $eventId event id
     *
     * @return not reviewed GroupEvents
     */
    function getNotReviewed($eventId=null)
    {
        return $this->find('all', array(
            'conditions' => array('GroupEvent.group_id !=' => '0', 'GroupEvent.event_id' => $eventId,
            "OR" => array(
                array('GroupEvent.marked' => "not reviewed"),
                array('GroupEvent.marked' => "to review"))),
            'order' => 'GroupEvent.group_id'
        ));
    }

    /**
     * getGroupMembers
     *
     * @param mixed $groupEventId group event id
     *
     * @access public
     * @return array
     */
    function getGroupMembers($groupEventId)
    {
        return $this->find('all', array(
            'conditions' => array('GroupEvent.id' => $groupEventId),
            'fields' => array('GroupsMembers.*'),
            'joins' => array(
                array(
                    'table' => 'groups_members',
                    'alias' => 'GroupsMembers',
                    'type' => 'LEFT',
                    'conditions' => array('GroupEvent.group_id = GroupsMembers.group_id')
                )
            ),
            'order' => array('GroupsMembers.user_id' => 'ASC')
        ));
    }

    /**
     * Get group members with late evaluations
     *
     * @param int $groupEventId GroupEvent id
     *
     * @return late Group Members
     */
    function getLateGroupMembers($groupEventId)
    {
        $members = Set::extract($this->getGroupMembers($groupEventId), '/GroupsMembers/user_id');
    
        return $this->find('count', array(
            'conditions' => array(
                'GroupEvent.id' => $groupEventId,
                'EvaluationSubmission.date_submitted > Event.due_date',
                'EvaluationSubmission.submitter_id' => $members),
            'joins' => array(
                array(
                    'table' => 'evaluation_submissions',
                    'alias' => 'EvaluationSubmission',
                    'type' => 'LEFT',
                    'conditions' => array('GroupEvent.id = EvaluationSubmission.grp_event_id')
                )
            )
        ));
    }

    /**
     * Get all late GroupEvents for an event
     *
     * @param int $eventId event id
     *
     * @return array of late group members
     */

    function getLate($eventId)
    {
        $eventId = $this->castOrFail($eventId, FILTER_VALIDATE_INT);
        // use the php date to get php time with timezone instead of now() in
        // mysql, just in case the DB has different timezone setting with php
        return $this->query('SELECT GroupEvent.id,GroupEvent.group_id,GroupEvent.marked
            FROM group_events as GroupEvent
            LEFT JOIN events as Event ON GroupEvent.event_id = Event.id
            LEFT JOIN evaluation_submissions as es  on GroupEvent.id=es.grp_event_id
            WHERE GroupEvent.id IN  (SELECT id
            FROM
            (SELECT group_events.id, count( * ) as count1
            FROM group_events
            LEFT JOIN groups_members ON group_events.group_id = groups_members.group_id
            WHERE group_events.event_id = '.$eventId.'
            GROUP BY group_events.group_id) AS tb1
            LEFT JOIN
            (SELECT evaluation_submissions.grp_event_id, count( * ) as count2
            FROM evaluation_submissions
            WHERE evaluation_submissions.event_id = '.$eventId.'
            GROUP BY evaluation_submissions.grp_event_id) AS tb2
            ON tb1.id=tb2.grp_event_id
            WHERE count1 > count2 OR count2 IS NULL)
            AND GroupEvent.group_id != 0 AND (Event.due_date < \''.date("Y-m-d H:i:s").'\' OR date_submitted > due_date)'
        );
    }

    /**
     * Get GroupEvents by event id
     *
     * @param int $eventId event id
     *
     * @return groupEvents
     */

    function getGroupEventByEventId($eventId)
    {
        return $this->find('all', array(
            'conditions' => array('GroupEvent.event_id' => $eventId)
        ));
    }

    /**
     * Get GroupEvent by group id and event id
     *
     * @param int $eventId event id
     * @param int $groupId group id
     *
     * @return GroupEvent
     */

    function getGroupEventByEventIdAndGroupId($eventId, $groupId)
    {
        $returning = $this->find('first', array(
            'conditions' => array('GroupEvent.event_id' => $eventId, 'GroupEvent.group_id' => $groupId),
            'fields' => array('GroupEvent.id')
        ));
        if ($returning) return $returning['GroupEvent']['id'];
        return null;
    }

    /**
     * Returns the type of evaluation for the group_event
     *
     * @param INT $grpEventId group_event_id
     *
     * @return The type of evaluation corresponding to this grpEvent
     */
    function getEvalType($grpEventId)
    {
        $returning = $this->find('first', array(
            'conditions' => array('GroupEvent.id' => $grpEventId),
            'joins' => array(
                array(
                    'table' => 'events',
                    'alias' => 'Event',
                    'type' => 'LEFT',
                    'conditions' => array('GroupEvent.event_id = Event.id')
                )
            ),
            'fields' => array('Event.event_template_type_id')
        ));
        return $returning['Event']['event_template_type_id'];
    }

    /**
     * Returns a grpEvent tuple with the desired fields.
     *
     * @param int   $grpEventid group_event_id
     * @param array $fields     return fields
     *
     * @return group_event_tuple.
     */
    function getGrpEvent($grpEventid=null, $fields=array())
    {
        return $this->find('first', array('conditions' => array('GroupEvent.id' => $grpEventid),
            'fields' => $fields));
    }

    function castOrFail($value, $filter)
    {
        $result = filter_var($value, $filter);
        if ($result === false) {
            throw new InvalidArgumentException('Invalid value: ' . var_export($value, true));
        }
        return $result;
    }

    /**
     * Deletes the rubric and mixed evaluations of a deleted group event, with
     * their details. They are not in $hasMany, so that a GroupEvent find does
     * not read them too. Without this, a group delete leaves them behind (an
     * event delete reaches them through Event). This runs also for a delete
     * without cascade: with the group event gone, nothing can use them.
     *
     * Two queries per evaluation type, not two per evaluation: the details go
     * in one joined DELETE, then the evaluations in one DELETE. These models
     * have no delete callbacks to skip.
     */
    function afterDelete()
    {
        parent::afterDelete();
        // Cake 1.3 sets $this->id to one id here, also after delete() with a
        // list of ids (then only the first one's evaluations go).
        $grpEventId = (int) $this->id;
        $db = $this->getDataSource();

        $this->query(sprintf(
            'DELETE d FROM %s d JOIN %s e ON e.id = d.evaluation_rubric_id WHERE e.grp_event_id = %d',
            $db->fullTableName('evaluation_rubric_details'), $db->fullTableName('evaluation_rubrics'), $grpEventId
        ));
        ClassRegistry::init('EvaluationRubric')->deleteAll(
            ['EvaluationRubric.grp_event_id' => $grpEventId], false, false
        );

        $this->query(sprintf(
            'DELETE d FROM %s d JOIN %s e ON e.id = d.evaluation_mixeval_id WHERE e.grp_event_id = %d',
            $db->fullTableName('evaluation_mixeval_details'), $db->fullTableName('evaluation_mixevals'), $grpEventId
        ));
        ClassRegistry::init('EvaluationMixeval')->deleteAll(
            ['EvaluationMixeval.grp_event_id' => $grpEventId], false, false
        );
    }
}
