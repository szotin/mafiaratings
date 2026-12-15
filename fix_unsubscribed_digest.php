<?php

require_once 'include/updater.php';

//-------------------------------------------------------------------------------------------------------
// Turns the daily email back on for those alter243 turned it off for without their having said no.
//
// alter243 turned the daily email (0x100) off for whoever had a membership of a club without the
// subscription to its mailings (0x10 of club_regs), taking it for an "unsubscribed" of theirs. Not
// every one was: a manager of the club could unsubscribe a member (the unsubscribe op of api/ops/user.php,
// removed now), and the oldest memberships may have come without the bit from the migrations that made
// club_regs (alter32, alter50). The log tells: who unsubscribed, from which club, and who did it.
//
// For each user alter243 turned the email off for (alter243_users_backup has 0x100, users has not) the
// memberships it went by are those not in alter243_club_regs_backup, which keeps the subscribed ones.
// The last "subscribed"/"unsubscribed" of each of them is looked for in the log table and in the backups
// of it the garbage collector made (bak/logs_backup_*.zip, *.sql). Then:
//
//   self    - unsubscribed by the user - signed in as themselves, or by the link of an email: their own
//             no. The email stays off.
//   manager - unsubscribed, but by somebody else, and never by themselves. Turned back on.
//   unknown - nothing in the log. Turned back on, unless -keep_unknown (keep_unknown=1).
//   later   - turned the email off themselves after alter243 - or one alter243 did not turn it off for:
//             an administrator, a manager, one with no membership without the subscription. Left alone.
//
// Turned back on, the notifications made since alter243 go into the email as well: as if it had never
// been turned off. The statement that turns them off again goes to logs/fix_unsubscribed_digest.backup.sql
// first. The log names the users by their ids only. Running it twice changes nothing the second time.
//
//     php fix_unsubscribed_digest.php -test -log_level 3 -dry
//     php fix_unsubscribed_digest.php -test -log_level 3
//
//     fix_unsubscribed_digest.php?dry=1&time=300
//     fix_unsubscribed_digest.php?time=300
//
// -dry (or dry=1) reports what would change without writing anything. time=300: the backups of the log
// are read in one go, and the 30 seconds a run from the browser gets by default may not be enough.
//-------------------------------------------------------------------------------------------------------
class FixUnsubscribedDigest extends Updater
{
	private $dryRun = false;
	private $keepUnknown = false;

	function __construct()
	{
		parent::__construct(__FILE__);

		if (isset($_SERVER['HTTP_HOST']))
		{
			initiate_session();
			check_permissions(PERMISSION_ADMIN);
		}

		if (isset($_REQUEST['dry']))
		{
			$this->dryRun = (bool)$_REQUEST['dry'];
		}
		if (isset($_REQUEST['keep_unknown']))
		{
			$this->keepUnknown = (bool)$_REQUEST['keep_unknown'];
		}
		if (isset($_SERVER['argv']))
		{
			foreach ($_SERVER['argv'] as $arg)
			{
				if ($arg == '-dry')
				{
					$this->dryRun = true;
				}
				else if ($arg == '-keep_unknown')
				{
					$this->keepUnknown = true;
				}
			}
		}
	}

	function users_task_start()
	{
		$this->vars->done = false;
		if ($this->dryRun)
		{
			$this->log('DRY RUN - nothing will be written.');
		}
	}

	// All of it in one batch: what is read from the backups of the log is too much to keep between batches.
	function users_task($items_count)
	{
		if ($this->vars->done)
		{
			return 0;
		}
		$this->vars->done = true;

		// When alter243 ran: when it made its backup.
		$query = new DbQuery('SELECT UNIX_TIMESTAMP(CREATE_TIME) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = \'alter243_users_backup\'');
		if (!($row = $query->next()) || is_null($row[0]))
		{
			throw new Exc('alter243_users_backup is not there: there is nothing to tell who alter243 turned the email off for.');
		}
		$migration_time = (int)$row[0];
		$this->log('alter243 ran at ' . date('Y-m-d H:i:s', $migration_time) . '.');

		// Whom it turned the email off for, and who has not turned it back on since.
		$users = array(); // user id => array of club ids of the memberships without the subscription
		$query = new DbQuery(
			'SELECT b.id FROM alter243_users_backup b JOIN users u ON u.id = b.id' .
			' WHERE (b.flags & ' . USER_FLAG_NOTIFY . ') <> 0 AND (u.flags & ' . USER_FLAG_NOTIFY . ') = 0 AND u.email <> \'\'');
		while ($row = $query->next())
		{
			$users[(int)$row[0]] = array();
		}
		$this->log('The daily email was on before alter243 and is off now: ' . count($users) . ' user(s).');
		if (count($users) == 0)
		{
			return 1;
		}

		$query = new DbQuery(
			'SELECT r.user_id, r.club_id FROM club_regs r JOIN alter243_users_backup b ON b.id = r.user_id' .
			' WHERE (b.flags & ' . USER_FLAG_NOTIFY . ') <> 0' .
			' AND NOT EXISTS (SELECT 1 FROM alter243_club_regs_backup s WHERE s.user_id = r.user_id AND s.club_id = r.club_id)');
		while ($row = $query->next())
		{
			$user_id = (int)$row[0];
			if (isset($users[$user_id]))
			{
				$users[$user_id][] = (int)$row[1];
			}
		}

		// Who turned it off themselves after alter243: by the link of an email (unsubscribe.php logs it) - or
		// in the settings of the account, which is not told apart in the log; but alter243 did not turn it
		// off for those it left alone - the administrators and the managers, and whoever had no membership
		// without the subscription - so it was them.
		$later = array();
		$query = new DbQuery('SELECT DISTINCT obj_id FROM log WHERE obj = \'user\' AND message = \'unsubscribed from notifications\' AND time >= ?', $migration_time);
		while ($row = $query->next())
		{
			if (isset($users[(int)$row[0]]))
			{
				$later[(int)$row[0]] = true;
			}
		}
		$query = new DbQuery(
			'SELECT b.id FROM alter243_users_backup b WHERE (b.flags & ' . USER_FLAG_NOTIFY . ') <> 0 AND ((b.flags & 0x8) <> 0' .
			' OR EXISTS (SELECT 1 FROM club_regs r WHERE r.user_id = b.id AND (r.flags & 0x4) <> 0)' .
			' OR EXISTS (SELECT 1 FROM league_managers lm WHERE lm.user_id = b.id AND (lm.flags & 0x4) <> 0)' .
			' OR EXISTS (SELECT 1 FROM tournament_regs t WHERE t.user_id = b.id AND (t.flags & 0x4) <> 0)' .
			' OR EXISTS (SELECT 1 FROM series_regs s WHERE s.user_id = b.id AND (s.flags & 0x4) <> 0))');
		while ($row = $query->next())
		{
			if (isset($users[(int)$row[0]]))
			{
				$later[(int)$row[0]] = true;
			}
		}
		foreach ($users as $user_id => $club_ids)
		{
			if (count($club_ids) == 0)
			{
				$later[$user_id] = true;
			}
		}

		// The last "subscribed" or "unsubscribed" of each membership: user id => club id => array(time, message, actor).
		$events = array();
		$query = new DbQuery('SELECT obj_id, club_id, time, message, user_id FROM log WHERE obj = \'user\' AND message IN (\'subscribed\', \'unsubscribed\')');
		while ($row = $query->next())
		{
			$this->_event($events, $users, $row[0], $row[1], $row[2], $row[3], $row[4]);
		}
		$sources = 0;
		foreach (glob(__DIR__ . '/bak/logs_backup_*.zip') as $zip_name)
		{
			$zip = new ZipArchive();
			if ($zip->open($zip_name) !== true)
			{
				throw new Exc('Can not open ' . basename($zip_name));
			}
			for ($i = 0; $i < $zip->numFiles; ++$i)
			{
				$name = $zip->getNameIndex($i);
				if (substr($name, -4) == '.sql')
				{
					$stream = $zip->getStream($name);
					if ($stream === false)
					{
						throw new Exc('Can not read ' . $name . ' in ' . basename($zip_name));
					}
					$this->_read_backup($stream, $events, $users);
					fclose($stream);
					++$sources;
				}
			}
			$zip->close();
		}
		foreach (glob(__DIR__ . '/bak/logs_backup_*.sql') as $sql_name)
		{
			$stream = fopen($sql_name, 'r');
			if ($stream === false)
			{
				throw new Exc('Can not read ' . basename($sql_name));
			}
			$this->_read_backup($stream, $events, $users);
			fclose($stream);
			++$sources;
		}
		$this->log('Read the log table and ' . $sources . ' backup(s) of it.');

		$groups = array('self' => array(), 'manager' => array(), 'unknown' => array(), 'later' => array());
		foreach ($users as $user_id => $club_ids)
		{
			if (isset($later[$user_id]))
			{
				$groups['later'][] = $user_id;
				continue;
			}
			$group = 'unknown';
			foreach ($club_ids as $club_id)
			{
				if (!isset($events[$user_id][$club_id]))
				{
					continue;
				}
				list($time, $message, $actor) = $events[$user_id][$club_id];
				if ($message != 'unsubscribed')
				{
					continue;
				}
				// By the link of an email nobody may be signed in.
				if (is_null($actor) || $actor == $user_id)
				{
					$group = 'self';
					break;
				}
				$group = 'manager';
			}
			$groups[$group][] = $user_id;
		}

		$restore = $groups['manager'];
		if (!$this->keepUnknown)
		{
			$restore = array_merge($restore, $groups['unknown']);
		}
		sort($restore);

		$this->log('Unsubscribed by themselves - the email stays off: ' . count($groups['self']) . '.');
		$this->log('Unsubscribed by somebody else only - turned back on: ' . count($groups['manager']) . ' (ids ' . implode(',', $groups['manager']) . ').');
		$this->log('Nothing in the log - ' . ($this->keepUnknown ? 'left off (keep_unknown)' : 'turned back on') . ': ' . count($groups['unknown']) . ' (ids ' . implode(',', $groups['unknown']) . ').');
		$this->log('Turned it off themselves after alter243 - left alone: ' . count($groups['later']) . '.');

		if (count($restore) == 0)
		{
			$this->log('Nobody to turn the email back on for.');
			return 1;
		}
		if ($this->dryRun)
		{
			$this->log('Would turn the daily email back on for ' . count($restore) . ' user(s).');
			return 1;
		}

		$in = implode(',', $restore);
		$backup =
			'-- ' . date('Y-m-d H:i:s') . ': turned back on by fix_unsubscribed_digest.php' . "\n" .
			'UPDATE users SET flags = flags & ~' . USER_FLAG_NOTIFY . ' WHERE id IN (' . $in . ");\n" .
			'UPDATE notifications SET email_time = 0 WHERE user_id IN (' . $in . ') AND email_time IS NULL AND time >= ' . $migration_time . ";\n";
		if (file_put_contents($this->_backup_file(), $backup, FILE_APPEND | LOCK_EX) === false)
		{
			throw new Exc('Can not write ' . $this->_backup_file());
		}

		Db::begin();
		Db::exec(get_label('user'), 'UPDATE users SET flags = flags | ' . USER_FLAG_NOTIFY . ' WHERE id IN (' . $in . ')');
		$users_changed = Db::affected_rows();
		// The notifications made while it was off were not for the email (notify()): they are now.
		Db::exec(get_label('notification'), 'UPDATE notifications SET email_time = NULL WHERE user_id IN (' . $in . ') AND email_time = 0 AND time >= ?', $migration_time);
		$notifications_changed = Db::affected_rows();
		Db::commit();
		$this->log('Turned the daily email back on for ' . $users_changed . ' user(s); ' . $notifications_changed . ' notification(s) made since alter243 go into the email.');
		return 1;
	}

	// One "subscribed"/"unsubscribed" of the log, kept if it is of a user that matters and the latest
	// for that membership so far.
	private function _event(&$events, $users, $user_id, $club_id, $time, $message, $actor)
	{
		if (is_null($user_id) || is_null($club_id) || !isset($users[(int)$user_id]))
		{
			return;
		}
		$user_id = (int)$user_id;
		$club_id = (int)$club_id;
		$time = (int)$time;
		if (!isset($events[$user_id][$club_id]) || $events[$user_id][$club_id][0] <= $time)
		{
			$events[$user_id][$club_id] = array($time, $message, is_null($actor) ? NULL : (int)$actor);
		}
	}

	// A backup of the log table, as the garbage collector writes it: INSERT INTO `log` (`col`, ...) VALUES
	// and then a row a line. Only the rows that say "subscribed" are parsed.
	private function _read_backup($stream, &$events, $users)
	{
		$cols = NULL;
		while (($line = fgets($stream)) !== false)
		{
			if (strncmp($line, 'INSERT INTO `log` (', 19) == 0)
			{
				if (!preg_match('/^INSERT INTO `log` \(([^)]*)\)/', $line, $m))
				{
					throw new Exc('Can not read the columns of a backup of the log.');
				}
				$cols = array_flip(array_map(function($c) { return trim($c, " `"); }, explode(',', $m[1])));
				continue;
			}
			if (is_null($cols) || strpos($line, "subscribed'") === false)
			{
				continue;
			}
			if (!preg_match_all("/NULL|'((?:[^'\\\\]|\\\\.)*)'/s", $line, $m, PREG_SET_ORDER) || count($m) != count($cols))
			{
				continue;
			}
			$values = array();
			foreach ($m as $v)
			{
				$values[] = ($v[0] == 'NULL') ? NULL : stripslashes($v[1]);
			}
			$message = $values[$cols['message']];
			if ($values[$cols['obj']] != 'user' || ($message != 'subscribed' && $message != 'unsubscribed'))
			{
				continue;
			}
			$this->_event($events, $users, $values[$cols['obj_id']], $values[$cols['club_id']], $values[$cols['time']], $message, $values[$cols['user_id']]);
		}
	}

	private function _backup_file()
	{
		return __DIR__ . '/logs/fix_unsubscribed_digest.backup.sql';
	}
}

$updater = new FixUnsubscribedDigest();
$updater->run();

?>
