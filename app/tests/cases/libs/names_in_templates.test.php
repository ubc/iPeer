<?php
App::import('Core', ['Controller', 'View', 'Helper']);
App::import('Lib', ['Toolkit', 'Breadcrumb']);

class NamesInTemplatesTestCase extends CakeTestCase
{
    // Toolkit::formatDate() reads the date format from it
    public $fixtures = ['app.sys_parameter'];

    const NAME = '<i class="typed">A</i> & "B"';

    function endTest($method)
    {
        ClassRegistry::removeObject('view');
    }

    private function _view()
    {
        ClassRegistry::removeObject('view');
        $controller = new Controller();
        $controller->helpers = ['Html', 'Form', 'Session', 'Javascript'];
        $controller->params = ['url' => ['url' => ''], 'form' => []];
        return new View($controller);
    }

    private function _render($template, $vars)
    {
        $view = $this->_view();
        $view->viewPath = dirname($template);
        $view->viewVars = $vars;
        return $view->render(basename($template), false);
    }

    private function _element($name, $vars)
    {
        return $this->_view()->element($name, $vars, true);
    }

    // $count is the number of places that show the name.
    private function _assertNameAsText($html, $count, $where)
    {
        $this->assertIdentical(substr_count($html, '<i class="typed">'), 0, "$where has the name as HTML");
        $this->assertIdentical(substr_count($html, h(self::NAME)), $count, "$where: places with the name: %s");
    }

    function testPages()
    {
        $pages = [
            'departments/view' => [2, ['department' => self::NAME, 'faculty' => self::NAME, 'courses' => []]],
            'departments/index' => [1, ['departments' => [['id' => 1, 'Name' => 'x', 'Faculty' => self::NAME]]]],
            'faculties/index' => [1, ['faculties' => [['id' => 1, 'Name' => 'x', 'Other' => self::NAME]]]],
            'groups/view' => [1, ['data' => [
                'Group' => ['id' => 1, 'group_num' => 1, 'group_name' => self::NAME, 'course_id' => 1],
                'Member' => [],
            ]]],
            'evaluations/export_canvas' => [1, ['eventName' => self::NAME, 'eventIdBack' => 1]],
            // 1 invalid entry, 2 groups, and 2 members with their groups
            'groups/import_results' => [7, [
                'courseId' => 1,
                'invalid' => [[self::NAME]],
                'groupSuccess' => [self::NAME],
                'groupFailure' => [self::NAME],
                'memSuccess' => [self::NAME => [self::NAME]],
                'memFailure' => [self::NAME => [self::NAME]],
            ]],
        ];
        foreach ($pages as $template => [$count, $vars]) {
            $this->_assertNameAsText($this->_render($template, $vars), $count, $template);
        }
    }

    function testElements()
    {
        $event = [
            'Event' => ['id' => 1, 'title' => self::NAME, 'self_eval' => 0, 'due_date' => '2026-01-01 00:00:00',
                'description' => '<b>formatted</b>'],
            'Group' => ['group_name' => self::NAME],
            'group_name' => self::NAME,
        ];
        $elements = [
            'evaluations/view_event_info' => [2, ['event' => $event]],
            'events/event_selection_box' => [1, ['view' => false, 'disabled' => '', 'defaultOpt' => '',
                'eventId' => null, 'eventList' => [$event]]],
            'users/ajax_user_courses' => [2, ['count' => 1,
                'all_courses' => [['Course' => ['id' => 1, 'course' => self::NAME, 'title' => self::NAME]]]]],
            'courses/import_summary_list' => [2, ['identifier' => 'User', 'note' => 'Note',
                'data' => [self::NAME => self::NAME]]],
        ];
        foreach ($elements as $name => [$count, $vars]) {
            $this->_assertNameAsText($this->_element($name, $vars), $count, $name);
        }
    }

    function testEventDescriptionKeepsItsFormatting()
    {
        $html = $this->_element('evaluations/view_event_info', ['event' => [
            'Event' => ['title' => 'x', 'self_eval' => 0, 'due_date' => '2026-01-01 00:00:00',
                'description' => '<b>formatted</b>'],
            'Group' => ['group_name' => 'x'],
        ]]);
        $this->assertTrue(str_contains($html, '<b>formatted</b>'));
    }

    function testCanvasSyncPage()
    {
        $html = $this->_render('groups/sync_canvas', [
            'courseId' => 1, 'canvasCourseId' => 2, 'canvasGroupCategoryId' => 3, 'formUrl' => '/groups/syncCanvas',
            'canvasCourseName' => self::NAME, 'canvasGroupCategoryName' => self::NAME, 'canvasUserKey' => 'login',
            'enableSimplifiedSync' => true, 'numMembersToShow' => 5, 'importSuccess' => false, 'exportSuccess' => false,
            'groupsAndUsers' => [[
                'Group' => ['group_name' => 'x'],
                'Member' => [
                    ['username' => self::NAME, 'full_name' => 'x', 'isInCanvasCourse' => true],
                    ['username' => self::NAME, 'full_name' => 'x', 'isInCanvasCourse' => false],
                ],
                'CanvasGroup' => ['group_name' => 'x'],
                'CanvasMember' => [
                    ['login' => self::NAME, 'full_name' => 'x', 'isIniPeer' => true],
                    ['login' => self::NAME, 'full_name' => 'x', 'isIniPeer' => false],
                ],
            ]],
        ]);
        // the course, the group set, and the username of each member
        $this->_assertNameAsText($html, 6, 'groups/sync_canvas');
    }

    // A spreadsheet can save a CSV file as Windows-1252.
    function testImportResultsShowARowThatIsNotUtf8()
    {
        $html = $this->_render('groups/import_results', ['courseId' => 1, 'invalid' => [["\xC9quipe A", 'b', 'c']]]);
        $this->assertTrue(str_contains($html, "\u{FFFD}quipe A, b, c (3 columns)"));
    }

    function testPageTitleOfThePopUpLayout()
    {
        $view = $this->_view();
        $view->viewVars = ['title_for_layout' => self::NAME];
        // in the title of the window and in the heading
        $this->_assertNameAsText($view->renderLayout('', 'pop_up'), 2, 'layouts/pop_up');
    }

    function testBreadcrumb()
    {
        App::import('Helper', 'Html');
        $html = Breadcrumb::create()
            ->push(['course' => ['id' => 1, 'full_name' => self::NAME]])
            ->push(self::NAME)
            ->render(new HtmlHelper());
        $this->_assertNameAsText($html, 2, 'breadcrumb');
    }

    function testEventTablesOfTheStudentHomePage()
    {
        App::import('Helper', 'Html');
        $event = [
            'Event' => ['id' => 1, 'title' => self::NAME, 'due_date' => '2026-01-01 00:00:00', 'due_in' => '1 day',
                'event_template_type_id' => 1, 'is_released' => false, 'result_release_date_begin' => ''],
            'Group' => ['id' => 1, 'group_name' => self::NAME],
            'Course' => ['course_w_term' => self::NAME],
            'late' => false,
        ];
        foreach (['getUpcomingTableArray', 'getNonUpcomingTableArray'] as $method) {
            $rows = Toolkit::$method(new HtmlHelper(), [$event]);
            $this->_assertNameAsText(implode('', $rows[0]), 3, $method);
        }
    }
}
