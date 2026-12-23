<?php

require_once __DIR__ . '/email.php';
require_once __DIR__ . '/url.php';
require_once __DIR__ . '/localization.php';
require_once __DIR__ . '/constants.php';
require_once __DIR__ . '/telegram.php';

// What the site tells a user, shown on notifications.php, counted on the bell in the header, and sent
// once a day in one email (send_notification_digests()) to whoever wants it (USER_FLAG_NOTIFY). It
// takes the place of the emails the site sent for each of these things separately. The emails that
// cannot wait, or that the site cannot be used without - activation, signing in, a new password -
// are still sent on their own.
//
// The text is written when the notification is made, in the language of the user (in_lang()), and
// kept as it is: a comment or a club named in it may change later, the notification says what
// happened then. Its links are relative to the site; the email makes them sign the user in.
define('NOTIFICATION_COMMENT_EVENT', 1); // obj_id - event
define('NOTIFICATION_COMMENT_GAME', 2); // obj_id - game
define('NOTIFICATION_COMMENT_TOURNAMENT', 3); // obj_id - tournament
define('NOTIFICATION_COMMENT_PHOTO', 4); // obj_id - photo
define('NOTIFICATION_COMMENT_VIDEO', 5); // obj_id - video
define('NOTIFICATION_EVENT_MAILING', 6); // obj_id - event_mailings.id; who has got a mailing is in event_mailing_recipients
define('NOTIFICATION_PHOTO_TAG', 7); // obj_id - photo
define('NOTIFICATION_TOURNAMENT_REG_ACCEPTED', 8); // obj_id - tournament
define('NOTIFICATION_TOURNAMENT_NEW_REGS', 9); // obj_id - tournament
define('NOTIFICATION_TOURNAMENT_SERIES', 10); // obj_id - tournament
define('NOTIFICATION_LEAGUE_CLUB', 11); // obj_id - league
define('NOTIFICATION_CLUB_CLOSED', 12); // obj_id - club
define('NOTIFICATION_ADMIN', 13); // obj_id - whatever it is about; for the administrators
define('NOTIFICATION_TOURNAMENT_SEATING', 14); // obj_id - tournament; the background optimizer has found a better seating for it
define('NOTIFICATION_ACCOUNT_CLAIM', 15); // obj_id - account_claims.id; a player has got the account they asked for, the managers of its club and the administrators may cancel it
define('NOTIFICATION_OBJECTION', 16); // obj_id - objections.id of the objection; filed, answered, decided, appealed - see include/objection.php
define('NOTIFICATION_TEST', 17); // obj_id - 0; a user tries their Telegram (api/ops/telegram.php, test)

// How soon the daily email with a notification should go. The hosting lets a few dozen emails go in an
// hour, and a mailing of a big club fills the queue for days: what is urgent goes first, and does not
// wait for the day to pass since the last email either.
define('NOTIFICATION_PRIORITY_LOW', 0); // can wait: comments, photos, news of a club or a league
define('NOTIFICATION_PRIORITY_NORMAL', 1); // invitations, what managers and administrators have to look at
define('NOTIFICATION_PRIORITY_URGENT', 2); // a registration accepted, an event canceled or moved
// What the site tells the administrator who looks after it about itself - a bug report, a game saved with
// consistency issues, a backup ready (notify_admins() with $main_only). These were emails that always
// went, at once, whether the administrator wanted the emails or not. So it goes into the email even with
// the daily email off, and waits neither NOTIFICATION_DIGEST_DELAY nor NOTIFICATION_DIGEST_PERIOD: it
// goes with the next run of send_emails.php, within the hour - see send_notification_digests(). And what
// cannot wait for anybody (notify_urgent()): an appeal against the decline of an objection goes by email at
// once, and as an alert when that email fails.
define('NOTIFICATION_PRIORITY_ALERT', 3);

// The priority of a notification of this type, when the one who makes it does not say.
function notification_priority($type)
{
	switch ($type)
	{
		case NOTIFICATION_COMMENT_EVENT:
		case NOTIFICATION_COMMENT_GAME:
		case NOTIFICATION_COMMENT_TOURNAMENT:
		case NOTIFICATION_COMMENT_PHOTO:
		case NOTIFICATION_COMMENT_VIDEO:
		case NOTIFICATION_PHOTO_TAG:
		case NOTIFICATION_TOURNAMENT_SERIES:
		case NOTIFICATION_CLUB_CLOSED:
			return NOTIFICATION_PRIORITY_LOW;
		case NOTIFICATION_TOURNAMENT_REG_ACCEPTED:
		case NOTIFICATION_ACCOUNT_CLAIM: // somebody has got an account, and may not be the one whose it is
			return NOTIFICATION_PRIORITY_URGENT;
	}
	return NOTIFICATION_PRIORITY_NORMAL;
}

// A notification goes into the email when it has waited this long unread: the comments of one
// conversation come together, and whoever is on the site reads them there first.
define('NOTIFICATION_DIGEST_DELAY', 3600);
// And the email goes out not more often than this - once a day, a little less, so that the hour of
// the cron that sends it does not walk forward day by day.
define('NOTIFICATION_DIGEST_PERIOD', 82800); // 23 hours
// How many notifications the email lists; the rest it only counts.
define('NOTIFICATION_DIGEST_SIZE', 20);

// After this many emails in a row that could not be sent after one that went, a run sends no more: one
// address may be wrong, but several are likely the hosting that does not let more go now - see
// _digest_failures().
define('NOTIFICATION_DIGEST_MAX_FAILURES', 3);

// Calls $make() with the labels and the language of $lang in place of those of the page, and returns
// what it returns. The text of a notification is written in the language of the one who gets it,
// whoever makes it. Inside, get_label() is called as usual, so that build_labels finds the labels.
function in_lang($lang, $make)
{
	global $labelMenu, $_lang;
	static $menus = array();

	if (!is_valid_lang($lang))
	{
		return $make();
	}
	if (!isset($menus[$lang]))
	{
		$menus[$lang] = _load_lang_labels(get_lang_code($lang));
	}

	$page_menu = isset($labelMenu) ? $labelMenu : NULL;
	$page_lang = $_lang;
	$labelMenu = $menus[$lang];
	$_lang = $lang;
	try
	{
		return $make();
	}
	finally
	{
		$labelMenu = $page_menu;
		$_lang = $page_lang;
	}
}

// Only a user with an email gets notifications: without one they cannot sign in to read them, and when
// the address comes, months later, the first daily email must not bring all that has piled up by then.
// $priority - NOTIFICATION_PRIORITY_*; NULL - by the type (notification_priority()).
//
// One made while the user has the daily email off is not for the email (email_time 0) from the start:
// when they turn it on again, the email tells what happens from then on, not about the invitations of
// the last year - those stay on the site. And what was waiting for the email when they turned it off
// is not touched: who unsubscribed by mistake and subscribed back at once loses nothing - not the email
// that their application has been accepted. An alert (NOTIFICATION_PRIORITY_ALERT) is for the email
// either way.
//
// Telegram is the same (telegram_time): a notification is for it when the user has a chat linked and the
// notifications there on (USER_FLAG_TELEGRAM) when it is made. An urgent one (NOTIFICATION_PRIORITY_URGENT and
// above) goes there as soon as what made it is committed (TelegramNotificationCommiter); the others go once an
// hour, together, with send_emails.php (send_telegram_digests()). Telegram does not stop the email, nor the email
// Telegram: the user has asked for both.
//
// Returns how many notifications it made: 1, or 0 - the user has no email, or is not there.
function notify($user_id, $type, $obj_id, $text, $url, $priority = NULL)
{
	if (is_null($priority))
	{
		$priority = notification_priority($type);
	}
	Db::exec(get_label('notification'),
		'INSERT INTO notifications (user_id, time, type, obj_id, text, url, priority, email_time, telegram_time)' .
		' SELECT id, UNIX_TIMESTAMP(), ?, ?, ?, ?, ?, IF((flags & ' . USER_FLAG_NOTIFY . ') <> 0 OR ? >= ' . NOTIFICATION_PRIORITY_ALERT . ', NULL, 0),' .
		' IF((flags & ' . USER_FLAG_TELEGRAM . ') <> 0 AND telegram_id IS NOT NULL, NULL, 0) FROM users WHERE id = ? AND email <> \'\'',
		$type, $obj_id, $text, $url, (int)$priority, (int)$priority, $user_id);
	$count = Db::affected_rows();
	if ($count > 0 && $priority >= NOTIFICATION_PRIORITY_URGENT && is_telegram_on())
	{
		// LAST_INSERT_ID() stays the one of the notification: notify_urgent() reads it after this too.
		$query = new DbQuery('SELECT id FROM notifications WHERE id = LAST_INSERT_ID() AND telegram_time IS NULL');
		if ($row = $query->next())
		{
			Db::add_commiter(new TelegramNotificationCommiter((int)$row[0]));
		}
	}
	return $count;
}

// A notification that cannot wait for the daily email, nor for the hour of send_emails.php: an appeal against
// the decline of an objection waits for the referees while the tournament goes on. It is made as an alert
// (NOTIFICATION_PRIORITY_ALERT), so it is for the email whether the user wants the daily email or not, and
// the email with it alone is sent as soon as what made it is committed (UrgentNotificationCommiter). If that
// email fails - the hosting may refuse it -, send_emails.php sends it within the hour, as any alert.
// $subject - of that email, in the language of the user, as the text. Returns what notify() does.
function notify_urgent($user_id, $type, $obj_id, $text, $url, $subject)
{
	if (notify($user_id, $type, $obj_id, $text, $url, NOTIFICATION_PRIORITY_ALERT) <= 0)
	{
		return 0;
	}
	list ($notification_id) = Db::record(get_label('notification'), 'SELECT LAST_INSERT_ID()');
	Db::add_commiter(new UrgentNotificationCommiter((int)$notification_id, $subject));
	return 1;
}

// Sends the email of an urgent notification once it is committed - see notify_urgent(). Not when it is
// rolled back: the notification is not there.
class UrgentNotificationCommiter extends DbCommiter
{
	private $notification_id;
	private $subject;

	public function __construct($notification_id, $subject)
	{
		$this->notification_id = $notification_id;
		$this->subject = $subject;
	}

	public function commit()
	{
		send_urgent_notification($this->notification_id, $this->subject);
	}
}

// The email of one notification, now: the notification with its link, which signs the user in as the links of
// the daily email do (email_request.php, EMAIL_OBJ_NOTIFICATION). It is marked emailed when the email has
// gone, and the daily email does not tell it again; one that is read already, or emailed, is not sent.
//
// Called after the commit, from Db::commit() itself: so it begins no transaction - a commit inside would run
// the commiters again -, and throws nothing - what made the notification is done, and must not be told it
// failed. A failure is logged, and the notification waits for send_emails.php. Returns whether it went.
function send_urgent_notification($notification_id, $subject)
{
	try
	{
		$query = new DbQuery(
			'SELECT n.user_id, n.text, u.name_id, u.email, u.def_lang FROM notifications n JOIN users u ON u.id = n.user_id' .
			' WHERE n.id = ? AND n.is_read = 0 AND n.email_time IS NULL', $notification_id);
		if (!($row = $query->next()))
		{
			return false;
		}
		list($user_id, $text, $user_name_id, $user_email, $user_lang) = $row;
		$user_email = trim($user_email);
		if (!is_email($user_email))
		{
			return false;
		}
		$user_name = html_entity_decode(notification_name_of($user_name_id, $user_lang), ENT_QUOTES, 'UTF-8');

		$code = generate_email_code();
		$base = get_server_url() . '/email_request.php?user_id=' . $user_id . '&code=' . $code;
		list($body, $text_body) = in_lang($user_lang, function() use ($user_name, $text, $base, $notification_id)
		{
			$link = $base . '&n=' . $notification_id;
			$body =
				'<p>' . get_label('Hi [0],', htmlspecialchars($user_name, ENT_QUOTES, 'UTF-8')) . "</p>\r\n" .
				'<p>' . _digest_links($text, $base, $notification_id) . "</p>\r\n" .
				'<p><a href="' . htmlspecialchars($link, ENT_QUOTES, 'UTF-8') . '">' . get_label('Open') . "</a></p>\r\n";
			$text_body =
				get_label('Hi [0],', $user_name) . "\r\n\r\n" .
				_digest_text($text, $base, $notification_id) . "\r\n\r\n" .
				get_label('Open') . ': ' . $link . "\r\n";
			return array($body, $text_body);
		});

		// The code first: the link of the email works as soon as it arrives.
		add_email_code($user_id, $code, EMAIL_OBJ_NOTIFICATION, $notification_id);
		send_email($user_email, email_form($body, $user_id, $code), $text_body, $subject, email_unsubscribe_url($code), $user_lang);
		Db::exec(get_label('notification'), 'UPDATE notifications SET email_time = ? WHERE id = ?', time(), $notification_id);
		return true;
	}
	catch (Throwable $e)
	{
		Exc::log($e, true);
		return false;
	}
}

// A name of the table names in the language given - or in another one when it has none in it: a name
// missing in one language must not stop send_emails.php, which makes the notifications of everybody
// in one run. Nor is it empty when the language is no language at all - a user whose def_lang is 0: then
// it is the English one, as the most read.
function notification_name_of($name_id, $lang)
{
	$query = new DbQuery('SELECT name FROM names WHERE id = ? ORDER BY (langs & ?) <> 0 DESC, (langs & ' . LANG_ENGLISH . ') <> 0 DESC, langs DESC LIMIT 1', $name_id, $lang);
	if ($row = $query->next())
	{
		return $row[0];
	}
	return '';
}

// A name in the text of a notification. Names may come escaped already or not; neither is escaped twice.
function notification_name($name)
{
	return '<b>' . htmlspecialchars($name, ENT_QUOTES, 'UTF-8', false) . '</b>';
}

// A comment in the text of a notification: without its markup, and not too long to read in a list.
function notification_quote($message)
{
	$text = html_entity_decode(strip_tags(str_replace(array('<br>', '<br/>', '<br />'), ' ', $message)), ENT_QUOTES, 'UTF-8');
	$text = trim(preg_replace('/\s+/u', ' ', $text));
	if (mb_strlen($text, 'UTF-8') > 300)
	{
		$text = rtrim(mb_substr($text, 0, 297, 'UTF-8')) . '...';
	}
	return '<q>' . htmlspecialchars($text, ENT_QUOTES, 'UTF-8') . '</q>';
}

// Tells the administrators. $make() returns the text and is called in the language of each of them.
// Whoever did it is not told about it, administrator or not - unless $even_me: what the site tells about
// itself, not about what somebody did - a game saved with consistency issues, a backup ready - is for the
// administrator whoever made it happen, them too. $main_only - only the administrator who looks after the
// site (MAIN_ADMIN_ID): a bug report, a broken game, a backup - an alert, which goes by email within the
// hour, wanted or not (NOTIFICATION_PRIORITY_ALERT). Returns how many were told: an administrator without
// an email is not (notify()).
function notify_admins($obj_id, $url, $make, $main_only = false, $even_me = false)
{
	global $_profile;

	$me = ($even_me || is_null($_profile)) ? 0 : $_profile->user_id;
	if ($main_only)
	{
		$query = new DbQuery('SELECT id, def_lang FROM users WHERE id = ' . MAIN_ADMIN_ID . ' AND id <> ?', $me);
	}
	else
	{
		$query = new DbQuery('SELECT id, def_lang FROM users WHERE (flags & ' . USER_PERM_ADMIN . ') <> 0 AND id <> ?', $me);
	}
	$count = 0;
	while ($row = $query->next())
	{
		list($admin_id, $admin_lang) = $row;
		$count += notify($admin_id, NOTIFICATION_ADMIN, $obj_id, in_lang($admin_lang, $make), $url, $main_only ? NOTIFICATION_PRIORITY_ALERT : NULL);
	}
	return $count;
}

// What is waiting for the email of a user is not for the email any more (email_time 0); it stays on the
// site. For the notifications of an account merged into another one when either of them has the daily email
// off: they must not go into the email of the account they come to. Not when the email is turned on - notify()
// makes the notifications of a user without it not for the email from the start.
function notifications_not_for_email($user_id)
{
	Db::exec(get_label('notification'), 'UPDATE notifications SET email_time = 0 WHERE user_id = ? AND email_time IS NULL', $user_id);
}

function unread_notifications_count($user_id)
{
	list($count) = Db::record(get_label('notification'), 'SELECT COUNT(*) FROM notifications WHERE user_id = ? AND is_read = 0', $user_id);
	return (int)$count;
}

// Whether a page given to email_request.php to go to is a page of the site: a link of a notification
// is relative, and nothing else is let through.
function is_notification_url($url)
{
	// to[]=x comes as an array. \z, not $: $ lets a newline at the end through, and header() then
	// refuses the redirect.
	return is_string($url) && preg_match('#^[\w\-]+(/[\w\-]+)*\.php(\?[^\s"<>]*)?\z#', $url) == 1;
}

// The links of a notification in the email: each of them signs the user in (email_request.php, with
// the code of this email), marks the notification read and goes where the link goes.
function _digest_links($html, $base, $notification_id)
{
	return preg_replace_callback('/href="([^"]*)"/', function($m) use ($base, $notification_id)
	{
		$href = html_entity_decode($m[1], ENT_QUOTES, 'UTF-8');
		if (!is_notification_url($href))
		{
			return $m[0];
		}
		return 'href="' . htmlspecialchars($base . '&n=' . $notification_id . '&to=' . urlencode($href), ENT_QUOTES, 'UTF-8') . '"';
	}, $html);
}

// A link of the site with bck=1: the page it opens has a way back to the notifications.
function notification_back_url($url)
{
	return $url . (strpos($url, '?') === false ? '?' : '&') . 'bck=1';
}

// The links of the site in the text of a notification, given bck=1 - see notification_back_url().
function notification_back_links($html)
{
	return preg_replace_callback('/href="([^"]*)"/', function($m)
	{
		$href = html_entity_decode($m[1], ENT_QUOTES, 'UTF-8');
		if (!is_notification_url($href))
		{
			return $m[0];
		}
		return 'href="' . htmlspecialchars(notification_back_url($href), ENT_QUOTES, 'UTF-8') . '"';
	}, $html);
}

// The text of a notification for the plain-text part of the email: the address of a link goes after
// its words - "I am coming (https://...)" - or there is nothing to click.
function _digest_text($html, $base, $notification_id)
{
	$html = preg_replace_callback('#<a\s[^>]*href="([^"]*)"[^>]*>(.*?)</a>#s', function($m) use ($base, $notification_id)
	{
		$href = html_entity_decode($m[1], ENT_QUOTES, 'UTF-8');
		if (!is_notification_url($href))
		{
			return $m[2];
		}
		return $m[2] . ' (' . htmlspecialchars($base . '&n=' . $notification_id . '&to=' . urlencode($href), ENT_QUOTES, 'UTF-8') . ')';
	}, $html);
	return html_entity_decode(strip_tags($html), ENT_QUOTES, 'UTF-8');
}

// The daily email: to everyone who wants it and has notifications they have not read, that have
// waited NOTIFICATION_DIGEST_DELAY and have not been in an email yet - if they had no email in
// NOTIFICATION_DIGEST_PERIOD. Called from send_emails.php every hour, outside of a transaction: each
// email is sent here and not when a transaction commits, and its notifications are marked as
// emailed only once it has gone.
//
// The last daily email is looked for in emails, not in the notifications: a user may have deleted
// those. Its code is written there before it is sent, so an address that fails is tried again only
// after NOTIFICATION_DIGEST_PERIOD, and does not stand in front of the others every hour. Returns how
// many were sent; not more than $max.
//
// Who waits longest goes first - but by the priority before that: after a mailing of a big club the
// queue is days long, and an accepted registration or a canceled event must not wait at its end. An
// urgent notification does not wait for NOTIFICATION_DIGEST_PERIOD either: the email with it goes in
// an hour, even if another one went today - before it was old enough to be in it. Then it tells about
// all that has waited long enough and has not been emailed yet. An email tried when it was old enough to
// be in it stops it as any other: one that could not be sent is not
// tried every hour - unless it is the hosting that would not send it, then it is tried again in an hour
// (_digest_failures()).
//
// $max is of the emails tried, sent or not: the hosting counts them. The users are read with some to
// spare - those with an address that is not one (below) are not tried, and do not take the place of
// those who can have theirs.
//
// An alert (NOTIFICATION_PRIORITY_ALERT) waits for nothing: not NOTIFICATION_DIGEST_DELAY, not the email
// of today - only an email sent after it was made, which it was in, stops it. Nor for the daily email to
// be on: with it off, the email has the alerts in it and nothing else.
//
// $on_error - if given, is told about every failure as well, by a line of text: send_emails.php writes
// it to its log. Without it a failure is only in the log of the site (Exc::log()).
function send_notification_digests($max, $on_error = NULL)
{
	if ($max <= 0)
	{
		return 0;
	}

	$now = time();
	$alert = 'n.priority >= ' . NOTIFICATION_PRIORITY_ALERT;
	$query = new DbQuery(
		'SELECT n.user_id FROM notifications n' .
		' JOIN users u ON u.id = n.user_id' .
		' WHERE n.is_read = 0 AND n.email_time IS NULL AND (n.time <= ? OR ' . $alert . ')' .
		' AND ((u.flags & ' . USER_FLAG_NOTIFY . ') <> 0 OR ' . $alert . ') AND u.email <> \'\'' .
		' AND NOT EXISTS (SELECT e.user_id FROM emails e WHERE e.user_id = n.user_id AND e.obj = ' . EMAIL_OBJ_DIGEST .
			' AND e.send_time > GREATEST(?, IF(' . $alert . ', n.time - 1, IF(n.priority >= ' . NOTIFICATION_PRIORITY_URGENT . ', n.time + ' . (NOTIFICATION_DIGEST_DELAY - 1) . ', 0))))' .
		' GROUP BY n.user_id' .
		' ORDER BY MAX(n.priority) DESC, MIN(n.time)' .
		' LIMIT ' . ((int)$max * 2),
		$now - NOTIFICATION_DIGEST_DELAY, $now - NOTIFICATION_DIGEST_PERIOD);
	$user_ids = array();
	while ($row = $query->next())
	{
		$user_ids[] = (int)$row[0];
	}

	$count = 0;
	$tried = 0;
	$streak = array(); // the emails that failed since the last one that went: user id => code
	foreach ($user_ids as $user_id)
	{
		if ($tried >= $max)
		{
			break;
		}
		// What goes before the email: one that fails is logged, and the others get theirs.
		try
		{
			list($user_name_id, $user_email, $user_lang, $user_flags) = Db::record(get_label('user'), 'SELECT name_id, email, def_lang, flags FROM users WHERE id = ?', $user_id);
			$user_email = trim($user_email);
			// An address that is not one - stored before the addresses were checked as they are now:
			// "a,b@c.com", a broken letter - is not tried. mail() would refuse it or send it somewhere
			// else, every day; and failing after an email that went, a few of them would stop the run
			// (below) for all who come after them. Their notifications stay on the site and are not
			// for the email, as those of a user without an address. A new address is checked, and
			// the notifications after it go by email again.
			if (!is_email($user_email))
			{
				notifications_not_for_email($user_id);
				continue;
			}
			// A name may be in the database escaped or not: plain for the text, escaped once for the HTML.
			$user_name = html_entity_decode(notification_name_of($user_name_id, $user_lang), ENT_QUOTES, 'UTF-8');

			$notifications = array();
			$ids = array();
			// Only those that have waited NOTIFICATION_DIGEST_DELAY, as the user was chosen by: one made a
			// minute ago, in a conversation the user is reading on the site, does not go to their mailbox
			// too. It waits for the next email, and does not go if they read it before.
			//
			// The time of the email is taken before its notifications are read, and it is the time it
			// is written with (add_email_code()). An urgent notification is stopped by an email that it
			// was old enough to be in: send_time - NOTIFICATION_DIGEST_DELAY >= n.time, the condition
			// above. One too new for this email - or made after they were read - is not in it, and
			// this email does not stop it: it goes in an hour, when it is old enough.
			$send_time = time();
			// The alerts are in it at once; and only they, when the user has the daily email off - what
			// was waiting for the email when they turned it off is not sent along with them.
			$alerts_only = (($user_flags & USER_FLAG_NOTIFY) == 0) ? ' AND priority >= ' . NOTIFICATION_PRIORITY_ALERT : '';
			// The newest first, but the alerts and the urgent ones before them: the email lists only some.
			$query = new DbQuery(
				'SELECT id, text, url FROM notifications WHERE user_id = ? AND is_read = 0 AND email_time IS NULL' .
				' AND (time <= ? OR priority >= ' . NOTIFICATION_PRIORITY_ALERT . ')' . $alerts_only .
				' ORDER BY priority >= ' . NOTIFICATION_PRIORITY_ALERT . ' DESC, priority >= ' . NOTIFICATION_PRIORITY_URGENT . ' DESC, id DESC',
				$user_id, $send_time - NOTIFICATION_DIGEST_DELAY);
			while ($row = $query->next())
			{
				$ids[] = (int)$row[0];
				if (count($notifications) < NOTIFICATION_DIGEST_SIZE)
				{
					$notifications[] = $row;
				}
			}
			if (count($ids) == 0)
			{
				continue;
			}

			$code = generate_email_code();
			$base = get_server_url() . '/email_request.php?user_id=' . $user_id . '&code=' . $code;
			list($subj, $body, $text_body) = in_lang($user_lang, function() use ($user_name, $notifications, $ids, $base)
			{
				$subj = get_label('New notifications on [0]: [1]', PRODUCT_NAME, count($ids));
				$body = '<p>' . get_label('Hi [0],', htmlspecialchars($user_name, ENT_QUOTES, 'UTF-8')) . "</p>\r\n";
				$body .= '<p>' . get_label('This is what happened on [0] while you were away:', PRODUCT_NAME) . "</p>\r\n<ul>\r\n";
				$text_body = get_label('Hi [0],', $user_name) . "\r\n\r\n" . get_label('This is what happened on [0] while you were away:', PRODUCT_NAME) . "\r\n\r\n";
				foreach ($notifications as $n)
				{
					list($id, $text, $url) = $n;
					$link = $base . '&n=' . $id;
					$body .= '<li style="margin-bottom:8px">' . _digest_links($text, $base, $id) . "\r\n" . '<a href="' . htmlspecialchars($link, ENT_QUOTES, 'UTF-8') . '">' . get_label('Open') . "</a></li>\r\n";
					$text_body .= '- ' . _digest_text($text, $base, $id) . "\r\n  " . $link . "\r\n";
				}
				$body .= "</ul>\r\n";
				$more = count($ids) - count($notifications);
				if ($more > 0)
				{
					$body .= '<p>' . get_label('And [0] more.', $more) . "</p>\r\n";
					$text_body .= "\r\n" . get_label('And [0] more.', $more) . "\r\n";
				}
				$all = $base . '&to=notifications.php';
				$body .= '<p><a href="' . htmlspecialchars($all, ENT_QUOTES, 'UTF-8') . '">' . get_label('All notifications') . "</a></p>\r\n";
				$text_body .= "\r\n" . get_label('All notifications') . ': ' . $all . "\r\n";
				return array($subj, $body, $text_body);
			});

			// The code first: the links of the email work as soon as it arrives. A code of an email
			// that has not gone opens nothing to anybody, nobody has it.
			Db::begin();
			add_email_code($user_id, $code, EMAIL_OBJ_DIGEST, 0, $send_time);
			Db::commit();
		}
		catch (Throwable $e)
		{
			Db::rollback();
			_digest_error($e, $on_error, 'Daily email to user ' . $user_id);
			continue;
		}
		++$tried;
		try
		{
			send_email($user_email, email_form($body, $user_id, $code), $text_body, $subj, email_unsubscribe_url($code), $user_lang);
		}
		catch (Throwable $e)
		{
			_digest_error($e, $on_error, 'Daily email to user ' . $user_id . ' not sent');
			// Its code is written already, and stops the next email for NOTIFICATION_DIGEST_PERIOD, as if it
			// had gone. What becomes of it is told when the failures in a row end - see _digest_failures().
			//
			// Several in a row after an email that went stop the run: the hosting sends no more now. Before
			// any went, the run goes on to the next one: addresses that never take an email are the oldest
			// in the queue - their notifications are never emailed - and come first in it; stopped by them,
			// a run sent nothing to anybody behind them. Once an email goes after them, they are known for
			// addresses and wait a day (below).
			$streak[$user_id] = $code;
			if ($count > 0 && count($streak) >= NOTIFICATION_DIGEST_MAX_FAILURES)
			{
				break;
			}
			continue;
		}
		// An email has gone after them: the hosting sends, and those that failed before it are the
		// addresses. They keep their codes and wait a day - they are not tried every hour.
		$streak = array();
		++$count;
		_mark_emailed($user_id, $ids, $now, $on_error);
	}
	if (count($streak) > 0)
	{
		_digest_failures($streak, $now, $on_error);
	}
	return $count;
}

// The emails that failed at the end of a run - the run stopped by them, or there was nobody after them:
// is it the hosting that will not send more now, or are they addresses that take no email? $streak -
// user id => the code of the email that failed. Their codes are written already and stop their next
// email for NOTIFICATION_DIGEST_PERIOD, as if it had gone.
//
// The first failure is given the benefit of the doubt - a limit of the hosting met at the 24th email of 25
// leaves one or two, whether an email went before them in this run or not. The email is tried again in an
// hour - with the urgent notifications they have - not in a day: its code stays only as a mark that it
// failed (EMAIL_OBJ_DIGEST_FAILED), not an email that stops the next one.
//
// One that failed in an earlier run too, and has not had an email since (_mark_emailed() takes the mark
// away), is the address: it keeps its code and waits a day, even after an email that went in this run -
// otherwise it would come first again every hour, and three of them would stop every run (the break in
// send_notification_digests()) for all who come after them. Its mark is renewed and is looked for over
// two days, not one: when the day is over and it fails again, it waits another day at once, rather than
// costing two runs a day. If the hosting sends nothing for hours, from the second hour on those of each run
// lose a day.
//
// If this fails, it is logged: these users wait a day.
function _digest_failures($streak, $now, $on_error = NULL)
{
	try
	{
		Db::begin();
		foreach ($streak as $user_id => $code)
		{
			$query = new DbQuery(
				'SELECT 1 FROM emails WHERE user_id = ? AND obj = ' . EMAIL_OBJ_DIGEST_FAILED . ' AND send_time > ? LIMIT 1',
				$user_id, $now - 2 * NOTIFICATION_DIGEST_PERIOD);
			if ($query->next())
			{
				Db::exec(get_label('email'), 'UPDATE emails SET send_time = ? WHERE user_id = ? AND obj = ' . EMAIL_OBJ_DIGEST_FAILED, $now, $user_id);
			}
			else
			{
				Db::exec(get_label('email'), 'UPDATE emails SET obj = ' . EMAIL_OBJ_DIGEST_FAILED . ' WHERE code = ? AND obj = ' . EMAIL_OBJ_DIGEST, $code);
			}
		}
		Db::commit();
	}
	catch (Throwable $e)
	{
		Db::rollback();
		_digest_error($e, $on_error, 'Failed daily emails of users ' . implode(', ', array_keys($streak)));
	}
}

// The notifications of an email that has gone are marked as emailed. If that fails - a deadlock, a
// lock that waited too long - the email is out already: it is tried again, not given up because of
// one error; otherwise the same notifications would go to the user again in a day. Given up at last,
// it is logged, and the run goes on with the others: an exception out of here would leave all of them
// without their emails.
//
// On the same connection, not a new one: the lock that keeps two runs of send_emails.php apart is of
// the connection, and a new one would let another run send these emails again. When the connection
// itself is lost, the lock is gone with it - and so is everything else: the others fail before their
// emails, at their codes, and get nothing this run, rather than one twice.
//
// A mark that an earlier email to the user failed goes too: it has an email now, and its address is not
// one that fails run after run (_digest_failures()).
function _mark_emailed($user_id, $ids, $now, $on_error = NULL)
{
	$attempts = 3;
	for ($attempt = 1; $attempt <= $attempts; ++$attempt)
	{
		try
		{
			Db::begin();
			Db::exec(get_label('notification'), 'UPDATE notifications SET email_time = ? WHERE id IN (' . implode(',', $ids) . ')', $now);
			Db::exec(get_label('email'), 'DELETE FROM emails WHERE user_id = ? AND obj = ' . EMAIL_OBJ_DIGEST_FAILED, $user_id);
			Db::commit();
			return true;
		}
		catch (Throwable $e)
		{
			Db::rollback();
			if ($attempt >= $attempts)
			{
				_digest_error($e, $on_error, 'Notifications of the daily email to user ' . $user_id . ' not marked as emailed');
				return false;
			}
		}
	}
	return false;
}

// A failure of the daily emails: in the log of the site, and told to the caller if it asked
// (send_notification_digests()).
function _digest_error($e, $on_error, $what)
{
	Exc::log($e, true);
	if (!is_null($on_error))
	{
		$on_error($what . ': ' . $e->getMessage());
	}
}

//-------------------------------------------------------------------------------------------------------
// Telegram - see include/telegram.php
//-------------------------------------------------------------------------------------------------------

// How many urgent notifications one request sends to Telegram at once (TelegramNotificationCommiter). Each is a
// call to Telegram that the request waits for; what is made for many users at a time - a mailing of a big club -
// would keep it for minutes. The rest go with the next run of send_emails.php, within the hour.
define('TELEGRAM_URGENT_PER_REQUEST', 20);
// How many messages one run of send_emails.php sends to Telegram (send_telegram_digests()).
define('TELEGRAM_DIGESTS_PER_RUN', 1000);
// How many notifications a message of send_telegram_digests() lists; the rest it only counts.
define('TELEGRAM_DIGEST_SIZE', 10);

// Sends an urgent notification to Telegram once what made it is committed - see notify(). Not when it is
// rolled back: the notification is not there.
class TelegramNotificationCommiter extends DbCommiter
{
	private $notification_id;

	public function __construct($notification_id)
	{
		$this->notification_id = $notification_id;
	}

	public function commit()
	{
		send_telegram_notification($this->notification_id);
	}
}

// The links of a message in Telegram sign the user in as those of the daily email (email_request.php with a
// code of EMAIL_OBJ_TELEGRAM): it is opened on a phone, often in the browser of Telegram, where nobody is
// signed in. This is the beginning of them.
function _telegram_base($user_id, $code)
{
	return get_server_url() . '/email_request.php?user_id=' . $user_id . '&code=' . $code;
}

// The chat with the bot is gone - blocked, deleted: no account has it any more, and what was waiting to go
// there does not wait.
function telegram_chat_gone($chat_id)
{
	$query = new DbQuery('SELECT id FROM users WHERE telegram_id = ?', $chat_id);
	$user_ids = array();
	while ($row = $query->next())
	{
		$user_ids[] = (int)$row[0];
	}
	if (count($user_ids) > 0)
	{
		Db::exec(get_label('user'), 'UPDATE users SET telegram_id = NULL, telegram_name = NULL WHERE telegram_id = ?', $chat_id);
		Db::exec(get_label('notification'), 'UPDATE notifications SET telegram_time = 0 WHERE telegram_time IS NULL AND user_id IN (' . implode(',', $user_ids) . ')');
	}
}

// What is waiting to go to Telegram for a user is not for it any more: they have turned it off, or unlinked the
// chat. When they turn it on again, it tells what happens from then on.
function notifications_not_for_telegram($user_id)
{
	Db::exec(get_label('notification'), 'UPDATE notifications SET telegram_time = 0 WHERE user_id = ? AND telegram_time IS NULL', $user_id);
}

// One notification to Telegram, now: its text, and a link that opens it. Called after the commit, from
// Db::commit() itself, as send_urgent_notification(): it begins no transaction and throws nothing - a failure
// is logged, and the notification waits for send_emails.php. Returns whether it went.
function send_telegram_notification($notification_id)
{
	static $sent = 0;
	if ($sent >= TELEGRAM_URGENT_PER_REQUEST || !is_telegram_on())
	{
		return false;
	}
	try
	{
		$query = new DbQuery(
			'SELECT n.user_id, n.text, u.telegram_id, u.def_lang FROM notifications n JOIN users u ON u.id = n.user_id' .
			' WHERE n.id = ? AND n.is_read = 0 AND n.telegram_time IS NULL AND (u.flags & ' . USER_FLAG_TELEGRAM . ') <> 0 AND u.telegram_id IS NOT NULL',
			$notification_id);
		if (!($row = $query->next()))
		{
			return false;
		}
		list($user_id, $text, $chat_id, $user_lang) = $row;
		++$sent;

		$code = generate_email_code();
		$base = _telegram_base($user_id, $code);
		$html = in_lang($user_lang, function() use ($text, $base, $notification_id)
		{
			return
				'<b>' . htmlspecialchars(PRODUCT_NAME, ENT_QUOTES, 'UTF-8') . "</b>\n" .
				telegram_html(_digest_links($text, $base, $notification_id)) . "\n\n" .
				'<a href="' . htmlspecialchars($base . '&n=' . $notification_id, ENT_QUOTES, 'UTF-8') . '">' . get_label('Open') . '</a>';
		});

		// The code first: the link works as soon as the message arrives.
		add_email_code($user_id, $code, EMAIL_OBJ_TELEGRAM, $notification_id);
		try
		{
			telegram_send($chat_id, $html);
		}
		catch (Throwable $e)
		{
			if (is_telegram_chat_gone($e))
			{
				telegram_chat_gone($chat_id);
				return false;
			}
			throw $e;
		}
		Db::exec(get_label('notification'), 'UPDATE notifications SET telegram_time = ? WHERE id = ?', time(), $notification_id);
		return true;
	}
	catch (Throwable $e)
	{
		Exc::log($e, true);
		return false;
	}
}

// The notifications that wait for Telegram, one message for each user with all of theirs: called from
// send_emails.php every hour, outside of a transaction. What is urgent has gone already, unless it could not
// (TELEGRAM_URGENT_PER_REQUEST, Telegram not answering): it goes now, first. One made in the last minute waits
// for the next run - its request may be sending it at this very moment. Returns how many messages went; not
// more than $max. $on_error - as for send_notification_digests().
function send_telegram_digests($max, $on_error = NULL)
{
	if ($max <= 0 || !is_telegram_on())
	{
		return 0;
	}

	$now = time();
	$query = new DbQuery(
		'SELECT n.user_id FROM notifications n JOIN users u ON u.id = n.user_id' .
		' WHERE n.is_read = 0 AND n.telegram_time IS NULL AND n.time <= ? AND (u.flags & ' . USER_FLAG_TELEGRAM . ') <> 0 AND u.telegram_id IS NOT NULL' .
		' GROUP BY n.user_id ORDER BY MAX(n.priority) DESC, MIN(n.time) LIMIT ' . (int)$max,
		$now - 60);
	$user_ids = array();
	while ($row = $query->next())
	{
		$user_ids[] = (int)$row[0];
	}

	$count = 0;
	foreach ($user_ids as $user_id)
	{
		if ($count > 0)
		{
			usleep(TELEGRAM_SEND_PAUSE);
		}
		$chat_id = NULL;
		try
		{
			list($chat_id, $user_lang) = Db::record(get_label('user'), 'SELECT telegram_id, def_lang FROM users WHERE id = ?', $user_id);
			if (is_null($chat_id))
			{
				continue;
			}

			$notifications = array();
			$ids = array();
			$query = new DbQuery(
				'SELECT id, text FROM notifications WHERE user_id = ? AND is_read = 0 AND telegram_time IS NULL AND time <= ?' .
				' ORDER BY priority >= ' . NOTIFICATION_PRIORITY_URGENT . ' DESC, id DESC',
				$user_id, $now - 60);
			while ($row = $query->next())
			{
				$ids[] = (int)$row[0];
				if (count($notifications) < TELEGRAM_DIGEST_SIZE)
				{
					$notifications[] = $row;
				}
			}
			if (count($ids) == 0)
			{
				continue;
			}

			$code = generate_email_code();
			$base = _telegram_base($user_id, $code);
			$html = in_lang($user_lang, function() use ($notifications, $ids, $base)
			{
				$html = '<b>' . htmlspecialchars(get_label('New on [0]:', PRODUCT_NAME), ENT_QUOTES, 'UTF-8') . '</b>';
				$listed = 0;
				foreach ($notifications as $n)
				{
					list($id, $text) = $n;
					$item = "\n\n• " . telegram_html(_digest_links($text, $base, $id)) .
						' - <a href="' . htmlspecialchars($base . '&n=' . $id, ENT_QUOTES, 'UTF-8') . '">' . get_label('Open') . '</a>';
					// A message has a size; one that would not fit is counted with the rest.
					if ($listed > 0 && mb_strlen($html . $item, 'UTF-8') > TELEGRAM_MESSAGE_SIZE)
					{
						break;
					}
					$html .= $item;
					++$listed;
				}
				$more = count($ids) - $listed;
				if ($more > 0)
				{
					$html .= "\n\n" . htmlspecialchars(get_label('And [0] more.', $more), ENT_QUOTES, 'UTF-8');
				}
				$html .= "\n\n" . '<a href="' . htmlspecialchars($base . '&to=notifications.php', ENT_QUOTES, 'UTF-8') . '">' . get_label('All notifications') . '</a>';
				return $html;
			});

			add_email_code($user_id, $code, EMAIL_OBJ_TELEGRAM, 0);
			telegram_send($chat_id, $html);
			++$count;
			Db::exec(get_label('notification'), 'UPDATE notifications SET telegram_time = ? WHERE id IN (' . implode(',', $ids) . ')', time());
		}
		catch (Throwable $e)
		{
			if (!is_null($chat_id) && is_telegram_chat_gone($e))
			{
				try
				{
					telegram_chat_gone($chat_id);
				}
				catch (Throwable $e1)
				{
					_digest_error($e1, $on_error, 'Telegram chat of user ' . $user_id);
				}
				continue;
			}
			_digest_error($e, $on_error, 'Telegram message to user ' . $user_id);
		}
	}
	return $count;
}

?>
