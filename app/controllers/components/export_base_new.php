<?php
/**
 * ExportBaseNewComponent
 *
 * @uses Object
 * @package   CTLT.iPeer
 * @author    Pan Luo <pan.luo@ubc.ca>
 * @copyright 2012 All rights reserved.
 * @license   MIT {@link http://www.opensource.org/licenses/MIT}
 */
// $eventType uses the template type constants, so the class must be loaded
// before this component is created, also where no model is loaded (tests).
App::import('Model', 'EventTemplateType');

class ExportBaseNewComponent extends CakeObject
{
    public $eventType = array(EventTemplateType::SIMPLE => 'Simple Evaluation', EventTemplateType::RUBRIC => 'Rubrics Evaluation', EventTemplateType::MIXEVAL => 'Mixed Evaluation');
    public $detailModel = array(EventTemplateType::SIMPLE => false, EventTemplateType::RUBRIC => 'EvaluationRubricDetail', EventTemplateType::MIXEVAL => 'EvaluationMixevalDetail');
    public $components = array('ExportHelper2', 'Penalty');
    public $responseModelName = null;
    public $responseModel = null;
    public $evaluationModelName = null;
    public $evaluationModel = null;

    /**
     * Get a safe download file name from the export form.
     *
     * Spaces become "_", and characters other than [a-zA-Z0-9_.-] are
     * removed. These are the rules that TCPDF 6.5 Output() used; TCPDF
     * 6.6 and later do not clean the name. If nothing is left, or no
     * name was given, the name is defaultFileName() ("ipeer-" and the date).
     *
     * @param mixed  $params    export form params
     * @param string $extension file extension without the dot
     *
     * @access public
     * @return string file name with extension
     */
    function fileName($params, $extension)
    {
        $name = isset($params['file_name']) ? (string) $params['file_name'] : '';
        $name = preg_replace('/[^a-zA-Z0-9_\.-]/', '', preg_replace('/[\s]+/', '_', $name));
        if ($name === '') {
            $name = $this->defaultFileName();
        }

        return $name.'.'.$extension;
    }

    /**
     * The file name the export form suggests: "ipeer-", the event title or
     * course name as a slug (if given), and the date as YYYY-MM-DD. For
     * example "ipeer-term-1-evaluation-2026-11-30".
     *
     * @param string|null $title the event title or course name
     *
     * @return string the name, without an extension
     */
    function defaultFileName(?string $title = null): string
    {
        // slug() transliterates what it can, such as accents, but keeps other
        // letters (CJK, for example). Keep only the characters fileName()
        // keeps, so the suggestion is the name of the download; the slug is
        // then ASCII, so the cut cannot split a character.
        $slug = strtolower(Inflector::slug((string) $title, '-'));
        $slug = trim(preg_replace('/[^a-z0-9]+/', '-', $slug), '-');
        $slug = trim(substr($slug, 0, 60), '-');
        return 'ipeer-'.($slug === '' ? '' : $slug.'-').date('Y-m-d');
    }

    /**
     * generateHeader2
     *
     * @param mixed $params params
     * @param mixed $event  event
     * @param mixed $type   type
     *
     * @access public
     * @return void
     */
    function generateHeader2($params, $event, $type)
    {

        $grid = $this->ExportHelper2->buildExporterGrid(8, 8);
        $grid[0][0] = "********************************************";
        $yIndex = 1;

        if (!empty($params['include_course'])) {
            $grid[0][$yIndex] = "Course Name : ,,".$event['Course']['title'];
        }
        if (!empty($params['include_eval_event_names'])) {
            $yIndex++;
            $grid[0][$yIndex] = "Event : ,,".$event['Event']['title'];
        }
        if (!empty($params['include_eval_event_type'])) {
            $yIndex++;
            $grid[0][$yIndex] = "Evaluation Type : ,,".$this->eventType[$event['Event']['event_template_type_id']];
        }
        if (!empty($params['include_instructors'])) {
            $yIndex++;
            $instructors = array();
            foreach ($event['Course']['Instructor'] as $instructor) {
                array_push($instructors, $instructor['full_name']);
            }
            if (!empty($instructors)) {
                $listInstructors = implode(", ", $instructors);
            } else {
                $listInstructors = $instructors;
            }
            $grid[0][$yIndex] = "Instructors : ,,".$listInstructors;
        }
        if (!empty($params['include_date'])) {
            $yIndex += 2;
            $grid[0][$yIndex] = "Date : ,,".date("F j Y g:i a");
        }
        $yIndex++;
        $grid[0][$yIndex] = "********************************************";
        if ($type == 'CSV') {
            return $this->ExportHelper2->arrayDraw($grid);
        } else {
            for ($y=1; $y<count($grid); $y++) {
                $grid[0][$y] = str_replace(array(","), "", $grid[0][$y]);
            }
            return $grid;
        }
    }

    /**
     * buildEvaluationScoreTableByGroup
     *
     * @param mixed $params     params
     * @param mixed $groupEvent group event
     * @param mixed $event      event
     * @param mixed $results    results
     * @param mixed $peerEval   boolean for self/peer eval
     *
     * @access public
     * @return array
     */
    function buildEvaluationScoreTableByGroup($params, $groupEvent, $event, $results, $peerEval)
    {
        $this->Group = ClassRegistry::init('Group');
        $this->User = ClassRegistry::init('User');

        $group = $this->Group->getGroupWithMemberRoleByGroupIdEventId($groupEvent['group_id'], $event['Event']['id']);
        $dropped = $this->User->getDroppedStudentsWithRole($this->responseModelName, $results, $group);

        $grid = array();
        $subDate = Set::combine($results, '{n}.EvaluationSubmission.submitter_id', '{n}.EvaluationSubmission.date_submitted');
        $responsesByEvaluatee = Set::combine($results, '{n}.'.$this->responseModelName.'.evaluator', '{n}', '{n}.'.$this->responseModelName.'.evaluatee');
        $group['Member'] = array_merge($group['Member'], $dropped);
        foreach ($group['Member'] as $member) {
            $grid = array_merge($grid, $this->buildScoreTableByEvaluatee($params, $group, $member, $event, $responsesByEvaluatee, $subDate, $peerEval));
        }

        return $grid;
    }


    /**
     * buildEvaluationScoreTableByEvent
     *
     * @param mixed $params   params
     * @param mixed $event    event
     * @param mixed $results  results
     * @param mixed $peerEval boolean for self/peer eval
     *
     * @access public
     * @return array
     */
    function buildEvaluationScoreTableByEvent($params, $event, $results, $peerEval = 1)
    {
        $grid = array();
        if (empty($event['GroupEvent'])) {
            return $grid;
        }
        foreach ($event['GroupEvent'] as $ge) {
            if (isset($results[$ge['id']])) {
                $grid = array_merge($grid, $this->buildEvaluationScoreTableByGroup($params, $ge, $event, $results[$ge['id']], $peerEval));
            }
        }
        return $grid;
    }


    /**
     * Whether a mixed evaluation question belongs to the section: the peer
     * evaluation section or the self-evaluation section.
     */
    public function isInSection(array $question, int|bool $peerEval): bool
    {
        return (bool) $question['self_eval'] !== (bool) $peerEval;
    }

    /**
     * Whether the event is a rubric evaluation, which has a comment and a
     * grade column for each criterion.
     */
    public function isRubric(array $event): bool
    {
        return $event['Event']['event_template_type_id'] == EventTemplateType::RUBRIC;
    }

    /**
     * The header of an export section. Only subclasses that use the "**ScoreTable**"
     * functions need to override/implement it (CSV = yes, PDF = no).
     */
    public function generateHeader($params, $event, $peerEval = 1)
    {
        throw new LogicException(get_class($this).' does not define an export header');
    }

    /**
     * buildScoreTableByEvaluatee
     *
     * @param mixed $params    params
     * @param mixed $group     group
     * @param mixed $evaluatee evaluatee
     * @param mixed $event     event
     * @param mixed $responses responses
     * @param mixed $subDate   submission dates
     * @param mixed $peerEval  boolean for self/peer eval
     *
     * @access public
     * @return array
     */
    function buildScoreTableByEvaluatee($params, $group, $evaluatee, $event, $responses, $subDate, $peerEval)
    {
        // Build grid
        //$xPosition = 0;
        //$yPosition = 0;
        // Fill in grid Results
        $yInc = 0;

        // Every row of a section is as wide as the header of the section, also
        // a row without answers, which is padded.
        $xDimension = count($this->generateHeader($params, $event, $peerEval));
        //$yDimensions = count($group['Member']);
        $grid = array();

        foreach ($group['Member'] as $evaluator) {
            if (!$peerEval && $evaluator['id'] != $evaluatee['id']) {
                continue; // skip peer evaluations for self-evaluation section
            }

            if (!$event['Event']['self_eval'] && $evaluator['id'] == $evaluatee['id']) {
                continue; // skip self-eval when self-evaluation is not set in event
            }

            //TODO: change the condition to not depend on Role's name, which can change
            if ($evaluatee['Role']['name'] == 'tutor') {
                continue; // skip evaluations where the tutor is the evaluatee
            }

            $row = array();
            if ($params['include']['course']) {
                array_push($row, $event['Course']['course']);
            }
            if ($params['include']['eval_event_names']) {
                array_push($row, $event['Event']['title']);
            }
            if ($peerEval && $params['include']['eval_event_type']) {
                array_push($row, $this->eventType[$event['Event']['event_template_type_id']]);
            }
            if ($params['include']['group_names']) {
                array_push($row, $group['Group']['group_name']);
            }
            /*if ($params['include']['student_email']) {
                array_push($row, $evaluatee['email']);
            }*/
            if ($params['include']['student_name']) {
                $dropped = isset($evaluatee['GroupsMember']) ? '' : '*';
                array_push($row, $dropped.$evaluatee['full_name']);
            }
            if ($params['include']['student_id']) {
                array_push($row, $evaluatee['student_no']);
            }
            if ($peerEval && $params['include']['student_name']) {
                $dropped = isset($evaluator['GroupsMember']) ? '' : '*';
                array_push($row, $dropped.$evaluator['full_name']);
            }
            if ($peerEval && $params['include']['student_id']) {
                array_push($row, $evaluator['student_no']);
            }

            /* Export all determines whether or not to export all results
            including those that don't have values. */
            if (!isset($responses[$evaluatee['id']]) || !array_key_exists($evaluator['id'], $responses[$evaluatee['id']])) {
                if ($params['include']['export_all']) {
                    $row += array_fill(count($row), $xDimension - count($row), '');
                    $grid[] = $row;
                    $yInc++;
                }
                continue;
            }

            $response = $responses[$evaluatee['id']][$evaluator['id']];

            // Rubric: one cell for each criterion, in criterion order, also
            // for a criterion without an answer.
            $isRubric = $this->isRubric($event);
            $criteriaDetails = $isRubric ?
                Set::combine($response[$this->detailModel[EventTemplateType::RUBRIC]] ?? [], '{n}.criteria_number', '{n}') : [];
            if ($isRubric && $params['include']['comments']) {
                foreach ($event['Question'] as $criterion) {
                    $row[] = $criteriaDetails[$criterion['criteria_num']]['criteria_comment'] ?? '';
                }
            }

            // comments for Rubric and Simple Evaluation
            if ($event['Event']['event_template_type_id'] != EventTemplateType::MIXEVAL && $params['include']['comments']) {
                array_push($row, $response[$this->responseModelName]['comment']);
            }

            if ($isRubric && $params['include']['grade_tables']) {
                foreach ($event['Question'] as $criterion) {
                    $row[] = $criteriaDetails[$criterion['criteria_num']]['grade'] ?? '';
                }
            }

            // The answers of a mixed evaluation. Simple evaluations have no
            // detail model, and the rubric details are above.
            $detailModel = $this->detailModel[$event['Event']['event_template_type_id']];
            $hasMixedDetails = !$isRubric && $detailModel && array_key_exists($detailModel, $response);
            if ($hasMixedDetails) {
                $results = $response[$detailModel];
                $results = Set::combine($results, '{n}.question_number', '{n}');
                
                $missing_required_question = false;
                
                foreach ($event['Question'] as $question) {
                    if (!$this->isInSection($question, $peerEval)) {
                        continue; // skip questions that don't belong in the desired section
                    }
                    if ($question['required'] && !isset($results[$question['question_num']])) {
                        $missing_required_question = true;
                    }
                }
                
                if ($missing_required_question) {
                    //skip the rest of output — pad to expected column count
                    $row += array_fill(count($row), $xDimension - count($row), '');
                    $grid[] = $row;
                    $yInc++;
                    continue;
                }
                
                foreach ($event['Question'] as $question) {
                    if (!$this->isInSection($question, $peerEval)) {
                        continue; // skip questions that don't belong in the desired section
                    }
                    if (!isset($results[$question['question_num']])) {
                        array_push($row, '');
                    } elseif ($params['include']['grade_tables'] && in_array($question['mixeval_question_type_id'], array(1, 4))) {
                        array_push($row, $results[$question['question_num']]['grade']);
                    } elseif ($params['include']['comments'] && in_array($question['mixeval_question_type_id'], array(2, 3))) {
                        array_push($row, $results[$question['question_num']]['question_comment']);
                    } else {
                        array_push($row, 'N/A');
                    }
                }
            }

            if (!$peerEval) {
                $grid[] = $row;
                $yInc++;
                continue; // skip final marks/penalty for self-evaluation
            }

            array_push($row, $response[$this->responseModelName]['score']);
            $date = isset($subDate[$evaluatee['id']]) ? $subDate[$evaluatee['id']] : false;

            $penalty = $this->Penalty->calculate(
                $event['Event']['due_date'],
                $event['Event']['release_date_end'],
                $date,
                $event['Penalty']
            );

            if (is_numeric($penalty)) {
                array_push($row, $penalty."%");
                $finalGrade = $response[$this->responseModelName]['score'] * (1 - ($penalty/100));
            } else {
                array_push($row, "-");
                $finalGrade = $response[$this->responseModelName]['score'];
            }

            if ($params['include']['final_marks']) {
                array_push($row, $finalGrade);
            }
            $grid[] = $row;
            $yInc++;
        }

        return $grid;
    }

    /*
     * UNDER CONSTRUCTION !!!
     function buildMixEvalCommentTableByEvaluatee($params, $grpEventId, $evaluateeId)
     {
         $this->EvaluationMixeval = ClassRegistry::init('EvaluationMixeval');
         $this->MixevalQuestion = ClassRegistry::init('MixevalQuestion');
         $this->GroupEvent = ClassRegistry::init('GroupEvent');
         $this->Event = ClassRegistry::init('Event');

         $groupMembers = $this->ExportHelper2->getGroupMemberHelper($grpEventId);
         $questions = $this->MixevalQuestion->getQuestion($evaluation['Event']['template_id'], 'T');
         // Create grid
         $gridYDim = count($questions)*(count($groupMembers) + 1);
         $gridXDim = 8;
         $grid = $this->ExportHelper2->buildExporterGrid($gridDimensionX, $gridDimensionY);
         $xPosition = 0; $yPosition = 0;
         // Fill in questions
         $qCount = 1;
         $qSpacing = count($groupMembers) + 1;
         $qIndexing = 0;
         foreach ($question as $q) {
             $grid[$xPosition + 2][$yPosition + $qIndexing + 2] = "Question ".$qCount.":".$q['MixevalQuestion']['title'];
             $qIndexing += $qSpacing;
}
// Save question_comment's quesion num; only way to identify question comments via question num
$validQuestionNum = array();
foreach ($questions as $q) {
    array_push($validQuestionNum, $q['MixevalQuestion']['question_num']);
}
// Setup evaluator's info
$grpMembersBlock = $this->ExportHelper2->createGroupMemberArrayBlock($groupMembers, $params);
$questionInitialYPos = 3;
for ($inc=0; $inc<$count($groupMembers); $inc++) {
    $this->ExportHelper2->fillGridHorizonally($grid, $xPosition + 2, $questionInitialYPos + $i, $grpMembersBlock[$i]);
}

}
     */

    /**
     * buildMixEvalQuestionCommentTable
     *
     * @param mixed $params     params
     * @param mixed $grpEventId group event id
     *
     * @access public
     * @return void
     */
    function buildMixEvalQuestionCommentTable($params ,$grpEventId)
    {
        $this->EvaluationMixeval = ClassRegistry::init('EvaluationMixeval');
        $this->MixevalQuestion = ClassRegistry::init('MixevalQuestion');
        $this->GroupEvent = ClassRegistry::init('GroupEvent');
        $this->Event = ClassRegistry::init('Event');

        $groupMembers = $this->ExportHelper2->getGroupMemberHelper($grpEventId);
        $groupCount = count($groupMembers);
        $grpEvent = $this->GroupEvent->getGrpEvent($grpEventId);
        $evaluation = $this->Event->getEventById($grpEvent['GroupEvent']['event_id']);
        $questions = $this->MixevalQuestion->getQuestion($evaluation['Event']['template_id'], '2');
        $validQuestionNum = array();
        foreach ($questions as $q) {
            array_push($validQuestionNum, $q['MixevalQuestion']['question_num']);
        }
        $qCount = count($questions);
        // Create grid
        $sectionSpacing = 4 + $qCount * ($groupCount+1);
        $gridDimensionY = $sectionSpacing * $groupCount;
        $gridDimensionX = 8;
        $grid = $this->ExportHelper2->buildExporterGrid($gridDimensionX, $gridDimensionY);
        // Fill in the questions
        $questionNum = 1; $questionYPos = 2; $xPosition = 2;
        $submissionCount = $this->EvaluationSubmission->countSubmissions($grpEventId);
        foreach ($questions as $q) {
            $this->ExportHelper2->repeatDrawByCoordinateVertical($grid, $xPosition, $questionYPos, $sectionSpacing, $groupCount,
                "Question ".$questionNum.": ".$q['MixevalQuestion']['title']);
            $questionNum++;
            $questionYPos += $submissionCount + 1;
        }
        // Fill in the comments
        $headerYPos = 0; $commentRowYPos = 3;
        foreach ($groupMembers as $evaluatee) {
            // First fill in the evaluatee headers
            $evaluateeHeader = $this->ExportHelper2->formatEvaluateeHeaderArray($params, $evaluatee);
            $this->ExportHelper2->fillGridHorizonally($grid, $xPosition - 1, $headerYPos, $evaluateeHeader);

            // Now start filling in mixeval question comments
            $mixedResults = $this->EvaluationMixeval->getResultsDetailByEvaluatee($grpEventId, $evaluatee['id'], true);
            $tmpYPos = $commentRowYPos;
            foreach ($mixedResults as $evaluator) {
                // Only loop through question comment results
                if (!in_array($evaluator['EvaluationMixevalDetail']['question_number'], $validQuestionNum)) {
                    continue;
                }

                $evaluatorArray = array();
                if (!empty($params['include_student_name'])) {
                    array_push($evaluatorArray, $evaluator['User']['evaluator_last_name']);
                    array_push($evaluatorArray, $evaluator['User']['evaluator_first_name']);
                }
                if (!empty($params['include_student_id'])) {
                    array_push($evaluatorArray, $evaluator['User']['evaluator_student_no']);
                }
                array_push($evaluatorArray, $evaluator['EvaluationMixevalDetail']['question_comment']);
                empty($grid[$xPosition][$tmpYPos]) ? $this->ExportHelper2->fillGridHorizonally($grid, $xPosition, $tmpYPos, $evaluatorArray) :
                    $this->ExportHelper2->fillGridHorizonally($grid, $xPosition, $tmpYPos+1, $evaluatorArray);
                $tmpYPos++;
            }
            $commentRowYPos += $sectionSpacing;
            $headerYPos += $sectionSpacing;
        }
        $csv = $this->ExportHelper2->arrayDraw($grid);
        return $csv;
    }


    /**
     * buildRubricsResultByEvalatee
     *
     * @param mixed $params      params
     * @param mixed $grpEventId  group event id
     * @param mixed $evaluateeId evaluatee id
     *
     * @access public
     * @return string
     */
    function buildRubricsResultByEvalatee($params, $grpEventId, $evaluateeId)
    {
        $this->EvaluationSubmission = ClassRegistry::init('EvaluationSubmission');
        $this->GroupsMembers = ClassRegistry::init('GroupsMembers');
        $this->GroupEvent = ClassRegistry::init('GroupEvent');
        $this->EvaluationMixeval = ClassRegistry::init('EvaluationMixeval');
        $this->EvaluationRubric = ClassRegistry::init('EvaluationRubric');
        $this->User = ClassRegistry::init('User');

        $groupMembers = $this->ExportHelper2->getGroupMemberHelper($grpEventId);
        $questions = $this->ExportHelper2->getEvaluationQuestions($grpEventId);

        $xRange = count($groupMembers) + 7;
        $yRange = count($questions) + 8;
        $grid = $this->ExportHelper2->buildExporterGrid($xRange, $yRange);

        $evaluatee = $this->User->findUserByidWithFields($evaluateeId);
        $evaluateeHeader = $this->ExportHelper2->formatEvaluateeHeaderArray($params, $evaluatee);
        $yPosition = 2; $xPosition = 1;
        $this->ExportHelper2->fillGridHorizonally($grid, $xPosition, 0, $evaluateeHeader);
        $grid[$xPosition][1] = "######################################################";

        $evaluatorHeaderArray = $this->ExportHelper2->formatEvaluatorsHeaderArray($groupMembers);
        if (!empty($params['include_student_name'])) {
            $grid[$xPosition+1][$yPosition] = "Evaluators :";
            $this->ExportHelper2->fillGridHorizonally($grid, $xPosition + 3, $yPosition, $evaluatorHeaderArray['name']);
        }
        if (!empty($params['include_student_id'])) {
            $yPosition++;
            $grid[$xPosition + 1][$yPosition] = "Evaluator's Student Id :";
            $this->ExportHelper2->fillGridHorizonally($grid, $xPosition + 3, $yPosition, $evaluatorHeaderArray['student_no']);
        }
        if (!empty($params['include_student_email'])) {
            $yPosition++;
            $grid[$xPosition + 1][$yPosition] = "Evaluator's Email :";
            $this->ExportHelper2->fillGridHorizonally($grid, $xPosition + 3, $yPosition, $evaluatorHeaderArray['email']);
        }
        $grid[$xPosition + 7][$yPosition + 1] = "Question Avg Mark";
        $questionArray = array();
        // Insert in question column
        foreach ($questions as $q) {
            array_push($questionArray, $q['RubricsCriteria']['criteria']." ( /".$q['RubricsCriteria']['multiplier'].")");
        }
        $this->ExportHelper2->fillGridVertically($grid, $yPosition + 2, $xPosition + 1, $questionArray);
        $xPosition += 2;
        $questionTotalMarkArray = array_pad(array(), count($questions), 0);
        foreach ($groupMembers as $evaluator) {
            $evalResult = $this->EvaluationRubric->getRubricsCriteriaResult($grpEventId, $evaluatee['id'], $evaluator['id']);
            $gradesArray = array();
            $questionNum = 0;
            foreach ($evalResult as $result) {
                array_push($gradesArray, $result['EvaluationRubricDetail']['grade']);
                $questionTotalMarkArray[$questionNum] += $result['EvaluationRubricDetail']['grade'];
                $questionNum++;
            }
            $this->ExportHelper2->fillGridVertically($grid, $yPosition + 2, $xPosition + 1, $gradesArray);
            $xPosition++;
        }
        // Calculate question average
        $xPosition++; $finalMark = 0;
        $submissionCount = $this->EvaluationSubmission->countSubmissions($grpEventId);
        foreach ($questionTotalMarkArray as $questionTotal) {
            $questionAverage = $questionTotal/count($submissionCount);
            $grid[$xPosition + 1][$yPosition + 2] = $questionAverage;
            $finalMark += $questionAverage;
            $yPosition++;
        }
        // Sum up final mark
        if (!empty($params['include_final_marks'])) {
            $grid[$xPosition][$yPosition + count($questions)] = "Total";
            $grid[$xPosition + 1][$yPosition + count($questions)] = $finalMark;
        }
        return $this->ExportHelper2->arrayDraw($grid);
    }


    /**
     * buildMixevalResultByEvaluatee
     *
     * @param mixed $params      params
     * @param mixed $grpEventId  group event id
     * @param mixed $evaluateeId evaluatee id
     *
     * @access public
     * @return string
     */
    function buildMixevalResultByEvaluatee($params, $grpEventId, $evaluateeId)
    {
        $this->EvaluationSubmission = ClassRegistry::init('EvaluationSubmission');
        $this->GroupsMembers = ClassRegistry::init('GroupsMembers');
        $this->GroupEvent = ClassRegistry::init('GroupEvent');
        $this->EvaluationMixeval = ClassRegistry::init('EvaluationMixeval');
        $this->EvaluationRubric = ClassRegistry::init('EvaluationRubric');
        $this->User = ClassRegistry::init('User');

        $groupMembers = $this->ExportHelper2->getGroupMemberHelper($grpEventId);
        $questions = $this->ExportHelper2->getEvaluationQuestions($grpEventId);

        $xRange = count($groupMembers) + 7;
        $yRange = count($questions) + 8;
        $grid = $this->ExportHelper2->buildExporterGrid($xRange, $yRange);

        $evaluatee = $this->User->findUserByidWithFields($evaluateeId);
        $evaluateeHeader = $this->ExportHelper2->formatEvaluateeHeaderArray($params, $evaluatee);

        $yPosition = 2; $xPosition = 1;
        $this->ExportHelper2->fillGridHorizonally($grid, $xPosition, 0, $evaluateeHeader);
        $grid[$xPosition][1] = "######################################################";

        $evaluatorHeaderArray = $this->ExportHelper2->formatEvaluatorsHeaderArray($groupMembers);
        if (!empty($params['include_student_name'])) {
            $grid[$xPosition + 1][$yPosition] = "Evaluators :";
            $this->ExportHelper2->fillGridHorizonally($grid, $xPosition + 3, $yPosition, $evaluatorHeaderArray['name']);
        }
        if (!empty($params['include_student_id'])) {
            $yPosition++;
            $grid[$xPosition + 1][$yPosition] = "Evaluator's Student Id :";
            $this->ExportHelper2->fillGridHorizonally($grid, $xPosition + 3, $yPosition, $evaluatorHeaderArray['student_no']);
        }
        if (!empty($params['include_student_email'])) {
            $yPosition++;
            $grid[$xPosition + 1][$yPosition] = "Evaluator's Email :";
            $this->ExportHelper2->fillGridHorizonally($grid, $xPosition + 3, $yPosition, $evaluatorHeaderArray['email']);
        }

        $grid[$xPosition + count($groupMembers) + 4][$yPosition + 1] = "Question Avg Mark";
        $rowNum = 7; $finalMark = 0;
        foreach ($questions as $q) {
            $totalScore = 0;
            $row = array();
            array_push($row, $q['MixevalQuestion']['title'].' (/'.$q['MixevalQuestion']['multiplier'].')'.',');
            foreach ($groupMembers as $evaluator) {
                $evalResult = $this->EvaluationMixeval->getResultDetailByQuestion($grpEventId, $evaluatee['id'],
                    $evaluator['id'], $q['MixevalQuestion']['question_num']-1);
                array_push($row, $evalResult['EvaluationMixevalDetail']['grade']);
                $totalScore += $evalResult['EvaluationMixevalDetail']['grade'];
            }
            array_push($row, ' ');
            $sumbissionCount = $this->EvaluationSubmission->countSubmissions($grpEventId);
            $questionAvg = $totalScore/$sumbissionCount;
            array_push($row, $questionAvg);
            $this->ExportHelper2->fillGridHorizonally($grid, $xPosition + 1, $yPosition+2, $row);
            $finalMark += $questionAvg;
            $rowNum++;
            $yPosition++;
        }

        if (!empty($params['include_final_marks'])) {
            $grid[$xPosition + count($groupMembers) + 3][$yPosition + 2] = "Final Mark";
            $grid[$xPosition + count($groupMembers) + 4][$yPosition + 2] = $finalMark;
        }
        return $this->ExportHelper2->arrayDraw($grid);
    }


    /**
     * buildMixevalResult
     *
     * @param mixed $params     params
     * @param mixed $grpEventId group event id
     *
     * @access public
     * @return void
     */
    function buildMixevalResult($params, $grpEventId)
    {
        $this->GroupsMembers = ClassRegistry::init('GroupsMembers');
        $this->GroupEvent = ClassRegistry::init('GroupEvent');
        $this->EvaluationMixeval = ClassRegistry::init('EvaluationMixeval');
        $this->EvaluationRubric = ClassRegistry::init('EvaluationRubric');

        $groupMembers = $this->ExportHelper2->getGroupMemberHelper($grpEventId);
        $resultCSV = '';
        foreach ($groupMembers as $evaluatee) {
            $resultCSV .= $this->buildMixevalResultByEvaluatee($params, $grpEventId, $evaluatee['id']);
            $resultCSV .= "\n";
        }
        return $resultCSV;
    }


    /**
     * buildRubricsResultTable
     *
     * @param mixed $params     params
     * @param mixed $grpEventId group event id
     *
     * @access public
     * @return void
     */
    function buildRubricsResultTable($params, $grpEventId)
    {
        $groupMembers = $this->ExportHelper2->getGroupMemberHelper($grpEventId);
        $resultCSV = '';
        foreach ($groupMembers as $evaluatee) {
            $resultCSV .= $this->buildRubricsResultByEvalatee($params, $grpEventId, $evaluatee['id']);
            $resultCSV .= "\n";
        }
        return $resultCSV;
    }


    /**
     * buildSimpleEvalResults
     *
     * @param mixed $grpEventId group event id
     * @param mixed $params     params
     *
     * @access public
     * @return void
     */
    function buildSimpleEvalResults($grpEventId, $params)
    {
        $this->EvaluationSubmission = ClassRegistry::init('EvaluationSubmission');
        $this->EvaluationSimple = ClassRegistry::init('EvaluationSimple');

        $groupMembers = $this->ExportHelper2->getGroupMemberHelper($grpEventId);
        // Build grid
        $xRange = 9 + count($groupMembers);
        $yRange = 6 + count($groupMembers);
        $grid = $this->ExportHelper2->buildExporterGrid($xRange, $yRange);
        $grid[0][1] = "Simple Evaluation Grades Table :";
        $evaluatorsArray = $this->ExportHelper2->formatEvaluatorsHeaderArray($groupMembers);
        $xPosition = 0;
        // Fill in Evaluatee Rows
        if (!empty($params['include_student_email'])) {
            $this->ExportHelper2->fillGridVertically($grid, 6, $xPosition, $evaluatorsArray['email']);
        }
        if (!empty($params['include_student_id'])) {
            $xPosition++;
            $this->ExportHelper2->fillGridVertically($grid, 6, $xPosition, $evaluatorsArray['student_no']);
        }
        if (!empty($params['include_student_name'])) {
            $xPosition++;
            $this->ExportHelper2->fillGridVertically($grid, 6, $xPosition, $evaluatorsArray['name']);
        }

        $xPosition ++;
        $yPosition = 6;
        // Fill in score table
        $grid[$xPosition + count($groupMembers) + 1][$yPosition - 1] = "Evaluatee Ave Score";
        foreach ($groupMembers as $evaluatee) {
            $evalResults = $this->EvaluationSimple->getResultsByEvaluatee($grpEventId, $evaluatee['id'], true);
            // Format marks input array
            $resultRowArray = array();
            $totalScore = 0;
            foreach ($evalResults as $evaluator) {
                $totalScore += $evaluator['EvaluationSimple']['score'];
                array_push($resultRowArray, $evaluator['EvaluationSimple']['score']);
            }
            // Insert Evaluatee Average Mark; if neccessary.
            $this->ExportHelper2->fillGridHorizonally($grid, $xPosition, $yPosition, $resultRowArray);
            if (!empty($params['include_final_marks'])) {
                $submissionCount = $this->EvaluationSubmission->countSubmissions($grpEventId);
                $grid[$xPosition + count($groupMembers) + 1][$yPosition] = $totalScore/$submissionCount;
            }
            $yPosition++;
        }
        // Fill in Evaluator Columns
        $yPosition = 5;
        if (!empty($params['include_student_name'])) {
      /*$this->ExportHelper2->fillGridHorizonally($grid, $xPosition, $yPosition, $evaluatorsArray['last_name']);
      $yPosition--;
      $this->ExportHelper2->fillGridHorizonally($grid, $xPosition, $yPosition, $evaluatorsArray['first_name']);*/
            $yPosition--;
            $this->ExportHelper2->fillGridHorizonally($grid, $xPosition, $yPosition, $evaluatorsArray['name']);
        }
        if (!empty($params['include_student_id'])) {
            $yPosition--;
            $this->ExportHelper2->fillGridHorizonally($grid, $xPosition, $yPosition, $evaluatorsArray['student_no']);
        }
        $yPosition--;
        $grid[$xPosition][$yPosition] = "Evaluators:";
        return $this->ExportHelper2->arrayDraw($grid);
    }


    /**
     * buildSimpleOrRubricsCommentByEvaluatee
     *
     * @param mixed $grpEventId  group event id
     * @param mixed $evaluateeId evaluatee id
     * @param mixed $params      params
     * @param bool  $eventType   event type
     *
     * @access public
     * @return void
     */
    function buildSimpleOrRubricsCommentByEvaluatee($grpEventId, $evaluateeId, $params, $eventType=null)
    {
        $this->User = ClassRegistry::init('User');
        $this->EvaluationSimple = ClassRegistry::init('EvaluationSimple');
        $this->EvaluationRubric = ClassRegistry::init('EvaluationRubric');

        $groupMembers = $this->ExportHelper2->getGroupMemberHelper($grpEventId);
        $evaluatee = $this->User->findById($evaluateeId);
        // Build Grid
        $xRange = 9;
        $yRange = count($groupMembers) + 2;
        $grid = $this->ExportHelper2->buildExporterGrid($xRange, $yRange);
        // Insert Evaluatee Header
        $xPosition = 1;
        $evaluateeHeaderArray = $this->ExportHelper2->formatEvaluateeHeaderArray($params, $evaluatee['User']);
        $this->ExportHelper2->fillGridHorizonally($grid, $xPosition, 0, $evaluateeHeaderArray);
        // Insert evaluators' comment
        if ($eventType == 'S') {
            $evalResults = $this->EvaluationSimple->getResultsByEvaluatee($grpEventId, $evaluateeId, true);
            $evalType = 'EvaluationSimple';
        } else {
            $evalResults = $this->EvaluationRubric->getResultsByEvaluatee($grpEventId, $evaluateeId, true);
            $evalType = 'EvaluationRubric';
        }
        $commentType = 'comment';
        $yRowPosition = 2;
        for ($i=0; $i<count($groupMembers); $i++) {
            $evaluator = $groupMembers[$i];
            // Insert evaluator rows, we can utilize the format evaluatee header function with some modifications
            $evaluatorRow = $this->ExportHelper2->formatEvaluateeHeaderArray($params, $evaluator);
            array_shift($evaluatorRow);
            array_pop($evaluatorRow);
            // Push if only evaluator has submitted an evaluation for the current evaluatee
            if (!empty($evalResults[$i][$evalType][$commentType])) {
                array_push($evaluatorRow, $evalResults[$i][$evalType][$commentType]);
            }
            $this->ExportHelper2->fillGridHorizonally($grid, $xPosition + 1, $yRowPosition, $evaluatorRow);
            $yRowPosition++;
        }
        return $this->ExportHelper2->arrayDraw($grid);
    }

}
