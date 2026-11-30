<?php
// The buttons at the top of a template preview page (the view page of a
// simple evaluation, rubric, mixed evaluation or survey), in the same place
// for each template type. Back: a preview that opened in a new tab has no
// page to go back to, so the button closes the tab.
//
// With $copyUrl, a Copy button comes next to it. It opens the add form,
// filled in from this template, so a user can make their own version of a
// template they can see (for example a public one of another instructor).
?>
<div class="back-button">
    <input type="button" name="Back" value="<?php __('Back') ?>" onClick="(history.length > 1) ? history.back() : window.close();">
    <?php if (!empty($copyUrl)): ?>
    <?php echo $html->link(__('Copy', true), $copyUrl, array('class' => 'button')) ?>
    <?php endif; ?>
</div>
