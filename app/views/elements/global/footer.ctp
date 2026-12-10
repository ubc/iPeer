<div id='footer' class='pagewidth'>
  <p>
  <?php if ($teamMakerEnabled ?? true) {
      __('Powered by iPeer and TeamMaker - Created by UBC and Rose-Hulman');
  } else {
      __('Powered by iPeer - Created by UBC and Rose-Hulman');
  } ?>
  </p>
  <?php if (!empty($ipeerCommitHash)): ?>
  <p>
      <strong><?php __('The following information is only shown to super admins.'); ?></strong><br>
      Container image built from Git commit <?php echo $ipeerCommitHash; ?>
      <a href="https://github.com/ubc/iPeer/commit/<?php echo $ipeerCommitHash; ?>">(Github)</a>
  </p>
  <?php endif; ?>
</div>
