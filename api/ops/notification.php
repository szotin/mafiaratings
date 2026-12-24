<?php

require_once '../../include/api.php';
require_once '../../include/notification.php';

define('CURRENT_VERSION', 0);

// How many seconds a user waits between two test notifications (test): each sends an email and a message of the
// Telegram bot, and the hosting and Telegram both limit how many go.
define('NOTIFICATION_TEST_PAUSE', 300);

// The notifications of the user who is logged in - see include/notification.php. Nobody touches
// those of another user: every query is limited by the user id.
class ApiPage extends OpsApiPageBase
{
	//-------------------------------------------------------------------------------------------------------
	// delete
	//-------------------------------------------------------------------------------------------------------
	function delete_op()
	{
		global $_profile;

		check_permissions(PERMISSION_USER);
		$notification_id = (int)get_required_param('notification_id');
		Db::exec(get_label('notification'), 'DELETE FROM notifications WHERE id = ? AND user_id = ?', $notification_id, $_profile->user_id);
	}

	function delete_op_help()
	{
		$help = new ApiHelp(PERMISSION_USER, 'Delete a notification of the current user.');
		$help->request_param('notification_id', 'Notification id.');
		return $help;
	}

	//-------------------------------------------------------------------------------------------------------
	// read
	//-------------------------------------------------------------------------------------------------------
	// The pages mark notifications read so, by POST from their scripts: a link of the daily email
	// (email_request.php), and notifications.php the ones it shows. A GET of them - a mail gateway
	// opening the links it lets through, and following the redirects - does not.
	function read_op()
	{
		global $_profile;

		check_permissions(PERMISSION_USER);
		$ids = array();
		foreach (explode(',', (string)get_required_param('notification_id')) as $id)
		{
			if ((int)$id > 0)
			{
				$ids[] = (int)$id;
			}
		}
		if (count($ids) > 0)
		{
			Db::exec(get_label('notification'), 'UPDATE notifications SET is_read = 1 WHERE user_id = ? AND id IN (' . implode(',', $ids) . ')', $_profile->user_id);
		}
	}

	function read_op_help()
	{
		$help = new ApiHelp(PERMISSION_USER, 'Mark notifications of the current user as read.');
		$help->request_param('notification_id', 'Notification id, or several of them separated by commas.');
		return $help;
	}

	//-------------------------------------------------------------------------------------------------------
	// read_all
	//-------------------------------------------------------------------------------------------------------
	function read_all_op()
	{
		global $_profile;

		check_permissions(PERMISSION_USER);
		Db::exec(get_label('notification'), 'UPDATE notifications SET is_read = 1 WHERE user_id = ? AND is_read = 0', $_profile->user_id);
	}

	function read_all_op_help()
	{
		$help = new ApiHelp(PERMISSION_USER, 'Mark all notifications of the current user as read.');
		return $help;
	}

	//-------------------------------------------------------------------------------------------------------
	// delete_all
	//-------------------------------------------------------------------------------------------------------
	function delete_all_op()
	{
		global $_profile;

		check_permissions(PERMISSION_USER);
		Db::exec(get_label('notification'), 'DELETE FROM notifications WHERE user_id = ?', $_profile->user_id);
	}

	function delete_all_op_help()
	{
		$help = new ApiHelp(PERMISSION_USER, 'Delete all notifications of the current user.');
		return $help;
	}

	//-------------------------------------------------------------------------------------------------------
	// test
	//-------------------------------------------------------------------------------------------------------
	// A notification to the user who asks, and to nobody else, to see that what the site sends reaches them. It goes
	// the way the others go, through notify(), by email and to Telegram as the account has them on. An urgent one
	// is sent at once, both by email and to Telegram; the others go with the rest - to Telegram once an hour, by
	// email in the daily email. The buttons are in the settings of the account (form/account_edit.php).
	function test_op()
	{
		global $_profile;

		check_permissions(PERMISSION_USER);
		$urgent = (bool)get_optional_param('urgent', false);
		$user_id = $_profile->user_id;

		$query = new DbQuery('SELECT id FROM notifications WHERE user_id = ? AND type = ? AND time > ?', $user_id, NOTIFICATION_TEST, time() - NOTIFICATION_TEST_PAUSE);
		if ($query->next())
		{
			throw new Exc(get_label('A test notification has just been sent. Try again in a few minutes.'));
		}

		list($email, $flags, $chat_id) = Db::record(get_label('user'), 'SELECT email, flags, telegram_id FROM users WHERE id = ?', $user_id);
		$by_email = ($flags & USER_FLAG_NOTIFY) != 0 && is_email(trim($email));
		$by_telegram = is_telegram_on() && ($flags & USER_FLAG_TELEGRAM) != 0 && !is_null($chat_id);
		if (!$by_email && !$by_telegram)
		{
			throw new Exc(get_label('The notifications are turned off: turn them on by email or in Telegram, save the settings, and try again.'));
		}

		$text = $urgent ?
			get_label('A test notification. An urgent one comes at once.') :
			get_label('A test notification. It comes with the others.');
		Db::begin();
		if (notify($user_id, NOTIFICATION_TEST, 0, $text, 'notifications.php', $urgent ? NOTIFICATION_PRIORITY_URGENT : NOTIFICATION_PRIORITY_NORMAL) <= 0)
		{
			throw new Exc(get_label('Notifications are only for an account with an email.'));
		}
		list($notification_id) = Db::record(get_label('notification'), 'SELECT LAST_INSERT_ID()');
		$notification_id = (int)$notification_id;
		if ($urgent && $by_email)
		{
			Db::add_commiter(new UrgentNotificationCommiter($notification_id, get_label('Test notification')));
		}
		Db::commit(); // an urgent one is sent here, by email and to Telegram

		// What has come of it, in words: a line for each way it goes.
		$lines = array();
		list($email_time, $telegram_time) = Db::record(get_label('notification'), 'SELECT email_time, telegram_time FROM notifications WHERE id = ?', $notification_id);
		if (!$by_email)
		{
			$lines[] = get_label('By email: the notifications are turned off.');
		}
		else if (!$urgent)
		{
			$lines[] = get_label('By email: it will come with the daily email.');
		}
		else if ($email_time > 0)
		{
			$lines[] = get_label('By email: sent to [0].', htmlspecialchars(trim($email), ENT_QUOTES, 'UTF-8'));
		}
		else
		{
			$lines[] = get_label('By email: it could not be sent now, and will come with the daily email.');
		}
		if (is_telegram_on())
		{
			if (is_null($chat_id))
			{
				$lines[] = get_label('In Telegram: not linked.');
			}
			else if (!$by_telegram)
			{
				$lines[] = get_label('In Telegram: the notifications are turned off.');
			}
			else if (!$urgent)
			{
				$lines[] = get_label('In Telegram: it will come with the others, within the hour.');
			}
			else if ($telegram_time > 0)
			{
				$lines[] = get_label('In Telegram: sent.');
			}
			else
			{
				$lines[] = get_label('In Telegram: it could not be sent now, and will come with the others, within the hour.');
			}
		}
		$this->response['message'] = implode('<br>', $lines);
	}

	function test_op_help()
	{
		$help = new ApiHelp(PERMISSION_USER, 'Send a test notification to the user who asks - not more often than once in five minutes. It goes by email and to Telegram, as the account has the notifications turned on.');
		$help->request_param('urgent', 'When set, the notification is urgent: it is sent by email and to Telegram at once. Otherwise it goes with the others: to Telegram within the hour, by email with the daily email.', 'not urgent');
		$help->response_param('message', 'What has come of it, for the user.');
		return $help;
	}
}

$page = new ApiPage();
$page->run('Notification Operations', CURRENT_VERSION);

?>
