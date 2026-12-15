<?php

// Included before anything is written: the title below needs PRODUCT_NAME from them, and the
// session cannot be started once the page has begun - on PHP 8 the title was a fatal error.
require_once 'include/session.php';
require_once 'include/email.php';
require_once 'include/notification.php';

initiate_session();

?>
<html>
<head>
<title><?php echo PRODUCT_NAME; ?></title>
<META content="text/html; charset=utf-8" http-equiv=Content-Type>
<script src="js/common.js"></script>
</head><body>

<?php

try
{
	if (!isset($_REQUEST['code']))
	{
		if (!isset($_REQUEST['user_id']))
		{
			throw new Exc(get_label('Unknown [0]', get_label('user')));
		}
		// The links of the older emails: unsubscribe.php?user_id=N ("a" before the id was the link of the
		// administrative emails, which are notifications now, like everything else). They change nothing:
		// there is no code in them, anybody can write one, and a form posted by another site to the
		// session of the user - its cookie goes with it - would turn the email off or on. The user is told
		// where the switch is: in the dialog "My account", opened from the menu under their picture in the
		// header (include/page_base.php). There is no page of its own to send them to.
		echo '<h2>' . get_label('This link is from an older email and does not unsubscribe any more. Sign in to [0], click your picture at the top of the page, choose [1] and turn the daily email off there.',
			'<a href="' . get_server_url() . '">' . PRODUCT_NAME . '</a>',
			'<b>' . get_label('My account') . '</b>') . '</h2>';
		echo '</body></html>';
		exit();
	}

	Db::begin();
	$code = is_string($_REQUEST['code']) ? $_REQUEST['code'] : '';
	list ($user_id, $user_name_id) = Db::record(get_label('email'),
		'SELECT u.id, u.name_id FROM emails e JOIN users u ON u.id = e.user_id WHERE e.code = ?', $code);
	// The name in the language of the page, or in another one: the one-click unsubscribe of List-Unsubscribe
	// comes with no session, in English, and a name may have no English at all. Escaped once, whether it is
	// in the database escaped or not.
	$user_name = htmlspecialchars(notification_name_of($user_name_id, $_lang), ENT_QUOTES, 'UTF-8', false);

	// Every link turns the daily email of the notifications off (or on again, with undo) - it is the only
	// email there is, and the notifications themselves stay on the site. The links of the older emails of
	// the mailings of the clubs did that for one club; there is no subscription to a club any more.
	//
	// Only by POST. The link is in every email, and a mail gateway that opens the links of the emails it
	// lets through would turn the email off for whoever got one - a manager of a club too - without a
	// single click: a GET only asks, with a button. The mail programs post to it by themselves - the
	// one-click unsubscribe of List-Unsubscribe (RFC 8058) - and that turns it off at once.
	$action = 'unsubscribe.php?code=' . urlencode($code);
	if ($_SERVER['REQUEST_METHOD'] == 'POST')
	{
		$subscribe = isset($_POST['undo']);
		if ($subscribe)
		{
			Db::exec(get_label('user'), 'UPDATE users SET flags = (flags | ' . USER_FLAG_NOTIFY . ') WHERE id = ?', $user_id);
			// What came while it was off is not for the email already (notify()); what was waiting
			// before goes - whoever unsubscribed by mistake loses nothing.
			if (Db::affected_rows() > 0)
			{
				db_log(LOG_OBJECT_USER, 'subscribed to notifications', NULL, $user_id);
			}
			if (!is_null($_profile) && $_profile->user_id == $user_id)
			{
				$_profile->user_flags |= USER_FLAG_NOTIFY;
			}
			echo '<h2>' . get_label('Hello, [0]. You will get the daily email of your notifications from [1] again.', $user_name, PRODUCT_NAME) . '</h2>';
		}
		else
		{
			Db::exec(get_label('user'), 'UPDATE users SET flags = (flags & ~' . USER_FLAG_NOTIFY . ') WHERE id = ?', $user_id);
			if (Db::affected_rows() > 0)
			{
				db_log(LOG_OBJECT_USER, 'unsubscribed from notifications', NULL, $user_id);
			}
			if (!is_null($_profile) && $_profile->user_id == $user_id)
			{
				$_profile->user_flags &= ~USER_FLAG_NOTIFY;
			}
			echo '<h2>' . get_label('Hello, [0]. You will no longer get the daily email of your notifications from [1]. You can still see them on the site.', $user_name, PRODUCT_NAME) . '</h2>';
		}
		// And the way back.
		$offer_subscribe = !$subscribe;
	}
	else
	{
		list($user_flags) = Db::record(get_label('user'), 'SELECT flags FROM users WHERE id = ?', $user_id);
		$offer_subscribe = (($user_flags & USER_FLAG_NOTIFY) == 0);
		if ($offer_subscribe)
		{
			echo '<h2>' . get_label('Hello, [0]. You do not get the daily email of your notifications from [1].', $user_name, PRODUCT_NAME) . '</h2>';
		}
		else
		{
			echo '<h2>' . get_label('Hello, [0]. Do you want to stop getting the daily email of your notifications from [1]? You can still see them on the site.', $user_name, PRODUCT_NAME) . '</h2>';
		}
	}
	Db::commit();

	echo '<form method="post" action="' . htmlspecialchars($action, ENT_QUOTES, 'UTF-8') . '">';
	if ($offer_subscribe)
	{
		echo '<input type="hidden" name="undo" value="1"><button type="submit">' . get_label('Subscribe back') . '</button>';
	}
	else
	{
		echo '<button type="submit">' . get_label('Unsubscribe') . '</button>';
	}
	echo '</form>';
}
catch (Exception $e)
{
	Exc::log($e);
	echo '<h2>' . get_label('Error: [0]', $e->getMessage()) . '</h2>';
}

?>

</body></html>
