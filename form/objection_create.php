<?php

require_once '../include/session.php';
require_once '../include/security.php';
require_once '../include/user.php';
require_once '../include/picture.php';
require_once '../include/message.php';
require_once '../include/objection.php';

initiate_session();

// An objection, or what is written under one - always from the account of the one who writes. A referee
// answering it decides, or not; its author answers a referee, or appeals. See include/objection.php.
try
{
	check_permissions(PERMISSION_USER);
	$mode = OBJECTION_WRITE_NONE;
	if (isset($_REQUEST['game_id']))
	{
		$game_id = (int)$_REQUEST['game_id'];
		$parent_id = 0;
		dialog_title(get_label('File an objection to the game [0] results.', $game_id));
	}
	else if (isset($_REQUEST['parent_id']))
	{
		list ($game_id, $messages) = objection_thread((int)$_REQUEST['parent_id']);
		$parent_id = $messages[0]->id;
		$judge = objection_judge($_profile->user_id, objection_game($game_id));
		$mode = objection_write_mode($messages, $_profile->user_id, $judge);
		switch ($mode)
		{
			case OBJECTION_WRITE_DECIDE:
			case OBJECTION_WRITE_REPLY:
				dialog_title(get_label('Respond to the objection [0].', $parent_id));
				break;
			case OBJECTION_WRITE_APPEAL:
				dialog_title(get_label('Appeal against the decline of the objection #[0].', $parent_id));
				break;
			default:
				throw new Exc(get_label('You can not write to this objection now.'));
		}

		list ($parent_user_id, $parent_user_name, $parent_user_icon, $parent_message) =
			Db::record(get_label('objection'),
				'SELECT u.id, nu.name, u.icon, o.message FROM objections o' .
				' JOIN users u ON u.id = o.user_id' .
				' JOIN names nu ON nu.id = u.name_id AND (nu.langs & '.$_lang.') <> 0'.
				' WHERE o.id = ?', $parent_id);
		$parent_message = replace_returns(htmlspecialchars(stripslashes($parent_message), ENT_QUOTES, "UTF-8"));

		echo '<p><table class="dialog_form" width="100%">';
		echo '<tr><td width="60" valign="top">';
		$user_pic = new Picture(USER_PICTURE);
		$user_pic->set($parent_user_id, $parent_user_name, 0, $parent_user_icon);
		$user_pic->show(ICONS_DIR, false, 48);
		echo '<br>' . $parent_user_name . '</td><td valign="top">' . $parent_message . '</td></tr>';
		echo '</table></p>';
	}
	else
	{
		throw new Exc(get_label('Unknown [0]', get_label('game')));
	}

	echo '<table class="dialog_form" width="100%">';
	$field = ($mode == OBJECTION_WRITE_DECIDE || $mode == OBJECTION_WRITE_REPLY) ? get_label('Response') : get_label('Reason');
	echo '<tr><td width="100" valign="top"><label for="form-message">' . $field . ':</label></td><td><textarea id="form-message" cols="62" rows="8"></textarea></td></tr>';
	if ($mode == OBJECTION_WRITE_DECIDE)
	{
		echo '<tr><td colspan="2">';
		show_objection_decision_input(OBJECTION_NO_DECISION);
		echo '</td></tr>';
	}
	else if ($mode == OBJECTION_WRITE_APPEAL)
	{
		echo '<tr><td colspan="2">' . get_label('An objection can be appealed only once. If it is declined again, the decision is final.');
		if ($judge->has_appeal_referees)
		{
			echo ' ' . get_label('The appeal goes to the chief referee and the video referees of the tournament.');
		}
		echo '</td></tr>';
	}
	echo '</table>';

?>
	<script>
	function commit(onSuccess)
	{
		var accept = $("input[name=accept]:checked").val() || 0;

		json.post("api/ops/objection.php",
		{
			op: "create"
			, game_id: <?php echo $game_id; ?>
			, parent_id: <?php echo $parent_id; ?>
			, message: $("#form-message").val()
			, accept: accept
		},
		onSuccess);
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
