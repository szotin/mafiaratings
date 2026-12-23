<?php

// The Telegram of an account (include/telegram_control.php). With part - only what is inside the control, for its
// script to refresh it while it waits for Start. Without - a dialog with it, which the site opens once after
// signing up with Google with the notifications in Telegram asked for: there are no questions of a new account
// there (form/profile_init.php), where it would be.

require_once '../include/session.php';
require_once '../include/telegram_control.php';

initiate_session();

try
{
	if ($_profile == NULL)
	{
		throw new Exc(get_label('No permissions'));
	}
	$user_id = isset($_REQUEST['user_id']) ? (int)$_REQUEST['user_id'] : $_profile->user_id;
	list($user_club_id) = Db::record(get_label('user'), 'SELECT club_id FROM users WHERE id = ?', $user_id);
	check_permissions(PERMISSION_OWNER | PERMISSION_CLUB_MANAGER, $user_id, $user_club_id);

	if (isset($_REQUEST['part']))
	{
		echo telegram_control_html($user_id);
		exit();
	}

	dialog_title('Telegram');
	echo '<p>' . get_label('Link your Telegram, and the notifications will come there: the urgent ones at once - an appeal against a game you refereed, an accepted registration -, the others once an hour.') . '</p>';
	show_telegram_control($user_id);
?>
	<script>
	function commit(onSuccess)
	{
		var request = { op: "edit", user_id: <?php echo $user_id; ?> };
		tgFillRequest(request);
		if (typeof request.telegram == "undefined")
		{
			onSuccess();
			return;
		}
		json.post("api/ops/user.php", request, onSuccess);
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