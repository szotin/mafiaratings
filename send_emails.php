<?php

setDir();

require_once 'include/branding.php';
require_once 'include/db.php';
require_once 'include/email.php';
require_once 'include/languages.php';
require_once 'include/constants.php';
require_once 'include/localization.php';
require_once 'include/error.php';
require_once 'include/event_mailing.php';
require_once 'include/notification.php';

// From cron there is no HTTP_HOST at all, and reading it was a warning every hour.
if (isset($_SERVER['HTTP_HOST']))
{
	define('EOL', " <br>\n");
}
else
{
	define('EOL', "\n");
}

function setDir()
{
	// Set the current working directory to the directory of the script.
	// This script is sometimes called from the other directories - for auto sending, so we need to change the directory
	$pos = strrpos(__FILE__, '/');
	if ($pos === false)
	{
		$pos = strrpos(__FILE__, '\\');
		if ($pos === false)
		{
			return;
		}
	}
	$dir = substr(__FILE__, 0, $pos);
	chdir($dir);
}

function sendTournamentRegNotification($tournament_id, $tournament_name_id, $manager_id, $manager_lang, $new_regs)
{
	$text = in_lang($manager_lang, function() use ($tournament_name_id, $new_regs)
	{
		global $_lang;
		// The tournament is named in the language of the notification.
		return get_label('New players applied for your tournament [0]: [1].', notification_name(notification_name_of($tournament_name_id, $_lang)), $new_regs);
	});
	// The tab of the registrations by its kind (4 - PREP_TAB_REGISTRATIONS in tournament_preparation.php),
	// not by its place: tab=4 is another tab of a tournament with tabs of its own.
	return notify($manager_id, NOTIFICATION_TOURNAMENT_NEW_REGS, $tournament_id, $text, 'tournament_preparation.php?id=' . $tournament_id . '&kind=4');
}



// How many emails go out in one run: the hosting does not let a site send many in an hour.
define('MAX_EMAILS', 25);
// How far back the emails sent by earlier runs are counted against MAX_EMAILS. Shorter than the hour
// of the cron on purpose: the previous cron run writes its codes a few seconds after it starts, and
// with a window of a full hour the next one would still see them, send only what is left, and every
// other hour would be almost empty. 50 minutes forgets that run but still catches the runs between.
define('MAX_EMAILS_WINDOW', 3000);
// How many notifications of the mailings are made in one run: they are not emails, but a club with
// thousands of players should not keep the run long.
define('MAX_MAILING_NOTIFICATIONS', 2000);

// One run at a time. The script is open over HTTP as well, and a run started in a browser while the
// cron one is working would send the same daily emails again: who has got one today is read once, at
// the start. The lock is of this database only, and goes when the run ends and its connection closes.
//
// The first query of the run: if the database is not there, it fails here. Caught and logged like any
// other failure of the run - and written to the PHP error log as well, since Exc::log() writes to the
// database and would lose it without a word. Uncaught, it used to get there as a fatal error.
try
{
	list($locked) = Db::record(get_label('email'), 'SELECT GET_LOCK(CONCAT(DATABASE(), \'.send_emails\'), 0)');
}
catch (Throwable $e)
{
	error_log('send_emails.php: ' . $e->getMessage());
	Exc::log($e, true);
	echo $e->getMessage() . EOL;
	exit();
}
if (!$locked)
{
	echo 'Another run is not over yet' . EOL;
	exit();
}

try
{
	$notifications_remaining = MAX_MAILING_NOTIFICATIONS;
	
	$time = time();
	date_default_timezone_set('America/Vancouver');
	$hour = date('G', $time);
	
	// Short transactions, not one for the run: a notification locks the row of its user in users (the
	// foreign key is checked with a lock) till the transaction ends. Thousands of them in one would hold
	// thousands of users while a game is saved - the game changes the ratings of its players - and one of
	// the two would be killed as a deadlock: the referee's game, or the whole run. Each transaction here
	// holds one user, or the managers of one tournament; what is done is done, a failure stops the run
	// and the next one goes on from there.
	if ($hour == 23)
	{
		// The registrations themselves, not only how many: only these are marked as told about below. One
		// that comes while the managers are being told waits for the next day - all of them marked at
		// once would mark it too, and nobody would ever be told about it.
		$query = new DbQuery(
			'SELECT tu.tournament_id, tu.user_id, t.name_id, t.club_id'.
			' FROM tournament_regs tu'.
			' JOIN tournaments t ON t.id = tu.tournament_id'.
			' WHERE (tu.flags & '.(USER_TOURNAMENT_FLAG_NOT_ACCEPTED | USER_TOURNAMENT_MANAGER_NOTIFIED).') = '.USER_TOURNAMENT_FLAG_NOT_ACCEPTED.
			' ORDER BY tu.tournament_id');
		$tournaments = array();
		while ($row = $query->next())
		{
			list ($tournament_id, $user_id, $tournament_name_id, $club_id) = $row;
			if (!isset($tournaments[$tournament_id]))
			{
				$t = new stdClass();
				$t->name_id = (int)$tournament_name_id;
				$t->club_id = (int)$club_id;
				$t->user_ids = array();
				$tournaments[$tournament_id] = $t;
			}
			$tournaments[$tournament_id]->user_ids[] = (int)$user_id;
		}

		foreach ($tournaments as $tournament_id => $t)
		{
			// One that fails is skipped, rolled back and logged: the others are not held by it. Its
			// registrations stay unmarked, and it is tried again the next day.
			try
			{
				Db::begin();
				$tournament_name_id = $t->name_id;
				$club_id = $t->club_id;
				$new_regs = count($t->user_ids);
				// The managers of the tournament; if it has none, the managers of the club. A manager without
				// an email does not count: notify() makes nothing for them (they cannot sign in), and the club
				// would not be told either - the registrations are marked as told below.
				// If neither has a manager with an email (imported accounts, the MWT ones that alter243 left
				// without the made-up address), the administrators are told: marked as told with nobody told,
				// the registrations would wait for ever with nobody knowing. $notified - the notifications
				// really made: notify() makes none for a user without an email.
				$notified = 0;
				$query1 = new DbQuery(
					'SELECT u.id, u.def_lang'.
					' FROM tournament_regs tu'.
					' JOIN users u ON u.id = tu.user_id'.
					' WHERE (tu.flags & '.USER_PERM_MANAGER.') <> 0 AND tu.tournament_id = ? AND u.email <> \'\'', $tournament_id);
				while ($row1 = $query1->next())
				{
					list ($manager_id, $manager_lang) = $row1;
					$notified += sendTournamentRegNotification($tournament_id, $tournament_name_id, $manager_id, $manager_lang, $new_regs);
				}

				if ($notified == 0)
				{
					$query1 = new DbQuery(
						'SELECT u.id, u.def_lang'.
						' FROM club_regs cu'.
						' JOIN users u ON u.id = cu.user_id'.
						' WHERE (cu.flags & '.USER_PERM_MANAGER.') <> 0 AND cu.club_id = ? AND u.email <> \'\'', $club_id);
					while ($row1 = $query1->next())
					{
						list ($manager_id, $manager_lang) = $row1;
						$notified += sendTournamentRegNotification($tournament_id, $tournament_name_id, $manager_id, $manager_lang, $new_regs);
					}
				}
				if ($notified == 0)
				{
					$notified = notify_admins($tournament_id, 'tournament_preparation.php?id=' . $tournament_id . '&kind=4', function() use ($tournament_name_id, $new_regs)
					{
						global $_lang;
						return get_label('New players applied for the tournament [0]: [1]. Neither the tournament nor its club has a manager with an email.',
							notification_name(notification_name_of($tournament_name_id, $_lang)), $new_regs);
					});
				}
				if ($notified == 0)
				{
					// Not even an administrator has an email - a copy of the database for testing, as a
					// rule. The registrations stay unmarked: they are told about when somebody can be.
					Db::rollback();
					echo 'Tournament ' . $tournament_id . ': nobody to tell about ' . $new_regs . ' new registration(s)' . EOL;
					continue;
				}
				Db::exec(get_label('registration'),
					'UPDATE tournament_regs SET flags = flags | ' . USER_TOURNAMENT_MANAGER_NOTIFIED .
					' WHERE tournament_id = ? AND user_id IN (' . implode(',', $t->user_ids) . ')', $tournament_id);
				Db::commit();
			}
			catch (Throwable $ex)
			{
				Db::rollback();
				Exc::log($ex, true);
				echo 'Tournament ' . $tournament_id . ': ' . $ex->getMessage() . EOL;
			}
		}
	}

	// The mailings of the clubs about their events, due now: a notification to each player it is for.
	$query = new DbQuery(
		'SELECT ee.id, ee.type, ee.langs, ee.flags, e.id, e.name_id, e.start_time, a.address, i.timezone, c.id, c.name_id'.
		' FROM event_mailings ee' . 
		' JOIN events e ON e.id = ee.event_id' .
		' JOIN addresses a ON a.id = e.address_id' . 
		' JOIN clubs c ON c.id = e.club_id' .
		' JOIN cities i ON i.id = a.city_id' .
		' WHERE ee.status in (' . MAILING_WAITING . ', ' . MAILING_SENDING . ')' .
		' AND e.start_time - ee.send_time <= UNIX_TIMESTAMP() ' .
		' ORDER BY ee.send_time');
	while (($row = $query->next()) && $notifications_remaining > 0)
	{
		$e = new stdClass();
		list(
			$mailing_id, $mailing_type, $mailing_langs, $mailing_flags,
			$e->event_id, $e->event_name_id, $e->start_time, $e->address, $e->timezone, $club_id,
			$e->club_name_id) = $row;

		// A mailing that fails is skipped, rolled back and logged, and the others go on.
		try
		{
			// $selected: whoever the query found to send it to; $count: whoever got it. They differ when
			// some failed - those are still to be sent it, so the mailing is not complete.
			$selected = 0;
			$count = 0;
			$to_flags =($mailing_flags & MAILING_FLAG_TO_ALL);
			if ($to_flags != 0)
			{
				$event_id = $e->event_id;
				// The members of the club who know one of the languages of the mailing, and have not got it
				// yet. Every one of them, whatever their role: a notification is not an email, and the email -
				// the daily one - is what a user turns off. One who joined the club from their profile has no
				// role in it at all (USER_CLUB_NEW_PLAYER_FLAGS), and wants to know about its games as well.
				// But not one without an email: notify() would make nothing for them (they cannot sign in),
				// and they would not take the places of this run.
				$condition = new SQL('u.email <> \'\'' .
					' AND (u.languages & ?) <> 0' .
					' AND uc.club_id = ?' .
					' AND u.id NOT IN (SELECT user_id FROM event_mailing_recipients WHERE mailing_id = ?)',
					$mailing_langs, $club_id, $mailing_id);
			
				if ($to_flags != MAILING_FLAG_TO_ALL)
				{
					if ($to_flags & MAILING_FLAG_TO_ATTENDED)
					{
						if ($to_flags & MAILING_FLAG_TO_DECLINED)
						{
							$condition->add(' AND u.id IN (SELECT user_id FROM event_regs WHERE event_id = ?)', $event_id);
						}
						else if ($to_flags & MAILING_FLAG_TO_DESIDING)
						{
							$condition->add(' AND u.id NOT IN (SELECT user_id FROM event_regs WHERE event_id = ? AND coming_odds <= 0)', $event_id);
						}
						else
						{
							$condition->add(' AND u.id IN (SELECT user_id FROM event_regs WHERE event_id = ? AND coming_odds > 0)', $event_id);
						}
					}
					else if ($to_flags & MAILING_FLAG_TO_DECLINED)
					{
						if ($to_flags & MAILING_FLAG_TO_DESIDING)
						{
							$condition->add(' AND u.id NOT IN (SELECT user_id FROM event_regs WHERE event_id = ? AND coming_odds > 0)', $event_id);
						}
						else
						{
							$condition->add(' AND u.id IN (SELECT user_id FROM event_regs WHERE event_id = ? AND coming_odds <= 0)', $event_id);
						}
					}
					else
					{
						$condition->add(' AND u.id NOT IN (SELECT user_id FROM event_regs WHERE event_id = ?)', $event_id);
					}
				}
				
				$query1 = new DbQuery(
					'SELECT u.id, u.def_lang, u.languages'.
					' FROM club_regs uc'.
					' JOIN users u ON u.id = uc.user_id'.
					' WHERE ', $condition);
				$query1->add(' ORDER BY u.id LIMIT ' . $notifications_remaining);

				// An invitation goes as usual; that an event is canceled, moved or back again - urgently.
				$priority = ($mailing_type == EVENT_EMAIL_INVITE) ? NOTIFICATION_PRIORITY_NORMAL : NOTIFICATION_PRIORITY_URGENT;

				// The text is the same for everybody of one language: made once for each.
				$texts = array();
				while ($row1 = $query1->next())
				{
					++$selected;
					list($user_id, $user_lang, $user_langs) = $row1;
					$user_lang = get_event_email_lang($user_lang, $user_langs);
					// One that fails is skipped, rolled back and logged: the run goes on with the others,
					// and does not stop on the same one every hour - the order is the same every time. It is
					// not among the recipients, so the next run tries it again.
					try
					{
						if (!isset($texts[$user_lang]))
						{
							$texts[$user_lang] = in_lang($user_lang, function() use ($mailing_type, $e)
							{
								global $_lang;
								// The names are written in the language of the notification, like the date.
								return event_mailing_text($mailing_type, $e->event_id,
									notification_name_of($e->event_name_id, $_lang), notification_name_of($e->club_name_id, $_lang),
									$e->start_time, $e->timezone, $e->address);
							});
						}
						Db::begin();
						notify($user_id, NOTIFICATION_EVENT_MAILING, $mailing_id, $texts[$user_lang], 'event_info.php?id=' . $event_id, $priority);
						Db::exec(get_label('mailing'), 'INSERT INTO event_mailing_recipients (mailing_id, user_id, time) VALUES (?, ?, UNIX_TIMESTAMP())', $mailing_id, $user_id);
						Db::commit();
					}
					catch (Throwable $ex)
					{
						Db::rollback();
						Exc::log($ex, true);
						echo 'Mailing ' . $mailing_id . ', user ' . $user_id . ': ' . $ex->getMessage() . EOL;
						continue;
					}
					++$count;
					--$notifications_remaining;
				}
				if ($count > 0)
				{
					echo $count . ' notification(s) of the mailing ' . $mailing_id . ' about the event ' . $event_id . EOL;
				}
			}

			// Right after the mailing, as its notifications are committed. Nobody left to send it to - the
			// query found nobody - it is complete; otherwise it is being sent, and the next run sees whether
			// anybody is left. Not by $count: when everybody it found this time failed - the last one or two
			// of a canceled event, in a deadlock with a game being saved - $count is 0 and they are still
			// to be told; the next run tries them again. One that fails every time keeps it being sent, and
			// is in the log every hour.
			Db::begin();
			if ($selected == 0)
			{
				Db::exec(get_label('email'), 'UPDATE event_mailings SET status = ' . MAILING_COMPLETE . ' WHERE id = ?', $mailing_id);
				if (Db::affected_rows() > 0)
				{
					list ($club_id) = Db::record(get_label('club'), 'SELECT e.club_id FROM event_mailings m JOIN events e ON e.id = m.event_id WHERE m.id = ?', $mailing_id);
					db_log(LOG_OBJECT_EVENT_MAILINGS, 'sending complete', NULL, $mailing_id, $club_id);
				}
			}
			else
			{
				Db::exec(get_label('email'), 'UPDATE event_mailings SET status = ' . MAILING_SENDING . ', send_count = send_count + ? WHERE id = ?', $count, $mailing_id);
			}
			Db::commit();
		}
		catch (Throwable $ex)
		{
			Db::rollback();
			Exc::log($ex, true);
			echo 'Mailing ' . $mailing_id . ': ' . $ex->getMessage() . EOL;
		}
	}
	
	// The photos the users were tagged on since the last run: one notification for each user, with
	// the photos as links.
	$query = new DbQuery(
		'SELECT u.id, u.def_lang, p.photo_id'.
		' FROM user_photos p'.
		' JOIN users u ON u.id = p.user_id'.
		' WHERE p.email_sent = FALSE AND p.tag = TRUE'.
		' ORDER BY u.id, p.photo_id');
	$photos = array();
	while ($row = $query->next())
	{
		list($user_id, $user_lang, $photo_id) = $row;
		if (!isset($photos[$user_id]))
		{
			$photos[$user_id] = array($user_lang, array());
		}
		$photos[$user_id][1][] = (int)$photo_id;
	}
	foreach ($photos as $user_id => $user_photos)
	{
		// One that fails is skipped, rolled back and logged; its photos stay unmarked for the next run.
		try
		{
			list($user_lang, $photo_ids) = $user_photos;
			$text = in_lang($user_lang, function() use ($photo_ids)
			{
				if (count($photo_ids) == 1)
				{
					return get_label('You were tagged on a photo.');
				}
				$links = array();
				foreach ($photo_ids as $i => $photo_id)
				{
					$links[] = '<a href="photo.php?id=' . $photo_id . '">' . ($i + 1) . '</a>';
				}
				return get_label('You were tagged on [0] photos: [1].', count($photo_ids), implode(', ', $links));
			});
			Db::begin();
			notify($user_id, NOTIFICATION_PHOTO_TAG, $photo_ids[0], $text, 'photo.php?id=' . $photo_ids[0]);
			// Only these: a photo tagged after the query above waits for the next run.
			Db::exec(get_label('photo'), 'UPDATE user_photos SET email_sent = TRUE WHERE user_id = ? AND photo_id IN (' . implode(',', $photo_ids) . ')', $user_id);
			Db::commit();
		}
		catch (Throwable $ex)
		{
			Db::rollback();
			Exc::log($ex, true);
			echo 'Photos of user ' . $user_id . ': ' . $ex->getMessage() . EOL;
		}
	}
}
catch (Throwable $e)
{
	Db::rollback();
	Exc::log($e, true);
	echo $e->getMessage() . EOL;
}

// The daily emails of the notifications, as many as the hosting lets this run send. Not in the
// transaction above: each email is sent and marked on its own - see send_notification_digests().
//
// MAX_EMAILS is for an hour, not for a run: the script is open over HTTP as well, and the lock keeps
// only runs that overlap apart. Five runs in an hour - a crawler, somebody reloading the page - would
// send five times as many, the hosting would refuse them, and their users would wait a day. So what
// the runs of the last MAX_EMAILS_WINDOW seconds have sent is taken off: the codes of the daily
// emails in emails, written as each is sent. Most of those that failed are not there
// (_digest_failures()); the few that keep their codes are counted as sent, which only errs on the
// safe side.
try
{
	list($sent_recently) = Db::record(get_label('email'),
		'SELECT COUNT(*) FROM emails WHERE obj = ' . EMAIL_OBJ_DIGEST . ' AND send_time > ?', time() - MAX_EMAILS_WINDOW);
	$digests = send_notification_digests(MAX_EMAILS - (int)$sent_recently);
	if ($digests > 0)
	{
		echo $digests . ' daily email(s) of the notifications' . EOL;
	}
}
catch (Throwable $e)
{
	Db::rollback();
	Exc::log($e, true);
	echo $e->getMessage() . EOL;
}

echo 'done' . EOL;

?>