<?php

require_once '../include/session.php';
require_once '../include/security.php';
require_once '../include/user.php';
require_once '../include/objection.php';

initiate_session();

// Changes an objection, or what is written under one: only its author, and only while it is the last
// message - see include/objection.php. A referee changes the decision of their answer too.
try
{
	check_permissions(PERMISSION_USER);
	if (!isset($_REQUEST['objection_id']))
	{
		throw new Exc(get_label('Unknown [0]', get_label('objection')));
	}
	$objection_id = (int)$_REQUEST['objection_id'];
	list ($game_id, $messages) = objection_thread($objection_id);
	if (!objection_can_change($messages, $objection_id, $_profile->user_id))
	{
		throw new Exc(get_label('Only its author can change it, and only until it is answered.'));
	}
	$last = $messages[count($messages) - 1];
	$is_decision = $last->id != $messages[0]->id && $last->user_id != $messages[0]->user_id && is_objection_referee($_profile->user_id, objection_game($game_id));

	dialog_title(get_label('Edit objection [0] to the game [1] results.', $messages[0]->id, $game_id));

	echo '<table class="dialog_form" width="100%">';
	objection_status($messages); // marks the appeal
	$field = ($last->id == $messages[0]->id || $last->is_appeal) ? get_label('Reason') : get_label('Response');
	echo '<tr><td width="100" valign="top"><label for="form-message">' . $field . ':</label></td><td><textarea id="form-message" cols="62" rows="8">' . htmlspecialchars(stripslashes($last->message), ENT_QUOTES, 'UTF-8') . '</textarea></td></tr>';
	if ($is_decision)
	{
		echo '<tr><td colspan="2">';
		show_objection_decision_input($last->accept);
		echo '</td></tr>';
	}
	echo '</table>';

?>
	<script>
	function commit(onSuccess)
	{
		var params =
		{
			op: "change"
			, objection_id: <?php echo $objection_id; ?>
			, message: $("#form-message").val()
		};
<?php
	if ($is_decision)
	{
?>
		params.accept = $("input[name=accept]:checked").val() || 0;
<?php
	}
?>
		json.post("api/ops/objection.php", params, onSuccess);
	}
	</script>
<?php
	echo '<ok>';
}
catch (Exception $e)
{
	Exc::log($e);
	echo '<error=' . $e->getMessage() . '>';
}

?>
