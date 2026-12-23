<?php

require_once 'include/page_base.php';
require_once 'include/notification.php';
require_once 'include/url.php';
require_once 'include/account_claim.php';

class Page extends PageBase
{
	private $message;
	private $read_id; // a notification of the daily email to mark read, by POST, before going to $to
	private $to;

	protected function prepare()
	{
		global $_profile;
		
		$this->message = NULL;
		$this->read_id = 0;
		$this->to = NULL;
	
		// Strings and numbers only, as the links have them: code[]=x is no code.
		if (!isset($_REQUEST['code']) || !is_string($_REQUEST['code']))
		{
			throw new Exc(get_label('Unknown [0]', get_label('email code')));
		}
		$code = $_REQUEST['code'];

		if (isset($_REQUEST['user_id']) && is_string($_REQUEST['user_id']))
		{
			$user_id = (int)$_REQUEST['user_id'];
		}
		else
		{
			throw new Exc(get_label('Unknown [0]', get_label('user')));
		}
		
		if (isset($_REQUEST['unsub']))
		{
			throw new RedirectExc('unsubscribe.php?code=' . urlencode($code));
		}

		$query = new DbQuery(
			'SELECT e.obj, e.obj_id, e.email, e.send_time, u.flags, u.auth_key FROM emails e, users u WHERE e.user_id = u.id AND u.id = ? AND e.code = ? AND e.send_time >= UNIX_TIMESTAMP() - ' . EMAIL_EXPIRATION_TIME,
			$user_id, $code);
		if (!($row = $query->next()))
		{
			throw new FatalExc(get_label('Your email has expired.'));
		}
		list ($obj, $obj_id, $sent_to, $send_time, $flags, $auth_key) = $row;

		// The link to take an account that a player asked for: before signing in by it, not after - it lets in
		// only while the account is still there to be taken (see account_claim_confirm()).
		if ($obj == EMAIL_OBJ_ACCOUNT_CLAIM)
		{
			account_claim_confirm((int)$obj_id, $user_id);
		}

		// The session only: the key that keeps the user signed in elsewhere is not changed - see remember_user().
		if (!login($user_id, NULL))
		{
			throw new Exc('login failed');
		}

		switch ($obj)
		{
			case EMAIL_OBJ_ACCOUNT_CLAIM:
				// It has no password yet: the site asks for one at once (mr.initProfile()).
				$this->message = '<p>' . get_label('The account is yours now. Please set a password for it.') . '</p>';
				break;

			case EMAIL_OBJ_NOTIFICATION: // the email of one urgent notification has the links of the daily one
			case EMAIL_OBJ_TELEGRAM: // and so does a message in Telegram (send_telegram_notification())
			case EMAIL_OBJ_DIGEST:
				// A link of the daily email of the notifications: n - the notification, which is read
				// now; to - the page to go to, one of the links of its text. Without them - all of them.
				$to = 'notifications.php';
				$unread_id = 0;
				if (isset($_REQUEST['n']))
				{
					$query1 = new DbQuery('SELECT id, url, is_read FROM notifications WHERE id = ? AND user_id = ?', (int)$_REQUEST['n'], $user_id);
					if ($row1 = $query1->next())
					{
						if (!empty($row1[1]))
						{
							$to = $row1[1];
						}
						if (!$row1[2])
						{
							$unread_id = (int)$row1[0];
						}
					}
				}
				if (isset($_REQUEST['to']) && is_notification_url($_REQUEST['to']))
				{
					$to = $_REQUEST['to'];
				}
				if ($unread_id <= 0)
				{
					throw new RedirectExc($to);
				}
				// Read not here but by the script of this page, by POST, and then on: a GET of the link
				// changes nothing - a mail gateway opens the links of the emails it lets through.
				$this->read_id = $unread_id;
				$this->to = $to;
				break;
				
			case EMAIL_OBJ_EVENT_INVITATION:
				// The emails of the mailings, before they became notifications: obj_id is the mailing,
				// not the event - every link of it goes to the event of the mailing.
				$query1 = new DbQuery('SELECT event_id FROM event_mailings WHERE id = ?', $obj_id);
				if (!($row1 = $query1->next()))
				{
					throw new RedirectExc('index.php');
				}
				$event_id = (int)$row1[0];
				if (isset($_REQUEST['decline']))
				{
					throw new RedirectExc('event_info.php?decline&id=' . $event_id);
				}
				else if (isset($_REQUEST['accept']))
				{
					throw new RedirectExc('event_info.php?attend&id=' . $event_id);
				}
				throw new RedirectExc('event_info.php?id=' . $event_id);

			case EMAIL_OBJ_EVENT:
				throw new RedirectExc('event.php?id=' . $obj_id);
				
			case EMAIL_OBJ_TOURNAMENT:
				throw new RedirectExc('tournament.php?id=' . $obj_id);
				
			case EMAIL_OBJ_GAME:
				throw new RedirectExc('view_game.php?id=' . $obj_id);
				
			case EMAIL_OBJ_PHOTO:
				if (isset($_REQUEST['pid']))
				{
					throw new RedirectExc('photo.php?id=' . (int)$_REQUEST['pid']);
				}
				throw new RedirectExc('photo.php?id=' . $obj_id);
				
			case EMAIL_OBJ_VIDEO:
				if (isset($_REQUEST['pid']))
				{
					throw new RedirectExc('video.php?id=' . (int)$_REQUEST['pid']);
				}
				throw new RedirectExc('video.php?id=' . $obj_id);
				
			case EMAIL_OBJ_SIGN_IN:
				// The address the link was sent to, as it was written with the code (send_notification()):
				// the one it has proved the user can read. Not the email parameter of the link, which the
				// links had once and which can be edited: anybody with a link of their own could put
				// another's address into their account, and then have that one's account merged into
				// theirs (merge_all in api/ops/user.php goes by equal addresses). NULL - the activation
				// link of a reset (reset_op), a link sent before the addresses were written, or one used
				// up (below): it only signs in.
				//
				// Only a link with the address of the newest of them changes it. An older one is still good
				// for two weeks, and it signs in - somebody looking for a way in opens the email of their
				// activation, a week after they changed the address and confirmed the new one - but its
				// address is the one they have left: it would quietly go back into the account, and the
				// emails into the old mailbox. The address of the newest, not whether there is a newer
				// one: whoever saved the same new address twice and opened the first email is confirming
				// just what they asked for.
				if (!is_null($sent_to))
				{
					$newest = NULL;
					$query1 = new DbQuery(
						'SELECT email FROM emails WHERE user_id = ? AND obj = ' . EMAIL_OBJ_SIGN_IN . ' AND email IS NOT NULL AND send_time > ?' .
						' ORDER BY send_time DESC LIMIT 1',
						$_profile->user_id, $send_time);
					if ($row1 = $query1->next())
					{
						$newest = $row1[0];
					}
					if (!is_null($newest) && $newest != $sent_to)
					{
						if ($sent_to != $_profile->user_email)
						{
							$this->message = '<p>' . get_label('This link is out of date and does not change your email address: a newer email was sent to you since. Your address is still [0].', htmlspecialchars($_profile->user_email, ENT_QUOTES, 'UTF-8')) . '</p>';
						}
					}
					else
					{
						$email = $sent_to;
						if (!is_email($email))
						{
							throw new FatalExc(get_label('[0] is not a valid email address.', htmlspecialchars($email, ENT_QUOTES, 'UTF-8')));
						}
						Db::begin();
						if ($email != $_profile->user_email)
						{
							Db::exec(get_label('user'), 'UPDATE users SET email = ? WHERE id = ?', $email, $_profile->user_id);
							if (Db::affected_rows() > 0)
							{
								$log_details = new stdClass();
								$log_details->email = $email;
								db_log(LOG_OBJECT_USER, 'changed', $log_details, $_profile->user_id);
							}
							$this->message = '<p>' . get_label('Your email has been changed to [0]', htmlspecialchars($email, ENT_QUOTES, 'UTF-8')) . '</p>';
						}
						// Used up: this link and the older ones only sign in from now on. Opened again
						// after the address was changed some other way - by a manager of the account -
						// this one would bring its address back as well.
						Db::exec(get_label('email'),
							'UPDATE emails SET email = NULL WHERE user_id = ? AND obj = ' . EMAIL_OBJ_SIGN_IN . ' AND send_time <= ?',
							$_profile->user_id, $send_time);
						Db::commit();
						$_profile->user_email = $email;
					}
				}
				else if (isset($_REQUEST['email']) && is_string($_REQUEST['email']) && $_REQUEST['email'] != $_profile->user_email)
				{
					// A link to change the address sent before the addresses were written with the codes: the
					// address in it is not taken (see above), and without a word the user would be left
					// thinking it is changed. What is in the parameter is not shown either. Not a link of
					// the activation of an account, sent before as well: its address is the one the account
					// has, nobody asked to change it - it only signs in.
					$this->message = '<p>' . get_label('This link is out of date and does not change your email address. Please change it again in your account settings.') . '</p>';
				}
				if ($this->message == NULL)
				{
					throw new RedirectExc('index.php');
				}
				break;
			
			default:
				throw new FatalExc(get_label('Invalid request'));
		}
	}
	
	protected function js_on_load()
	{
		if ($this->read_id > 0)
		{
			// On to the page whether it is marked or not: the link is what was asked for.
			$to = json_encode($this->to);
			echo 'json.post("api/ops/notification.php", { op: "read", notification_id: ' . $this->read_id . ' }, ' .
				'function() { window.location.replace(' . $to . '); }, function() { window.location.replace(' . $to . '); return true; });';
		}
		else if ($this->message != NULL)
		{
			// A string of JavaScript, whatever is in it; JSON_HEX_TAG - no "</script>" in it either.
			echo 'dlg.info(' . json_encode($this->message, JSON_HEX_TAG) . ', null, null, function() { window.location.replace("index.php"); });';
		}
	}
}

$page = new Page();
$page->run(get_label('Email request'));

?>