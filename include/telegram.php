<?php

// The bot of the site in Telegram, which sends the users their notifications (include/notification.php).
//
// A bot can not write to anybody by the name: only to a chat the user has opened with it themselves. So a user
// links their Telegram from the settings of their account by the link telegram_link_url(): it opens the bot with
// a code of their account, they press Start, Telegram sends /start with the code to telegram_bot.php (the webhook
// of the bot), and the chat is written in users.telegram_id. Whether the notifications go there is the flag
// USER_FLAG_TELEGRAM; /stop in the chat, or the bot blocked, unlinks it.
//
// The bot is the one of TELEGRAM_BOT_TOKEN and TELEGRAM_BOT_NAME in include/api_keys.php. Without them - a
// testing server - there is no Telegram on the site: nothing is offered, and nothing is sent.

require_once __DIR__ . '/api_keys.php';
require_once __DIR__ . '/branding.php';
require_once __DIR__ . '/languages.php';

// How long the link that links a Telegram works after the settings showed it.
define('TELEGRAM_LINK_TIME', 3600);
// Telegram lets a bot send about 30 messages a second; a run that sends many waits this long between them.
define('TELEGRAM_SEND_PAUSE', 40000); // microseconds
// A message may be not longer than 4096 characters; the notifications of one stop well before.
define('TELEGRAM_MESSAGE_SIZE', 3500);

function is_telegram_on()
{
	return defined('TELEGRAM_BOT_TOKEN') && TELEGRAM_BOT_TOKEN != '' && defined('TELEGRAM_BOT_NAME') && TELEGRAM_BOT_NAME != '';
}

// A call of the Bot API. Returns its result; throws when Telegram says no, with the code of its answer (403 - the
// user has blocked the bot, 400 - a chat that is not there, or a message it does not take) as the code of the
// exception.
function telegram_api($method, $params = array())
{
	if (!is_telegram_on())
	{
		throw new Exception('Telegram is not set up');
	}
	$options = array(
		'method' => 'POST',
		'timeout' => 10,
		'ignore_errors' => true, // Telegram tells why in the body of a 4xx
		'header' => "Content-Type: application/json\r\nAccept: application/json\r\n",
		'content' => json_encode($params));
	$text = @file_get_contents('https://api.telegram.org/bot' . TELEGRAM_BOT_TOKEN . '/' . $method, false, stream_context_create(array('http' => $options)));
	if ($text === false)
	{
		throw new Exception('Telegram is not answering');
	}
	$answer = json_decode($text);
	if (!is_object($answer) || !isset($answer->ok))
	{
		throw new Exception('Telegram answered with something we do not understand: ' . mb_substr($text, 0, 200, 'UTF-8'));
	}
	if (!$answer->ok)
	{
		$code = isset($answer->error_code) ? (int)$answer->error_code : 0;
		throw new Exception('Telegram: ' . (isset($answer->description) ? $answer->description : 'error ' . $code), $code);
	}
	return isset($answer->result) ? $answer->result : NULL;
}

// Sends a message to a chat. $html - in the HTML of Telegram (telegram_html()). The pages its links open are
// not shown under it: they are the links that sign the user in.
function telegram_send($chat_id, $html)
{
	return telegram_api('sendMessage', array(
		'chat_id' => $chat_id,
		'text' => $html,
		'parse_mode' => 'HTML',
		'link_preview_options' => array('is_disabled' => true)));
}

// Whether a failure of telegram_send() means the chat is gone for good: the user has blocked the bot, deleted
// the chat, or the account is gone. Then the chat is unlinked - the bot would be refused every time.
function is_telegram_chat_gone($e)
{
	return $e->getCode() == 403 || ($e->getCode() == 400 && stripos($e->getMessage(), 'chat not found') !== false);
}

// The HTML of the site in the HTML of Telegram, which knows a few tags only, and no other entities than &lt;
// &gt; &amp; &quot; - a message with anything else is refused. A quote of a comment (<q>, notification_quote())
// is put in quotation marks; a line break is a new line; the attributes of a link but href are dropped.
function telegram_html($html)
{
	$html = preg_replace('#<br\s*/?>#i', "\n", $html);
	$html = preg_replace('#</?q>#i', '"', $html);
	$html = preg_replace('#</?(p|div|li)(\s[^>]*)?>#i', "\n", $html);
	$html = strip_tags($html, '<b><strong><i><em><u><s><a><code><pre>');
	$html = preg_replace_callback('#<a\s[^>]*?href="([^"]*)"[^>]*>#i', function($m) { return '<a href="' . $m[1] . '">'; }, $html);
	$html = preg_replace('#<(b|strong|i|em|u|s|code|pre)\s[^>]*>#i', '<$1>', $html);
	$html = preg_replace_callback('/&(#?[a-z0-9]+);/i', function($m)
	{
		if (in_array(strtolower($m[1]), array('lt', 'gt', 'amp', 'quot')))
		{
			return $m[0];
		}
		return htmlspecialchars(html_entity_decode($m[0], ENT_QUOTES | ENT_HTML5, 'UTF-8'), ENT_NOQUOTES, 'UTF-8');
	}, $html);
	return trim(preg_replace("/\n{3,}/", "\n\n", $html));
}

// The code of the link that links a Telegram to the account $user_id, made at $time: the account, the time and
// a signature with the token of the bot - nothing is kept for it. Telegram passes on letters, digits, _ and -,
// not more than 64 of them.
function telegram_link_code($user_id, $time = NULL)
{
	if (is_null($time))
	{
		$time = time();
	}
	$data = $user_id . '-' . base_convert($time, 10, 36);
	return $data . '-' . substr(hash_hmac('sha256', 'link-' . $data, TELEGRAM_BOT_TOKEN), 0, 20);
}

// The account of a code of telegram_link_code(), or 0 when it is not one or is too old.
function telegram_link_user($code)
{
	if (!is_telegram_on() || !preg_match('/^(\d+)-([0-9a-z]+)-[0-9a-f]{20}$/', $code, $m))
	{
		return 0;
	}
	$time = (int)base_convert($m[2], 36, 10);
	if ($time < time() - TELEGRAM_LINK_TIME || $time > time() + 60 || !hash_equals(telegram_link_code((int)$m[1], $time), $code))
	{
		return 0;
	}
	return (int)$m[1];
}

// The link of the settings of an account that opens the bot with its code.
function telegram_link_url($user_id)
{
	return 'https://t.me/' . TELEGRAM_BOT_NAME . '?start=' . telegram_link_code($user_id);
}

// What Telegram sends to telegram_bot.php with each update in the header X-Telegram-Bot-Api-Secret-Token: given
// to it by setWebhook (telegram_set_webhook()), so that nobody else can link a chat or unlink it.
function telegram_webhook_secret()
{
	return substr(hash_hmac('sha256', 'webhook', TELEGRAM_BOT_TOKEN), 0, 48);
}

// Tells Telegram where the webhook of the bot is, with its secret, and what the bot can be asked: $commands -
// the language of Telegram ('' for any other, 'ru', 'uk') => command => what it does in that language.
function telegram_set_webhook($url, $commands)
{
	telegram_api('setWebhook', array(
		'url' => $url,
		'secret_token' => telegram_webhook_secret(),
		'allowed_updates' => array('message', 'my_chat_member'),
		'drop_pending_updates' => true));
	foreach ($commands as $lang_code => $list)
	{
		$params = array('commands' => array());
		if ($lang_code != '')
		{
			$params['language_code'] = $lang_code;
		}
		foreach ($list as $command => $description)
		{
			$params['commands'][] = array('command' => $command, 'description' => $description);
		}
		telegram_api('setMyCommands', $params);
	}
}

// The language of the site for the language of a Telegram user: it says which one they use (language_code).
function telegram_lang($language_code)
{
	switch (strtolower(substr((string)$language_code, 0, 2)))
	{
		case 'ru':
		case 'be':
		case 'kk':
			return LANG_RUSSIAN;
		case 'uk':
			return LANG_UKRAINIAN;
	}
	return LANG_ENGLISH;
}

// The language code of Telegram for a language of the site.
function telegram_lang_code($lang)
{
	switch ($lang)
	{
		case LANG_RUSSIAN:
			return 'ru';
		case LANG_UKRAINIAN:
			return 'uk';
	}
	return '';
}

?>