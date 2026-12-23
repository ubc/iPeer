<?php
/**
 * CoursesController
 *
 * @uses AppController
 * @package   CTLT.iPeer
 * @author    Pan Luo <pan.luo@ubc.ca>
 * @copyright 2012 All rights reserved.
 * @license   MIT {@link http://www.opensource.org/licenses/MIT}
 */
class CoursesController extends AppController
{
    public $name = 'Courses';
    public $uses =  array('GroupEvent', 'Course', 'Personalize', 'UserCourse',
        'UserEnrol', 'Group', 'Event', 'User', 'UserFaculty', 'Department',
        'CourseDepartment', 'EvaluationSubmission', 'SurveyInput', 'UserTutor', 'SysParameter');
    public $helpers = array('Html', 'Ajax', 'Javascript', 'Time',
        'Js' => array('Prototype'), 'FileUpload.FileUpload');
    public $components = array('ExportBaseNew', 'AjaxList', 'ExportCsv',
        'FileUpload.FileUpload', 'RequestHandler', 'CanvasCourse', 'CanvasCourseUser');
    private $canvasEnabled;

    /**
     * __construct
     *
     * @access protected
     * @return void
     */
    function __construct()
    {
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
        $this->set('title_for_layout', __('Courses',true));

        $allowTypes = array(
            'text/plain', 'text/csv', 'application/csv',
            'application/csv.ms-excel', 'application/octet-stream',
            'text/comma-separated-values', 'text/anytext');
        $this->FileUpload->allowedTypes(array(
            'txt' => null,
            'csv' => null,
        ));
        $this->FileUpload->uploadDir(TMP);
        $this->FileUpload->fileModel(null);
        $this->FileUpload->attr('required', true);
        $this->FileUpload->attr('forceWebroot', false);

        $this->canvasEnabled = in_array($this->SysParameter->get('system.canvas_enabled', 'false'), array('1', 'true', 'yes'));
        $this->set('canvasEnabled', $this->canvasEnabled);
    }

    function postProcessData($data)
    {
        if (empty($data)) {
            return $data;
        }

        $courseIds = Set::extract('/Course/id', $data);
        $eventCounts = $this->Event->getEventCountsByCourseIds($courseIds);

        foreach ($data as $i => $entry) {
            $entry['!Custom']['event_count'] = $eventCounts[$entry['Course']['id']] ?? 0;
            $entry['!Custom']['edit'] = '<span class="edit-link">' . __('Edit', true) . '</span>';
            $data[$i] = $entry;
        }
        return $data;
    }

    /**
     * _setUpAjaxList
     *
     * @access public
     * @return void
     */
    function _setUpAjaxList()
    {
        // Set up Columns
        $columns = array(
            array("Course.id",            "",            "",      "hidden"),
            array("Course.course",        __("Course", true),      "15em",  "string"),
            array("Course.title",         __("Title", true),       "auto", "action", "Course Home"),
            array("!Custom.event_count", __("Events", true),     "4em",  "action", "View Events"),
            array("Course.term",          __("Term", true),       "auto", "string"),
            array("Course.created",       __("Created", true),    "10em", "date"),
            array("Course.creator_id",           "",            "",     "hidden"),
            array("Course.record_status", __("Status", true),      "5em",  "map",     array("A" => __("Active", true), "I" => __("Inactive", true))),
            array("Course.creator",     __("Created by", true),  "10em", "action", "View Creator"),
            array("!Custom.edit",       __("Edit", true),        "4em",  "action", "Edit Course"),
        );

        // put all the joins together
        $joinTables = array();

        // super admins
        if (User::hasPermission('functions/superadmin')) {
            $extraFilters = '';
        // faculty admins
        } else if (User::hasPermission('controllers/departments')) {
            // includes both FacultyAdmin'd and Instructed courses (outside admin fac)
            $adminList = User::getMyDepartmentsCourseList('list');
            $adminKeys = array_keys($adminList);
            $instrList = $this->Course->getCourseByInstructor($this->Auth->user('id'));
            $instrKeys = (Set::extract('/Course/id', $instrList));
            $extraFilters = array('Course.id' => array_merge($adminKeys, $instrKeys));
        // instructors
        } else {
            $extraFilters = array('Instructor.id' => $this->Auth->user('id'));
        }

        // Set up actions
        $actions = array(
            array(__("Course Home", true), "", "", "", "home", "Course.id"),
            array(__("Edit Course", true), "", "", "", "edit", "Course.id"),
            array(__("View Creator", true), "",    "", "users", "view", "Course.creator_id"),
            array(__("View Events", true), "", "", "events", "index", "Course.id"),
        );

        $recursive = 0;

        $this->AjaxList->setUp($this->Course, $columns, $actions,
            'Course.course', 'Course.course', $joinTables, $extraFilters, $recursive, "postProcessData");
        $this->AjaxList->disableContextMenu = true;
    }


    /**
     * daysLate
     *
     * @param mixed $event          event
     * @param mixed $submissionDate submission date
     *
     * @access public
     * @return void
     */
    function daysLate($event, $submissionDate)
    {
        $days = 0;
        $dueDate = $this->Event->find('first', array('conditions' => array('Event.id' => $event), 'fields' => array('Event.due_date')));
        $dueDate = new DateTime($dueDate['Event']['due_date']);
        $submissionDate = new DateTime($submissionDate);
        $dateDiff = $dueDate->diff($submissionDate);
        if (!$dateDiff->format('%r')) {
            $days = $dateDiff->format('%d');
            if ($dateDiff->format('%i') || $dateDiff->format('%s')) {
                $days++;
            }
        }
        return $days;
    }

    /**
     * index
     *
     * @access public
     * @return void
     */
    function index()
    {
        // Set up the basic static ajax list variables
        $this->_setUpAjaxList();
        // Set the display list
        $this->set('paramsForList', $this->AjaxList->getParamsForList());
    }

    /**
     * ajaxList
     *
     * @access public
     * @return void
     */
    function ajaxList()
    {
        // Set up the list
        $this->_setUpAjaxList();
        // Process the request for data
        $this->AjaxList->asyncGet();
    }

    /**
     * view
     *
     * @param mixed $id
     *
     * @access public
     * @return void
     */
    function view($id)
    {
        $course = $this->Course->getAccessibleCourseById($id, User::get('id'), User::getCourseFilterPermission(), array('Instructor'));
        if (!$course) {
            $this->Session->setFlash(__('Error: Course does not exist or you do not have permission to view this course.', true));
            $this->redirect('index');
            return;
        }

        $this->set('data', $course);
        $this->set('title_for_layout', $course['Course']['full_name']);
        $this->set('topActionButtons', [
            ['url' => '/courses/home/' . $id, 'label' => __('Course Overview', true), 'class' => 'info-button'],
            ['url' => '/courses/edit/' . $id, 'label' => __('Edit Course', true), 'class' => 'edit-button'],
        ]);
        $this->set('bottomActionButtons', [
            ['url' => '/courses/delete/' . $id, 'label' => __('Delete Course', true), 'class' => 'delete-button'],
        ]);
    }

    /**
     * home
     *
     * @param mixed $id
     *
     * @access public
     * @return void
     */
    function home($id)
    {
        $course = $this->Course->getAccessibleCourseById($id, User::get('id'), User::getCourseFilterPermission(), array('Instructor', 'Tutor', 'Event', 'Group'));
        if (!$course) {
            $this->Session->setFlash(__('Error: Course does not exist or you do not have permission to view this course.', true));
            $this->redirect('index');
            return;
        }

        $this->set('data', $course);
        $this->set('title_for_layout', $course['Course']['full_name']);
        $this->set('canvasEnabled', in_array($this->SysParameter->get('system.canvas_enabled', 'false'), array('1', 'true', 'yes')));

        $topActionButtons = [
            ['url' => '/courses/edit/' . $id, 'label' => __('Edit Course', true), 'class' => 'edit-button'],
        ];
        $canvasBaseUrl = $this->SysParameter->get('system.canvas_baseurl');
        if ($canvasBaseUrl && !empty($course['Course']['canvas_id'])) {
            array_unshift($topActionButtons, [
                'url'    => rtrim($canvasBaseUrl, '/') . '/courses/' . intval($course['Course']['canvas_id']),
                'label'  => __('View in Canvas', true),
                'class'  => 'canvas-button',
                'target' => '_blank',
            ]);
        }
        $this->set('topActionButtons', $topActionButtons);
        $this->set('bottomActionButtons', [
            ['url' => '/courses/delete/' . $id, 'label' => __('Delete Course', true), 'class' => 'delete-button'],
        ]);
        $this->render('home');
    }

    /**
     * Set all the necessary variables for the Add and Edit form elements.
     *
     * @param mixed $courseId courseId - default null (eg. add)
     *
     * @return void
     * */
    public function _initFormEnv($courseId = 0) {
        // set the list of departments
        if (User::hasPermission('functions/user/superadmin')) {
            // superadmin permission means you see all departments regardless
            $departments = $this->Course->Department->find('list');
            $instructorList = $this->User->getInstructors('list', array());
        } else {
            // need to limit the departments this user can see
            // get the user's faculties
            $uf = $this->UserFaculty->findAllByUserId($this->Auth->user('id'));
            // get the departments of those faculties
            $ret = $this->Department->getByUserFaculties($uf);
            $departments = Set::combine($ret, '{n}.Department.id', '{n}.Department.name');
            $facultyIds = Set::extract($uf, '/UserFaculty/faculty_id');
            $instructorList = $this->User->getInstructorListByFaculty($facultyIds);
            // a hack for transition from 2.x
            // existing instructors may not get assigned to any department,
            // they have no way to assign course to department. So showing all
            // deparments for those who don't get any deparment
            if (empty($departments)) {
                $departments = $this->Course->Department->find('list');
                $instructorList = $this->User->getInstructors('list', array());
            }
        }
        // set the list available statuses
        $statusOptions = array( 'A' => 'Active', 'I' => 'Inactive');
        $this->set('statusOptions', $statusOptions);

        $this->set('departments', $departments);

        $currentStudents = Set::combine($this->User->getEnrolledStudents($courseId), '{n}.User.id', '{n}.User.full_name');

        $currentProf = $this->User->getInstructorsByCourse($courseId);
        $currentProf = Set::combine($currentProf, '{n}.User.id', '{n}.User.full_name');
        //prevent system-wide instructors that are a student in this course from being listed
        $instructorList = array_diff_key($instructorList,$currentStudents);
        $instructorList = $currentProf + array_diff($instructorList, $currentProf);

        $tutorList = $this->User->getTutors();
        //prevent system-wide tutors that are a student in this course from being listed
        $tutorList = array_diff_key($tutorList,$currentStudents);
        // since there could be users who are tutors in this course, but are not system wide tutors
        $existingTutors = Set::combine($this->User->getTutorsByCourse($courseId), '{n}.User.id', '{n}.User.full_name');
        $tutorList = $existingTutors + $tutorList;

        // set the list of instructors/tutors
        $this->set('instructors', $instructorList);
        $this->set('tutors', $tutorList);
    }

    /**
     * The posted course fields, and the posted people and departments that the
     * form lists. The form leaves out an empty list, so a missing one is empty.
     *
     * @param array $instructors the instructors that can be selected, by user id
     *
     * @return array data for Course::save(), without the course id
     */
    private function _postedCourse(array $instructors): array
    {
        $fields = ['course', 'title', 'term', 'record_status', 'homepage', 'canvas_id'];
        $posted = array_intersect_key($this->data['Course'] ?? [], array_flip($fields));
        $save = ['Course' => array_map('trim', array_filter($posted, 'is_string'))];
        $canvasId = $save['Course']['canvas_id'] ?? '';
        if ($canvasId !== '' && !ctype_digit($canvasId)) {
            unset($save['Course']['canvas_id']);
        }

        $lists = [
            'Instructor' => $instructors,
            'Tutor' => $this->viewVars['tutors'],
            'Department' => $this->viewVars['departments'],
        ];
        foreach ($lists as $name => $listed) {
            $ids = array_filter((array) ($this->data[$name][$name] ?? []), 'is_numeric');
            $save[$name][$name] = array_values(array_intersect(array_keys($listed), $ids));
            $unlisted = array_diff($ids, array_keys($listed));
            if ($unlisted) {
                CakeLog::write('warning', sprintf('Course form of user %d: %s %s not listed, left out',
                    User::get('id'), strtolower($name), implode(', ', $unlisted)));
            }
        }
        return $save;
    }

    /**
     * Retrieves course data from Canvas and populate into $this->data
     */
   protected function _populateWithCanvasCourseData($canvas_course_id)
   {
       $cCourses = CanvasCourseComponent::getAllByIPeerUser($this, User::get('id'), false);
       $selectedCanvasCourse = array_key_exists($canvas_course_id, $cCourses) ? $cCourses[$canvas_course_id] : '';
       if (!empty($selectedCanvasCourse)) {
           $this->data['Course']['course'] = $selectedCanvasCourse->course_code;
           $this->data['Course']['title'] = $selectedCanvasCourse->name;
           if ($selectedCanvasCourse->term && $selectedCanvasCourse->term->name) {
               $this->data['Course']['term'] = $selectedCanvasCourse->term->name;
           }

           // get instructors and TAs from the Canvas course
           $canvasusers = $selectedCanvasCourse->getUsers(
               $this, User::get('id'),
               array(CanvasCourseUserComponent::ENROLLEMNT_QUERY_TA, CanvasCourseUserComponent::ENROLLMENT_QUERY_TEACHER));
           // get the corresponding iPeer users
           $iInstructors = CanvasCourseUserComponent::getCorrespondingUser($this->User, $canvasusers, CanvasCourseUserComponent::ENROLLMENT_TYPE_TEACHER);
           $iTAs = CanvasCourseUserComponent::getCorrespondingUser($this->User, $canvasusers, CanvasCourseUserComponent::ENROLLMENT_TYPE_TA);

           // TAs in Canvas will be treated as instructors in iPeer.
           // Only pre-select those with instructor system role.
           $iPeerInstructors = $this->User->getInstructors('list', array());
           $preSelectInstructors = array_intersect_key($iInstructors + $iTAs, $iPeerInstructors);

           $this->data['Instructor'] = $preSelectInstructors;
           $this->data['Instructor']['Instructor'] = array_keys($preSelectInstructors);
       }
   }

    /**
     * add
     *
     * @access public
     * @return void
     */
    public function add($selCanvas=null)
    {
        $this->set('title_for_layout', 'Add Course');
        $this->_initFormEnv();
        $this->set('instructorSelected', User::get('id'));
        $this->set('canvasCourses', array());

        $instructions = $this->SysParameter->find('first', array('conditions' => array('parameter_code' => 'course.creation.instructions')));
        if (!empty($instructions) && !empty($instructions['SysParameter']['parameter_value'])) {
            $this->set('instructions', $instructions['SysParameter']['parameter_value']);
        }

        if ($selCanvas === 'selCanvas') {
            if ($this->canvasEnabled){
                // map function to keep only the course name
                $map_func = function($value) {
                    // append term name if available
                    if ($value->term && $value->term->name) {
                        return $value->name . ' (' . $value->term->name . ')';
                    }
                    return $value->name;
                };
                $this->set('canvasCourses',
                    array_map($map_func,
                        CanvasCourseComponent::getAllByIPeerUser($this, User::get('id'), true)));
                $this->render('select_canvas');
                return;
            }
            else {
                $this->Session->setFlash(__('Error: Canvas integration not enabled.', true));
                $this->redirect('index');
            }
        }

        // populate data from Canvas
        if (!empty($this->data) && !empty($this->data['Course']) && !empty($this->data['Course']['canvas_course'])) {
            if ($this->canvasEnabled){
                $this->_populateWithCanvasCourseData($this->data['Course']['canvas_course']);
                $this->data['Course']['canvas_id'] = $this->data['Course']['canvas_course'];
                $this->render('edit');
                return;
            }
            else {
                $this->Session->setFlash(__('Error: Canvas integration not enabled.', true));
                $this->redirect('index');
            }
        }

        if (!empty($this->data)) {
            $instructors = $this->viewVars['instructors'];
            if ($this->canvasEnabled) {
                // A Canvas course can preselect instructors of any faculty.
                $instructors += $this->User->getInstructors('list', array());
            }
            $save = $this->_postedCourse($instructors);
            $this->Course->create(false);
            if ($this->Course->save($save)) {
                // add current user to the new course if the user is not an admin
                if (!User::hasPermission('controllers/departments')) {
                    $this->Course->addInstructor($this->Course->id,
                        $this->Auth->user('id'));
                }
                // assign departments to the course if none were selected
                // based on the faculties the instructor(s)' are in
                if (empty($save['Department']['Department'])) {
                    $instructors = $this->UserCourse->findAllByCourseId($this->Course->id);
                    $faculty = $this->UserFaculty->findAllByUserId(Set::extract('/UserCourse/user_id', $instructors));
                    $department = $this->Department->findAllByFacultyId(Set::extract('/UserFaculty/faculty_id', $faculty));
                    $this->CourseDepartment->insertCourses($this->Course->id, Set::extract('/Department/id', $department));
                }
                AuditLog::write('course.add', 'course ' . (int) $this->Course->id);
                $this->Course->logRoleChanges($this->Course->id, []);
                $this->Session->setFlash('Course created!', 'good');
                $this->redirect('index');
                return;
            } else {
                $this->Session->setFlash('Add course failed.');
                // The form shows the names of the selected instructors.
                $selected = array_flip($save['Instructor']['Instructor']);
                $this->data['Instructor']['Instructor'] = $save['Instructor']['Instructor'];
                $this->set('instructors', $this->viewVars['instructors'] + array_intersect_key($instructors, $selected));
            }
        }
        $this->render('edit');
    }

    /**
     * edit
     *
     * @param int $courseId
     *
     * @access public
     * @return void
     */
    public function edit($courseId)
    {
        $this->_initFormEnv($courseId);

        $course = $this->Course->getAccessibleCourseById($courseId, User::get('id'), User::getCourseFilterPermission(), array('Instructor', 'Department'));
        if (!$course) {
            $this->Session->setFlash(__('Error: Course does not exist or you do not have permission to view this course.', true));
            $this->redirect('index');
            return;
        }

        if ($this->canvasEnabled) {
            // map function to keep only the course name
            $map_func = function($value) {
                return $value->name;
            };
            $this->set('canvasCourses',
                array_map($map_func,
                    CanvasCourseComponent::getAllByIPeerUser($this, User::get('id'), false)));
        } else {
            $this->set('canvasCourses', array());
        }

        if (!empty($this->data)) {
            $save = $this->_postedCourse($this->viewVars['instructors']);
            $save['Course']['id'] = $course['Course']['id'];
            // The form selects no Canvas course when it cannot list the linked one.
            if (empty($save['Course']['canvas_id']) && !isset($this->viewVars['canvasCourses'][$course['Course']['canvas_id']])) {
                unset($save['Course']['canvas_id']);
            }
            // Keep the departments that this user's form does not list.
            $save['Department']['Department'] = array_merge(
                $save['Department']['Department'],
                array_diff(Set::extract('/Department/id', $course), array_keys($this->viewVars['departments']))
            );
            $rolesBefore = $this->Course->getMemberRoles($course['Course']['id']);
            $success = $this->Course->save($save);
            if ($success) {
                $this->Course->logRoleChanges($course['Course']['id'], $rolesBefore);
                $this->Session->setFlash(__('The course was updated successfully.', true), 'good');
                // Instructors who took themselves off the course cannot open it any more.
                $canOpen = $this->Course->getAccessibleCourses(User::get('id'), User::getCourseFilterPermission(), 'first',
                    ['conditions' => ['Course.id' => $course['Course']['id']], 'contain' => []]);
                $this->redirect($canOpen ? 'home/' . $course['Course']['id'] : 'index');
                return;
            } else if (!$success) {
                $this->Session->setFlash(__('Error: Course edits could not be saved.', true));
            }
        }

        $course['Instructor']['Instructor'] = Set::extract('/Instructor/id', $course);
        $tutors = $this->UserTutor->findAllByCourseId($courseId);
        $course['Tutor']['Tutor'] = Set::extract('/UserTutor/user_id', $tutors);

        $this->data = $course;
        $this->set('breadcrumb', $this->breadcrumb->push(array('course' => $course['Course']))->push(__('Edit Course', true)));
    }


    /**
     * delete
     *
     * @param mixed $id
     *
     * @access public
     * @return void
     */
    function delete($id)
    {
        $course = $this->Course->getAccessibleCourseById($id, User::get('id'), User::getCourseFilterPermission());
        if (!$course) {
            $this->Session->setFlash(__('Error: Course does not exist or you do not have permission to view this course.', true));
            $this->redirect('index');
            return;
        }

        if (!isset($this->data['Course']['confirm']) || $this->data['Course']['confirm'] !== '1') {
            // GET request (or unconfirmed POST request): render delete confirmation view
            $this->set('course', $course);
            return;
        }

        // POST request: proceed with deletion
        if ($this->Course->delete($id)) {
            AuditLog::write('course.delete', 'course ' . (int) $id);
            //Delete all corresponding data start here
            //Instructors: Instructor record will remain in database, but the join table records will be deleted
            $this->Course->UserCourse->deleteAll(array('UserCourse.course_id' => $id));

            // same for students
            $this->Course->UserEnrol->deleteAll(array('UserEnrol.course_id' => $id));
            //Events: TODO
            $this->Session->setFlash(__('The course was deleted successfully.', true), 'good');
        } else {
            $this->Session->setFlash('Cannot delete the course. Check errors below');
        }
        $this->redirect('index');
    }

    /**
     * Whether the user can access the course.
     *
     * @param mixed $courseId course id
     *
     * @return bool
     */
    private function _accessibleCourse($courseId): bool
    {
        return $this->_oneId($courseId) && (bool) $this->Course->getAccessibleCourseById(
            $courseId, User::get('id'), User::getCourseFilterPermission());
    }

    /**
     * Whether a posted id is one whole number. A list of ids, as a changed
     * form can send, would pass a check on its first id and then reach the
     * others.
     *
     * @param mixed $id the posted id
     *
     * @return bool
     */
    private function _oneId($id): bool
    {
        return is_scalar($id) && ctype_digit((string) $id) && (int) $id > 0;
    }

    /**
     * Find a survey event that the user can access, optionally only in one
     * course.
     *
     * @param mixed $eventId  event id
     * @param mixed $courseId the course the survey must be in, or null for any
     *
     * @return array|false the event, or false
     */
    private function _accessibleSurvey($eventId, $courseId = null)
    {
        if (!$this->_oneId($eventId)) {
            return false;
        }
        $event = $this->Event->getAccessibleEventById($eventId, User::get('id'), User::getCourseFilterPermission(), []);
        if (!$event || $event['Event']['event_template_type_id'] != EventTemplateType::SURVEY ||
            ($courseId !== null && $event['Event']['course_id'] != $courseId)) {
            return false;
        }
        return $event;
    }

    /**
     * Log a refused move or import. A form only offers valid choices, so a
     * refusal means a changed form. The values are not logged.
     *
     * @param string $action 'move' or 'import'
     *
     * @return void
     */
    private function _logRefusedChoice(string $action): void
    {
        AuditLog::failure('form.refused', "controllers/Courses/$action",
            'a course, survey or student that the page does not offer');
    }

    /**
     * move
     *
     * @access public
     * @return void
     */
    function move()
    {
        if (!empty($this->data)) {
            $data = $this->data['Course'];
            $move = $data['action'];

            // The courses, surveys and student must be ones this page offers:
            // two different courses, a survey in each with the same template,
            // and a student who submitted the source survey.
            $valid = $this->_accessibleCourse($data['sourceCourses'] ?? null) &&
                $this->_accessibleCourse($data['destCourses'] ?? null) &&
                $data['sourceCourses'] != $data['destCourses'];
            if ($valid) {
                $source = $this->_accessibleSurvey($data['sourceSurveys'] ?? null, $data['sourceCourses']);
                $dest = $this->_accessibleSurvey($data['destSurveys'] ?? null, $data['destCourses']);
                $valid = $source && $dest && $source['Event']['template_id'] == $dest['Event']['template_id'] &&
                    $this->_oneId($data['submitters'] ?? null) &&
                    $this->EvaluationSubmission->getEvalSubmissionByEventIdSubmitter($data['sourceSurveys'], $data['submitters']);
            }
            if (!$valid) {
                $this->_logRefusedChoice('move');
                $this->Session->setFlash(__('Error: Choose the courses, surveys and student from the lists.', true));
                $this->redirect('move');
                return;
            }

            $destSub = $this->EvaluationSubmission->getEvalSubmissionByEventIdSubmitter(
                $data['destSurveys'], $data['submitters']);
            if (!empty($destSub)) {
                $this->Session->setFlash(__('The student has already submitted to the destination survey', true));
                $this->redirect('move');
                return;
            }
            // making copies of the submission and survey inputs
            $sub = $this->EvaluationSubmission->getEvalSubmissionByEventIdSubmitter(
                $data['sourceSurveys'], $data['submitters']);
            $inputs = $this->SurveyInput->getByEventIdUserId(
                $data['sourceSurveys'], $data['submitters']);

            // if choose to copy set id to null
            if (!$move) {
                $sub['EvaluationSubmission']['id'] = null;
            }
            $sub['EvaluationSubmission']['event_id'] = $data['destSurveys'];
            $sInputs = array();
            foreach ($inputs as $input) {
                $tmp = $input['SurveyInput'];
                if (!$move) {
                    $tmp['id'] = null;
                }
                $tmp['event_id'] = $data['destSurveys'];
                $sInputs[] = $tmp;
            }
            $action = ($move) ? 'moved' : 'copied';
            $this->User->id = $data['submitters'];
            $student = h((string) $this->User->field('full_name'));
            $this->Course->id = $data['destCourses'];
            $to = h((string) $this->Course->field('full_name'));

            $msg = '';
            if ($this->EvaluationSubmission->save($sub) && $this->SurveyInput->saveAll($sInputs)) {
                $msg = sprintf(__('%s was successfully %s to %s.', true), $student, $action, $to);
            } else {
                $this->Session->setFlash(sprintf(__('%s was not successfully %s to %s.', true), $student, $action, $to));
                $this->redirect('move');
                return;
            }

            $destRoles = $this->Course->getMemberRoles($data['destCourses']);
            $sourceRoles = $this->Course->getMemberRoles($data['sourceCourses']);
            // if student is not enrolled in destination course - enrol them
            $enrol = $this->Course->getAccessibleCourseById($data['destCourses'], $data['submitters'], Course::FILTER_PERMISSION_ENROLLED);
            if (!$enrol) {
                if (!$this->User->addStudent($data['submitters'], $data['destCourses'])) {
                    $msg .= sprintf(__(' %s was unsuccessfully enrolled to %s.', true), $student, $to);
                }
            }

            // removeStudent() with no enrolment would delete the last saved
            // enrolment, the one in the destination course.
            if ($move && $this->Course->getAccessibleCourseById($data['sourceCourses'], $data['submitters'], Course::FILTER_PERMISSION_ENROLLED)) {
                $this->Course->id = $data['sourceCourses'];
                $from = h((string) $this->Course->field('full_name'));
                if (!$this->User->removeStudent($data['submitters'], $data['sourceCourses'])) {
                    $msg .= sprintf(__(' %s was unsuccessfully unenrolled from %s.', true), $student, $from);
                }
            }
            $this->Course->logRoleChanges($data['destCourses'], $destRoles);
            $this->Course->logRoleChanges($data['sourceCourses'], $sourceRoles);
            $this->Session->setFlash($msg, 'good');
        }
        // clear data when user is redirected back to this page
        $this->data = null;

        $sourceCourses = $this->Course->getAccessibleCourses(User::get('id'), User::getCourseFilterPermission(), 'list');
        $sourceEvents = $this->Event->getActiveSurveyEvents(array_keys($sourceCourses));
        $courseIds = array_unique(Set::extract('/Event/course_id', $sourceEvents));
        $sourceCourses = $this->Course->getCourseList($courseIds);
        asort($sourceCourses);

        $this->set('sourceCourses', $sourceCourses);
        $this->set('sourceSurveys', array());
        $this->set('submitters', array());
        $this->set('destCourses', array());
        $this->set('destSurveys', array());
        $this->set('title_for_layout', __('Move Students', true));
    }

    /**
     * ajax_options
     *
     * @access public
     * @return void
     */
    function ajax_options()
    {
        if (!$this->RequestHandler->isAjax()) {
            $this->cakeError('error404');
        }

        $options = [];
        switch($_GET['field']) {
            // Each list is for a course or survey that the user can access;
            // anything else gives an empty list.
            case 'sCourses':
                if ($this->_accessibleCourse($_GET['courseId'] ?? null)) {
                    $options = $this->Event->getActiveSurveyEvents($_GET['courseId'], 'list');
                }
                break;
            case 'sSurveys':
                if ($this->_accessibleSurvey($_GET['surveyId'] ?? null)) {
                    $sub = $this->EvaluationSubmission->findAllByEventId($_GET['surveyId']);
                    $options = $this->User->getFullNames(Set::extract('/EvaluationSubmission/submitter_id', $sub));
                }
                break;
            case 'submitters':
                $event = $this->_accessibleSurvey($_GET['surveyId'] ?? null);
                if (!$event) {
                    break;
                }
                $destCourses = $this->Course->getAccessibleCourses(User::get('id'), User::getCourseFilterPermission(), 'list');
                $destEvents = $this->Event->getSurveyByCourseIdTemplateId(array_keys($destCourses),
                    $event['Event']['template_id'], 'all');
                $options = $this->Course->getCourseList(array_unique(Set::extract('/Event/course_id', $destEvents)));
                if ($this->_oneId($_GET['courseId'] ?? null)) {
                    unset($options[$_GET['courseId']]); //remove source course
                }
                break;
            case 'dCourses':
                $event = $this->_accessibleSurvey($_GET['surveyId'] ?? null);
                if (!$event || !$this->_accessibleCourse($_GET['courseId'] ?? null)) {
                    break;
                }
                $options = $this->Event->getSurveyByCourseIdTemplateId(
                    $_GET['courseId'], $event['Event']['template_id']);
                break;
            case 'importDestCourses':
                $options = $this->Course->getAccessibleCourses(User::get('id'), User::getCourseFilterPermission(), 'list');
                if ($this->_oneId($_GET['courseId'] ?? null)) {
                    unset($options[$_GET['courseId']]); // remove source course
                }
                break;
        }

        asort($options);
        $this->set('options', $options);
    }

    /**
     * import
     *
     * @access public
     * @return void
     */
    function import()
    {
        if (!empty($this->data)) {
            // check that file upload worked
            if ($this->FileUpload->success) {
                $uploadFile = $this->FileUpload->uploadDir.DS.$this->FileUpload->finalFile;
            } else {
                $this->Session->setFlash($this->FileUpload->showErrors());
                return;
            }

            $data = $this->data['Course'];
            // The courses and surveys must be ones this page offers.
            $valid = $this->_accessibleCourse($data['sourceCourses'] ?? null) &&
                $this->_accessibleCourse($data['destCourses'] ?? null) &&
                $data['sourceCourses'] != $data['destCourses'] &&
                in_array($data['identifiers'] ?? null, ['student_no', 'username'], true);
            if ($valid && isset($data['sourceSurveys'])) {
                $source = $this->_accessibleSurvey($data['sourceSurveys'], $data['sourceCourses']);
                $valid = (bool) $source;
                if ($valid && empty($data['surveyChoices'])) {
                    // An existing destination survey must have the same
                    // questions, as in move().
                    $dest = $this->_accessibleSurvey($data['destSurveys'] ?? null, $data['destCourses']);
                    $valid = $dest && $dest['Event']['template_id'] == $source['Event']['template_id'];
                }
            }
            if (!$valid) {
                $this->_logRefusedChoice('import');
                $this->FileUpload->removeFile($uploadFile);
                $this->Session->setFlash(__('Error: Choose the courses and surveys from the lists.', true));
                $this->redirect('import');
                return;
            }

            $students = Toolkit::parseCSV($uploadFile);
            $identifiers = Set::extract('/'.Course::IDENTIFIER, $students);
            $move = $data['action'];
            $field = $data['identifiers'];
            $fieldText = ($field == 'student_no') ? __('student number', true) : __('username', true);

            // create a copy of the source survey else grab destSurveys id
            $destEventId = null;
            if (isset($data['sourceSurveys'])) {
                if ($data['surveyChoices']) {
                    $event = $this->Event->findById($data['sourceSurveys']);
                    $event['Event']['id'] = null;
                    $event['Event']['course_id'] = $data['destCourses'];
                    if (!$this->Event->save($event['Event'])) {
                        $this->Session->setFlash(__('Error: Event was unable to be created.', true));
                        $this->redirect('import');
                        return;
                    }
                    $destEventId = $this->Event->getLastInsertID();
                } else {
                    $destEventId = $data['destSurveys'];
                }
            }

            $error = array();
            $success = array();
            $users = array();
            if (!empty($identifiers)) {
                $users = $this->User->find('all', array(
                    'conditions' => array('User.'.$field => $identifiers, 'Role.id' => $this->User->USER_TYPE_STUDENT),
                    'contain' => array('Role')
                ));
            }

            $invalid = array_diff($identifiers, Set::extract('/User/'.$field, $users));
            foreach ($invalid as $inv) {
                $error[$inv] = sprintf(__('No student with %s %s exists.', true), $fieldText, $inv);
            }
            $enrolled = $this->UserEnrol->findAllByCourseId($data['sourceCourses']);
            $enrolled = Set::extract('/UserEnrol/user_id', $enrolled);
            $destEnrolled = $this->UserEnrol->findAllByCourseId($data['destCourses']);
            $destEnrolled = Set::extract('/UserEnrol/user_id', $destEnrolled);
            if($move) {
                $event = $this->Event->findAllByCourseId($data['sourceCourses']);
                $eventIds = Set::extract('/Event/id', $event);
                $sub = $this->EvaluationSubmission->find('all', array(
                    'conditions' => array('grp_event_id !=' => null, 'submitter_id' => $enrolled,
                        'EvaluationSubmission.event_id' => $eventIds)));
                $submission = Set::combine($sub, '{n}.EvaluationSubmission.id', '{n}.EvaluationSubmission', '{n}.EvaluationSubmission.submitter_id');
            }
            $destRoles = $this->Course->getMemberRoles($data['destCourses']);
            $sourceRoles = $this->Course->getMemberRoles($data['sourceCourses']);
            // enrol student
            foreach ($users as $user) {
                $sub = null;
                $destSub = null;
                $identifier = $user['User'][$field];
                // enrol student to destination course if not already enrolled
                if (!in_array($user['User']['id'], $destEnrolled)) {
                    if (!$this->User->addStudent($user['User']['id'], $data['destCourses'])) {
                        $error[$identifier] = __('The student could not be enrolled to the destination course.', true);
                        continue;
                    }
                }
                // move or copy survey submission
                if (isset($data['sourceSurveys'])) {
                    $sub = $this->EvaluationSubmission->getEvalSubmissionByEventIdSubmitter(
                        $data['sourceSurveys'], $user['User']['id']);
                    $destSub = $this->EvaluationSubmission->getEvalSubmissionByEventIdSubmitter(
                        $destEventId, $user['User']['id']);
                    if ($sub && empty($destSub)) {
                        $inputs = $this->SurveyInput->getByEventIdUserId(
                            $data['sourceSurveys'], $user['User']['id']);
                        // if choose to copy set id to null
                        if (!$move) {
                            $sub['EvaluationSubmission']['id'] = null;
                        }
                        $sub['EvaluationSubmission']['event_id'] = $destEventId;
                        $sInputs = array();
                        foreach ($inputs as $input) {
                            $tmp = $input['SurveyInput'];
                            if (!$move) {
                                $tmp['id'] = null;
                            }
                            $tmp['event_id'] = $destEventId;
                            $sInputs[] = $tmp;
                        }
                        if (!($this->EvaluationSubmission->save($sub) && $this->SurveyInput->saveAll($sInputs))) {
                            $error[$identifier] = __("The student's survey submission could not be transferred, however they are enrolled in the destination course.", true);
                            continue;
                        }
                    }
                }
                if (!isset($error[$identifier])) {
                    $success[$identifier] = __('Success.', true);
                }

                if ($move && in_array($user['User']['id'], $enrolled)) {
                    if (!$this->User->removeStudent($user['User']['id'], $data['sourceCourses'])) {
                        $success[$identifier] .= __(' However they were unsuccessfully unenrolled from the source course.', true);
                    }
                } else if (!in_array($user['User']['id'], $enrolled)) {
                    $success[$identifier] .= sprintf(__(' However no student with %s %s was enrolled in the source course.', true), $fieldText, $identifier);
                }

                if ($move && isset($submission[$user['User']['id']])) {
                    $success[$identifier] .= "\n".__("The student has already submitted a peer evaluation in the source course.", true);
                }

                if (isset($data['sourceSurveys']) && !empty($destSub) && $sub) {
                    $success[$identifier] .= "\n".__("The student has already submitted to the
                        destination survey, therefore the survey submission from the source survey was not transferred.", true);
                }

            }
            $this->Course->logRoleChanges($data['destCourses'], $destRoles);
            $this->Course->logRoleChanges($data['sourceCourses'], $sourceRoles);
            if ($success) {
                AuditLog::write('students.import', 'course ' . (int) $data['destCourses'], new: sprintf(
                    '%d students %s from course %d', count($success), $move ? 'moved' : 'copied', $data['sourceCourses']));
            } else {
                AuditLog::failure('students.import', 'course ' . (int) $data['destCourses'], 'no student in the file could be imported');
            }
            $this->set('errors', $error);
            $this->set('success', $success);
            $this->set('courseId', $data['destCourses']);
            $this->set('identifier', ucwords($fieldText));
            $this->FileUpload->removeFile($uploadFile);
            $this->render('import_summary');
        }

        $destCourses = $this->Course->getAccessibleCourses(User::get('id'), User::getCourseFilterPermission(), 'list');
        //$sourceEvents = $this->Event->getActiveSurveyEvents(array_keys($destCourses));
        //$courseIds = array_unique(Set::extract('/Event/course_id', $sourceEvents));
        $courseIds = array_keys($destCourses);
        $sourceCourses = $this->Course->getCourseList($courseIds);
        asort($sourceCourses);
        $this->set('sourceCourses', $sourceCourses);
        $this->set('sourceSurveys', array());
        $this->set('destCourses', $destCourses);
        $this->set('destSurveys', array());
    }

    /**
     * Synchronizes student enrollment from Canvas
     *
     * @param mixed $courseId the course id
     *
     * @access public
     * @return void
     */
    function syncCanvasEnrollment($courseId)
    {
        if (!$this->canvasEnabled){
            $this->Session->setFlash(__('Error: Canvas integration not enabled.', true));
            $this->redirect('index');
        }
        // check whether the course exists
        $course = $this->Course->getAccessibleCourseById($courseId, User::get('id'), User::getCourseFilterPermission());
        if (!$course) {
            $this->Session->setFlash(__('Error: Course does not exist or you do not have permission to view this course.', true));
            $this->redirect('index');
        }

        $isChange = !empty($this->data['Course']['enroll_by_canvas']) || !empty($this->data['Course']['unenroll']);
        $rolesBefore = $isChange ? $this->Course->getMemberRoles($courseId) : null;
        // if selected students to enroll
        if (!empty($this->data['Course']['enroll_by_canvas'])) {
            $this->Course->enrolStudents($this->data['Course']['enroll_by_canvas'],
                $courseId);
        }
        // if selected students to unenroll
        if (!empty($this->data['Course']['unenroll'])) {
            $this->Course->unenrolStudents($this->data['Course']['unenroll'],
                $courseId);
        }
        if ($isChange) {
            $this->Course->logRoleChanges($courseId, $rolesBefore);
        }

        $course = $this->Course->getCourseWithEnrolmentById($courseId);
        $this->set('courseId', $courseId);
        $canvasCourseId = $course['Course']['canvas_id'];

        // Canvas courses that the user can access
        $canvasCourses = CanvasCourseComponent::getAllByIPeerUser($this, User::get('id'), true);
        $selectedCanvasCourse =
            empty($canvasCourseId) || !array_key_exists($canvasCourseId, $canvasCourses)?
                '' : $canvasCourses[$canvasCourseId];
        // If a Canvas course is selected and user has access, get the student enrollment in Canvas
        $canvasStudents = array();
        if (empty($selectedCanvasCourse)) {
            $canvasCourseId = '';
        } else {
            $canvasStudents = $selectedCanvasCourse->getUsers(
                $this,
                User::get('id'),
                array(CanvasCourseUserComponent::ENROLLMENT_QUERY_STUDENT)
            );
        }
        // Get list of iPeer users that are enrolled in the course in Canvas
        $iPeerUsernameBasedOnCanvas = array_values(array_map(
            function ($student) {
                $key = $student->canvas_user_key;
                return $student->$key;
            },
            $canvasStudents));
        $iPeerUserByCanvasEnrollment = array_map(
            function ($p) { return $p['User']; },
            $this->User->getByUsernames($iPeerUsernameBasedOnCanvas));
        // Also create a list of enrolled Canvas students without iPeer a/c
        $_matchediPeerUsername = Set::extract('/username', $iPeerUserByCanvasEnrollment);
        $canvasStudentWithoutiPeer = array_filter(
            $canvasStudents,
            function ($student) use ($_matchediPeerUsername) {
                $key = $student->canvas_user_key;
                return !in_array($student->$key, $_matchediPeerUsername);
            }
        );

        $this->set('canvasCourseId', $canvasCourseId);
        $this->set('canvasCourses', $canvasCourses);
        $this->set('canvasStudents', $canvasStudents);
        $this->set('iPeerUserByCanvasEnrollment', $iPeerUserByCanvasEnrollment);
        $this->Set('canvasStudentWithoutiPeer', $canvasStudentWithoutiPeer);
        $this->Set('selectedCanvasCourse', $selectedCanvasCourse);

        // Add values into classList to indicate if enrolled in Canvas
        foreach ($course['Enrol'] as $key => $enrol) {
            if (array_key_exists($enrol['username'], $canvasStudents)) {
                $course['Enrol'][$key]['enrolled_in_canvas'] = true;
            } else {
                $course['Enrol'][$key]['enrolled_in_canvas'] = false;
            }
        }
        $this->set('classList', $course['Enrol']);

        $this->set('breadcrumb', $this->breadcrumb->push(array('course' => $course['Course']))->push(__('Students', true)));
    }

    /**
     * addInstructor
     *
     * @deprecated deprecated since version 3.0
     * @access public
     * @return void
     */
/*    function addInstructor()
    {
        if ((!isset($this->passedArgs['instructor_id']) || !isset($this->passedArgs['course_id'])) &&
            (!isset($this->params['form']['instructor_id']) || !isset($this->params['form']['course_id']))) {
                $this->cakeError('error404');
        }

        $instructor_id = isset($this->passedArgs['instructor_id']) ? $this->passedArgs['instructor_id'] : $this->params['form']['instructor_id'];
        $course_id = isset($this->passedArgs['course_id']) ? $this->passedArgs['course_id'] : $this->params['form']['course_id'];

        if (!($instructor = $this->Course->Instructor->find('first', array('conditions' => array('Instructor.id' => $instructor_id))))) {
            $this->cakeError('error404');
        }

        if (!($this->Course->find('first', array('conditions' => array('Course.id' => $course_id))))) {
            $this->cakeError('error404');
        }

        //$this->autoRender = false;
        $this->layout = false;
        $this->ajax = true;
        if ($this->Course->addInstructor($course_id, $instructor_id)) {
            $this->set('instructor', $instructor['Instructor']);
            $this->set('course_id', $course_id);
            $this->render('/elements/courses/edit_instructor');
        } else {
            return __('Unknown error', true);
        }

    }

    /**
     * deleteInstructor
     *
     * @deprecated deprecated since version 3.0
     * @access public
     * @return void
     */
    /*function deleteInstructor()
    {
        if (!isset($this->passedArgs['instructor_id']) || !isset($this->passedArgs['course_id'])) {
            $this->cakeError('error404');
        }

        $this->autoRender = false;
        $this->ajax = true;
        if ($this->Course->deleteInstructor($this->passedArgs['course_id'], $this->passedArgs['instructor_id'])) {
            return '';
        } else {
            return __('Unknown error', true);
        }
    }*/
}
