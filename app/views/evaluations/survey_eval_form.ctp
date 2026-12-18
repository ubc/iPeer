<div class='surveyquestions'>
<?php
if (!empty($event['Event']['description'])) { ?>
<h2><?php echo __('Description', true) ?></h2>
<div id='description'><?php echo $event['Event']['description'] ?></div>
<?php }
echo '<h2>' . h((string) $event['Event']['title']) . '</h2>';
echo $form->create('SurveyInput', array('url' => "makeEvaluation/$eventId"));

foreach ($questions as $i => $q) {
    // Each question is a group named by its prompt.
    $promptId = "survey-question-$i";
    echo "<div role='group' aria-labelledby='$promptId'>";
    echo $html->div('prompt', $i + 1 .' '. $q['Question']['prompt'], array('id' => $promptId));
    if ($q['Question']['type'] == 'M') {
        echo $form->input(
            "$i.response_id",
            array(
                'type' => 'radio',
                'options' => $q['ResponseOptions'],
                'separator' => '<br />',
                'legend' => false
            )
        );
    } else if ($q['Question']['type'] == 'C') {
        echo $form->input(
            "$i.response_id",
            array(
                'options' => $q['ResponseOptions'],
                'multiple' => 'checkbox',
                'label' => false
            )
        );
    } else if ($q['Question']['type'] == 'S') {
        echo $form->text("$i.response_text", array('aria-labelledby' => $promptId));
    } else if ($q['Question']['type'] == 'L') {
        echo $form->textarea("$i.response_text", array('aria-labelledby' => $promptId));
    }
    echo $form->hidden("$i.event_id", array('value' => $eventId));
    echo $form->hidden("$i.user_id", array('value' => $userId));
    echo $form->hidden("$i.question_id",array('value' => $q['Question']['id']));
    echo '</div>';
}

echo $form->end('Submit');
?>
</div>
