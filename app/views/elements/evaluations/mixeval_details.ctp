<?php
$addOn = '';
if (!$gradeReleased && !$commentReleased && $details) {
    $addOn = ' - <font color="red">'.__(' Comments/Grades Not Released Yet', true).'</font>';
} else if (!$gradeReleased) {
    $addOn = ' - <font color="red">'.__(' Grades Not Released Yet', true).'</font>';
} else if (!$commentReleased && $details) {
    $addOn = ' - <font color="red">'.__(' Comments Not Released Yet', true).'</font>';
}
$header = $title.$addOn;

// The section is named by its heading, such as 'Questions' or
// 'Self-Evaluation', and each list of answers by its question.
$sectionHeadingId = 'mixeval-result-'.$evaluatee.($peer_eval ? '-peer' : '-self');
// On the instructor's Detail page each evaluatee has a 'Questions' section, so
// the name also has the panel header, such as 'Evaluatee: Ed Student Questions'.
$sectionLabels = ($instructorMode && $peer_eval) ? "panel{$evaluatee}Header $sectionHeadingId" : $sectionHeadingId;
echo "<section aria-labelledby='$sectionLabels'>";
echo "<div id='mixeval_result'>";
echo $html->tag('h2', $header, ['id' => $sectionHeadingId]);
$qnum = 1;
if ($details) {
    if ($instructorMode && $viewReleaseBtns) { ?>
        <form name="evalForm<?php echo $evaluatee ?>" id="evalForm<?php echo $evaluatee ?>" method="POST" action="<?php echo $html->url('markCommentRelease') ?>">
        <input type="hidden" name="event_id" value="<?php echo $event['Event']['id']?>" />
        <input type="hidden" name="group_id" value="<?php echo $event['Group']['id'] ?>" />
        <input type="hidden" name="group_event_id" value="<?php echo $event['GroupEvent']['id']?>" />
        <input type="hidden" name="evaluatee" value="<?php echo $evaluatee?>">
    <?php }
    foreach ($questions as $ques) {
        if ($ques['self_eval'] == $peer_eval) {
            continue; // skip questions not in the desired section
        }
        $required = (!$ques['required']) ? '' :
            $html->tag('span', '*', array('class' => 'required orangered'));
        $questionHeadingId = "$sectionHeadingId-q$qnum";
        echo $html->tag('h3', "$qnum. $ques[title] $required", ['id' => $questionHeadingId]);
        $type = $ques['mixeval_question_type_id'];
        $multiplier = $ques['multiplier'];
        $scale = count($ques['MixevalQuestionDesc']);
        $descriptors = Set::combine($ques['MixevalQuestionDesc'], '{n}.scale_level', '{n}.descriptor');
        if (isset($ques['Submissions'])) {
            echo "<ul aria-labelledby='$questionHeadingId'>";
            foreach ($ques['Submissions'] as $num => $sub) {
                if (in_array($type, array(1, 4)) && !$gradeReleased) {
                    echo '<li>'.__('Grades Not Released Yet', true).'</li>';
                    break;
                } else if (in_array($type, array(2, 3)) && !$commentReleased) {
                    echo '<li>'.__('Comments Not Released Yet', true).'</li>';
                    break;
                }
                $name = '';
                if (isset($names)) {
                    $class = in_array($sub['evaluator'], $notInGroup) ? 'blue' : 'name';
                    $name = '<label class='.$class.'>'.h((string) $names[$sub['evaluator']]).':</label>';
                }
                if ($type == '1') {
                    $grade = '<label class="grade">'.__('Grade:', true).' ';
                    $grade .= $sub['grade'].' / '.$multiplier.'</label>';
                    $grade .= (empty($descriptors[$sub['selected_lom']])) ? '' :
                        '<label class="desc">('.$descriptors[$sub['selected_lom']].')</label>';
                    $denominator = $scale - $zero_mark;
                    if ($multiplier > 0 && $denominator > 0) {
                        $step = $multiplier / $denominator;
                        $start = $zero_mark ? 0 : $step;
                        $marks = array_map('number_format', range($start, $multiplier, $step),
                            array_fill(0, $scale, 2));
                        $options = array_combine($marks, $marks);
                        echo $form->input('ques_'.$qnum.'_'.$num.'_'.$evaluatee, array(
                            'type' => 'radio',
                            'options' => $options,
                            'disabled' => true,
                            'default' => $sub['grade'],
                            'before' => '<li>'.$name,
                            'after' => $grade.'</li>'
                        ));
                    } else {
                        echo '<li>'.$name.$grade.'</li>';
                    }
                } else if ($type == '4') {
                    echo '<li>'.$name.$sub['grade'].'</li>';
                } else {
                    $chkParam = array(
                        'value' => $sub['id'],
                        'hiddenField' => false,
                        'name' => 'releaseComments[]',
                        'checked' => $sub['comment_release'], 
                    );
                    $comment = ($instructorMode || $sub['comment_release']) ? h((string) $sub['question_comment']) : __('n/a', true);
                    $check = $instructorMode && $viewReleaseBtns ? $form->checkbox($chkParam['name'], $chkParam) : '';
                    echo '<li>'.$name.$check.$comment.'</li>';
                }
            }
            echo '</ul>';
        } else {
            echo "<ul aria-labelledby='$questionHeadingId'><li>N/A</li></ul>";
        }
        $qnum++;
    }
    echo "</div>";
    if ($instructorMode && $viewReleaseBtns) {?>
        <input name="submit" type="submit" value="<?php echo __('Save Changes', true); ?>">
        <?php echo '</form>';
    }
    echo '<br>';
} else {
    foreach ($questions as $qnum => $ques) {
        $typeId = $ques['mixeval_question_type_id'];
        if ($typeId == '1' || $typeId == '4') {
            $required = (!$ques['required']) ? '' :
                $html->tag('span', '*', array('class' => 'required orangered'));
            $questionHeadingId = "$sectionHeadingId-q$qnum";
            echo $html->tag('h3', "$qnum. $ques[title] $required", ['id' => $questionHeadingId]);
            if (isset($ques['Submissions'])) {
                echo "<ul aria-labelledby='$questionHeadingId'>";
                if (!$gradeReleased) {
                    echo '<li>'.__('Grades Not Released Yet', true).'</li></ul>';
                    continue;
                }
                $grades = Set::extract('/grade', $ques['Submissions']);
                $average = array_sum($grades) / count($grades);
                $text = $ques['self_eval'] ?  'Grade: ' : 'Average: ';
                echo '<li>'.$text.number_format($average, 2).' / '.$ques['multiplier'].'</li></ul>';
            } else {
                echo "<ul aria-labelledby='$questionHeadingId'><li>N/A</li></ul>";
            }
        }
        $qnum++; // increments whether the question has a grade or not - to keep the question numbers constant
    }
    echo '</div><br>';
}
echo '</section>';
?>
<br>