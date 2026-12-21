<?php

// A player who has played on the site already asks for their account instead of making a second one. A referee
// made it for them, with no email, so nobody could sign in to it.
//
// An account with an email is not given to anybody here: it is reset, the way a forgotten password is, and only
// for whoever knows that email (account_claim_request()). An account without one is given to whoever asks, by
// the link sent to the email they gave - once they open it, the account has that email and they are in it
// (account_claim_confirm()); with Google, at once, the address being confirmed by it already
// (account_claim_give()). Nothing is asked of anybody before, but the managers of the main club of the account
// and the administrators are told (account_claim_notify()), and any of them may cancel it, however much later
// (account_claim_cancel()): the account is left with no email and no password again, as it was, and whoever
// had it is out of it - see Profile::claim_id in include/session.php. The requests are in account_claims.

require_once __DIR__ . '/email.php';
require_once __DIR__ . '/notification.php';
require_once __DIR__ . '/url.php';
require_once __DIR__ . '/security.php';
require_once __DIR__ . '/message.php';
require_once __DIR__ . '/user.php';

// The same account is not asked for again sooner than this after a link was sent for it: a second click on the
// button, or somebody sending the links of an account to somebody else's mailbox again and again.
define('ACCOUNT_CLAIM_ACCOUNT_DELAY', 300); // five minutes
// And not more than this many accounts are asked for to the same address in a day.
define('ACCOUNT_CLAIM_EMAIL_DAILY_LIMIT', 5);

// Whether the user signed in may cancel what the account was given by: an administrator, or a manager of the
// main club the account had when it was asked for.
function account_claim_can_cancel($club_id)
{
	return is_permitted(PERMISSION_ADMIN) || (!is_null($club_id) && $club_id > 0 && is_permitted(PERMISSION_CLUB_MANAGER, (int)$club_id));
}

// A player asks for the account $user_id with the email $email - from the form a new account is made in
// (form/account_create.php). Returns the message for them. Throws when it can not be done.
//
// An account with an email gets a new password, sent there, when it is the email they gave - this is the
// password reset of the site, which anybody who knows the name and the email of an account can ask for anyway;
// otherwise it is refused, without saying what the email is. An account without one gets a request, and the
// link to take it is sent to $email.
function account_claim_request($user_id, $email)
{
	global $_lang;

	$email = trim($email);
	if (empty($email))
	{
		throw new Exc(get_label('Please enter [0].', get_label('email address')));
	}
	if (!is_email($email))
	{
		throw new Exc(get_label('[0] is not a valid email address.', htmlspecialchars($email, ENT_QUOTES, 'UTF-8')));
	}

	$query = new DbQuery(
		'SELECT nu.name, u.email, u.club_id FROM users u' .
		' JOIN names nu ON nu.id = u.name_id AND (nu.langs & ' . $_lang . ') <> 0' .
		' WHERE u.id = ?', $user_id);
	if (!($row = $query->next()))
	{
		throw new Exc(get_label('Unknown [0]', get_label('user')));
	}
	list ($name, $account_email, $club_id) = $row;

	if ($account_email != '')
	{
		if (strcasecmp(trim($account_email), $email) != 0)
		{
			throw new Exc(get_label('This account has a different email. If you do not remember it, please ask the manager of your club or the administrators.'));
		}
		reset_password((int)$user_id, $account_email);
		return get_label('This account has this email already. We have sent a new password to it.');
	}

	$now = time();
	list ($recent) = Db::record(get_label('user'),
		'SELECT COUNT(*) FROM account_claims WHERE user_id = ? AND confirm_time IS NULL AND cancel_time IS NULL AND request_time > ?',
		$user_id, $now - ACCOUNT_CLAIM_ACCOUNT_DELAY);
	if ($recent > 0)
	{
		throw new Exc(get_label('A link to this account has been sent just now. Please check your email, or try again in a few minutes.'));
	}
	list ($today) = Db::record(get_label('user'), 'SELECT COUNT(*) FROM account_claims WHERE email = ? AND request_time > ?', $email, $now - 86400);
	if ($today >= ACCOUNT_CLAIM_EMAIL_DAILY_LIMIT)
	{
		throw new Exc(get_label('Too many accounts have been asked for with this email today. Please try again tomorrow.'));
	}

	Db::begin();
	Db::exec(get_label('user'),
		'INSERT INTO account_claims (user_id, email, club_id, request_time) VALUES (?, ?, ?, ?)',
		$user_id, $email, $club_id, $now);
	list ($claim_id) = Db::record(get_label('user'), 'SELECT LAST_INSERT_ID()');

	// Not send_notification(): its email has a link to unsubscribe the account from the daily email, and the
	// one who gets this one may not be the one whose account it is.
	$code = md5(rand_string(8));
	add_email_code($user_id, $code, EMAIL_OBJ_ACCOUNT_CLAIM, $claim_id, $now, $email);
	$tags = array(
		'root' => new Tag(get_server_url()),
		'user_name' => new Tag($name),
		'url' => new Tag(get_server_url() . '/email_request.php?user_id=' . (int)$user_id . '&code=' . $code));
	list ($subj, $body, $text_body) = include __DIR__ . '/languages/' . get_lang_code($_lang) . '/email/account_claim.php';
	Db::add_commiter(new EmailCommiter($email, email_form(parse_tags($body, $tags), $user_id, $code), parse_tags($text_body, $tags), $subj, NULL, $_lang));

	$log_details = new stdClass();
	$log_details->email = $email;
	db_log(LOG_OBJECT_USER, 'account asked for', $log_details, $user_id);
	Db::commit();

	return get_label('We have sent a link to [0]. Open it, and the account is yours.', htmlspecialchars($email, ENT_QUOTES, 'UTF-8'));
}

// The link of a request has been opened (email_request.php): the account gets the email, if nobody has got
// it meanwhile. Called before signing in by the link, not after - a link of a request that is no longer good
// must not let anybody in. Throws when it is not good.
function account_claim_confirm($claim_id, $user_id)
{
	$query = new DbQuery('SELECT c.email, c.confirm_time, c.cancel_time, u.email FROM account_claims c JOIN users u ON u.id = c.user_id WHERE c.id = ? AND c.user_id = ?', $claim_id, $user_id);
	if (!($row = $query->next()))
	{
		throw new FatalExc(get_label('Your email has expired.'));
	}
	list ($email, $confirm_time, $cancel_time, $account_email) = $row;
	if (!is_null($confirm_time) || !is_null($cancel_time) || $account_email != '')
	{
		throw new FatalExc(get_label('This link does not work any more: somebody has got this account already. If it is yours, please ask the manager of your club or the administrators.'));
	}

	Db::begin();
	account_claim_give($claim_id, $user_id, $email, false);
	Db::commit();
}

// What it takes to give the account to whoever asked for it, in the transaction of the caller. $claim_id - the
// request, or 0 to make one, given at once: Google has confirmed the email. With Google the account is activated
// as well, the way an account made with it is (oauth_create in api/ops/account.php) - its password is random and
// can be reset. Without it, it is still to have a password set, which the site asks for when they sign in.
// Returns the request.
function account_claim_give($claim_id, $user_id, $email, $with_google)
{
	$now = time();
	if ($claim_id <= 0)
	{
		list ($club_id) = Db::record(get_label('user'), 'SELECT club_id FROM users WHERE id = ?', $user_id);
		Db::exec(get_label('user'),
			'INSERT INTO account_claims (user_id, email, club_id, request_time) VALUES (?, ?, ?, ?)',
			$user_id, $email, $club_id, $now);
		list ($claim_id) = Db::record(get_label('user'), 'SELECT LAST_INSERT_ID()');
	}

	$flags_sql = $with_google ? ', flags = flags & ~' . USER_FLAG_NO_PASSWORD : '';
	Db::exec(get_label('user'), 'UPDATE users SET email = ?' . $flags_sql . ' WHERE id = ? AND email = \'\'', $email, $user_id);
	if (Db::affected_rows() != 1)
	{
		throw new Exc(get_label('Somebody has got this account already. If it is yours, please ask the manager of your club or the administrators.'));
	}
	Db::exec(get_label('user'), 'UPDATE account_claims SET confirm_time = ? WHERE id = ?', $now, $claim_id);
	// The links of the other requests for it go: one of them opened later would put another address in.
	Db::exec(get_label('email'), 'DELETE FROM emails WHERE user_id = ? AND obj = ' . EMAIL_OBJ_ACCOUNT_CLAIM, $user_id);

	$log_details = new stdClass();
	$log_details->email = $email;
	$log_details->claim_id = (int)$claim_id;
	db_log(LOG_OBJECT_USER, 'account given', $log_details, $user_id);

	account_claim_notify($claim_id);
	return (int)$claim_id;
}

// Tells the managers of the club of the request and the administrators that the account has been given, in the
// language of each. The one who got it is not one of them: an account without an email has no rights anywhere.
function account_claim_notify($claim_id)
{
	list ($user_id, $email, $club_id, $name_id) = Db::record(get_label('user'),
		'SELECT c.user_id, c.email, c.club_id, u.name_id FROM account_claims c JOIN users u ON u.id = c.user_id WHERE c.id = ?', $claim_id);

	$query = new DbQuery('SELECT id, def_lang FROM users WHERE (flags & ' . USER_PERM_ADMIN . ') <> 0');
	if (!is_null($club_id))
	{
		$query->add(' UNION SELECT u.id, u.def_lang FROM club_regs r JOIN users u ON u.id = r.user_id WHERE r.club_id = ? AND (r.flags & ' . USER_PERM_MANAGER . ') <> 0', $club_id);
	}
	$told = array();
	while ($row = $query->next())
	{
		list ($to_id, $to_lang) = $row;
		$to_id = (int)$to_id;
		if ($to_id == $user_id || isset($told[$to_id]))
		{
			continue;
		}
		$told[$to_id] = true;
		$text = in_lang($to_lang, function() use ($name_id, $email, $to_lang)
		{
			return get_label('The account [0], which had no email, has been given to [1], who said it was theirs. If it is not them, please cancel it.',
				notification_name(notification_name_of($name_id, $to_lang)), '<b>' . htmlspecialchars($email, ENT_QUOTES, 'UTF-8') . '</b>');
		});
		notify($to_id, NOTIFICATION_ACCOUNT_CLAIM, $claim_id, $text, 'account_claim.php?id=' . (int)$claim_id);
	}
}

// An administrator or a manager says that the one who got the account is not the one whose it is. The account
// is left as it was before: no email, no password - and whoever had it is out of it: the links of the emails
// sent to it, every one of which signs in (email_request.php), go; so does the key that keeps it signed in on
// other devices; the session they are in now ends at their next request (Profile::claim_id).
function account_claim_cancel($claim_id)
{
	global $_profile;

	$query = new DbQuery('SELECT user_id, email, club_id, confirm_time, cancel_time FROM account_claims WHERE id = ?', $claim_id);
	if (!($row = $query->next()))
	{
		throw new Exc(get_label('Unknown [0]', get_label('request')));
	}
	list ($user_id, $email, $club_id, $confirm_time, $cancel_time) = $row;
	if (!account_claim_can_cancel($club_id))
	{
		throw new Exc(get_label('No permissions'));
	}
	if (!is_null($cancel_time))
	{
		throw new Exc(get_label('This request has been canceled already.'));
	}
	if (is_null($confirm_time))
	{
		throw new Exc(get_label('The account has not been given yet: the link has not been opened.'));
	}

	Db::begin();
	Db::exec(get_label('user'),
		'UPDATE users SET email = \'\', password = ?, auth_key = \'\', flags = flags | ' . USER_FLAG_NO_PASSWORD . ' WHERE id = ?',
		md5(rand_string(8)), $user_id);
	Db::exec(get_label('email'), 'DELETE FROM emails WHERE user_id = ?', $user_id);
	notifications_not_for_email($user_id);
	Db::exec(get_label('user'), 'UPDATE account_claims SET cancel_time = ?, canceled_by = ? WHERE id = ?', time(), $_profile->user_id, $claim_id);

	$log_details = new stdClass();
	$log_details->email = $email;
	$log_details->claim_id = (int)$claim_id;
	db_log(LOG_OBJECT_USER, 'account taken back', $log_details, $user_id);
	Db::commit();
}

?>
