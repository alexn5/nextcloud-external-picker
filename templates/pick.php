<?php
/**
 * @var array{allowed: bool} $_
 * @var \OCP\IL10N $l
 */
?>
<div id="external-picker">
	<?php if (!$_['allowed']): ?>
		<p><?php p($l->t('This website is not allowed to open the file picker.')); ?></p>
	<?php endif; ?>
</div>
