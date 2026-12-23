<?php

// The bot of the site in Telegram - see include/telegram.php.

require_once '../../include/api.php';
require_once '../../include/notification.php';

define('CURRENT_VERSION', 0);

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
}

$page = new ApiPage();
$page->run('Telegram Operations', CURRENT_VERSION);

?>