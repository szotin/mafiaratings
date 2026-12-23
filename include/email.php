<?php

require_once __DIR__ . '/utilities.php';
require_once __DIR__ . '/server.php';
require_once __DIR__ . '/message.php';
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/languages.php';

define('EMAIL_OBJ_EVENT', 0);
define('EMAIL_OBJ_GAME', 1);
define('EMAIL_OBJ_PHOTO', 2);
define('EMAIL_OBJ_SIGN_IN', 3);
define('EMAIL_OBJ_TOURNAMENT', 4);
define('EMAIL_OBJ_EVENT_INVITATION', 5);
define('EMAIL_OBJ_DIGEST', 6); // the daily email of the notifications - see include/notification.php
define('EMAIL_OBJ_VIDEO', 7);
define('EMAIL_OBJ_DIGEST_FAILED', 8); // a daily email that could not be sent: no email, only a mark that it failed - see send_notification_digests()
define('EMAIL_OBJ_ACCOUNT_CLAIM', 9); // the link that gives a player the account they asked for - obj_id: account_claims.id, see include/account_claim.php
define('EMAIL_OBJ_NOTIFICATION', 10); // the email of one notification that cannot wait, sent at once - obj_id: notifications.id, see notify_urgent(); its links are those of the daily email
define('EMAIL_OBJ_TELEGRAM', 11); // not an email: the links of a message in Telegram sign the user in as those of the daily email - obj_id: notifications.id of one notification, 0 for several, see send_telegram_notification()

$_unsubs_strings = array(
	LANG_ENGLISH => array(
		'Click <a href="[url]">unsubscribe</a> if you do not want to receive these emails any more.',
		'Goto [url] if you do not want to receive these emails any more.'),
	LANG_RUSSIAN => array(
		'Нажмите <a href="[url]">отписаться</a>, если вы больше не хотите получать таких писем.',
		'Зайдите на страницу [url], если вы больше не хотите получать таких писем.'),
	LANG_UKRAINIAN => array(
		'Натисніть <a href="[url]">відписатися</a>, якщо ви більше не хочете отримувати ці електронні листи.',
		'Зайдіть на сторінку [url], якщо ви більше не хочете отримувати ці електронні листи.')
);



function show_email_tags($event_tags)
{
	echo '<table class="transp" width="100%">';
	echo '<tr><td width="150"><b>'.get_label('Email tags').':</b></td><td align="right"><input type="submit" class="btn norm" name="'.get_label('preview').'" value="'.get_label('Preview email').'"></td></tr>';
	if ($event_tags)
	{
		echo '<tr><td>'.get_label('Accept button').'</td><td><b>[accept]</b>'.get_label('Button text').'<b>[/accept]</b></td></tr>';
		echo '<tr><td>'.get_label('Decline button').'</td><td><b>[decline]</b>'.get_label('Button text').'<b>[/decline]</b></td></tr>';
		echo '<tr><td>'.get_label('Event name').'</td><td><b>[event_name]</b></td></tr>';
		echo '<tr><td>'.get_label('Event id').'</td><td><b>[event_id]</b></td></tr>';
		echo '<tr><td>'.get_label('Event date').'</td><td><b>[event_date]</b></td></tr>';
		echo '<tr><td>'.get_label('Event time').'</td><td><b>[event_time]</b></td></tr>';
		echo '<tr><td>'.get_label('Event address').'</td><td><b>[address]</b></td></tr>';
		echo '<tr><td>'.get_label('Event address URL').'</td><td><b>[address_url]</b></td></tr>';
		echo '<tr><td>'.get_label('Event address id').'</td><td><b>[address_id]</b></td></tr>';
		echo '<tr><td>'.get_label('Event address image').'</td><td><b>[address_image]</b></td></tr>';
		echo '<tr><td>'.get_label('Event notes').'</td><td><b>[notes]</b></td></tr>';
	}
	echo '<tr><td>'.get_label('User name').'</td><td><b>[user_name]</b></td></tr>';
	echo '<tr><td>'.get_label('User id').'</td><td><b>[user_id]</b></td></tr>';
	echo '<tr><td>'.get_label('User email').'</td><td><b>[email]</b></td></tr>';
	echo '<tr><td>'.get_label('Club name').'</td><td><b>[club_name]</b></td></tr>';
	echo '<tr><td>'.get_label('Club id').'</td><td><b>[club_id]</b></td></tr>';
	echo '<tr><td>'.get_label('Email code').'</td><td><b>[code]</b></td></tr>';
	echo '</table>';
}

function send_email($email, $body, $text_body, $subject, $unsubs_url = NULL, $lang = 0)
{
	global $_lang, $_unsubs_strings;

	if ($unsubs_url != NULL)
	{
		if (!is_valid_lang($lang))
		{
			$lang = $_lang;
		}
		
		if (array_key_exists($lang, $_unsubs_strings))
		{
			$unsubs_strings = $_unsubs_strings[$lang];
			if (!is_null($body))
			{
				$body .= "<hr>\r\n<p>" . str_replace('[url]', $unsubs_url, $unsubs_strings[0]) . '</p>';
			}
			if (!is_null($text_body))
			{
				$text_body .= "\r\n\r\n" . str_replace('[url]', $unsubs_url, $unsubs_strings[1]);
			}
		}
	}
	
	if (is_production_server())
	{
		$headers =
			"From: " . PRODUCT_EMAIL . "\r\n" .
			"Reply-To: " . PRODUCT_EMAIL . "\r\n" .
			"Precedence: bulk\r\n" .
			"Return-Path: <" . PRODUCT_EMAIL . ">\r\n" .
			"MIME-Version: 1.0\r\n" .
			"X-Mailer: PHP/" . phpversion() . "\r\n";
			
		if ($unsubs_url != NULL)
		{
			$headers .= "List-Unsubscribe: <" . $unsubs_url . ">\r\n";
			// One-click unsubscribe (RFC 8058): the value is this exact text, the mail program then posts
			// it to the URL above. A URL here, as there was, is not understood, and there was no one click.
			$headers .= "List-Unsubscribe-Post: List-Unsubscribe=One-Click\r\n";
		}

		// Every part goes quoted-printable: it keeps the lines of the email shorter than 76 characters,
		// whatever the HTML is - a line longer than 998 bytes (RFC 5322) is returned by a mail server
		// that keeps to it ("message has lines too long for transport"), and mail() has said true by
		// then: nobody would know. And it says that the text is not ASCII, which it is not: UTF-8 sent
		// as 7bit is a sign of spam as well. The text is still read as it is - =XX only for what is not
		// ASCII, and a soft break at the end of a long line.
		$qp = "Content-Transfer-Encoding: quoted-printable\r\n";
		if ($body == NULL)
		{
			$headers .= "Content-Type: text/plain; charset=UTF-8\r\n" . $qp;
			$body = quoted_printable_encode($text_body);
		}
		else if ($text_body == NULL)
		{
			$headers .= "Content-Type: text/html; charset=UTF-8\r\n" . $qp;
			$body = quoted_printable_encode('<html><body>' . $body . '</body></html>');
		}
		else
		{
			$headers .= "Content-Type: multipart/alternative; boundary=c4d5d00c4725d9ed0b3c8b\r\n";
			$body =
				"--c4d5d00c4725d9ed0b3c8b\r\n" .
				"Content-Type: text/plain; charset=UTF-8\r\n" . $qp . "\r\n" . quoted_printable_encode($text_body) . "\r\n\r\n" .
				"--c4d5d00c4725d9ed0b3c8b\r\n" .
				"Content-Type: text/html; charset=UTF-8\r\n" . $qp . "\r\n" .
				quoted_printable_encode("<html><body>" . $body . "</body></html>") . "\r\n\r\n" .
				"--c4d5d00c4725d9ed0b3c8b--\r\n";
		}
			
		// A header is ASCII: a subject in Russian or Ukrainian goes encoded (RFC 2047), or the mail server
		// shows it garbled, or counts it as a sign of spam. An ASCII one stays as it is.
		// mb_encode_mimeheader() reads the text in mb_internal_encoding(), which is whatever php.ini of
		// the hosting says: it is set to UTF-8 for the call - the subject is UTF-8 - and back after.
		$internal_encoding = mb_internal_encoding();
		mb_internal_encoding('UTF-8');
		$encoded_subject = mb_encode_mimeheader($subject, 'UTF-8', 'B');
		mb_internal_encoding($internal_encoding);
		if (!mail($email, $encoded_subject, $body, $headers))
		{
			throw new Exc(get_label('Failed to send email "[1]" to [0]', $email, $subject));
		}
	}
	else if (!defined('GATE'))
	{
		echo '<center><table class="bordered" border="1" width="100%"><tr><td>' . get_label('Email has been sent to') . ': ' . $email . '</td></tr>';
		if ($body != NULL)
		{
			echo '<tr><td>' . $body . '</td></tr>';
		}
		// if ($text_body != NULL)
		// {
			// echo '<tr><td><pre>' . $text_body . '</pre></td></tr>';
		// }
		echo '</table></center>';
	}
}

function generate_email_code()
{
	return md5(rand_string(10));
}

class EmailCommiter extends DbCommiter
{
	private $email;
	private $body;
	private $text_body;
	private $subject;
	private $unsubs_url;
	private $lang;
	
	public function __construct($email, $body, $text_body, $subject, $unsubs_url, $lang)
	{
		$this->email = $email;
		$this->body = $body;
		$this->text_body = $text_body;
		$this->subject = $subject;
		$this->unsubs_url = $unsubs_url;
		$this->lang = $lang;
	}

	public function commit()
	{
		send_email($this->email, $this->body, $this->text_body, $this->subject, $this->unsubs_url, $this->lang);
	}
}

function send_notification($email, $body, $text_body, $subject, $user_id, $user_lang, $obj, $obj_id, $code)
{
	$email = trim($email);
	if ($email == '')
	{
		return false;
	}

	add_email_code($user_id, $code, $obj, $obj_id, NULL, $email);
	Db::add_commiter(new EmailCommiter($email, email_form($body, $user_id, $code), $text_body, $subject, email_unsubscribe_url($code), $user_lang));
}

// The code of an email to a user: email_request.php lets the links of the email in by it. The time
// of the email is now, unless the caller says when it was made (send_notification_digests()).
// $email - the address it was sent to: the link that confirms a new address (EMAIL_OBJ_SIGN_IN)
// takes the address from here, not from the link, which can be edited.
function add_email_code($user_id, $code, $obj, $obj_id, $send_time = NULL, $email = NULL)
{
	if (is_null($send_time))
	{
		$send_time = time();
	}
	Db::exec(
		get_label('email'),
		'INSERT INTO emails (user_id, code, send_time, obj, obj_id, email) VALUES (?, ?, ?, ?, ?, ?)',
		$user_id, $code, $send_time, $obj, $obj_id, $email);
}

// The body of an email with a code: its buttons go to email_request.php with the code.
function email_form($body, $user_id, $code)
{
	return
		'<form method="get" action="' . get_server_url() . '/email_request.php">' . 
		'<input type="hidden" name="user_id" value="' . $user_id . '">' .
		'<input type="hidden" name="code" value="' . $code . '">' . $body .
		'</form>';
}

function email_unsubscribe_url($code)
{
	return get_server_url() . '/unsubscribe.php?code=' . $code;
}

?>