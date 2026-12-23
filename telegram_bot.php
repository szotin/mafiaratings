<?php

// The webhook of the bot of the site in Telegram (see include/telegram.php): Telegram posts here what users write
// to the bot. Set up by telegram_setup.php.
//
// - /start <code> - the user has come by the link of the settings of their account (telegram_link_url()): the
//   chat is linked to it, and the notifications go there.
// - /stop - no account has this chat any more.
// - the bot blocked (my_chat_member, kicked) - the same.
// - anything else - how to link the chat.
//
// The answer goes back as the answer to the request of Telegram, not by another call to it. Telegram is answered
// 200 whatever happens here: another answer it would repeat the update for, over and over.

require_once 'include/notification.php';
require_once 'include/log.php';
require_once 'include/error.php';

// The answer to the update: a message to the chat.
function bot_reply($chat_id, $html)
{
	header('Content-Type: application/json');
	echo json_encode(array(
		'method' => 'sendMessage',
		'chat_id' => $chat_id,
		'text' => $html,
		'parse_mode' => 'HTML',
		'link_preview_options' => array('is_disabled' => true)));
}

// How the chat is linked, in the language of the user of Telegram.
function bot_how_to_link($lang)
{
	return in_lang($lang, function()
	{
		return htmlspecialchars(get_label('To get the notifications of [0] here, open the settings of your account on the site and press "Link Telegram".', PRODUCT_NAME), ENT_QUOTES, 'UTF-8') .
			"\n" . PRODUCT_URL;
	});
}

// The name of the user of Telegram to show which Telegram is linked: @name, or the name when there is none.
function bot_user_name($from)
{
	if (isset($from->username) && $from->username != '')
	{
		$name = '@' . $from->username;
	}
	else
	{
		$name = trim((isset($from->first_name) ? $from->first_name : '') . ' ' . (isset($from->last_name) ? $from->last_name : ''));
	}
	return mb_substr($name, 0, 64, 'UTF-8');
}

try
{
	if (!is_telegram_on())
	{
		http_response_code(404);
		exit();
	}
	$secret = isset($_SERVER['HTTP_X_TELEGRAM_BOT_API_SECRET_TOKEN']) ? $_SERVER['HTTP_X_TELEGRAM_BOT_API_SECRET_TOKEN'] : '';
	if (!is_string($secret) || !hash_equals(telegram_webhook_secret(), $secret))
	{
		http_response_code(403);
		exit();
	}

	$update = json_decode(file_get_contents('php://input'));
	if (!is_object($update))
	{
		exit();
	}

	// The bot blocked, or the chat deleted.
	if (isset($update->my_chat_member->chat->id, $update->my_chat_member->new_chat_member->status))
	{
		$status = $update->my_chat_member->new_chat_member->status;
		if ($status == 'kicked' || $status == 'left')
		{
			Db::begin();
			telegram_chat_gone($update->my_chat_member->chat->id);
			Db::commit();
		}
		exit();
	}

	if (!isset($update->message->chat->id, $update->message->chat->type) || $update->message->chat->type != 'private')
	{
		// A group the bot is added to: it sends nothing to groups.
		exit();
	}
	$message = $update->message;
	$chat_id = $message->chat->id;
	$from_lang = telegram_lang(isset($message->from->language_code) ? $message->from->language_code : '');
	$text = isset($message->text) ? trim($message->text) : '';

	if (preg_match('#^/start(?:@\w+)?(?:\s+(\S+))?$#', $text, $m))
	{
		$user_id = isset($m[1]) ? telegram_link_user($m[1]) : 0;
		$row = NULL;
		if ($user_id > 0)
		{
			$query = new DbQuery('SELECT name_id, def_lang FROM users WHERE id = ?', $user_id);
			$row = $query->next();
		}
		if (!$row)
		{
			// /start without a code - the bot found in Telegram -, or with one too old.
			bot_reply($chat_id, bot_how_to_link($from_lang));
			exit();
		}
		list($name_id, $user_lang) = $row;

		Db::begin();
		Db::exec(get_label('user'), 'UPDATE users SET telegram_id = ?, telegram_name = ?, flags = (flags | ' . USER_FLAG_TELEGRAM . ') WHERE id = ?',
			$chat_id, bot_user_name($message->from), $user_id);
		db_log(LOG_OBJECT_USER, 'linked Telegram', NULL, $user_id);
		Db::commit();

		$user_name = html_entity_decode(notification_name_of($name_id, $user_lang), ENT_QUOTES, 'UTF-8');
		bot_reply($chat_id, in_lang($user_lang, function() use ($user_name)
		{
			return
				get_label('Done. The notifications of [0] on [1] will come here.', '<b>' . htmlspecialchars($user_name, ENT_QUOTES, 'UTF-8') . '</b>', htmlspecialchars(PRODUCT_NAME, ENT_QUOTES, 'UTF-8')) . "\n" .
				htmlspecialchars(get_label('To stop them, send /stop, or turn them off in the settings of your account.'), ENT_QUOTES, 'UTF-8');
		}));
		exit();
	}

	if (preg_match('#^/stop(?:@\w+)?$#', $text))
	{
		Db::begin();
		telegram_chat_gone($chat_id);
		Db::commit();
		bot_reply($chat_id, in_lang($from_lang, function()
		{
			return htmlspecialchars(get_label('The notifications will not come here any more. To get them again, link Telegram in the settings of your account.'), ENT_QUOTES, 'UTF-8');
		}));
		exit();
	}

	bot_reply($chat_id, bot_how_to_link($from_lang));
}
catch (Throwable $e)
{
	Db::rollback();
	Exc::log($e, true);
}

?>