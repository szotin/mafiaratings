<?php

// The bot of the site in Telegram - see include/telegram.php.

require_once '../../include/api.php';
require_once '../../include/notification.php';

define('CURRENT_VERSION', 0);

// How many seconds a user waits between two test notifications (test).
define('TELEGRAM_TEST_PAUSE', 60);

class ApiPage extends OpsApiPageBase
{
	//-------------------------------------------------------------------------------------------------------
	// unlink
	//-------------------------------------------------------------------------------------------------------
	function unlink_op()
	{
		global $_profile;

		check_permissions(PERMISSION_USER);
		$user_id = (int)get_optional_param('user_id', $_profile->user_id);
		list($club_id) = Db::record(get_label('user'), 'SELECT club_id FROM users WHERE id = ?', $user_id);
		check_permissions(PERMISSION_OWNER | PERMISSION_CLUB_MANAGER, $user_id, $club_id);

		Db::begin();
		Db::exec(get_label('user'), 'UPDATE users SET telegram_id = NULL, telegram_name = NULL WHERE id = ?', $user_id);
		if (Db::affected_rows() > 0)
		{
			notifications_not_for_telegram($user_id);
			db_log(LOG_OBJECT_USER, 'unlinked Telegram', NULL, $user_id);
		}
		Db::commit();
	}

	function unlink_op_help()
	{
		$help = new ApiHelp(PERMISSION_OWNER | PERMISSION_CLUB_MANAGER, 'Unlink the Telegram of an account: the notifications do not go there any more. It is linked again by the link in the settings of the account.');
		$help->request_param('user_id', 'The account.', 'the account of the user signed in');
		return $help;
	}

	//-------------------------------------------------------------------------------------------------------
	// setup
	//-------------------------------------------------------------------------------------------------------
	// Tells Telegram where the webhook of the bot is (telegram_bot.php), and what the bot can be asked in each
	// language of the site. Once, after the token of the bot is put in include/api_keys.php - and again when the
	// site moves. See telegram_setup.php.
	function setup_op()
	{
		check_permissions(PERMISSION_ADMIN);
		if (!is_telegram_on())
		{
			throw new Exc(get_label('There is no Telegram bot: TELEGRAM_BOT_TOKEN and TELEGRAM_BOT_NAME are not set.'));
		}

		$commands = array();
		foreach (array(LANG_ENGLISH, LANG_RUSSIAN, LANG_UKRAINIAN) as $lang)
		{
			$commands[telegram_lang_code($lang)] = in_lang($lang, function()
			{
				return array(
					'start' => get_label('Link this chat to your account on [0]', PRODUCT_NAME),
					'stop' => get_label('Stop the notifications here'));
			});
		}
		try
		{
			telegram_set_webhook(get_server_url() . '/telegram_bot.php', $commands);
		}
		catch (Exception $e)
		{
			throw new Exc($e->getMessage());
		}
		db_log(LOG_OBJECT_USER, 'set up the Telegram bot');
	}

	function setup_op_help()
	{
		$help = new ApiHelp(PERMISSION_ADMIN, 'Register the webhook of the Telegram bot of the site, and its commands, with Telegram.');
		return $help;
	}

	//-------------------------------------------------------------------------------------------------------
	// test
	//-------------------------------------------------------------------------------------------------------
	// A notification to the user who asks, and to nobody else: the way the others go, through notify(), so that
	// what reaches Telegram is what comes there for real - an urgent one at once, the others with the next run of
	// send_emails.php. It is not for the daily email: it is there to try Telegram. The buttons are in the Telegram
	// of the account (include/telegram_control.php).
	function test_op()
	{
		global $_profile;

		check_permissions(PERMISSION_USER);
		if (!is_telegram_on())
		{
			throw new Exc(get_label('There is no Telegram bot: TELEGRAM_BOT_TOKEN and TELEGRAM_BOT_NAME are not set.'));
		}
		$urgent = (bool)get_optional_param('urgent', false);

		$user_id = $_profile->user_id;
		// Each test is a message from the bot, and Telegram limits how many the bot sends: not one more test
		// while the last one is fresh.
		$query = new DbQuery('SELECT id FROM notifications WHERE user_id = ? AND type = ? AND time > ?', $user_id, NOTIFICATION_TEST, time() - TELEGRAM_TEST_PAUSE);
		if ($query->next())
		{
			throw new Exc(get_label('A test notification has just been sent. Try again in a minute.'));
		}
		list($chat_id, $flags) = Db::record(get_label('user'), 'SELECT telegram_id, flags FROM users WHERE id = ?', $user_id);
		if (is_null($chat_id))
		{
			throw new Exc(get_label('Your account has no Telegram linked. Link it in the settings of your account first.'));
		}
		if (($flags & USER_FLAG_TELEGRAM) == 0)
		{
			throw new Exc(get_label('The notifications in Telegram are turned off in the settings of your account.'));
		}

		$text = $urgent ?
			get_label('A test notification that goes to Telegram at once.') :
			get_label('A test notification that goes to Telegram with the others, once an hour.');
		Db::begin();
		if (notify($user_id, NOTIFICATION_TEST, 0, $text, 'notifications.php', $urgent ? NOTIFICATION_PRIORITY_URGENT : NOTIFICATION_PRIORITY_NORMAL) <= 0)
		{
			throw new Exc(get_label('Notifications are only for an account with an email.'));
		}
		list($notification_id) = Db::record(get_label('notification'), 'SELECT LAST_INSERT_ID()');
		$notification_id = (int)$notification_id;
		Db::exec(get_label('notification'), 'UPDATE notifications SET email_time = 0 WHERE id = ?', $notification_id);
		Db::commit(); // an urgent one is sent to Telegram here (TelegramNotificationCommiter)

		if ($urgent)
		{
			list($telegram_time) = Db::record(get_label('notification'), 'SELECT telegram_time FROM notifications WHERE id = ?', $notification_id);
			$this->response['sent'] = !is_null($telegram_time) && $telegram_time > 0;
		}
	}

	function test_op_help()
	{
		$help = new ApiHelp(PERMISSION_USER, 'Send a test notification to the Telegram of the user who asks - not more often than once a minute. It goes through the notifications as any other, but not to the daily email.');
		$help->request_param('urgent', 'When set, the notification is urgent and goes to Telegram at once; otherwise it goes with the next run of send_emails.php, within the hour.', 'not urgent');
		$help->response_param('sent', 'Only for an urgent one: whether Telegram has taken it. When not, the error is in the log of the site, and the notification goes with the next run of send_emails.php.');
		return $help;
	}
}

$page = new ApiPage();
$page->run('Telegram Operations', CURRENT_VERSION);

?>