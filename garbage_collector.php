<?php

require_once 'include/updater.php';
require_once 'include/game.php';
require_once 'include/notification.php';
require_once 'include/names.php';

define('ONE_YEAR', 31536000);
define('ONE_WEEK', 604800);
define('ONE_DAY', 86400);
define('ONE_MONTH', ONE_DAY * 30);
define('THREE_MONTHS', ONE_DAY * 90);

define('CLUB_IDLE_TIME', 60 * 60 * 24 * 365); // one year
define('SESSION_EMPTY_LIFETIME', 60 * 60 * 3); // three hours: how long an empty session is kept - see sessions_task

class GarbageCollector extends Updater
{
	function __construct()
	{
		parent::__construct(__FILE__);
	}
	
	//-------------------------------------------------------------------------------------------------------
	// GarbageCollector.incomplete_games
	//-------------------------------------------------------------------------------------------------------
	function incomplete_games_task($items_count)
	{
		if (!isset($this->vars->event_id))
		{
			$this->vars->event_id = 0;
		}
		if (!isset($this->vars->table_num))
		{
			$this->vars->table_num = 0;
		}
		if (!isset($this->vars->game_num))
		{
			$this->vars->game_num = 0;
		}
		
		Db::begin();
		$count = 0;
		$query = new DbQuery(
			'SELECT event_id, table_num, game_num, game, start_time'.
			' FROM current_games'.
			' WHERE event_id > ? OR (event_id = ? AND (table_num > ? OR (table_num = ? AND game_num > ?)))'.
			' ORDER BY event_id, table_num, game_num'.
			' LIMIT '.$items_count, 
			$this->vars->event_id, $this->vars->event_id, $this->vars->table_num, $this->vars->table_num, $this->vars->game_num);
		while ($row = $query->next())
		{
			list ($this->vars->event_id, $this->vars->table_num, $this->vars->game_num, $json, $row_start_time) = $row;
			$json = json_decode($json);
			
			$start_time = 0;
			if (isset($json->startTime))
			{
				$start_time = $json->startTime;
			}
			
			// How long an unfinished game is kept, by how far it got and so by what is in it.
			//
			// A screen that was opened and never played on holds nothing at all - a fortnight, as
			// it always has. A game abandoned halfway cannot be written down as it stands: it would
			// have to be played again, so after a month it is only taking up room. A game that was
			// played out and never written down is the one worth keeping, because the result is in
			// there and the players it belongs to are still waiting for it - but it too was being
			// kept for a year, and a year of them simply piles up. Three months is long enough for
			// anybody who means to finish one to have finished it.
			//
			// The test game of a table is there for setting a broadcast up and goes TEST_GAME_LIFETIME
			// after it was opened, whatever is in it - it has nobody waiting for it. Its own column
			// is what it is timed by: the same moment the broadcast stops seeing it.
			if ($this->vars->game_num == GAME_NUM_TEST)
			{
				$start_time = (int)$row_start_time;
				$timeout = TEST_GAME_LIFETIME;
			}
			else if (!isset($json->time))
			{
				$timeout = ONE_WEEK * 2;
			}
			else if (isset($json->time->time) && $json->time->time == GAMETIME_END)
			{
				$timeout = THREE_MONTHS;
			}
			else
			{
				$timeout = ONE_MONTH;
			}
			
			if ($start_time + $timeout < time())
			{
				Db::exec('game', 'DELETE FROM current_games WHERE event_id = ? AND table_num = ? AND game_num = ?', $this->vars->event_id, $this->vars->table_num, $this->vars->game_num);
				$this->log('Deleted the game '.$this->vars->game_num.' table '.$this->vars->table_num.' from the event '.$this->vars->event_id);
			}
			++$count;
		}
		Db::commit();
		return $count;
	}

	//-------------------------------------------------------------------------------------------------------
	// GarbageCollector.no_players_games
	//-------------------------------------------------------------------------------------------------------
	function no_players_games_task($items_count)
	{
		if (!isset($this->vars->game_id))
		{
			$this->vars->game_id = 0;
		}
		
		$games = array();
		$query = new DbQuery(
			'SELECT g.id, g.end_time, COUNT(p.user_id) as uid'.
			' FROM games g'.
			' LEFT OUTER JOIN players p ON p.game_id = g.id'.
			' WHERE g.end_time < UNIX_TIMESTAMP() - '.(ONE_WEEK * 2).' AND g.id > ?'.
			' GROUP BY g.id'.
			' HAVING uid = 0'.
			' ORDER BY g.id'.
			' LIMIT '.$items_count,
			$this->vars->game_id);
		while ($row = $query->next())
		{
			$games[] = array((int)$row[0], (int)$row[1]);
		}

		// Each game on its own. Everything that refers to a game has to go before it can, and one
		// that still could not be deleted is written down and passed over: it used to stop the task
		// on the same game every hour, and with it every task after this one, for weeks.
		$count = 0;
		foreach ($games as $game)
		{
			list ($game_id, $end_time) = $game;
			$this->vars->game_id = $game_id;
			++$count;
			try
			{
				Db::begin();
				Db::exec(get_label('game'), 'DELETE FROM objections WHERE game_id = ?', $game_id);
				Db::exec(get_label('game'), 'DELETE FROM game_issues WHERE game_id = ?', $game_id);
				Db::exec(get_label('game'), 'DELETE FROM mr_bonus_stats WHERE game_id = ?', $game_id);
				Db::exec(get_label('game'), 'DELETE FROM game_comments WHERE game_id = ?', $game_id);
				Db::exec(get_label('game'), 'DELETE FROM mwt_games WHERE game_id = ?', $game_id);
				// A rating rebuild waiting to start from this game starts from the one before it instead,
				// as when a game day is deleted.
				$prev_game_id = NULL;
				$query = new DbQuery('SELECT id FROM games WHERE end_time < ? OR (end_time = ? AND id < ?) ORDER BY end_time DESC, id DESC LIMIT 1', $end_time, $end_time, $game_id);
				if ($row = $query->next())
				{
					$prev_game_id = (int)$row[0];
				}
				Db::exec(get_label('game'), 'UPDATE rebuild_ratings SET game_id = ? WHERE game_id = ?', $prev_game_id, $game_id);
				Db::exec(get_label('game'), 'DELETE FROM games WHERE id = ?', $game_id);
				Db::commit();
				$this->log('Deleted the game #' . $game_id);
			}
			catch (Exception $e)
			{
				Db::rollback();
				$this->error('Unable to delete the game #' . $game_id . ': ' . $e->getMessage() . ' ' . (method_exists($e, 'get_details') ? $e->get_details() : ''));
			}
			if (!$this->canDoOneMoreItem())
			{
				break;
			}
		}
		return $count;
	}

	//-------------------------------------------------------------------------------------------------------
	// GarbageCollector.sessions
	//
	// The sessions that hold nothing but what a page keeps for its own convenience - the language, the
	// trail of the back button - and that nobody has touched for SESSION_EMPTY_LIFETIME. Robots that keep
	// their cookies and pass for browsers leave one for every page they read, well over a hundred thousand
	// a day, and PHP would keep each for the ninety days a session lives. Somebody who comes back after
	// that only finds the back button starting over; a session with a login or anything else in it is
	// not touched.
	//
	// The folder is read in one pass across the runs: vars->position is how many of its entries have
	// been gone through, and the pass starts again from the top once it reaches the end.
	//
	// Within a run the folder stays open from one batch to the next ($sessions_handle), and the entries
	// already gone through are skipped only once, when a run opens it. Opened and skipped to the position
	// anew for every batch, as it was, a folder of a million and a half files was read a million and a
	// half entries deep again for each batch of a few thousand, the run ended before it got far, and the
	// folder only grew (December 2026).
	//-------------------------------------------------------------------------------------------------------
	private $sessions_handle = false;

	function sessions_task($items_count)
	{
		if (!isset($this->vars->position))
		{
			$this->vars->position = 0;
			$this->vars->deleted = 0;
		}

		$dir = get_session_dir();
		if ($this->sessions_handle === false)
		{
			$this->sessions_handle = opendir($dir);
			if ($this->sessions_handle === false)
			{
				$this->error('Unable to open the session folder ' . $dir);
				return 0;
			}
			// What this pass has deleted is no longer in the folder: skipping all of position would skip as
			// many files that have not been looked at yet - half the folder on a pass that deletes half.
			$skip = $this->vars->position - $this->vars->deleted;
			for ($i = 0; $i < $skip; ++$i)
			{
				if (readdir($this->sessions_handle) === false)
				{
					break;
				}
			}
		}
		$handle = $this->sessions_handle;

		$too_old = time() - SESSION_EMPTY_LIFETIME;
		$keep = session_convenience_keys();
		$count = 0;
		$end = false;
		while ($count < $items_count)
		{
			// The batch is cut short when the run is out of time. The size of a batch is guessed from how
			// long the files took before, and a disk slower than then made a batch outlast the run: the
			// run was killed in the middle of it and its position never written down, so the next one
			// began from the same place again.
			if (($count & 1023) == 1023 && $this->timeLeft() <= 0)
			{
				break;
			}
			$name = readdir($handle);
			if ($name === false)
			{
				$end = true;
				break;
			}
			++$this->vars->position;
			++$count;
			if (strncmp($name, 'sess_', 5) != 0)
			{
				continue;
			}
			$file = $dir . '/' . $name;
			$time = @filemtime($file);
			if ($time === false || $time >= $too_old)
			{
				continue;
			}
			$data = @file_get_contents($file);
			if ($data === false)
			{
				continue;
			}
			// The names of what a session holds, in PHP's own format: name|value, each value ending in
			// ; or }. A | inside a value can only add a name that is not on the list, which keeps the
			// session - it never makes one that holds something look empty.
			preg_match_all('/(?:^|[;}])([A-Za-z_][A-Za-z0-9_]*)\|/', $data, $matches);
			if (count(array_diff($matches[1], $keep)) == 0 && @unlink($file))
			{
				++$this->vars->deleted;
			}
		}
		if ($end)
		{
			// The end of the folder: the pass is over, and so is the task until the next run.
			$this->log('Deleted ' . $this->vars->deleted . ' empty sessions.');
			unset($this->vars->position);
			$this->sessions_run_end();
			return 0;
		}
		return $count;
	}

	function sessions_run_end()
	{
		if ($this->sessions_handle !== false)
		{
			closedir($this->sessions_handle);
			$this->sessions_handle = false;
		}
	}
	
	//-------------------------------------------------------------------------------------------------------
	// GarbageCollector.emails
	//-------------------------------------------------------------------------------------------------------
	function emails_task($items_count)
	{
		if (!isset($this->vars->user_id))
		{
			$this->vars->user_id = 0;
		}
		if (!isset($this->vars->code))
		{
			$this->vars->code = '';
		}
		
		Db::begin();
		$count = 0;
		$query = new DbQuery(
			'SELECT user_id, code'.
			' FROM emails'.
			' WHERE send_time < UNIX_TIMESTAMP() - '.ONE_YEAR.' AND (user_id > ? OR (user_id = ? AND code > ?))'.
			' ORDER BY user_id, code'.
			' LIMIT '.$items_count, 
			$this->vars->user_id, $this->vars->user_id, $this->vars->code);
		while ($row = $query->next())
		{
			list ($this->vars->user_id, $this->vars->code) = $row;
			Db::exec('email', 'DELETE FROM emails WHERE user_id = ? AND code = ?', $this->vars->user_id, $this->vars->code);
			++$count;
		}
		Db::commit();
		return $count;
	}
	
	//-------------------------------------------------------------------------------------------------------
	// GarbageCollector.notifications
	//-------------------------------------------------------------------------------------------------------
	// A notification is kept for three months, read or not: older than that it tells nothing anybody
	// would still act on.
	//
	// The oldest first, by id: there is no index on time, and a DELETE by time would read the whole
	// table every batch - and once more at the end, to find there is nothing left. The time of a
	// notification is when it was made (notify()), so the ids go in the order of the times: the first
	// one that is not old enough ends the task.
	function notifications_task($items_count)
	{
		$query = new DbQuery('SELECT id, time FROM notifications ORDER BY id LIMIT ' . (int)$items_count);
		$ids = array();
		while ($row = $query->next())
		{
			list ($id, $time) = $row;
			if ($time >= time() - THREE_MONTHS)
			{
				break;
			}
			$ids[] = (int)$id;
		}
		if (count($ids) == 0)
		{
			return 0;
		}
		Db::begin();
		Db::exec(get_label('notification'), 'DELETE FROM notifications WHERE id IN (' . implode(',', $ids) . ')');
		Db::commit();
		return count($ids);
	}

	//-------------------------------------------------------------------------------------------------------
	// GarbageCollector.names
	//-------------------------------------------------------------------------------------------------------
	// The names of the table names: first those that nothing uses are deleted - a club or a tournament
	// renamed leaves its old name behind - and then the languages of the rest are checked.
	//
	// The rows of a name together cover every language (DB_ALL_LANGS): Names gives its first one all the
	// languages the others do not have. So a name is always found in the language asked - a query joins
	// names by the language of the page. A name written some other way, long ago, may miss some; they
	// are given to its main row - the one Names reads first (ORDER BY langs DESC), as Names itself would
	// give them. Not to the English row, though English would be read by more: the set of rows would
	// then differ from the one Names::get_id() looks for when the same names are saved again, a copy
	// would be made, and this one deleted as unused (see _fix_name_langs()). Which name is shown where
	// a language has none is for the reader: notification_name_of() prefers English.
	function names_task($items_count)
	{
		if (!isset($this->vars->phase))
		{
			$this->vars->phase = 'unused';
			$this->vars->name_id = 0;
		}

		if ($this->vars->phase == 'unused')
		{
			$count = $this->_delete_unused_names($items_count);
			if ($count > 0)
			{
				return $count;
			}
			$this->vars->phase = 'langs';
			$this->vars->name_id = 0;
		}
		return $this->_fix_name_langs($items_count);
	}

	// Every column that holds a name. Each has a foreign key to names, so a table added later and
	// forgotten here does not lose its names: deleting one it uses fails, and is only written to the log.
	private static $name_columns = array(
		'addresses', 'cities', 'clubs', 'countries', 'currencies', 'events', 'gainings', 'league_tournament_schemas',
		'leagues', 'normalizers', 'rules', 'scorings', 'series', 'tournaments', 'users');

	private function _unused_name_condition()
	{
		$condition = '';
		foreach (GarbageCollector::$name_columns as $table)
		{
			$condition .= ' AND NOT EXISTS (SELECT 1 FROM ' . $table . ' x WHERE x.name_id = names.id)';
		}
		return $condition;
	}

	// Returns how many names it looked at; 0 - there are no more.
	private function _delete_unused_names($items_count)
	{
		$unused = $this->_unused_name_condition();
		$count = 0;
		$query = new DbQuery(
			'SELECT id, GROUP_CONCAT(name ORDER BY langs DESC SEPARATOR \' / \') FROM names WHERE id > ?' . $unused .
			' GROUP BY id ORDER BY id LIMIT ' . (int)$items_count,
			$this->vars->name_id);
		while ($row = $query->next())
		{
			list($name_id, $name) = $row;
			$this->vars->name_id = (int)$name_id;
			++$count;
			// Checked again: Names may have given this name to something new since - it takes a name
			// that is there already rather than make the same one again.
			//
			// Each in a transaction of its own. The checks of the 15 tables lock what they read till the
			// transaction ends - the gaps of their name_id too - and a club or an event made with a name
			// meanwhile would wait for the whole batch, not for one name.
			Db::begin();
			try
			{
				Db::exec(get_label('name'), 'DELETE FROM names WHERE id = ?' . $unused, $name_id);
				$deleted = Db::affected_rows();
				Db::commit();
				if ($deleted > 0)
				{
					$this->log('Deleted the unused name ' . $name_id . ': ' . $name);
				}
			}
			catch (Exception $e)
			{
				Db::rollback();
				$this->log('The name ' . $name_id . ' (' . $name . ') is not used by the tables known here, but could not be deleted: ' . $e->getMessage());
			}
		}
		return $count;
	}

	private function _fix_name_langs($items_count)
	{
		Db::begin();
		$count = 0;
		$query = new DbQuery(
			'SELECT id, BIT_OR(langs) FROM names WHERE id > ?' .
			// Only the languages there are: a name with a bit of no language in it (a language taken out,
			// say) is not missing any for that, and would be "mended" with nothing on every pass.
			' GROUP BY id HAVING (BIT_OR(langs) & ' . DB_ALL_LANGS . ') <> ' . DB_ALL_LANGS .
			' ORDER BY id LIMIT ' . (int)$items_count,
			$this->vars->name_id);
		while ($row = $query->next())
		{
			list($name_id, $langs) = $row;
			$this->vars->name_id = (int)$name_id;
			$missing = DB_ALL_LANGS & ~(int)$langs;
			++$count;
			if ($missing == 0)
			{
				continue; // not chosen by the query above; only so that nothing is logged for nothing
			}
			// No row has any of these languages, so the new langs of the row is not taken by another.
			// They go to the main row - the one Names reads first (ORDER BY langs DESC): it is the "name"
			// of the form, and a Names made from the form gives it every language that has no name of its
			// own. So the set in the database is the one Names::get_id() looks for when the same names come
			// again; given to another row, it would not be found, a copy would be made, and this one
			// deleted as unused. A name missing in a language is shown in English by
			// notification_name_of(), not by its rows.
			Db::exec(get_label('name'),
				'UPDATE names SET langs = langs | ? WHERE id = ? ORDER BY langs DESC LIMIT 1',
				$missing, $name_id);
			$this->log('The name ' . $name_id . ' had no languages 0x' . dechex($missing) . '; they are given to its main row.');
		}
		Db::commit();
		return $count;
	}

	//-------------------------------------------------------------------------------------------------------
	// GarbageCollector.events
	//-------------------------------------------------------------------------------------------------------
	function events_task($items_count)
	{
		if (!isset($this->vars->event_id))
		{
			$this->vars->event_id = 0;
		}
		
		$event_id = 0;
		$count = 0;
		Db::begin();
		$query = new DbQuery(
			'SELECT e.id, COUNT(g.id) as gid, COUNT(p.id) as pid, COUNT(v.id) as vid, COUNT(pl.user_id) as plid'.
			' FROM events e'.
			' LEFT OUTER JOIN games g ON g.event_id = e.id'.
			' LEFT OUTER JOIN photo_albums p ON p.event_id = e.id'.
			' LEFT OUTER JOIN videos v ON v.event_id = e.id'.
			' LEFT OUTER JOIN event_places pl ON pl.event_id = e.id'.
			' WHERE e.start_time + e.duration < UNIX_TIMESTAMP() - '.ONE_YEAR.' AND e.id > ? AND e.tournament_id IS NULL'.
			' GROUP BY e.id'.
			' HAVING gid = 0 AND pid = 0 AND vid = 0 AND plid = 0'.
			' ORDER BY e.id'.
			' LIMIT '.$items_count, 
			$this->vars->event_id);
		while ($row = $query->next())
		{
			list ($event_id) = $row;
			Db::exec('game', 'DELETE FROM current_games WHERE event_id = ?', $event_id);
			Db::exec('comment', 'DELETE FROM event_comments WHERE event_id = ?', $event_id);
			Db::exec('points', 'DELETE FROM event_extra_points WHERE event_id = ?', $event_id);
			Db::exec('mailing', 'DELETE FROM event_mailings WHERE event_id = ?', $event_id);
			Db::exec('registration', 'DELETE FROM event_incomers WHERE event_id = ?', $event_id); 
			Db::exec('registration', 'DELETE FROM event_regs WHERE event_id = ?', $event_id); 
			Db::exec('score', 'DELETE FROM event_scores_cache WHERE event_id = ?', $event_id);
			Db::exec('event', 'DELETE FROM events WHERE id = ?', $event_id);
			++$count;
		}
		Db::commit();
		$this->vars->event_id = $event_id;
		return $count;
	}
	
	//-------------------------------------------------------------------------------------------------------
	// GarbageCollector.clubs
	//-------------------------------------------------------------------------------------------------------
	function clubs_task($items_count)
	{
		if (!isset($this->vars->club_id))
		{
			$this->vars->club_id = 0;
		}
		
		$club_id = 0;
		$count = 0;
		Db::begin();
		
		$query = new DbQuery(
			'SELECT c.id, nc.name FROM clubs c'.
			' JOIN names nc ON nc.id = c.name_id AND (nc.langs & '.LANG_ENGLISH.') <> 0'.
			' WHERE (c.flags & ' . CLUB_FLAG_CLOSED . ') = 0'.
			' AND c.id > ?'.
			' AND c.activated < UNIX_TIMESTAMP() - '.CLUB_IDLE_TIME.
			' AND NOT EXISTS (SELECT g.id FROM games g WHERE g.club_id = c.id AND g.start_time > UNIX_TIMESTAMP() - '.CLUB_IDLE_TIME.')'.
			' ORDER BY c.id'.
			' LIMIT '.$items_count, $club_id);
		while ($row = $query->next())
		{
			list ($club_id, $club_name) = $row;
			Db::exec(get_label('club'), 'UPDATE clubs SET flags = flags | ' . CLUB_FLAG_CLOSED . ' WHERE id = ?', $club_id);
			$this->log('Club "' . $club_name . '" is closed due to more than one year of inactivity (id='.$club_id.')');
			
			// Tell its managers
			$query1 = new DbQuery(
				'SELECT u.id, u.def_lang'.
				' FROM club_regs cr'.
				' JOIN users u ON u.id = cr.user_id'.
				' WHERE cr.club_id = ? AND (cr.flags & '.USER_PERM_MANAGER.') <> 0', $club_id);
			while ($row1 = $query1->next())
			{
				list($user_id, $user_lang) = $row1;
				$text = in_lang($user_lang, function() use ($club_id)
				{
					global $_lang;
					list($club_name_id) = Db::record(get_label('club'), 'SELECT name_id FROM clubs WHERE id = ?', $club_id);
					return get_label('The club you are managing [0] is closed because there was no activity in it for more than a year. You can reopen it on its page.', notification_name(notification_name_of($club_name_id, $_lang)));
				});
				notify($user_id, NOTIFICATION_CLUB_CLOSED, $club_id, $text, 'club_main.php?id=' . $club_id);
			}
			++$count;
		}
		Db::commit();
		$this->vars->club_id = $club_id;
		return $count;
	}
	//-------------------------------------------------------------------------------------------------------
	// GarbageCollector.log_files
	//-------------------------------------------------------------------------------------------------------
	function log_files_task($items_count)
	{
		if (!isset($this->vars->last_file))
		{
			$this->vars->last_file = '';
		}

		$logs_dir = 'logs';
		$two_weeks_ago = time() - ONE_WEEK * 2;

		if (!is_dir($logs_dir))
		{
			return 0;
		}

		$files = scandir($logs_dir, SCANDIR_SORT_ASCENDING);
		if ($files === false)
		{
			return 0;
		}

		$count = 0;
		foreach ($files as $file)
		{
			if ($file <= $this->vars->last_file)
			{
				continue;
			}

			if (!preg_match('/^\d{4}_\d{2}_\d{2}_\d{2}/', $file))
			{
				continue;
			}

			$year  = (int)substr($file, 0, 4);
			$month = (int)substr($file, 5, 2);
			$day   = (int)substr($file, 8, 2);
			$hour  = (int)substr($file, 11, 2);
			$file_time = mktime($hour, 0, 0, $month, $day, $year);

			if ($file_time >= $two_weeks_ago)
			{
				break; // Files are sorted by date, remaining files are even newer
			}

			unlink($logs_dir . '/' . $file);
			$this->log('Deleted log file: ' . $file);
			$this->vars->last_file = $file;
			++$count;

			if ($count >= $items_count)
			{
				break;
			}
		}

		return $count;
	}

	//-------------------------------------------------------------------------------------------------------
	// GarbageCollector.log_backup
	//
	// Once every three months: dump the whole `log` table to an SQL script, archive that
	// script together with the updater's own log files and the PHP error logs the monthly review
	// has put aside (error_log_<date>.bak, anywhere in the site) into a timestamped zip in bak/, clear
	// the backed-up log rows, and email the admin. The dump is spread across batches/runs
	// (Updater contract); the last batch clears the table, builds the zip and sends the email.
	//-------------------------------------------------------------------------------------------------------
	function log_backup_task($items_count)
	{
		if (!isset($this->vars->lb_phase))
		{
			// First call of this task execution: run only if a backup is due.
			if (!$this->_log_backup_due())
			{
				return 0;
			}
			$this->_log_backup_init();
		}

		if ($this->vars->lb_phase == 'dump')
		{
			$count = $this->_log_backup_dump_batch($items_count);
			if ($count > 0)
			{
				return $count; // more rows to dump on the next batch
			}
			// Dump complete — clear the table, build the archive and notify the admin.
			$this->_log_backup_finalize();
			$this->vars->lb_phase = 'done';
		}
		return 0;
	}

	// Creates $dir (recursively) if it does not exist yet.
	private function _ensure_dir($dir)
	{
		if (!is_dir($dir))
		{
			mkdir($dir, 0755, true);
		}
	}

	// A backup is due if the newest logs_backup_*.zip in bak/ is older than three months
	// (or there is none yet).
	private function _log_backup_due()
	{
		$bak_dir = 'bak';
		$newest = 0;
		if (is_dir($bak_dir))
		{
			foreach (scandir($bak_dir) as $f)
			{
				if (preg_match('/^logs_backup_.*\.zip$/', $f))
				{
					$mtime = filemtime($bak_dir . '/' . $f);
					if ($mtime > $newest)
					{
						$newest = $mtime;
					}
				}
			}
		}
		return (time() - $newest) >= THREE_MONTHS;
	}

	// Sets up the backup: names the files, records the column list and the highest id to back
	// up (rows logged during a multi-run backup keep a higher id and are left for next time),
	// and writes the SQL header + CREATE TABLE so the script restores standalone.
	private function _log_backup_init()
	{
		$bak_dir = 'bak';
		$this->_ensure_dir($bak_dir);

		$base = 'logs_backup_' . date('Y-m-d_H-i-s', time());
		$this->vars->lb_base = $base;
		$this->vars->lb_sql  = $bak_dir . '/' . $base . '.sql';
		$this->vars->lb_zip  = $bak_dir . '/' . $base . '.zip';

		$cols = array();
		$id_index = 0;
		$i = 0;
		$query = new DbQuery('SHOW COLUMNS FROM log');
		while ($row = $query->next())
		{
			if ($row[0] == 'id')
			{
				$id_index = $i;
			}
			$cols[] = $row[0];
			++$i;
		}
		$this->vars->lb_cols = $cols;
		$this->vars->lb_id_index = $id_index;

		list ($max_id) = Db::record('log', 'SELECT IFNULL(MAX(id), 0) FROM log');
		$this->vars->lb_max_id = (int)$max_id;
		$this->vars->lb_last_id = 0;
		$this->vars->lb_rows = 0;

		list (, $create) = Db::record('log', 'SHOW CREATE TABLE log');
		$create = preg_replace('/^CREATE TABLE/', 'CREATE TABLE IF NOT EXISTS', $create, 1);
		$header =
			"-- Backup of the `log` table generated by GarbageCollector on " . date('Y-m-d H:i:s', time()) . "\n" .
			"-- Contains every record with id <= " . $this->vars->lb_max_id . ".\n\n" .
			"SET NAMES utf8;\n\n" .
			$create . ";\n\n";
		file_put_contents($this->vars->lb_sql, $header);

		$this->vars->lb_phase = 'dump';
		$this->log('Started log backup ' . $base . ' (up to id ' . $this->vars->lb_max_id . ').');
	}

	// Appends up to $items_count rows (as one INSERT statement) to the SQL script and returns
	// how many were written. Returns 0 when the snapshot has been fully dumped.
	private function _log_backup_dump_batch($items_count)
	{
		$col_list = '';
		foreach ($this->vars->lb_cols as $c)
		{
			$col_list .= ($col_list === '' ? '' : ', ') . '`' . $c . '`';
		}

		$query = new DbQuery(
			'SELECT ' . $col_list . ' FROM log WHERE id > ? AND id <= ? ORDER BY id LIMIT ' . (int)$items_count,
			$this->vars->lb_last_id, $this->vars->lb_max_id);

		$values = '';
		$count = 0;
		while ($row = $query->next())
		{
			$tuple = '';
			foreach ($row as $v)
			{
				$tuple .= ($tuple === '' ? '' : ',') . (is_null($v) ? 'NULL' : "'" . Db::_escape($v) . "'");
			}
			$values .= ($values === '' ? '' : ",\n") . '(' . $tuple . ')';
			$this->vars->lb_last_id = (int)$row[$this->vars->lb_id_index];
			++$count;
		}

		if ($count > 0)
		{
			$this->_ensure_dir(dirname($this->vars->lb_sql));
			file_put_contents($this->vars->lb_sql,
				'INSERT INTO `log` (' . $col_list . ') VALUES' . "\n" . $values . ";\n", FILE_APPEND);
			$this->vars->lb_rows += $count;
		}
		return $count;
	}

	// The PHP error logs put aside once a month: the monthly review of the logs renames every
	// error_log of the site to error_log_<YYYY-MM-DD>.bak, next to where it was, once it has read
	// it. PHP writes an error_log into whatever directory the script runs in, so the whole site is
	// gone through; symlinked directories are not followed. Paths relative to the site root.
	private function _error_log_baks()
	{
		$baks = array();
		$it = new RecursiveIteratorIterator(
			new RecursiveDirectoryIterator('.', FilesystemIterator::SKIP_DOTS),
			RecursiveIteratorIterator::LEAVES_ONLY,
			RecursiveIteratorIterator::CATCH_GET_CHILD);
		foreach ($it as $path => $info)
		{
			// error_log_<date>-2.bak when the log was put aside twice the same day
			if (preg_match('/^error_log_\d{4}-\d{2}-\d{2}(-\d+)?\.bak$/', $info->getFilename()))
			{
				$baks[] = substr(str_replace('\\', '/', $path), 2); // without the leading "./"
			}
		}
		return $baks;
	}

	// Clears the backed-up rows, zips the SQL script together with the updater's own log files
	// and the put-aside PHP error logs, deletes those files, and emails the admin.
	private function _log_backup_finalize()
	{
		$logs_dir = 'logs';
		$error_logs = $this->_error_log_baks();

		// The updater's own log files are named <Class>.<task>.log. Exclude the date-stamped
		// filelog files (YYYY_MM_DD_HH.log) that log_files_task rotates separately.
		$log_files = array();
		if (is_dir($logs_dir))
		{
			foreach (scandir($logs_dir) as $f)
			{
				if (substr($f, -4) === '.log' && !preg_match('/^\d{4}_\d{2}_\d{2}_\d{2}/', $f))
				{
					$log_files[] = $f;
				}
			}
		}

		// This task's own log file (GarbageCollector.log_backup.log) is held open by the
		// updater. Close it so it can be archived and removed; log() reopens a fresh one.
		$this->closeLogFile();

		$this->_ensure_dir(dirname($this->vars->lb_zip));
		$zip = new ZipArchive();
		if ($zip->open($this->vars->lb_zip, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true)
		{
			$this->error('Could not create log backup archive ' . $this->vars->lb_zip);
			return;
		}
		$zip->addFile($this->vars->lb_sql, basename($this->vars->lb_sql));
		foreach ($log_files as $f)
		{
			$zip->addFile($logs_dir . '/' . $f, $f);
		}
		foreach ($error_logs as $f)
		{
			// Under error_log/ with the directory it was in: there is one in every directory.
			$zip->addFile($f, 'error_log/' . $f);
		}
		$ok = $zip->close();

		if (!$ok || !file_exists($this->vars->lb_zip))
		{
			$this->error('Failed to write log backup archive ' . $this->vars->lb_zip);
			return;
		}

		// Archive is on disk — safe to clear the backed-up rows and remove the source files.
		Db::exec('log', 'DELETE FROM log WHERE id <= ?', $this->vars->lb_max_id);
		unlink($this->vars->lb_sql);
		foreach ($log_files as $f)
		{
			unlink($logs_dir . '/' . $f);
		}
		foreach ($error_logs as $f)
		{
			unlink($f);
		}

		$this->_log_backup_email(basename($this->vars->lb_zip), $this->vars->lb_rows, count($log_files), count($error_logs));
		$this->log('Log backup complete: ' . $this->vars->lb_zip . ' (' . $this->vars->lb_rows . ' log rows, ' . count($log_files) . ' updater log files, ' . count($error_logs) . ' PHP error logs).');
	}

	// Tells the main admin that the backup is ready.
	private function _log_backup_email($zip_name, $row_count, $log_count, $error_log_count)
	{
		try
		{
			notify_admins(0, '', function() use ($zip_name, $row_count, $log_count, $error_log_count)
			{
				return get_label('The quarterly log backup is ready: [0] in the bak directory - [1] log records, [2] updater log files and [3] PHP error logs. The log table has been cleared.',
					notification_name($zip_name), $row_count, $log_count, $error_log_count);
			}, true, true); // even if the main administrator ran the collector from the browser
		}
		catch (\Throwable $e)
		{
			$this->error('Failed to notify admin about log backup: ' . $e->getMessage());
		}
	}
}

$updater = new GarbageCollector();
$updater->run();

?>