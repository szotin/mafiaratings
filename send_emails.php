<?php

require_once __DIR__ . '/include/updater.php';
require_once __DIR__ . '/include/branding.php';
require_once __DIR__ . '/include/email.php';
require_once __DIR__ . '/include/languages.php';
require_once __DIR__ . '/include/constants.php';
require_once __DIR__ . '/include/localization.php';
require_once __DIR__ . '/include/error.php';
require_once __DIR__ . '/include/event_mailing.php';
require_once __DIR__ . '/include/notification.php';

// How many emails go out in an hour: the hosting does not let a site send many in an hour.
define('MAX_EMAILS', 25);
// How far back the emails sent by earlier runs are counted against MAX_EMAILS. Shorter than the hour
// of the cron on purpose: the previous cron run writes its codes a few seconds after it starts, and
// with a window of a full hour the next one would still see them, send only what is left, and every
// other hour would be almost empty. 50 minutes forgets that run but still catches the runs between.
define('MAX_EMAILS_WINDOW', 3000);
// How many notifications of the mailings are made in one run: they are not emails, but a club with
// thousands of players should not keep the run long - the daily emails come after them.
define('MAX_MAILING_NOTIFICATIONS', 2000);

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

// Run by the cron every hour; open over HTTP as well. The tasks go one by one, each as far as the
// time of the run lets it - and what one has not finished, the next run goes on with: the
// notifications of the managers about the registrations (at 23 o'clock only), of the mailings of the
// clubs and of the tagged photos, and then the daily emails. What each has done, and what has failed,
// is in its log (logs/SendEmails.<task>.log) - see maintenance_tasks.php.
//
// Short transactions, not one for a task: a notification locks the row of its user in users (the
// foreign key is checked with a lock) till the transaction ends. Thousands of them in one would hold
// thousands of users while a game is saved - the game changes the ratings of its players - and one of
// the two would be killed as a deadlock: the referee's game, or the whole run. Each transaction here
// holds one user, or the managers of one tournament; what is done is done. One that fails is rolled
// back and logged, and the task goes on with the next one: each task goes through what it has to do
// in order (vars), and does not come back to the one that failed - the next run that starts the task
// anew tries it again.
class SendEmails extends Updater
{
	// How many notifications of the mailings this run may still make - of this run, not of the
	// task: a run that goes on with a task from where the last one stopped has its own.
	private $mailingNotificationsLeft;

	function __construct()
	{
		parent::__construct(__FILE__);
		$this->mailingNotificationsLeft = MAX_MAILING_NOTIFICATIONS;
		// Not round and round the tasks for as long as the run is given (loop=1 over HTTP). The daily
		// emails are sent once a run: an email that the hosting would not take is tried again by the
		// next run, an hour later, not again and again in this one (_digest_failures()).
		$this->loopTasks = false;
	}

	// One run at a time. The script is open over HTTP as well, and a run started in a browser while the
	// cron one is working would send the same daily emails again: who has got one today is read once, at
	// the start. The lock is of this database only, and goes when the run ends and its connection closes.
	//
	// The first query of the run: if the database is not there, it fails here. Caught and logged like any
	// other failure of the run - and written to the PHP error log as well, since Exc::log() writes to the
	// database and would lose it without a word; and there is no task yet, so no log of a task either.
	public function run()
	{
		// The time zone of the updater (Updater::run()) for the times in the log from the start.
		date_default_timezone_set('America/Vancouver');
		try
		{
			list($locked) = Db::record(get_label('email'), 'SELECT GET_LOCK(CONCAT(DATABASE(), \'.send_emails\'), 0)');
		}
		catch (Throwable $e)
		{
			error_log('send_emails.php: ' . $e->getMessage());
			Exc::log($e, true);
			$this->error($e->getMessage());
			return;
		}
		if (!$locked)
		{
			$this->log('Another run is not over yet');
			return;
		}
		parent::run();
	}

	//-------------------------------------------------------------------------------------------------------
	// SendEmails.tournament_regs - the managers of a tournament are told who applied for it, once a day.
	//-------------------------------------------------------------------------------------------------------
	function tournament_regs_task_start()
	{
		// At 23 o'clock in Vancouver (the time zone of the updater). Decided when the task starts: a
		// run that goes on with it after midnight finishes what was begun.
		$this->vars->due = (date('G') == 23);
		$this->vars->tournament_id = 0;
	}

	function tournament_regs_task($items_count)
	{
		if (!$this->vars->due)
		{
			return 0;
		}
		$query = new DbQuery(
			'SELECT DISTINCT tournament_id FROM tournament_regs' .
			' WHERE (flags & ' . (USER_TOURNAMENT_FLAG_NOT_ACCEPTED | USER_TOURNAMENT_MANAGER_NOTIFIED) . ') = ' . USER_TOURNAMENT_FLAG_NOT_ACCEPTED .
			' AND tournament_id > ?' .
			' ORDER BY tournament_id LIMIT ' . (int)$items_count, $this->vars->tournament_id);
		$tournament_ids = array();
		while ($row = $query->next())
		{
			$tournament_ids[] = (int)$row[0];
		}
		foreach ($tournament_ids as $tournament_id)
		{
			$this->vars->tournament_id = $tournament_id;
			$this->tellAboutRegs($tournament_id);
		}
		return count($tournament_ids);
	}

	// One that fails is rolled back and logged: the others are not held by it. Its registrations stay
	// unmarked, and it is tried again the next day.
	private function tellAboutRegs($tournament_id)
	{
		try
		{
			// The registrations themselves, not only how many: only these are marked as told about below.
			// One that comes while the managers are being told waits for the next day - all of them marked
			// at once would mark it too, and nobody would ever be told about it.
			$query = new DbQuery(
				'SELECT tu.user_id, t.name_id, t.club_id'.
				' FROM tournament_regs tu'.
				' JOIN tournaments t ON t.id = tu.tournament_id'.
				' WHERE (tu.flags & '.(USER_TOURNAMENT_FLAG_NOT_ACCEPTED | USER_TOURNAMENT_MANAGER_NOTIFIED).') = '.USER_TOURNAMENT_FLAG_NOT_ACCEPTED.
				' AND tu.tournament_id = ?', $tournament_id);
			$user_ids = array();
			$tournament_name_id = 0;
			$club_id = 0;
			while ($row = $query->next())
			{
				$user_ids[] = (int)$row[0];
				$tournament_name_id = (int)$row[1];
				$club_id = (int)$row[2];
			}
			if (count($user_ids) == 0)
			{
				return;
			}
			$new_regs = count($user_ids);

			Db::begin();
			// The managers of the tournament; if it has none, the managers of the club. A manager without
			// an email does not count: notify() makes nothing for them (they cannot sign in), and the club
			// would not be told either - the registrations are marked as told below.
			// If neither has a manager with an email (imported accounts, the MWT ones that alter243 left
			// without the made-up address), the administrators are told: marked as told with nobody told,
			// the registrations would wait for ever with nobody knowing. $notified - the notifications
			// really made: notify() makes none for a user without an email.
			$notified = 0;
			$query = new DbQuery(
				'SELECT u.id, u.def_lang'.
				' FROM tournament_regs tu'.
				' JOIN users u ON u.id = tu.user_id'.
				' WHERE (tu.flags & '.USER_PERM_MANAGER.') <> 0 AND tu.tournament_id = ? AND u.email <> \'\'', $tournament_id);
			while ($row = $query->next())
			{
				list ($manager_id, $manager_lang) = $row;
				$notified += sendTournamentRegNotification($tournament_id, $tournament_name_id, $manager_id, $manager_lang, $new_regs);
			}

			if ($notified == 0)
			{
				$query = new DbQuery(
					'SELECT u.id, u.def_lang'.
					' FROM club_regs cu'.
					' JOIN users u ON u.id = cu.user_id'.
					' WHERE (cu.flags & '.USER_PERM_MANAGER.') <> 0 AND cu.club_id = ? AND u.email <> \'\'', $club_id);
				while ($row = $query->next())
				{
					list ($manager_id, $manager_lang) = $row;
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
				$this->log('Tournament ' . $tournament_id . ': nobody to tell about ' . $new_regs . ' new registration(s)');
				return;
			}
			Db::exec(get_label('registration'),
				'UPDATE tournament_regs SET flags = flags | ' . USER_TOURNAMENT_MANAGER_NOTIFIED .
				' WHERE tournament_id = ? AND user_id IN (' . implode(',', $user_ids) . ')', $tournament_id);
			Db::commit();
			$this->log('Tournament ' . $tournament_id . ': ' . $notified . ' notification(s) about ' . $new_regs . ' new registration(s)');
		}
		catch (Throwable $ex)
		{
			Db::rollback();
			Exc::log($ex, true);
			$this->error('Tournament ' . $tournament_id . ': ' . $ex->getMessage());
		}
	}

	//-------------------------------------------------------------------------------------------------------
	// SendEmails.mailings - the mailings of the clubs about their events, due now: a notification to each
	// player it is for.
	//-------------------------------------------------------------------------------------------------------
	function mailings_task_start()
	{
		$this->vars->last_mailing_id = 0; // the mailings up to this one are done by this task
		$this->vars->mailing_id = 0; // the one being done; 0 - none, the next one is taken
		$this->vars->user_id = 0; // its recipients up to this one are done
		$this->vars->selected = 0; // how many recipients of it the task has found
	}

	// A mailing is done in batches of its recipients, by their ids: one that fails is not among the
	// recipients and is tried again by the next run, but not by the next batch.
	function mailings_task($items_count)
	{
		if ($this->mailingNotificationsLeft <= 0)
		{
			// The rest is for the next run. It starts the task anew and does not find those that have
			// got it already (event_mailing_recipients).
			return 0;
		}

		if ($this->vars->mailing_id == 0)
		{
			$query = new DbQuery(
				'SELECT ee.id FROM event_mailings ee' .
				' JOIN events e ON e.id = ee.event_id' .
				' WHERE ee.status IN (' . MAILING_WAITING . ', ' . MAILING_SENDING . ')' .
				' AND e.start_time - ee.send_time <= UNIX_TIMESTAMP()' .
				' AND ee.id > ?' .
				' ORDER BY ee.id LIMIT 1', $this->vars->last_mailing_id);
			if (!($row = $query->next()))
			{
				return 0;
			}
			$this->vars->mailing_id = (int)$row[0];
			$this->vars->user_id = 0;
			$this->vars->selected = 0;
		}
		$mailing_id = $this->vars->mailing_id;

		$count = 0;
		$finished = true;
		// A mailing that fails is rolled back and logged, and the others go on.
		try
		{
			$row = Db::record(get_label('mailing'),
				'SELECT ee.type, ee.langs, ee.flags, e.id, e.name_id, e.start_time, a.address, i.timezone, c.id, c.name_id, ee.status'.
				' FROM event_mailings ee' .
				' JOIN events e ON e.id = ee.event_id' .
				' JOIN addresses a ON a.id = e.address_id' .
				' JOIN clubs c ON c.id = e.club_id' .
				' JOIN cities i ON i.id = a.city_id' .
				' WHERE ee.id = ?', $mailing_id);
			$e = new stdClass();
			list(
				$mailing_type, $mailing_langs, $mailing_flags,
				$e->event_id, $e->event_name_id, $e->start_time, $e->address, $e->timezone, $club_id,
				$e->club_name_id, $mailing_status) = $row;

			// Unless it has been canceled since it was taken: then there is nothing more to do with it.
			if ($mailing_status == MAILING_WAITING || $mailing_status == MAILING_SENDING)
			{
				// $selected: whoever the query found to send it to; $count: whoever got it. They differ
				// when some failed - those are still to be sent it, so the mailing is not complete.
				$selected = 0;
				$limit = min((int)$items_count, $this->mailingNotificationsLeft);
				$to_flags = ($mailing_flags & MAILING_FLAG_TO_ALL);
				if ($to_flags != 0)
				{
					$event_id = $e->event_id;
					// The members of the club who know one of the languages of the mailing, and have not got
					// it yet. Every one of them, whatever their role: a notification is not an email, and the
					// email - the daily one - is what a user turns off. One who joined the club from their
					// profile has no role in it at all (USER_CLUB_NEW_PLAYER_FLAGS), and wants to know about
					// its games as well. But not one without an email: notify() would make nothing for them
					// (they cannot sign in), and they would not take the places of this run.
					$condition = new SQL('u.email <> \'\'' .
						' AND (u.languages & ?) <> 0' .
						' AND uc.club_id = ?' .
						' AND u.id > ?' .
						' AND u.id NOT IN (SELECT user_id FROM event_mailing_recipients WHERE mailing_id = ?)',
						$mailing_langs, $club_id, $this->vars->user_id, $mailing_id);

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

					$query = new DbQuery(
						'SELECT u.id, u.def_lang, u.languages'.
						' FROM club_regs uc'.
						' JOIN users u ON u.id = uc.user_id'.
						' WHERE ', $condition);
					$query->add(' ORDER BY u.id LIMIT ' . $limit);
					$recipients = array();
					while ($row = $query->next())
					{
						$recipients[] = $row;
					}
					$selected = count($recipients);

					// An invitation goes as usual; that an event is canceled, moved or back again - urgently.
					$priority = ($mailing_type == EVENT_EMAIL_INVITE) ? NOTIFICATION_PRIORITY_NORMAL : NOTIFICATION_PRIORITY_URGENT;

					// The text is the same for everybody of one language: made once for each.
					$texts = array();
					foreach ($recipients as $recipient)
					{
						list($user_id, $user_lang, $user_langs) = $recipient;
						$this->vars->user_id = (int)$user_id;
						$user_lang = get_event_email_lang($user_lang, $user_langs);
						// One that fails is rolled back and logged: the task goes on with the others, and
						// does not stop on the same one every hour - the order is the same every time. It
						// is not among the recipients, so the next run tries it again.
						try
						{
							if (!isset($texts[$user_lang]))
							{
								$timezone = date_default_timezone_get();
								$texts[$user_lang] = in_lang($user_lang, function() use ($mailing_type, $e)
								{
									global $_lang;
									// The names are written in the language of the notification, like the date.
									return event_mailing_text($mailing_type, $e->event_id,
										notification_name_of($e->event_name_id, $_lang), notification_name_of($e->club_name_id, $_lang),
										$e->start_time, $e->timezone, $e->address);
								});
								// format_date() leaves the time zone of the event for the default one: the times in the
								// log are of the time zone of the updater.
								date_default_timezone_set($timezone);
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
							$this->error('Mailing ' . $mailing_id . ', user ' . $user_id . ': ' . $ex->getMessage());
							continue;
						}
						++$count;
						--$this->mailingNotificationsLeft;
					}
					if ($count > 0)
					{
						$this->log($count . ' notification(s) of the mailing ' . $mailing_id . ' about the event ' . $event_id);
					}
					// As many as asked for: there may be more of them, for the next batch.
					$finished = ($selected < $limit);
				}
				$this->vars->selected += $selected;

				// Right after its notifications are committed. Nobody to send it to - the task found
				// nobody from its first recipient on - it is complete; otherwise it is being sent, and the
				// next run sees whether anybody is left. Not by $count: when everybody it found this time
				// failed - the last one or two of a canceled event, in a deadlock with a game being saved
				// - $count is 0 and they are still to be told; the next run tries them again. One that
				// fails every time keeps it being sent, and is in the log every hour.
				if ($finished && $this->vars->selected == 0)
				{
					Db::begin();
					Db::exec(get_label('email'), 'UPDATE event_mailings SET status = ' . MAILING_COMPLETE . ' WHERE id = ?', $mailing_id);
					if (Db::affected_rows() > 0)
					{
						db_log(LOG_OBJECT_EVENT_MAILINGS, 'sending complete', NULL, $mailing_id, $club_id);
						$this->log('Mailing ' . $mailing_id . ' about the event ' . $e->event_id . ' is complete');
					}
					Db::commit();
				}
				else if ($selected > 0)
				{
					Db::begin();
					Db::exec(get_label('email'), 'UPDATE event_mailings SET status = ' . MAILING_SENDING . ', send_count = send_count + ? WHERE id = ?', $count, $mailing_id);
					Db::commit();
				}
			}
		}
		catch (Throwable $ex)
		{
			Db::rollback();
			Exc::log($ex, true);
			$this->error('Mailing ' . $mailing_id . ': ' . $ex->getMessage());
			$finished = true;
		}

		if ($finished)
		{
			$this->vars->last_mailing_id = $mailing_id;
			$this->vars->mailing_id = 0;
			$this->vars->user_id = 0;
			$this->vars->selected = 0;
		}
		// Not 0 even when nobody got it: the task is not over, the next mailing may be due.
		return max($count, 1);
	}

	//-------------------------------------------------------------------------------------------------------
	// SendEmails.photos - the photos the users were tagged on since the last run: one notification for each
	// user, with the photos as links.
	//-------------------------------------------------------------------------------------------------------
	function photos_task_start()
	{
		$this->vars->user_id = 0;
	}

	function photos_task($items_count)
	{
		$query = new DbQuery(
			'SELECT DISTINCT user_id FROM user_photos' .
			' WHERE email_sent = FALSE AND tag = TRUE AND user_id > ?' .
			' ORDER BY user_id LIMIT ' . (int)$items_count, $this->vars->user_id);
		$user_ids = array();
		while ($row = $query->next())
		{
			$user_ids[] = (int)$row[0];
		}
		foreach ($user_ids as $user_id)
		{
			$this->vars->user_id = $user_id;
			$this->tellAboutPhotos($user_id);
		}
		return count($user_ids);
	}

	// One that fails is rolled back and logged; its photos stay unmarked for the next run.
	private function tellAboutPhotos($user_id)
	{
		try
		{
			$query = new DbQuery(
				'SELECT u.def_lang, p.photo_id'.
				' FROM user_photos p'.
				' JOIN users u ON u.id = p.user_id'.
				' WHERE p.user_id = ? AND p.email_sent = FALSE AND p.tag = TRUE'.
				' ORDER BY p.photo_id', $user_id);
			$user_lang = 0;
			$photo_ids = array();
			while ($row = $query->next())
			{
				$user_lang = $row[0];
				$photo_ids[] = (int)$row[1];
			}
			if (count($photo_ids) == 0)
			{
				return;
			}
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
			$this->error('Photos of user ' . $user_id . ': ' . $ex->getMessage());
		}
	}

	//-------------------------------------------------------------------------------------------------------
	// SendEmails.telegram - the notifications that wait for Telegram, one message a user.
	//-------------------------------------------------------------------------------------------------------
	// Before the daily emails: Telegram has no limit of the hosting, and what is made by the tasks above - the
	// mailings, the photos - goes there in the same run. See send_telegram_digests().
	function telegram_task($items_count)
	{
		try
		{
			$sent = send_telegram_digests(TELEGRAM_DIGESTS_PER_RUN, function($message)
			{
				$this->error($message);
			});
			if ($sent > 0)
			{
				$this->log($sent . ' Telegram message(s) of the notifications sent');
			}
		}
		catch (Throwable $ex)
		{
			Db::rollback();
			Exc::log($ex, true);
			$this->error($ex->getMessage());
		}
		return 0;
	}

	//-------------------------------------------------------------------------------------------------------
	// SendEmails.digests - the daily emails of the notifications, as many as the hosting lets this run send.
	//-------------------------------------------------------------------------------------------------------
	// Once a run, in one batch: each email is sent and marked on its own - see send_notification_digests().
	//
	// MAX_EMAILS is for an hour, not for a run: the script is open over HTTP as well, and the lock keeps
	// only runs that overlap apart. Five runs in an hour - a crawler, somebody reloading the page - would
	// send five times as many, the hosting would refuse them, and their users would wait a day. So what
	// the runs of the last MAX_EMAILS_WINDOW seconds have sent is taken off: the codes of the daily
	// emails in emails, written as each is sent - and of the urgent ones, sent at once (notify_urgent()). Most of those that failed are not there
	// (_digest_failures()); the few that keep their codes are counted as sent, which only errs on the
	// safe side.
	function digests_task($items_count)
	{
		try
		{
			list($sent_recently) = Db::record(get_label('email'),
				'SELECT COUNT(*) FROM emails WHERE obj IN (' . EMAIL_OBJ_DIGEST . ', ' . EMAIL_OBJ_NOTIFICATION . ') AND send_time > ?', time() - MAX_EMAILS_WINDOW);
			$max = MAX_EMAILS - (int)$sent_recently;
			$digests = send_notification_digests($max, function($message)
			{
				$this->error($message);
			});
			if ($digests > 0)
			{
				$this->log($digests . ' daily email(s) of the notifications sent, ' . $max . ' allowed');
			}
		}
		catch (Throwable $ex)
		{
			Db::rollback();
			Exc::log($ex, true);
			$this->error($ex->getMessage());
		}
		// Done: the next emails are for the next run.
		return 0;
	}
}

$updater = new SendEmails();
$updater->run();

?>
