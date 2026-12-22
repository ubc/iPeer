<?php
/**
 * EventsController
 *
 * @uses AppController
 * @package   CTLT.iPeer
 * @author    Pan Luo <pan.luo@ubc.ca>
 * @copyright 2012 All rights reserved.
 * @license   MIT {@link http://www.opensource.org/licenses/MIT}
 */
class EventsController extends AppController
{
    public $name = 'Events';
    public $helpers = array('Html', 'Ajax', 'Javascript', 'Time','FileUpload.FileUpload');
    public $uses = array('GroupEvent', 'User', 'Group', 'Course', 'Event', 'EventTemplateType',
        'SimpleEvaluation', 'Rubric', 'Mixeval', 'Personalize', 'GroupsMembers', 'Penalty', 'Survey','EmailSchedule',
        'EvaluationSubmission', 'EmailTemplate', 'EvaluationRubric', 'EvaluationSimple', 'EvaluationMixeval');
    public $components = array("AjaxList", "Session", "RequestHandler","Email", "Evaluation","ExportBaseNew","ExportCsv","FileUpload.FileUpload");

    /**
     * __construct
     *
     * @access protected
     * @return void
     */
    function __construct()
    {
        $this->Sanitize = new Sanitize;
        parent::__construct();
    }

    /**
     * beforeFilter
     *
     * @access public
     * @return void
     */
    function beforeFilter()
    {
        parent::beforeFilter();

        $this->set('title_for_layout', __('Events', true));

        $this->FileUpload->allowedTypes(array(
            'csv' => null,
        ));
        $this->FileUpload->uploadDir(TMP);
        $this->FileUpload->fileModel(null);
        $this->FileUpload->attr('required', true);
        $this->FileUpload->attr('forceWebroot', false);
    }
    
    /**
     * postProcessData Post Process Data : add released column
     *
     * @param mixed $data
     *
     * @access public
     * @return void
     */
    function postProcessData($data)
    {
        // Check the release dates, and match them up with present date
        if (empty($data)) {
            return $data;
        }
        // loop through each data point, and display it.
        foreach ($data as $i => $entry) {
            $releaseDate = strtotime($entry["Event"]["release_date_begin"]);
            $endDate = strtotime($entry["Event"]["release_date_end"]);
            $resultStart = strtotime($entry['Event']['result_release_date_begin']);
            $resultEnd = strtotime($entry['Event']['result_release_date_end']);
            $timeNow = time();

            if (!$releaseDate) {
                $releaseDate = 0;
            }
            if (!$endDate) {
                $endDate = 0;
            }

            $isReleased = "";
            if ($timeNow < $releaseDate) {
                $isReleased = __("Not Yet Open", true);
            } else if ($timeNow > $endDate) {
                $isReleased = __("Already Closed", true);
            } else {
                $isReleased = __("Open Now", true);
            }

            // Set the is released string
            $entry['!Custom']['isReleased'] = $isReleased;

            // Set the view results column
            $entry['!Custom']['results'] = __("Results", true);

            if ($entry['Event']['event_template_type_id'] == EventTemplateType::SURVEY) {
                $entry['!Custom']['resultReleased'] = 'N/A';
            } else if ($timeNow < $resultStart) {
                $entry['!Custom']['resultReleased'] = 'Not Yet';
            } else if ($timeNow >= $resultEnd) {
                $entry['!Custom']['resultReleased'] = 'Closed';
            } else if ($entry['Event']['auto_release']){
                $entry['!Custom']['resultReleased'] = 'Auto';
            } else {
                $entry['!Custom']['resultReleased'] = 'Manual';
            }

            // group count
            if ($entry['Event']['event_template_type_id'] == EventTemplateType::SURVEY) {
                $entry['!Custom']['group_count'] = 'N/A';
            } else if ($entry['Event']['group_count'] > 0) {
                $entry['!Custom']['group_count'] = $entry['Event']['group_count'];
            } else {
                // evaluation event without any groups - warning
                $entry['!Custom']['group_count'] = "<font color='red'>0</font>";
            }

            // Edit link
            $entry['!Custom']['edit'] = '<span class="edit-link">' . __('Edit', true) . '</span>';

            // Write the entry back
            $data[$i] = $entry;
        }

        // Return the modified data
        return $data;
    }


    /**
     * setUpAjaxList
     *
     * @param mixed $courseId
     *
     * @access public
     * @return void
     */
    function setUpAjaxList($courseId = null)
    {
        // Set up Columns
        $columns = array(
            array("Event.id",             "",            "",     "hidden"),
            array("Event.group_count", "", "", "hidden"),
            array("Event.Title",          __("Title", true),       "auto", "action", "View Event"),
            array("!Custom.results",       __("View", true),       "4em", "action", "View Results"),
            array("!Custom.group_count", __("Groups", true), "2em", "string"),
            array("Event.event_template_type_id", __("Type", true), "", "map",
            array(
                "1" => __("Simple", true),
                "2" => __("Rubric", true),
                "3" => __("Survey", true),
                "4" => __("Mixed", true))),
            array("Event.due_date",       __("Due Date", true),    "10em", "date"),
            array("!Custom.isReleased",    __("Released ?", true), "8em", "string"),
            array("!Custom.resultReleased",       __("Result Released", true),   "6em", "string"),
            array("!Custom.edit",          __("Edit", true),       "4em", "action", "Edit Event"),

            // Release window
            array("Event.release_date_begin", "", "",    "hidden"),
            array("Event.release_date_end",   "", "",    "hidden"),
            array("Event.result_release_date_begin", "", "", "hidden"),
            array("Event.result_release_date_end", "", "", "hidden"),
            array("Event.auto_release", "", "", "hidden"),
        );

        $extraFilters = array('Event.course_id' => $courseId);

        // actions needed for column href resolution
        $actions = array(
            array("View Results", "", "", "evaluations", "view", "Event.id"),
            array("View Event", "", "", "", "view", "Event.id"),
            array("Edit Event", "", "", "", "edit", "Event.id"),
        );

        $recursive = 0;

        $this->AjaxList->setUp($this->Event, $columns, $actions,
            "Event.Title", "Event.Title", null, $extraFilters,
            $recursive, "postProcessData");
        $this->AjaxList->disableContextMenu = true;
    }

    /**
     * index
     *
     * @param mixed $courseId
     *
     * @access public
     * @return void
     */
    function index($courseId = null)
    {
        if (is_null($courseId)) {
            $this->Session->setFlash(__('Error: A course must be specified to view events.', true));
            $this->redirect('/courses');
            return;
        }

        $course = $this->Course->getAccessibleCourseById($courseId, User::get('id'), User::getCourseFilterPermission());
        if (!$course) {
            $this->Session->setFlash(__('Error: Course does not exist or you do not have permission to view this course.', true));
            $this->redirect('/courses');
            return;
        }
        $this->breadcrumb->push(array('course' => $course['Course']));

        // We need to change the session state to point to this
        // course:
        // Initialize a basic non-functional AjaxList
        $this->AjaxList->quickSetUp();
        // Clear the state first, we don't want any previous searches/selections
        $this->AjaxList->clearState();
        $this->setUpAjaxList($courseId);
        // The list's later pages and searches name this course (ajaxList/<id>).
        $this->AjaxList->requestPath = $courseId;
        // Set the display list
        $this->set('course', $course);
        $this->set('paramsForList', $this->AjaxList->getParamsForList());
        $this->set('breadcrumb', $this->breadcrumb->push(__('Events', true)));
    }

    /**
     * ajaxList
     *
     * @access public
     * @return void
     */
    function ajaxList($courseId = null)
    {
        // The same check as index(): each request names its course.
        if (!$this->Course->getAccessibleCourseById($courseId, User::get('id'), User::getCourseFilterPermission())) {
            $this->Session->setFlash(__('Error: Course does not exist or you do not have permission to view this course.', true));
            $this->redirect('/courses');
            return;
        }
        $this->setUpAjaxList($courseId);
        // Process the request for data
        $this->AjaxList->asyncGet('index', $courseId);
    }


    /**
     * view
     *
     * @param mixed $eventId
     *
     * @access public
     * @return void
     */
    function view ($eventId)
    {
        if (!($event = $this->Event->getAccessibleEventById($eventId, User::get('id'), User::getCourseFilterPermission(), array('Course', 'Group.Member', 'EventTemplateType', 'Penalty' => array('order' => array('days_late ASC')))))) {
            $this->Session->setFlash(__("Error: That event does not exist or you don't have access to it", true));
            $this->redirect('/home');
            return;
        }

        $modelName = match ((int) $event['Event']['event_template_type_id']) {
            1 => 'SimpleEvaluation',
            2 => 'Rubric',
            3 => 'Survey',
            4 => 'Mixeval',
            default => null,
        };
        if ($modelName === null) {
            $this->Session->setFlash(__('Error: This event has an unknown evaluation type.', true));
            $this->redirect('/home');
            return;
        }

        // find the related evaluation
        $evaluation = $this->$modelName->find('first', array(
            'conditions' => array('id' => $event['Event']['template_id']),
            'recursive' => -1
        ));

        //merge into event
        $event = array_merge($event, $evaluation);

        //Get all display event types
        $this->set('breadcrumb', $this->breadcrumb->push(array('course' => $event['Course']))->push(array('event' => $event['Event']))->push(__('View', true)));
        $this->set('event', $event);
        $this->set('modelName', $modelName);
        $this->set('topActionButtons', [
            ['url' => '/events/edit/' . $eventId, 'label' => __('Edit Event', true), 'class' => 'edit-button'],
        ]);
        $this->set('bottomActionButtons', [
            ['url' => '/events/delete/' . $eventId, 'label' => __('Delete Event', true), 'class' => 'delete-button'],
        ]);
    }

    /**
     * Add an event
     *
     * @param mixed $courseId
     *
     * @access public
     * @return void
     */
    function add($courseId)
    {
        // a course id that is not a whole number (such as '2abc') does not exist
        $course = $this->_wholeNumber($courseId) === null
            ? null
            : $this->Course->getAccessibleCourseById($courseId, User::get('id'), User::getCourseFilterPermission());
        if (!$course) {
            $this->Session->setFlash(__('Error: Course does not exist or you do not have permission to view this course.', true));
            $this->redirect('/home');
            return;
        }

        // Init form variables needed for display
        $this->set('breadcrumb', $this->breadcrumb->push(array('course' => $course['Course']))->push(__('Add Event', true)));
        $this->set('groups', $this->Group->getGroupsByCourseId($courseId));
        $this->set(
            'eventTemplateTypes',
            $this->EventTemplateType->getEventTemplateTypeList(true)
        );
        $userId = $this->Auth->user('id');
        $this->set(
            'mixevals',
            $this->_templateSelectOptions($this->Mixeval->getBelongingOrPublic($userId), $userId)
        );
        $this->set(
            'simpleEvaluations',
            $this->_templateSelectOptions($this->SimpleEvaluation->getBelongingOrPublic($userId), $userId)
        );
        $this->set(
            'surveys',
            $this->_templateSelectOptions($this->Survey->getBelongingOrPublic($userId), $userId)
        );
        $this->set(
            'rubrics',
            $this->_templateSelectOptions($this->Rubric->getBelongingOrPublic($userId), $userId)
        );
        $emailReminders = array('0'=> 'Disable', '1' => '1 Day', '2'=>'2 Days','3'=>'3 Days','4'=>'4 Days','5'=>'5 Days','6'=>'6 Days','7'=>'7 Days');
        $this->set('emailTemplates', $this->EmailTemplate->getPermittedEmailTemplate(User::get('id'), 'list'));
        $this->set('emailSchedules', $emailReminders);
        $this->set('course_id', $courseId);
        $this->set('reminder_enabled', $this->SysParameter->get('email.reminder_enabled', true));

        // Try to save the data
        if (!empty($this->data)) {
            if (!$this->_limitPostedEvent($courseId)) {
                $this->Session->setFlash("Add event failed.");
                return;
            }
            // need to set the template_id based on the event_template_type_id
            $typeId = $this->data['Event']['event_template_type_id'];
            if ($typeId == EventTemplateType::SIMPLE) {
                $this->data['Event']['template_id'] =
                    $this->data['Event']['SimpleEvaluation'];
            } else if ($typeId == EventTemplateType::RUBRIC) {
                $this->data['Event']['template_id'] =
                    $this->data['Event']['Rubric'];
            } else if ($typeId == EventTemplateType::SURVEY) {
                $this->data['Event']['template_id'] =
                    $this->data['Event']['Survey'];
            } else if ($typeId == EventTemplateType::MIXEVAL) {
                $this->data['Event']['template_id'] =
                    $this->data['Event']['Mixeval'];
            }
            $this->data = $this->_multiMap($this->data);
            if ($this->Event->saveAll($this->data)) {
                $this->Session->setFlash("Add event successful!", 'good');
                //Call the setSchedule function to Schedule reminder emails
                $this->setSchedule($this->Event->id, $this->data);
                // set release status for group event
                $groupEvents = $this->GroupEvent->find('list',
                    array('conditions' => array('event_id'=>$this->Event->id)));
                if (isset($this->data['Event']['auto_release']) && $this->data['Event']['auto_release']) {
                    $this->Evaluation->setGroupEventsReleaseStatus($groupEvents, 'Auto');
                } else {
                    $this->Evaluation->setGroupEventsReleaseStatus($groupEvents, 'None');
                }
                $this->redirect('index/'.$courseId);
                return;
            } else {
                $this->Session->setFlash("Add event failed.");
            }
        }
    }


    /**
     * setSchedule
     *
     * @param mixed $eventId
     * @param mixed $eventData
     *
     * @access public
     * @return void
     */
     function setSchedule($eventId, $eventData)
     {
        $emailFreq = $eventData['Event']['email_schedule'];
        $to = $this->getGroupMembers($eventId); // get members
        if ($emailFreq == 0 || empty($to)) {
            return;
        }

        $emailTemp = $eventData['Event']['EmailTemplate'];
        $template = $this->EmailTemplate->findById($emailTemp);
        $subject = $template['EmailTemplate']['subject'];
        $courseId = $this->Event->getCourseByEventId($eventId);
        //Get the startdate, duedate and frequency of emails
        $startDate = strtotime($eventData['Event']['release_date_begin']) > time() ?
            $eventData['Event']['release_date_begin'] : date('Y-m-j H:i:s');
        $dueDate = $eventData['Event']['due_date'];
        $emailFreq = '+' . $emailFreq . ' day';

        $courseName = $this->Course->getCourseName($courseId);

        //Prepare the data for pushing to the email_schedules table
        $data = array();
        $data['course_id']= $courseId;
        $data['event_id'] = $eventId;
        $data['from'] = $this->Auth->user('id');
        $data['subject'] = $subject;
        $data['content'] = $emailTemp; //saving email template id
        $data['to'] = 'save_reminder;'.implode(';', $to);

        while (strtotime($startDate) < strtotime($dueDate)) {
            $data['date'] = $startDate;
            $startDate = strtotime($emailFreq, strtotime($startDate));
            $startDate = date('Y-m-j H:i:s', $startDate);
            $data = $this->_multiMap($data);
            $this->EmailSchedule->saveAll($data);
        }
     }

    /**
     * getGroupMembers
     *
     * @param mixed $eventId
     *
     * @access public
     * @return array
     */
    function getGroupMembers($eventId)
    {
        $event = $this->Event->findById($eventId);
        if ($event['Event']['event_template_type_id'] == EventTemplateType::SURVEY) {
            $class = $this->User->getEnrolledStudents($event['Event']['course_id']);

            return Set::extract('/User/id', $class);
        } else {
            //Get the groups by the eventId
            $groups = $this->GroupEvent->findAllByEventId($eventId);
            //Get the assigned groupids and their resepctive members for the event
            $groupIds = Set::extract('/GroupEvent/group_id', $groups);
            $members = $this->GroupsMembers->findAllByGroupId($groupIds);

            return Set::extract('/GroupsMembers/user_id', $members);
        }
    }

    /**
     * edit
     *
     * @param mixed $eventId
     *
     * @access public
     * @return void
     */
    function edit($eventId)
    {
        // Check whether the event exists; an id that is not a whole number
        // (such as '8abc') does not
        if ($this->_wholeNumber($eventId) === null
            || !($event = $this->Event->getAccessibleEventById($eventId, User::get('id'), User::getCourseFilterPermission(), array('Course', 'Group', 'Penalty')))) {
            $this->Session->setFlash(__("Error: That event does not exist or you don't have access to it", true));
            $this->redirect('/home');
            return;
        }

        $this->set('topActionButtons', [
            ['url' => '/events/view/' . $eventId, 'label' => __('View Event (discard changes)', true), 'class' => 'edit-button'],
            ['url' => '/events/delete/' . $eventId, 'label' => __('Delete Event', true), 'class' => 'delete-button'],
        ]);

        $orig_email_frequency = $this->calculateFrequency($eventId);
        $this->set('email_schedule', $orig_email_frequency);
        $emailTemp = $this->EmailSchedule->find('first', array(
            'conditions' => array('EmailSchedule.sent' => 0, 'EmailSchedule.event_id' => $eventId)
        ));
        $this->set('reminder_enabled', $this->SysParameter->get('email.reminder_enabled', true));
        if ($emailTemp) {
            $this->set('emailId', $emailTemp['EmailSchedule']['content']);
        }
        $event = $this->Event->getEventById($eventId);

        $posted = !empty($this->data) && array_key_exists('formLoaded', $this->data);
        // before any of the changes below: a post with no event changes nothing
        if ($posted && !$this->_limitPostedEvent($event['Event']['course_id'], $eventId)) {
            $this->Session->setFlash("Edit event failed.");
        } else if ($posted) {
            if (!array_key_exists('formLoaded', $this->data)) {
                $this->Session->setFlash("Edit event failed because the form hasn't finished loading yet.");
                return;
            }
            // need to set the template_id based on the event_template_type_id
            $typeId = $this->data['Event']['event_template_type_id'];
            if ($typeId == EventTemplateType::SIMPLE) {
                $this->data['Event']['template_id'] =
                    $this->data['Event']['SimpleEvaluation'];
            } else if ($typeId == EventTemplateType::RUBRIC) {
                $this->data['Event']['template_id'] =
                    $this->data['Event']['Rubric'];
            } else if ($typeId == EventTemplateType::SURVEY) {
                $this->data['Event']['template_id'] =
                    $this->data['Event']['Survey'];
            } else if ($typeId == EventTemplateType::MIXEVAL) {
                $this->data['Event']['template_id'] =
                    $this->data['Event']['Mixeval'];
            }

            // The release flags change only after the event saved. Read the
            // new value before the save maps the data.
            $newAutoRelease = $this->data['Event']['auto_release'];

            $penaltyData = $this->Penalty->find('all', array('conditions' => array('event_id' => $eventId), 'contain' => false));
            $penalties = array();
            foreach ($penaltyData as $tmp) {
                array_splice($tmp['Penalty'], 1, -2);
                $penalties[] = $tmp['Penalty'];
            }

            isset($this->data['Penalty']) ? $formPenalty = $this->data['Penalty'] : $formPenalty = array();
            // check differences (table vs form data), delete what's missing in form data from db
            foreach ($penalties as $pTmp) {
                if (!in_array($pTmp, $formPenalty)) {
                    $this->Penalty->delete($pTmp['id']);
                }
            }
            $this->data = $this->_multiMap($this->data);
            if ($this->Event->saveAll($this->data)) {
                // update submitted evaluations release status if auto-release status has been changed
                // (after the save, so groups added in this edit are included)
                $groupEvents = $this->GroupEvent->find('list',
                    array('conditions' => array('event_id'=>$eventId)));
                if ($newAutoRelease != $event['Event']['auto_release']) {
                    $model = null;
                    switch ($event['Event']['event_template_type_id']) {
                    case EventTemplateType::SIMPLE:
                        //$model = 'EvaluationSimple';
                        $this->EvaluationSimple->setAllEventCommentRelease($eventId, $this->Auth->user('id'), $newAutoRelease);
                        $this->EvaluationSimple->setAllEventGradeRelease($eventId, $newAutoRelease);
                        break;
                    case EventTemplateType::RUBRIC:
                        $this->Evaluation->changeRubricEvalCommentRelease($newAutoRelease, $groupEvents);
                        $this->EvaluationRubric->setAllEventGradeRelease($eventId, $newAutoRelease);
                        break;
                    case EventTemplateType::MIXEVAL:
                        $this->Evaluation->changeMixedEvalCommentRelease($newAutoRelease, $groupEvents);
                        $this->EvaluationMixeval->setAllEventGradeRelease($eventId, $newAutoRelease);
                        break;
                    }

                    if ($newAutoRelease) {
                        $this->Evaluation->setGroupEventsReleaseStatus($groupEvents, 'Auto');
                    } else {
                        $this->Evaluation->setGroupEventsReleaseStatus($groupEvents, 'None');
                    }
                    // releases or unreleases all grades and comments of the event
                    AuditLog::write('event.auto_release.change', 'event ' . $event['Event']['id'],
                        $event['Event']['auto_release'] ? 'on' : 'off', $newAutoRelease ? 'on' : 'off');
                }
                $this->Session->setFlash("Edit event successful!", 'good');
                if ($this->checkIfChanged($event, $this->data, $orig_email_frequency, $emailTemp)) {
                    // only delete emails that haven't been sent
                    $this->EmailSchedule->deleteAll(array('event_id' => $eventId, 'sent' => 0), false);
                    $this->setSchedule($eventId, $this->data);
                }
                $this->redirect('index/'.$event['Event']['course_id']);
                return;
            } else {
                $this->Session->setFlash("Edit event failed.");
            }
        } else if (!empty($this->data)) {
            $this->Session->setFlash("Edit event failed because the form hasn't finished loading yet.");
        }

        // Sets up the already assigned groups
        $this->set('groups', $this->Group->getGroupsByCourseId($event['Event']['course_id']));

        // Populate the template selections
        $this->set('simpleSelected', '');
        $this->set('rubricSelected', '');
        $this->set('surveySelected', '');
        $this->set('mixevalSelected', '');
        $typeId = $event['Event']['event_template_type_id'];
        $simpleSelected = NULL;
        $rubricSelected = NULL;
        $surveySelected = NULL;
        $mixevalSelected = NULL;
        if ($typeId == EventTemplateType::SIMPLE) {
            $simpleSelected = $event['Event']['template_id'];
            $this->set('simpleSelected', $event['Event']['template_id']);
        } else if ($typeId == EventTemplateType::RUBRIC) {
            $rubricSelected = $event['Event']['template_id'];
            $this->set('rubricSelected', $event['Event']['template_id']);
        } else if ($typeId == EventTemplateType::SURVEY) {
            $surveySelected = $event['Event']['template_id'];
            $this->set('surveySelected', $event['Event']['template_id']);
        } else if ($typeId == EventTemplateType::MIXEVAL) {
            $mixevalSelected = $event['Event']['template_id'];
            $this->set('mixevalSelected', $event['Event']['template_id']);
        }
        $userId = $this->Auth->user('id');
        $this->set(
            'mixevals',
            $this->_templateSelectOptions($this->Mixeval->getBelongingOrPublic($userId, $mixevalSelected), $userId)
        );
        $this->set(
            'simpleEvaluations',
            $this->_templateSelectOptions($this->SimpleEvaluation->getBelongingOrPublic($userId, $simpleSelected), $userId)
        );
        $this->set(
            'surveys',
            $this->_templateSelectOptions($this->Survey->getBelongingOrPublic($userId, $surveySelected), $userId)
        );
        $this->set(
            'rubrics',
            $this->_templateSelectOptions($this->Rubric->getBelongingOrPublic($userId, $rubricSelected), $userId)
        );
        $this->set(
            'eventTemplateTypes',
            $this->EventTemplateType->getEventTemplateTypeList(true)
        );
        $emailReminders = array('0'=> 'Disable', '1' => '1 Day', '2'=>'2 Days','3'=>'3 Days','4'=>'4 Days','5'=>'5 Days','6'=>'6 Days','7'=>'7 Days');
        $this->set('emailTemplates', $this->EmailTemplate->getPermittedEmailTemplate(User::get('id'), 'list'));
        $this->set('emailSchedules', $emailReminders);

        $this->_setEvaluationTypeLock($eventId, $event);

        $this->set('event', $event);
        $this->set('breadcrumb', $this->breadcrumb->push(array('course' => $event['Course']))->push(array('event' => $event['Event']))->push(__('Edit', true)));

        $this->data = $event;
    }

    /**
     * Keep the posted event to the course and the event that the action
     * checked (from the URL). saveAll() saves every model in the form data,
     * and the data can name any course, event, group or late penalty. So this
     * keeps only the data of the event form, sets the course and the event
     * id, and keeps only the course's groups and the event's own penalties.
     *
     * @param int      $courseId the course of the event
     * @param int|null $eventId  the event that is edited, or null for a new event
     *
     * @return bool false when the form data has no event (the action must
     *     not save, nor change anything else)
     */
    private function _limitPostedEvent($courseId, $eventId = null): bool
    {
        if (!is_array($this->data['Event'] ?? null)) {
            $this->data = [];
            return false;
        }
        $this->data = array_intersect_key(
            $this->data,
            array_flip(['Event', 'Group', 'Penalty', 'formLoaded'])
        );

        // the action checked both ids are whole numbers
        $courseId = (int) $courseId;
        $this->data['Event']['course_id'] = $courseId;
        if ($eventId === null) {
            unset($this->data['Event']['id']);
        } else {
            $eventId = (int) $eventId;
            $this->data['Event']['id'] = $eventId;
        }

        // Cake saves data[Group][Group], or data[Group] when that key is not
        // set, as one id or a list of ids; keep one shape, with this course's
        // groups only
        if (array_key_exists('Group', $this->data)) {
            $posted = $this->data['Group']['Group'] ?? $this->data['Group'];
            $courseGroups = array_keys($this->Group->getGroupsByCourseId($courseId));
            $groupIds = [];
            foreach ((array) $posted as $groupId) {
                $groupId = $this->_wholeNumber($groupId);
                if (in_array($groupId, $courseGroups, true)) {
                    $groupIds[] = $groupId;
                }
            }
            $this->data['Group'] = ['Group' => array_values(array_unique($groupIds))];
        }

        // Penalties: Cake saves a flat row or a row wrapped in the model name
        // (data[Penalty][0][Penalty][...]), so unwrap each row and keep the
        // form's fields only. An id that is not one of this event's penalties
        // is dropped, so that row makes a new penalty.
        if (!is_array($this->data['Penalty'] ?? null)) {
            unset($this->data['Penalty']);
            return true;
        }
        $ownPenalties = $eventId === null ? [] : array_keys($this->Penalty->find('list', [
            'conditions' => ['Penalty.event_id' => $eventId],
        ]));
        $fields = array_flip(['id', 'days_late', 'percent_penalty']);
        $penalties = [];
        foreach ($this->data['Penalty'] as $row) {
            if (is_array($row) && is_array($row['Penalty'] ?? null)) {
                $row = $row['Penalty'];
            }
            if (!is_array($row)) {
                continue;
            }
            $row = array_intersect_key($row, $fields);
            if (isset($row['id'])) {
                $penaltyId = $this->_wholeNumber($row['id']);
                if (in_array($penaltyId, $ownPenalties, true)) {
                    $row['id'] = $penaltyId;
                } else {
                    unset($row['id']);
                }
            }
            $penalties[] = $row;
        }
        $this->data['Penalty'] = $penalties;

        return true;
    }

    /**
     * An id from the URL or the form as an int, or null when it is not only
     * digits. A loose compare would also take '1.0', ' 1' or '1e0' as 1,
     * and MySQL would read '2abc' as 2.
     *
     * @param mixed $id the id from the URL or the form
     *
     * @return int|null
     */
    private function _wholeNumber($id): ?int
    {
        return is_scalar($id) && ctype_digit((string) $id) ? (int) $id : null;
    }

    /**
     * The options of a template select, from getBelongingOrPublic().
     *
     * @param array $templates [['id' => 7, 'name' => 'Lab Rubric', 'creator_id' => 2], ...]
     * @param int   $userId    the user who picks a template
     *
     * @return array Both groups, also when one is empty. For example:
     *     [
     *         'My templates' => [7 => 'Lab Rubric (ID 7)'],
     *         'Other templates' => [1 => 'Term Report Evaluation (ID 1)'],
     *     ]
     */
    private function _templateSelectOptions(array $templates, $userId): array
    {
        $own = [];
        $other = [];
        foreach ($templates as $template) {
            // Some stored names start or end with a tab or a line break. The
            // search box shows the option text as it is, so trim it.
            $label = mb_trim($template['name']) . " (ID {$template['id']})";
            if ($template['creator_id'] == $userId) {
                $own[$template['id']] = $label;
            } else {
                $other[$template['id']] = $label;
            }
        }

        return [
            __('My templates', true) => $own,
            __('Other templates', true) => $other,
        ];
    }

    /**
     * Set view variables that lock the evaluation type/template selector once
     * answers or submissions exist for the event. Changing the type after data
     * has been collected orphans the answers in the old type's table. This is a
     * cosmetic guard - the hidden inputs still submit their current values so
     * other edits save normally.
     *
     * @param int   $eventId event id
     * @param array $event   event record (with Event.event_template_type_id and Event.template_id)
     *
     * @return void
     */
    private function _setEvaluationTypeLock($eventId, $event)
    {
        $lockEvaluationType = false;
        foreach (array('EvaluationSubmission', 'EvaluationSimple', 'EvaluationRubric', 'EvaluationMixeval') as $answerModel) {
            if ($this->Event->{$answerModel}->find('count', array('conditions' => array($answerModel . '.event_id' => $eventId)))) {
                $lockEvaluationType = true;
                break;
            }
        }
        $this->set('lockEvaluationType', $lockEvaluationType);

        // When locked, resolve the current type name, template name and a link
        // to the template page so the read-only display can show them.
        $lockedTypeName = '';
        $lockedTemplateName = '';
        $lockedTemplateLink = '';
        if ($lockEvaluationType) {
            $lockedTypeId = $event['Event']['event_template_type_id'];
            $lockedTemplateId = $event['Event']['template_id'];
            $templateModelMap = array(
                1 => array('model' => 'SimpleEvaluation', 'controller' => 'simpleevaluations'),
                2 => array('model' => 'Rubric', 'controller' => 'rubrics'),
                3 => array('model' => 'Survey', 'controller' => 'surveys'),
                4 => array('model' => 'Mixeval', 'controller' => 'mixevals'),
            );
            // Pass false so a type that is no longer offered for selection still
            // resolves to its name when displaying an existing event's value.
            $eventTemplateTypeList = $this->EventTemplateType->getEventTemplateTypeList(false);
            if (isset($eventTemplateTypeList[$lockedTypeId])) {
                $lockedTypeName = $eventTemplateTypeList[$lockedTypeId];
            }
            if (isset($templateModelMap[$lockedTypeId])) {
                $modelName = $templateModelMap[$lockedTypeId]['model'];
                // field() returns false when the template row has been deleted.
                $lockedTemplateName = (string) $this->{$modelName}->field('name', array($modelName . '.id' => $lockedTemplateId));
                $lockedTemplateLink = '/' . $templateModelMap[$lockedTypeId]['controller'] . '/view/' . $lockedTemplateId;
            }
        }
        $this->set('lockedTypeName', $lockedTypeName);
        $this->set('lockedTemplateName', $lockedTemplateName);
        $this->set('lockedTemplateLink', $lockedTemplateLink);
    }

    /**
     * checkIfChanged
     *
     * @param mixed $event
     * @param mixed $data
     * @param int $email_frequency
     * @param int $originalTemp   original template id
     *
     * @access public
     * @return bool -  return 1 if the data has been modified else returns 0
     **/
    function checkIfChanged($event, $data, $email_frequency, $originalTemp)
    {
        $orig_release_date_begin = $event['Event']['release_date_begin'];
        $orig_due_date = $event['Event']['due_date'];
        $new_release_date_begin = $data['Event']['release_date_begin'];
        $new_due_date = $data['Event']['due_date'];
        $orig_frequency = $email_frequency;
        $new_frequency =  $data['Event']['email_schedule'];
        $new_template = $data['Event']['EmailTemplate'] ?? $originalTemp;

        if ($orig_release_date_begin != $new_release_date_begin || $orig_due_date != $new_due_date
            || $orig_frequency != $new_frequency || $originalTemp != $new_template) {
            return 1;
        } else {
            return 0;
        }
    }

    /**
     * calculateFrequency
     *
     * @param int $eventId
     *
     * @access public
     * @return int - email_frequency
     **/
    function calculateFrequency($eventId)
    {
        $schedule = $this->EmailSchedule->find('all', array(
            'conditions' => array('event_id' => $eventId),
            'order' => 'date DESC'
        ));
        $count = count($schedule);
        if ($count <= 0) {
            $email_frequency = 0;
        } else if ($count == 1) {
            $email_frequency = 7; // set to 7 days
        } else {
            // last two emails
            $last = strtotime($schedule[0]['EmailSchedule']['date']);
            $second = strtotime($schedule[1]['EmailSchedule']['date']);
            $diff = $last - $second;
            $email_frequency = ceil($diff/(60*60*24));
        }
        return $email_frequency;
    }

    /**
     * delete
     *
     * @param int $eventId
     *
     * @access public
     * @return void
     */
    function delete ($eventId)
    {
        // Check whether the event exists and user has access
        if (!($event = $this->Event->getAccessibleEventById($eventId, User::get('id'), User::getCourseFilterPermission(), array('Course', 'Group', 'Penalty')))) {
            $this->Session->setFlash(__("Error: That event does not exist or you don't have access to it", true));
            $this->redirect('/home');
            return;
        }

        // confirmation step: show confirmation page unless POST confirms
        if (empty($this->data['Event']['confirm']) || $this->data['Event']['confirm'] !== '1') {
            $this->set('event', $event);
            $this->set('title_for_layout', __('Delete Event', true));
            return;
        }

        if ($this->Event->delete($eventId)) {
            AuditLog::write('event.delete', 'event ' . (int) $eventId);
            $this->Session->setFlash(__('The event has been deleted successfully.', true), 'good');
        } else {
            $this->Session->setFlash(__('Failed to delete the event', true));
        }
        $this->redirect('index/'.$event['Event']['course_id']);
    }

    /**
     * checkDuplicateName
     *
     * @param mixed $courseId course id
     * @param mixed $eventId  event id
     *
     * @access public
     * @return void
     */
    function checkDuplicateName($courseId, $eventId=null)
    {
        if (!$this->RequestHandler->isAjax()) {
            $this->cakeError('error404');
        }
        $this->layout = 'ajax';
        $this->autoRender = false;

        $conditions = array('Event.title' => $this->data['Event']['title'], 'Event.course_id' => $courseId);
        if (!is_null($eventId)) {
            $conditions = $conditions + array('not' => array('Event.id' => $eventId));
        }

        $sFound = $this->Event->find('all', array('conditions' => $conditions));

        return ($sFound) ? __('Event title "', true).$this->data['Event']['title'].__('" already exists in this course.', true) : '';
    }

    /**
     * export 
     *
     * Exports the event listings for a course in csv format
     * Intended to be used in tandem with /events/import
     *
     * @param mixed $courseId
     *
     * @access public
     * @return void
     */
    function export($courseId)
    {
        
        if (!is_numeric($courseId)) {
            $this->Session->setFlash(__('Error: Invalid course id', true));
            $this->redirect('/courses');
            return;
        }
        
        $course = $this->Course->getAccessibleCourseById($courseId, User::get('id'), User::getCourseFilterPermission());
        if (!$course) {
            $this->Session->setFlash(__('Error: Course does not exist or you do not have permission to view this course.', true));
            $this->redirect('/courses');
            return;
        }
        
        $this->breadcrumb->push(array('course' => $course['Course']));
        $this->set('breadcrumb', $this->breadcrumb->push(__('Export Events', true)));
        
        $fileName = "Events-" . date('m.y') . "-" . str_replace(' ', '.', $course['Course']['course']);
        
        // form submission
        if (isset($this->params['form']) && !empty($this->params['form'])) {
            $this->autoRender = false;
            
            $fileName = isset($this->params['form']['file_name']) && !empty($this->params['form']['file_name']) ? $this->params['form']['file_name']: $fileName;
            
            if(!$this->ExportCsv->exportCSV($this->Event->csvExportEventsByCourseId($courseId),$fileName)) {
                $this->autoRender = true;
                $this->Session->setFlash(__('Error: could not generate csv', true));
            } else {
                CakeLog::write('info', sprintf('User %d exported the events of course %d', User::get('id'), $courseId));
            }
            
        }
        
        $this->set('file_name', $fileName);
    }
    
    /**
     * Imports the event listings for a course from csv format
     *
     * Intended to be used in tandem with /events/export
     *
     * @param mixed $courseId
     *
     * @access public
     * @return void
     */
    function import($courseId)
    {   
        if (!is_numeric($courseId)) {
            $this->Session->setFlash(__('Error: Invalid course id', true));
            $this->redirect('/courses');
            return;
        }
        
        $course = $this->Course->getAccessibleCourseById($courseId, User::get('id'), User::getCourseFilterPermission());
        if (!$course) {
            $this->Session->setFlash(__('Error: Course does not exist or you do not have permission to view this course.', true));
            $this->redirect('/courses');
            return;
        }
        
        $this->breadcrumb->push(array('course' => $course['Course']));
        $this->set('breadcrumb', $this->breadcrumb->push(__('Import Events', true))); 
        $this->set('groups', $this->Group->getGroupsByCourseId($courseId));

        
        // File got uploaded
        // ensure file got submitted!
        if (!empty($this->params['form'])) {
            // did the file submit properly
            if ($this->FileUpload->success) {
                $uploadFile = $this->FileUpload->uploadDir.DS.$this->FileUpload->finalFile;
            } else {
                $this->Session->setFlash($this->FileUpload->showErrors());
                return;
            }
            
            // attempt to parse the csv
            $eventData = Toolkit::parseCSV($uploadFile);
            
            // we can now remove the file so we can "return" from the function whenever
            $this->FileUpload->removeFile($uploadFile);
            
            // something wrong with the file
            if(empty($eventData) || empty($eventData[0])) { 
                $this->Session->setFlash(__('Error: The file got uploaded, but could not be processed as a csv.',true));
                return;
            }
            
            // attempt to import
            $importResult = $this->Event->importEventsByCsv($courseId,$eventData,User::get('id'));
            
            if(is_numeric($importResult)) {
                // success
                CakeLog::write('info', sprintf('User %d imported %d events into course %d from a file',
                    User::get('id'), $importResult, $courseId));
                $this->Session->setFlash("$importResult event(s) were imported successfully.", 'good');
                $this->redirect('index/'.$courseId);
            } else {
                // failure
                $this->Session->setFlash("Import Failed <br />" . $importResult);
                return;
            }
            
        }

        
    }
    
    /**
     * _multiMap
     *
     * @param mixed $data data
     *
     * @access private
     * @return array
     */
    function _multiMap($data)
    {
        $ret = array();
        foreach($data as $key => $value) {
            if (is_numeric($value)) $ret[$key] = $value;
            elseif (is_array($value)) $ret[$key] = $this->_multiMap($value);
            elseif (empty($value)) $ret[$key] = null;
            else $ret[$key] = trim($value);
        }
        return $ret;
    }
}
