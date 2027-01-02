<?php

require_once 'include/updater.php';
require_once 'include/seating.php';
require_once 'include/notification.php';

define('MAX_ITEMS_IN_RUN', 10000);
// A manager told about a better seating for a tournament is not told about the next one sooner than
// this, nor while the last notification about it is unread: a common shape can be bettered every
// hour for days, and a bell ringing every hour about the same tournament would only be turned off.
define('SEATING_NOTIFICATION_PERIOD', 86400);
define('SEATING_PLAYERS_SKIP_RUNS', 20);
define('SEATING_NUMBERS_SKIP_RUNS', 20);
define('SEATING_SCORE_MIN_IMPROVEMENT', 0.001); // minimum score improvement to consider a real gain (avoids float rounding artifacts)

class SeatingOptimization extends Updater
{
	function __construct()
	{
		parent::__construct(__FILE__);
	}

	// A run asked for one task of one seating - the optimize dialog asks so, a few seconds at a
	// time - is a run of that task of that seating. The updater goes on with a task from where the
	// last run stopped in it: the dialog's own run, or the background when that stopped in the same
	// task (Updater::readTask()). But what a task has done so far is one row in maintenance_tasks for
	// both of them, and the hash of the seating is read only in players_task_start() /
	// numbers_task_start(): gone on with, a row of another seating would be worked on until it was
	// done, and the manager would see nothing happen to theirs. So when that row is of another
	// seating, the dialog's task is started over, not continued on that seating.
	//
	// The files are left as they are. The background, if it stopped in the same task, then goes on
	// with the dialog's seating - the row is the dialog's now - and the two agree. Dropping its file
	// made it start from its first task and come to this one anew with a seating of its own, which
	// made the dialog start over, which dropped the file again - for as long as the dialog was open.
	// The seating the background left keeps its counters, so it comes back to it.
	protected function mayContinueTask($task)
	{
		$hash = $this->getArg('hash');
		if (empty($hash))
		{
			return true;
		}
		$row = (new DbQuery('SELECT vars FROM maintenance_tasks WHERE name = ? AND script_name = ?', $task, get_class($this)))->next();
		$vars = $row ? json_decode($row[0]) : null;
		return isset($vars->hash) && $vars->hash === $hash;
	}

	// Failure isolation for the optimizer queue. The three optimizers each pick one hash
	// per run (lowest *_void_runs, *_runs) and only advance that row's counters in
	// *_task_end, on normal completion. If processing a row throws, the run dies before
	// task_end, so the row keeps its counters and is re-picked first next run — one bad
	// row silently freezes ALL optimization behind it (this is exactly how object-keyed
	// seatings, which threw a TypeError from count() under PHP 8, stopped every numbers
	// run so rows like 10_1_5 were never reached). $kind is 'players' | 'numbers' | 'tables'.
	// This demotes the offending row (advance its counters, clear any partial state) so it
	// rotates to the back of the queue, letting the rest proceed. Nulling the hash makes the
	// subsequent *_task_end a no-op.
	// The tournaments a seating is played to, for the log: a hash alone says how many players,
	// tables and games, not whose they are, and the monthly review of the logs reports which
	// tournaments the optimizer got somewhere with. An event keeps the hash of its seating in
	// misc; the latest tournaments first, a few of them - a common shape is shared by dozens.
	// Empty where no event plays to it yet, as with a seating asked for from its own page.
	private function _hash_tournaments($hash)
	{
		$pattern = '%"hash":"' . str_replace('_', '\_', $hash) . '"%';
		$query = new DbQuery(
			'SELECT t.id, n.name FROM tournaments t' .
			' JOIN names n ON n.id = t.name_id AND (n.langs & ' . LANG_ENGLISH . ') <> 0' .
			' WHERE t.id IN (SELECT tournament_id FROM events WHERE misc LIKE ?)' .
			' ORDER BY t.start_time DESC', $pattern);
		$names = array();
		$more = 0;
		while ($row = $query->next())
		{
			list ($id, $name) = $row;
			if (count($names) < 3)
			{
				$names[] = 'tournament ' . $id . ' ' . $name;
			}
			else
			{
				++$more;
			}
		}
		if (count($names) == 0)
		{
			return '';
		}
		return ' - ' . implode('; ', $names) . ($more > 0 ? '; and ' . $more . ' more' : '');
	}

	private function _optimization_failed($kind, $e)
	{
		$hash = is_null($this->vars->hash) ? '(none)' : $this->vars->hash;
		$this->error($kind . ' optimization failed for hash ' . $hash . ': ' . $e->getMessage());
		if (!is_null($this->vars->hash))
		{
			Db::exec('seating',
				'UPDATE seatings SET ' . $kind . '_runs = ' . $kind . '_runs + 1, ' .
				$kind . '_void_runs = ' . $kind . '_void_runs + 1, ' . $kind . '_state = "" WHERE hash = ?',
				$this->vars->hash);
			$this->vars->hash = null;
		}
		if (isset($this->seatingDef))
		{
			unset($this->seatingDef);
		}
	}

	// Called once a better seating of $this->vars->hash is stored. The rounds that took the seating
	// keep the copy they took, and are not given the better one by themselves - a manager has to
	// press "Update seating" on the seating of the tournament (tournament_seating.php), which
	// reseats the round. Nobody looks at that page every day, so the managers of the tournament and
	// of its club are told.
	//
	// Only by the background run, the one of the cron: a run asked for a seating (hash=) is the
	// optimize dialog, and whoever opened it is watching, and has the result put into their round
	// by the dialog. Only for a tournament that has not started yet: once it has, its seating is not
	// changed any more, and the page offers nothing. And only for a round that would be offered
	// the seating: one that noted the version it took and holds an older one, and that nobody has
	// arranged by hand - an update would throw that away, so the page does not offer it.
	//
	// What fails here is logged and does not stop the run: the seating is stored by now.
	private function _tell_about_better_seating()
	{
		$hash = $this->vars->hash;
		if (is_null($hash) || !empty($this->getArg('hash')))
		{
			return;
		}
		try
		{
			$version = seating_version($hash);
			if (is_null($version))
			{
				return;
			}

			// The rounds of each tournament in the order they are played: the notification opens the
			// first of them that has the seating.
			$query = new DbQuery(
				'SELECT e.id, e.misc, t.id, t.name_id, t.club_id FROM events e' .
				' JOIN tournaments t ON t.id = e.tournament_id' .
				' WHERE e.misc LIKE ? AND t.start_time > UNIX_TIMESTAMP()' .
				' AND (t.flags & ' . (TOURNAMENT_FLAG_CANCELED | TOURNAMENT_FLAG_FINISHED) . ') = 0' .
				' AND (e.flags & ' . EVENT_FLAG_CANCELED . ') = 0' .
				' AND NOT EXISTS (SELECT 1 FROM games g WHERE g.tournament_id = t.id)' .
				' ORDER BY t.id, e.round, e.start_time, e.id',
				'%"hash":"' . str_replace('_', '\_', $hash) . '"%');
			$tournaments = array();
			while ($row = $query->next())
			{
				list ($event_id, $misc, $tournament_id, $name_id, $club_id) = $row;
				if (isset($tournaments[$tournament_id]))
				{
					continue;
				}
				$misc = json_decode($misc);
				if (!isset($misc->seating->hash) || $misc->seating->hash !== $hash ||
					!isset($misc->seating->version) || seating_version_is_current($misc->seating->version, $version) ||
					(isset($misc->seating->manual) && $misc->seating->manual))
				{
					continue;
				}
				$t = new stdClass();
				$t->event_id = (int)$event_id;
				$t->name_id = (int)$name_id;
				$t->club_id = (int)$club_id;
				$tournaments[(int)$tournament_id] = $t;
			}

			foreach ($tournaments as $tournament_id => $t)
			{
				$this->_tell_managers_about_seating($tournament_id, $t);
			}
		}
		catch (\Throwable $e)
		{
			$this->error('Could not tell the managers about the better seating ' . $hash . ': ' . $e->getMessage());
		}
	}

	// The managers of the tournament and of its club, each once: a manager of both is one person. One
	// who has an unread notification about this tournament's seating, or got one within
	// SEATING_NOTIFICATION_PERIOD, is not told again - the one they have leads to the same button.
	private function _tell_managers_about_seating($tournament_id, $t)
	{
		$query = new DbQuery(
			'SELECT u.id, u.def_lang FROM users u' .
			' WHERE u.email <> \'\' AND u.id IN (' .
				'SELECT user_id FROM tournament_regs WHERE tournament_id = ? AND (flags & ' . USER_PERM_MANAGER . ') <> 0' .
				' UNION SELECT user_id FROM club_regs WHERE club_id = ? AND (flags & ' . USER_PERM_MANAGER . ') <> 0)' .
			' AND NOT EXISTS (SELECT 1 FROM notifications n WHERE n.user_id = u.id AND n.type = ? AND n.obj_id = ?' .
				' AND (n.is_read = 0 OR n.time > UNIX_TIMESTAMP() - ' . SEATING_NOTIFICATION_PERIOD . '))',
			$tournament_id, $t->club_id, NOTIFICATION_TOURNAMENT_SEATING, $tournament_id);
		$managers = array();
		while ($row = $query->next())
		{
			$managers[] = $row;
		}

		$url = 'tournament_seating.php?id=' . $tournament_id . '&round_id=' . $t->event_id;
		$told = 0;
		foreach ($managers as $manager)
		{
			list ($user_id, $user_lang) = $manager;
			$text = in_lang($user_lang, function() use ($t)
			{
				global $_lang;
				// The tournament is named in the language of the notification, and the button is
				// called what the page calls it.
				return get_label('The optimizer has found a better seating for the tournament [0]. To use it, open the seating of the tournament and press "[1]".',
					notification_name(notification_name_of($t->name_id, $_lang)), get_label('Update seating'));
			});
			$told += notify($user_id, NOTIFICATION_TOURNAMENT_SEATING, $tournament_id, $text, $url);
		}
		if ($told > 0)
		{
			$this->log('Tournament ' . $tournament_id . ': ' . $told . ' manager(s) told about the better seating.');
		}
	}

	//-------------------------------------------------------------------------------------------------------
	// SeatingOptimization.seatings
	//-------------------------------------------------------------------------------------------------------
	private function _next_players_itteration()
	{
		if ($this->vars->current_round >= count($this->vars->seating))
		{
			return false;
		}
		
		++$this->vars->current_number2;
		if ($this->vars->current_number2 < 10)
		{
			return true;
		}
		$this->vars->current_number2 = 0;
		
		++$this->vars->current_table2;
		if ($this->vars->current_table2 < count($this->vars->seating[$this->vars->current_round]))
		{
			return true;
		}
		
		++$this->vars->current_number1;
		if ($this->vars->current_number1 < 10)
		{
			$this->vars->current_table2 = $this->vars->current_table1 + 1;
			return true;
		}
		
		$this->vars->current_number1 = 0;
		++$this->vars->current_table1;
		if ($this->vars->current_table1 < count($this->vars->seating[$this->vars->current_round]) - 1)
		{
			$this->vars->current_table2 = $this->vars->current_table1 + 1;
			return true;
		}
		
		++$this->vars->current_round;
		if ($this->vars->current_round < count($this->vars->seating))
		{
			$this->vars->current_table1 = 0;
			$this->vars->current_table2 = 1;
			if ($this->vars->current_table2 < count($this->vars->seating[$this->vars->current_round]))
			{
				return true;
			}
			++$this->vars->current_round;
		}
		
		if (isset($this->vars->found) && $this->vars->found)
		{
			$this->vars->found = false;
			$this->vars->current_number1 = 0;
			$this->vars->current_table1 = 0;
			$this->vars->current_number2 = 0;
			$this->vars->current_table2 = 1;
			$this->vars->current_round = 0;
			return true;
		}
		return false;
	}
	
	private function _swap_current_players()
	{
		$tmp = $this->vars->seating[$this->vars->current_round][$this->vars->current_table1][$this->vars->current_number1];
		$this->vars->seating[$this->vars->current_round][$this->vars->current_table1][$this->vars->current_number1] =
			$this->vars->seating[$this->vars->current_round][$this->vars->current_table2][$this->vars->current_number2];
		$this->vars->seating[$this->vars->current_round][$this->vars->current_table2][$this->vars->current_number2] = $tmp;
	}

	//-------------------------------------------------------------------------------------------------------
	// Single table optimization.
	//
	// With one table there is no second table to swap a player with inside a round, so the
	// players optimizer did nothing at all and single-table seatings kept whatever score the
	// initial generation happened to produce. The only freedom left is WHICH players sit out
	// each round, so the move used here takes player A, who plays in round1 but not in round2,
	// and player B, who plays in round2 but not in round1, and exchanges their participation.
	// Each of them loses one game and gains one, so everybody still plays the same number of
	// games and the schedule stays valid.
	//
	// The cursor is (current_round = round1, current_round2, current_number1, current_number2).
	//-------------------------------------------------------------------------------------------------------
	private function _next_bench_itteration()
	{
		$rounds = count($this->vars->seating);
		if ($this->vars->current_round >= $rounds)
		{
			return false;
		}

		++$this->vars->current_number2;
		if ($this->vars->current_number2 < 10)
		{
			return true;
		}
		$this->vars->current_number2 = 0;

		++$this->vars->current_number1;
		if ($this->vars->current_number1 < 10)
		{
			return true;
		}
		$this->vars->current_number1 = 0;

		++$this->vars->current_round2;
		if ($this->vars->current_round2 < $rounds)
		{
			return true;
		}

		++$this->vars->current_round;
		if ($this->vars->current_round < $rounds - 1)
		{
			$this->vars->current_round2 = $this->vars->current_round + 1;
			return true;
		}

		// The pass is over. Go round again if it improved anything, otherwise leave the round
		// past the end, which is what players_task_end reads as "a full scan is complete".
		if (isset($this->vars->found) && $this->vars->found)
		{
			$this->vars->found = false;
			$this->vars->current_number1 = 0;
			$this->vars->current_number2 = 0;
			$this->vars->current_round = 0;
			$this->vars->current_round2 = 1;
			return true;
		}
		$this->vars->current_round = $rounds;
		return false;
	}

	// Not every cursor position is a legal move: a player may only move into a round they are
	// not already playing in, otherwise they would appear at the table twice.
	private function _bench_swap_is_valid()
	{
		$r1 = $this->vars->current_round;
		$r2 = $this->vars->current_round2;
		if ($r1 == $r2 || !isset($this->vars->seating[$r1][0]) || !isset($this->vars->seating[$r2][0]))
		{
			return false;
		}

		$t1 = $this->vars->seating[$r1][0];
		$t2 = $this->vars->seating[$r2][0];
		if (!isset($t1[$this->vars->current_number1]) || !isset($t2[$this->vars->current_number2]))
		{
			return false;
		}

		$a = $t1[$this->vars->current_number1];
		$b = $t2[$this->vars->current_number2];
		if ($a == $b)
		{
			return false;
		}

		foreach ($t2 as $p)
		{
			if ($p == $a)
			{
				return false;
			}
		}
		foreach ($t1 as $p)
		{
			if ($p == $b)
			{
				return false;
			}
		}
		return true;
	}

	private function _swap_current_bench_players()
	{
		$r1 = $this->vars->current_round;
		$r2 = $this->vars->current_round2;
		$tmp = $this->vars->seating[$r1][0][$this->vars->current_number1];
		$this->vars->seating[$r1][0][$this->vars->current_number1] =
			$this->vars->seating[$r2][0][$this->vars->current_number2];
		$this->vars->seating[$r2][0][$this->vars->current_number2] = $tmp;
	}

	//-------------------------------------------------------------------------------------------------------
	// Players and tables together, for a seating of two tables or more - see SeatingAnnealer in
	// include/seating.php for why they are one search and what it is.
	//
	// A task is one annealing: it starts at the seating that is stored, hot, and cools over
	// MAX_ITEMS_IN_RUN items, which may be spread over several runs. An item is a few hundred
	// moves. The seating it stands on and the best one it has met are carried from run to run in
	// the task's vars; the annealer itself is made anew each run, which costs nothing - it only
	// has to count the meetings again.
	//
	// When the task ends, the best seating is stored if it beats the one in the table by the
	// joint score, PvP plus the weighted tables - the real one, the one the pages show.
	//-------------------------------------------------------------------------------------------------------
	const JOINT_MOVES_PER_ITEM = 300;

	private function _joint_start($seating_json)
	{
		$this->vars->seating = reindex_seating(json_decode($seating_json, true));
		$this->vars->best = $this->vars->seating;
		// The cursors of the single-table search, kept so that whatever reads them finds them.
		$this->vars->current_number1 = 0;
		$this->vars->current_table1 = 0;
		$this->vars->current_number2 = -1;
		$this->vars->current_table2 = 1;
		$this->vars->current_round = 0;
		$this->vars->current_round2 = 1;
		$this->vars->found = false;
	}

	private function _joint_annealer($seating)
	{
		$def = $this->seatingDef;
		return new SeatingAnnealer(reindex_seating($seating), $def->players, $def->tables,
			$def->pairTargets(), seating_tables_weight($def->players, $def->tables));
	}

	private function _joint_task($items_count)
	{
		$annealer = $this->_joint_annealer($this->vars->seating);
		// What the best seating so far costs, by the same count the annealer keeps - so that
		// "better" means the same thing in this run as it did in the last.
		$best_cost = $this->_joint_annealer($this->vars->best)->getBestCost();

		$done = $this->itemsProcessed();
		for ($count = 0; $count < $items_count; )
		{
			$annealer->run(self::JOINT_MOVES_PER_ITEM,
				SeatingAnnealer::temperature(($done + $count) / MAX_ITEMS_IN_RUN));
			++$count;
			if ($done + $count >= MAX_ITEMS_IN_RUN || !$this->canDoOneMoreItem())
			{
				break;
			}
		}

		if ($annealer->getBestCost() < $best_cost - 0.000001)
		{
			$this->vars->best = $annealer->getBest();
			$this->vars->found = true;
		}
		$this->vars->seating = $annealer->getSeating();
		return $count;
	}

	private function _joint_end()
	{
		$seatingDef = isset($this->seatingDef) ? $this->seatingDef : new SeatingDef($this->vars->hash);

		Db::begin();
		list ($seating, $players_full_runs) = Db::record('seating', 'SELECT seating, players_full_runs FROM seatings WHERE hash = ?', $this->vars->hash);
		$stored = reindex_seating(json_decode($seating, true));
		$best = reindex_seating($this->vars->best);

		// Measured against what is in the table now rather than against what the task started
		// from: the tables optimizer may have bettered the stored seating meanwhile, and this
		// must not put an older, worse one back over it.
		$stored_score = seating_joint_score($seatingDef, $stored);
		$best_score = seating_joint_score($seatingDef, $best);
		$this->log('Score: ' . round($best_score) . '; Target: ' . round($stored_score));

		$improved = ($stored_score - $best_score >= SEATING_SCORE_MIN_IMPROVEMENT) &&
			seating_is_well_formed($best, $seatingDef->players, $seatingDef->tables, $seatingDef->games);
		++$players_full_runs;
		if ($improved)
		{
			$this->log('Success!');
			$best = $seatingDef->renumberByDistribution($best);
			// The seat numbers are put right on the seating that is about to be stored - see
			// SeatingNumbersBalancer. Moving players between tables scrambles them, and mending
			// them is a calculation, not a search.
			$best = seating_seats_put_right($seatingDef, $best, 3);
			Db::exec('seating',
				'UPDATE seatings SET players_state = "", seating = ?, players_runs = players_runs + 1, players_full_runs = ?, players_score = ?, players_skip_runs = 0'.
				', numbers_runs = 0, numbers_full_runs = 0, numbers_void_runs = 0, numbers_state = "", numbers_score = ?'.
				', tables_runs = 0, tables_full_runs = 0, tables_void_runs = 0, tables_state = "", tables_score = ?'.
				' WHERE hash = ?',
				json_encode($best), $players_full_runs,
				$seatingDef->calculatePlayersScore($best),
				$seatingDef->calculateNumbersScore($best),
				$seatingDef->calculateTablesScore($best),
				$this->vars->hash);
		}
		else
		{
			Db::exec('seating',
				'UPDATE seatings SET players_state = "", players_runs = players_runs + 1, players_full_runs = ?, players_void_runs = players_void_runs + 1, players_skip_runs = 0'.
				' WHERE hash = ?', $players_full_runs, $this->vars->hash);
		}
		Db::commit();
		if ($improved)
		{
			$this->_tell_about_better_seating();
		}

		unset($this->vars->best);
		if (isset($this->seatingDef))
		{
			unset($this->seatingDef);
		}
	}

	// A run that continues a task reads its vars back from maintenance_tasks, and they can come
	// back empty ("{}" when the row is missing), with no hash in them: every check of the hash was
	// then an "Undefined property" in the log. No hash means nothing to do, as after a start that
	// found nothing.
	private function _ensure_hash()
	{
		if (!isset($this->vars->hash))
		{
			$this->vars->hash = null;
		}
	}

	function players_run_start()
	{
		$this->_ensure_hash();
	}

	function numbers_run_start()
	{
		$this->_ensure_hash();
	}

	function players_task($items_count)
	{
		try
		{
			return $this->_players_task($items_count);
		}
		catch (\Throwable $e)
		{
			$this->_optimization_failed('players', $e);
			return 0;
		}
	}

	private function _players_task($items_count)
	{
		if (is_null($this->vars->hash) || $this->vars->score <= 0 || $this->itemsProcessed() >= MAX_ITEMS_IN_RUN)
		{
			return 0;
		}
		
		if (!isset($this->seatingDef))
		{
			$this->seatingDef = new SeatingDef($this->vars->hash);
		}
		
		// Two tables or more: the players and the tables are looked for together.
		if ($this->seatingDef->tables > 1)
		{
			return $this->_joint_task($items_count);
		}

		// One table means there is no second table to swap against, so the only thing that can
		// be changed is who sits out which round. See _next_bench_itteration().
		$single_table = ($this->seatingDef->tables <= 1);

		for ($count = 0; $count < $items_count; ++$count)
		{
			if ($single_table)
			{
				if (!$this->_next_bench_itteration())
				{
					break;
				}
				if (!$this->_bench_swap_is_valid())
				{
					continue;
				}
				$this->_swap_current_bench_players();
			}
			else
			{
				if (!$this->_next_players_itteration())
				{
					break;
				}
				$this->_swap_current_players();
			}

			$score = $this->seatingDef->calculatePlayersScore($this->vars->seating);
			if ($score < $this->vars->score)
			{
				// echo $this->vars->score . ' ↠ ' . $score . '<br>';
				$this->vars->score = $score;
				$this->vars->found = true;
			}
			else if ($single_table)
			{
				$this->_swap_current_bench_players();
			}
			else
			{
				$this->_swap_current_players();
			}

			if (!$this->canDoOneMoreItem())
			{
				break;
			}
		}
		return $count;
	}
	
	function players_task_start()
	{
		$this->vars->hash = null;
		unset($this->vars->best);
		$hash = $this->getArg('hash');
		if ($hash == null)
		{
			$query = new DbQuery('SELECT hash, players_state FROM seatings WHERE players_full_runs < ' . SEATING_MAX_PLAYERS_OPTIMIZATIONS . ' AND players_score > 0 ORDER BY players_void_runs, players_runs, hash LIMIT 1');
		}
		else
		{
			$query = new DbQuery('SELECT hash, players_state FROM seatings WHERE hash = ?', $hash);
		}
		if ($row = $query->next())
		{
			list ($this->vars->hash, $state) = $row;

			$this->seatingDef = new SeatingDef($this->vars->hash);
			if ($this->seatingDef->tables > 1)
			{
				list ($stored_seating) = Db::record('seating', 'SELECT seating FROM seatings WHERE hash = ?', $this->vars->hash);
				$this->_joint_start($stored_seating);
			}
			else if (empty($state))
			{
				$this->vars->seating = $this->seatingDef->generateInitialSeating();
				$this->vars->current_number1 = 0;
				$this->vars->current_table1 = 0;
				$this->vars->current_number2 = -1;
				$this->vars->current_table2 = 1;
				$this->vars->current_round = 0;
				$this->vars->current_round2 = 1; // second round of the single-table move
				$this->vars->found = false;
			}
			else
			{
				$state = json_decode($state);
				$this->vars->seating = reindex_seating($state->seating);
				$this->vars->current_number1 = $state->number1;
				$this->vars->current_table1 = $state->table1;
				$this->vars->current_number2 = $state->number2;
				$this->vars->current_table2 = $state->table2;
				$this->vars->current_round = $state->round;
				// Absent in states saved before the single-table move existed.
				$this->vars->current_round2 = isset($state->round2) ? $state->round2 : 1;
				$this->vars->found = isset($state->found) && $state->found;
			}
			$this->vars->score = $this->seatingDef->calculatePlayersScore($this->vars->seating);
		}
		if ($this->vars->hash != null)
		{
			$this->important($this->vars->hash . $this->_hash_tournaments($this->vars->hash));
		}
	}

	function players_task_end()
	{
		if (is_null($this->vars->hash))
		{
			return;
		}

		if (isset($this->vars->best))
		{
			$this->_joint_end();
			return;
		}
		
		Db::begin();
		list ($seating, $players_full_runs, $score, $players_skip_runs) = Db::record('seating', 'SELECT seating, players_full_runs, players_score, players_skip_runs FROM seatings WHERE hash = ?', $this->vars->hash);
		$seating = json_decode($seating);

		$this->log('Score: ' . round($this->vars->score) . '; Target: ' . round($score));
		$is_full_scan = ($this->vars->current_round >= count($this->vars->seating));
		if ($is_full_scan)
		{
			++$players_full_runs;
			$state = '';
			$this->log('Full scan end.');
		}
		else
		{
			$state = new stdClass();
			$state->seating = $this->vars->seating;
			$state->number1 = $this->vars->current_number1;
			$state->table1 = $this->vars->current_table1;
			$state->number2 = $this->vars->current_number2;
			$state->table2 = $this->vars->current_table2;
			$state->round = $this->vars->current_round;
			$state->round2 = $this->vars->current_round2;
			$state->found = isset($this->vars->found) && $this->vars->found;
			$state = json_encode($state);
			if ($this->vars->score == 0)
			{
				$players_full_runs = max($players_full_runs, 1); // We need to make sure it is greater than 0 for a perfect score, because number/table optimizers always wait until players optimizer make at least one full run. This is done to avoid numbers/tables optimizations to seatings that are often changing.
			}
		}

		$counter_reached = ($players_skip_runs + 1 >= SEATING_PLAYERS_SKIP_RUNS);
		$improved = ($score - $this->vars->score >= SEATING_SCORE_MIN_IMPROVEMENT);
		// A perfect seating is stored even when it is better by less than SEATING_SCORE_MIN_IMPROVEMENT -
		// but not over one that is perfect already: that rewrote 10_1_17_1 a hundred times in twenty
		// seconds (December 15, 2026), each time throwing away what the numbers and tables had done.
		$save_seating = ($this->vars->score <= 0 && (is_null($score) || $score > 0)) || ($improved && ($is_full_scan || $counter_reached));
		$reset_counter = $is_full_scan || $counter_reached;

		if ($save_seating)
		{
			$this->log('Success!');

			if (isset($this->seatingDef))
			{
				$seatingDef = $this->seatingDef;
			}
			else
			{
				$seatingDef = new SeatingDef($this->vars->hash);
			}
			$this->vars->seating = $seatingDef->renumberByDistribution($this->vars->seating);
			// The seat numbers are put right here and now, on the seating that is about to be
			// stored. Moving players between tables scrambles them, and they used to be left
			// for the numbers optimizer to mend in a run of its own - but mending them is a
			// calculation, not a search (SeatingNumbersBalancer in include/seating.php), so
			// no seating is stored with worse numbers than it has to have. The scratch copy
			// in the state keeps its own order; the numbers do not matter to the players
			// score it is being optimized by.
			$stored_seating = seating_seats_put_right($seatingDef, $this->vars->seating, 3);
			$numbers_score = $seatingDef->calculateNumbersScore($stored_seating);
			$tables_score = $seatingDef->calculateTablesScore($stored_seating);
			Db::exec('seating',
				'UPDATE seatings SET players_state = ?, seating = ?, players_runs = players_runs + 1, players_full_runs = ?, players_score = ?, players_skip_runs = 0'.
				', numbers_runs = 0, numbers_full_runs = 0, numbers_void_runs = 0, numbers_state = "", numbers_score = ?'.
				', tables_runs = 0, tables_full_runs = 0, tables_void_runs = 0, tables_state = "", tables_score = ?'.
				' WHERE hash = ?', $state, json_encode($stored_seating), $players_full_runs, $this->vars->score, $numbers_score, $tables_score, $this->vars->hash);
		}
		else
		{
			$skip_runs_expr = $reset_counter ? '0' : 'players_skip_runs + 1';
			$void_runs_expr = $improved ? '' : ' + 1';
			Db::exec('seating',
				'UPDATE seatings SET players_state = ?, players_runs = players_runs + 1, players_full_runs = ?, players_void_runs = players_void_runs' . $void_runs_expr . ', players_skip_runs = ' . $skip_runs_expr .
				' WHERE hash = ?', $state, $players_full_runs, $this->vars->hash);
		}
		Db::commit();
		// A perfect seating is stored over an imperfect one even if it is not better by enough; only a better one is news.
		if ($save_seating && $improved)
		{
			$this->_tell_about_better_seating();
		}

		if (isset($this->seatingDef))
		{
			unset($this->seatingDef);
		}
	}
	
	//-------------------------------------------------------------------------------------------------------
	// SeatingOptimization.tables
	//-------------------------------------------------------------------------------------------------------
	//-------------------------------------------------------------------------------------------------------
	// SeatingOptimization.numbers
	//-------------------------------------------------------------------------------------------------------
	private function _next_numbers_itteration()
	{
		if ($this->vars->current_round >= count($this->vars->seating))
		{
			return false;
		}
		
		++$this->vars->current_number2;
		if ($this->vars->current_number2 < 10)
		{
			return true;
		}
		
		++$this->vars->current_number1;
		if ($this->vars->current_number1 < 9)
		{
			$this->vars->current_number2 = $this->vars->current_number1 + 1;
			return true;
		}
		$this->vars->current_number1 = 0;
		$this->vars->current_number2 = 1;
		
		++$this->vars->current_table;
		if ($this->vars->current_table < count($this->vars->seating[$this->vars->current_round]))
		{
			return true;
		}
		$this->vars->current_table = 0;
		
		++$this->vars->current_round;
		return $this->vars->current_round < count($this->vars->seating);
	}
	
	private function _swap_current_numbers()
	{
		$tmp = $this->vars->seating[$this->vars->current_round][$this->vars->current_table][$this->vars->current_number1];
		$this->vars->seating[$this->vars->current_round][$this->vars->current_table][$this->vars->current_number1] = 
			$this->vars->seating[$this->vars->current_round][$this->vars->current_table][$this->vars->current_number2];
		$this->vars->seating[$this->vars->current_round][$this->vars->current_table][$this->vars->current_number2] = $tmp;
	}
	
	private function _shuffle_numbers()
	{
		foreach ($this->vars->seating as $ri => $round)
		{
			foreach ($round as $ti => $table)
			{
				$table = (array)$table;
				shuffle($table);
				$this->vars->seating[$ri][$ti] = $table;
			}
		}
	}
	
	//-------------------------------------------------------------------------------------------------------
	// The seats of a seating: its numbers, and who sits next to whom.
	//
	// The numbers are worked out exactly (SeatingNumbersBalancer) as a seating is stored, so this
	// task finds them perfect nearly always, and what it then does is mix the neighbours - see
	// SeatingMixer in include/seating.php: the seats within every table rearranged so that no two
	// players sit side by side much more often than chance has it, the numbers left exactly as
	// they are. That is a search, and a task of it is one annealing, as a task of the players is:
	// from the stored seating, hot, cooling over MAX_ITEMS_IN_RUN items, the seating it stands on
	// and the best one it has met carried from run to run in the task's vars.
	//
	// When the task ends, the best seating is stored if it is better mixed than the one in the
	// table and is that seating in everything else - the same players at the same tables in the
	// same games, the numbers no worse. The stored seating may have been replaced while the task
	// ran, and a rearrangement of the old one must not be put over the new.
	//
	// It is counted as a run of the numbers, and a void one where nothing was found; the second
	// number of the version of a seating is the runs that were not void - seating_version().
	//-------------------------------------------------------------------------------------------------------
	const MIX_MOVES_PER_ITEM = 50;

	private function _mix_start($stored)
	{
		$def = $this->seatingDef;
		$mixer = new SeatingMixer($stored, $def->players, $def->games);
		if (!$mixer->usable)
		{
			return false;
		}
		$this->vars->seating = $stored;
		$this->vars->mix = $stored;
		// What the search for the numbers reads. It is not run, but its vars are asked after.
		$this->vars->score = 0;
		return true;
	}

	private function _mix_task($items_count)
	{
		if (is_null($this->vars->hash) || $this->itemsProcessed() >= MAX_ITEMS_IN_RUN)
		{
			return 0;
		}
		if (!isset($this->seatingDef))
		{
			$this->seatingDef = new SeatingDef($this->vars->hash);
		}
		$def = $this->seatingDef;
		// Made anew each run, as the annealer of the players is: it only has to count again.
		$mixer = new SeatingMixer(reindex_seating($this->vars->seating), $def->players, $def->games);
		$best = new SeatingMixer(reindex_seating($this->vars->mix), $def->players, $def->games);
		if (!$mixer->usable || !$best->usable)
		{
			return 0;
		}

		$done = $this->itemsProcessed();
		for ($count = 0; $count < $items_count; )
		{
			$mixer->run(self::MIX_MOVES_PER_ITEM, SeatingMixer::temperature(($done + $count) / MAX_ITEMS_IN_RUN));
			++$count;
			if ($done + $count >= MAX_ITEMS_IN_RUN || !$this->canDoOneMoreItem())
			{
				break;
			}
		}

		if ($mixer->getBestCost() < $best->getBestCost() - 0.000001)
		{
			$this->vars->mix = $mixer->getBest();
		}
		$this->vars->seating = $mixer->getSeating();
		return $count;
	}

	private function _mix_end()
	{
		$def = isset($this->seatingDef) ? $this->seatingDef : new SeatingDef($this->vars->hash);

		Db::begin();
		list ($seating, $numbers_full_runs) = Db::record('seating', 'SELECT seating, numbers_full_runs FROM seatings WHERE hash = ?', $this->vars->hash);
		$stored = reindex_seating(json_decode($seating, true));
		$best = reindex_seating($this->vars->mix);

		$stored_mixing = seating_mixing($stored);
		$best_mixing = seating_mixing($best);
		$this->log('Score: ' . round($best_mixing->score, 1) . '; Target: ' . round($stored_mixing->score, 1));

		$numbers_score = $def->calculateNumbersScore($best);
		// A seating is stored for a point of the bar or more. Storing it moves its version on,
		// and every round that took it is then offered it again - which reseats the round, and
		// is not worth doing for a hair.
		$worth = max(SEATING_SCORE_MIN_IMPROVEMENT, ($stored_mixing->chance - $stored_mixing->least) / 100);
		$improved = ($stored_mixing->score - $best_mixing->score >= $worth) &&
			seating_same_tables($stored, $best) &&
			$numbers_score <= $def->calculateNumbersScore($stored);
		++$numbers_full_runs;
		if ($improved)
		{
			$this->log('Success!');
			Db::exec('seating',
				'UPDATE seatings SET numbers_state = "", seating = ?, numbers_runs = numbers_runs + 1, numbers_full_runs = ?, numbers_score = ?, numbers_skip_runs = 0'.
				' WHERE hash = ?', json_encode($best), $numbers_full_runs, $numbers_score, $this->vars->hash);
		}
		else
		{
			Db::exec('seating',
				'UPDATE seatings SET numbers_state = "", numbers_runs = numbers_runs + 1, numbers_full_runs = ?, numbers_void_runs = numbers_void_runs + 1, numbers_skip_runs = 0'.
				' WHERE hash = ?', $numbers_full_runs, $this->vars->hash);
		}
		Db::commit();
		if ($improved)
		{
			$this->_tell_about_better_seating();
		}

		unset($this->vars->mix);
		if (isset($this->seatingDef))
		{
			unset($this->seatingDef);
		}
	}

	function numbers_task($items_count)
	{
		try
		{
			return $this->_numbers_task($items_count);
		}
		catch (\Throwable $e)
		{
			$this->_optimization_failed('numbers', $e);
			return 0;
		}
	}

	private function _numbers_task($items_count)
	{
		if (isset($this->vars->mix))
		{
			return $this->_mix_task($items_count);
		}

		if (is_null($this->vars->hash) || $this->vars->score <= 0 || $this->itemsProcessed() >= MAX_ITEMS_IN_RUN)
		{
			return 0;
		}
		
		if (!isset($this->seatingDef))
		{
			$this->seatingDef = new SeatingDef($this->vars->hash);
		}
		
		for ($count = 0; $count < $items_count && $this->_next_numbers_itteration(); ++$count)
		{
			$this->_swap_current_numbers();
			$score = $this->seatingDef->calculateNumbersScore($this->vars->seating);
			if ($score < $this->vars->score)
			{
				// echo $this->vars->score . ' ↠ ' . $score . '<br>';
				$this->vars->score = $score;
				$this->vars->current_number1 = 0;
				$this->vars->current_number2 = 0;
				$this->vars->current_table = 0;
				$this->vars->current_round = 0;
			}
			else
			{
				$this->_swap_current_numbers();
			}
			if (!$this->canDoOneMoreItem())
			{
				break;
			}
		}
		return $count;
	}

	function numbers_task_start()
	{
		$this->vars->hash = null;
		unset($this->vars->mix);
		$hash = $this->getArg('hash');
		if ($hash == null)
		{
			// Every seating has its turn, the ones least gone over first: one whose numbers are
			// perfect still has its neighbours to mix. It used to be only the seatings with numbers
			// left to mend, which is next to none now that they are worked out exactly.
			$query = new DbQuery('SELECT hash, seating, numbers_state FROM seatings WHERE numbers_full_runs < ' . SEATING_MAX_NUMBERS_OPTIMIZATIONS . ' ORDER BY numbers_void_runs, numbers_runs, hash LIMIT 1');
		}
		else
		{
			$query = new DbQuery('SELECT hash, seating, numbers_state FROM seatings WHERE hash = ?', $hash);
		}
		if ($row = $query->next())
		{
			list ($this->vars->hash, $seating, $state) = $row;

			$this->seatingDef = new SeatingDef($this->vars->hash);

			// The exact way first - see SeatingNumbersBalancer in include/seating.php. The seat
			// numbers are a question with an answer, and working it out takes a moment where
			// the search below took thousands of runs and still stopped a few players short.
			// What it makes is taken only when it scores better than what is stored; then the
			// search carries on from there if anything is left to find, and whatever state an
			// earlier run of it left behind is dropped - it was a climb from somewhere worse.
			// Never allowed to break the run: if it fails, the search goes on as it always has.
			$exact = null;
			try
			{
				$stored = reindex_seating(json_decode($seating, true));
				$stored_score = $this->seatingDef->calculateNumbersScore($stored);
				if ($stored_score <= 0)
				{
					// The numbers are perfect, as they nearly always are - they are worked out as
					// a seating is stored. What is left to do with its seats is to mix the
					// neighbours, and that is a search: see _mix_task().
					if ($this->_mix_start($stored))
					{
						$this->important($this->vars->hash . ': the neighbours');
						return;
					}
					// Nothing to mix either - a single game, or a seating the mixer cannot read. It
					// has had its turn all the same, or it would be the first in the queue for ever.
					$this->log($this->vars->hash . ': the numbers are perfect and there is nothing to mix.');
					Db::exec('seating',
						'UPDATE seatings SET numbers_state = "", numbers_runs = numbers_runs + 1, numbers_void_runs = numbers_void_runs + 1 WHERE hash = ?',
						$this->vars->hash);
					$this->vars->hash = null;
					unset($this->seatingDef);
					return;
				}
				if ($stored_score > 0)
				{
					$balanced = seating_balance_numbers($stored);
					if ($this->seatingDef->calculateNumbersScore($balanced) < $stored_score)
					{
						$exact = $balanced;
					}
				}
			}
			catch (\Throwable $e)
			{
				$this->log('Exact numbers balancing failed for ' . $this->vars->hash . ': ' . $e->getMessage());
				$exact = null;
			}

			if (!is_null($exact))
			{
				$this->vars->seating = $exact;
				$this->vars->current_number1 = 0;
				$this->vars->current_number2 = 0;
				$this->vars->current_table = 0;
				$this->vars->current_round = 0;
				$this->log('Numbers balanced exactly.');
			}
			else if (empty($state))
			{
				$this->vars->seating = reindex_seating(json_decode($seating, true));
				$this->vars->current_number1 = 0;
				$this->vars->current_number2 = 0;
				$this->vars->current_table = 0;
				$this->vars->current_round = 0;
				$this->_shuffle_numbers();
			}
			else
			{
				$state = json_decode($state);
				$this->vars->seating = reindex_seating($state->seating);
				$this->vars->current_number1 = $state->number1;
				$this->vars->current_number2 = $state->number2;
				$this->vars->current_table = $state->table;
				$this->vars->current_round = $state->round;
			}
			
			$this->vars->score = $this->seatingDef->calculateNumbersScore($this->vars->seating);
		}
		if ($this->vars->hash != null)
		{
			$this->important($this->vars->hash . $this->_hash_tournaments($this->vars->hash));
		}
	}

	function numbers_task_end()
	{
		if (is_null($this->vars->hash))
		{
			return;
		}

		if (isset($this->vars->mix))
		{
			$this->_mix_end();
			return;
		}
		
		Db::begin();
		list ($seating, $numbers_full_runs, $score, $numbers_skip_runs) = Db::record('seating', 'SELECT seating, numbers_full_runs, numbers_score, numbers_skip_runs FROM seatings WHERE hash = ?', $this->vars->hash);
		$seating = json_decode($seating);

		$this->log('Score: ' . round($this->vars->score) . '; Target: ' . round($score));
		$is_full_scan = ($this->vars->current_round >= count($this->vars->seating));
		// A perfect score ends it as surely as a full scan does: there is nothing left to look
		// for. The state has to go with it - while a seating has a numbers state the tables
		// optimizer will not touch it, and a state kept beside a perfect score kept it away
		// for good.
		$is_perfect = ($this->vars->score <= 0);
		if ($is_full_scan || $is_perfect)
		{
			++$numbers_full_runs;
			$state = '';
			$this->log('Full scan end.');
		}
		else
		{
			$state = new stdClass();
			$state->seating = $this->vars->seating;
			$state->number1 = $this->vars->current_number1;
			$state->number2 = $this->vars->current_number2;
			$state->table = $this->vars->current_table;
			$state->round = $this->vars->current_round;
			$state = json_encode($state);
		}

		$counter_reached = ($numbers_skip_runs + 1 >= SEATING_NUMBERS_SKIP_RUNS);
		$improved = ($score - $this->vars->score >= SEATING_SCORE_MIN_IMPROVEMENT);
		// As in players_task_end(): a perfect seating, but not over a perfect one.
		$save_seating = ($this->vars->score <= 0 && (is_null($score) || $score > 0)) || ($improved && ($is_full_scan || $counter_reached));
		$reset_counter = $is_full_scan || $counter_reached;

		if ($save_seating)
		{
			$this->log('Success!');
			Db::exec('seating',
				'UPDATE seatings SET numbers_state = ?, seating = ?, numbers_runs = numbers_runs + 1, numbers_full_runs = ?, numbers_score = ?, numbers_skip_runs = 0, tables_state = ""'.
				' WHERE hash = ?', $state, json_encode($this->vars->seating), $numbers_full_runs, $this->vars->score, $this->vars->hash);
		}
		else
		{
			$skip_runs_expr = $reset_counter ? '0' : 'numbers_skip_runs + 1';
			$void_runs_expr = $improved ? '' : ' + 1';
			Db::exec('seating',
				'UPDATE seatings SET numbers_state = ?, numbers_runs = numbers_runs + 1, numbers_full_runs = ?, numbers_void_runs = numbers_void_runs' . $void_runs_expr . ', numbers_skip_runs = ' . $skip_runs_expr .
				' WHERE hash = ?', $state, $numbers_full_runs, $this->vars->hash);
		}
		Db::commit();
		// A perfect seating is stored over an imperfect one even if it is not better by enough; only a better one is news.
		if ($save_seating && $improved)
		{
			$this->_tell_about_better_seating();
		}

		if (isset($this->seatingDef))
		{
			unset($this->seatingDef);
		}
	}

	//-------------------------------------------------------------------------------------------------------
	// SeatingOptimization.extract_seatings
	// Every finished tournament has its rounds checked against the games that were really played,
	// and the seatings it played are offered to the seatings table.
	//
	// Once the games are in, they are what happened, and a round whose seating says otherwise is
	// wrong - its pages show tables that were never sat at. That happens when a seating is made
	// here and the games come from somewhere else that seated the players its own way (iMafia).
	// Such a round gets the seating it played, read off its games. Where those cannot make a
	// seating at all - a substitute played some of the games, and the players no longer play
	// equally - the round keeps its plan.
	//
	// A seating that was played is also compared with the one the table holds for its shape and
	// takes its place when it is better - see seating_take_if_better() in include/seating.php.
	//
	// A tournament is marked with TOURNAMENT_FLAG_SEATING_EXTRACTED when it has been through this,
	// and the mark comes off whenever one of its games is saved (Game::update() in include/
	// game.php), so that a tournament whose games arrive after it is finished is checked again.
	//-------------------------------------------------------------------------------------------------------
	function extract_seatings_task_start()
	{
		$this->vars->last_id = 0;
	}

	function extract_seatings_task($items_count)
	{
		// A run that goes on with the task finds the variables it saved - and none when the task was
		// named in the task file before it had ever saved any: the first run of it, on December 20, 2026.
		if (!isset($this->vars->last_id))
		{
			$this->vars->last_id = 0;
		}
		$count = 0;
		// Only process finished tournaments that have not yet been visited.
		$mask = TOURNAMENT_FLAG_FINISHED | TOURNAMENT_FLAG_SEATING_EXTRACTED;
		$query = new DbQuery(
			'SELECT id FROM tournaments WHERE id > ? AND (flags & ?) = ? ORDER BY id LIMIT ' . $items_count,
			$this->vars->last_id, $mask, TOURNAMENT_FLAG_FINISHED);
		while ($row = $query->next())
		{
			++$count;
			$tid = (int)$row[0];
			$this->vars->last_id = $tid;
			$this->_extract_tournament_seating($tid);
			Db::exec('tournament', 'UPDATE tournaments SET flags = flags | ? WHERE id = ?',
				TOURNAMENT_FLAG_SEATING_EXTRACTED, $tid);
			if (!$this->canDoOneMoreItem())
			{
				break;
			}
		}
		return $count;
	}

	// Try to find and store a canonical seating for every event in a tournament
	// (main round, semifinals, finals — whatever exists).
	private function _extract_tournament_seating($tid)
	{
		// The tournament says whether it is a team tournament and who is on which team. The
		// seating itself cannot: a teammate pair and two players who happened never to meet look
		// exactly alike in it. Reading it here is what lets the extracted hash record the team
		// size rather than spelling out every teammate pair.
		list($team_size, $teams_by_user) = tournament_teams($tid);

		// Same reasoning for the pairs that had to be kept apart. The seating cannot tell a rule
		// from a coincidence - most pairs never meet once there is more than one table - so the
		// rules are read from the tournament, its club, its leagues and the global list, and the
		// seating is only asked to confirm each one.
		//
		// Keyed by club because the rules are read for the event's club, which is what
		// api/ops/event.php uses when it generates a seating, and an event may belong to a
		// different club than its tournament. Nearly always there is one club and one lookup.
		$pairs_by_club = array();

		$q = new DbQuery('SELECT id, misc, club_id FROM events WHERE tournament_id = ? ORDER BY round, id', $tid);
		while ($row = $q->next())
		{
			list($event_id, $misc_str, $event_club_id) = $row;
			$event_id = (int)$event_id;
			$event_club_id = (int)$event_club_id;
			$misc = $misc_str !== null ? json_decode($misc_str) : null;

			if (!isset($pairs_by_club[$event_club_id]))
			{
				$pairs_by_club[$event_club_id] = get_tournament_separate_pairs($tid, $event_club_id);
			}
			$pairs_by_user = $pairs_by_club[$event_club_id];

			$played = null;
			if ($misc !== null && isset($misc->seating) && isset($misc->seating->rounds) &&
				!$this->_round_follows_seating($event_id, $misc->seating))
			{
				// The games went their own way. The round gets the seating that was really played,
				// when the games make a seating at all, and keeps its plan when they do not.
				$played = $this->_seating_from_games($tid, $event_id);
				if ($played === null)
				{
					$this->log('Tournament ' . $tid . ' event ' . $event_id . ' was not played to its seating, and its games make no seating - the seating is kept.');
					continue;
				}
				$this->log('Tournament ' . $tid . ' event ' . $event_id . ' was not played to its seating - it gets the seating it played.');
			}
			else if ($misc !== null && isset($misc->seating) && isset($misc->seating->rounds))
			{
				if (isset($misc->seating->version))
				{
					continue; // Played as it was assigned from the seatings table - nothing to learn from it.
				}

				// Seating exists but was stored without a version (e.g. old DimTom import, direct
				// assignment before versioning was introduced, or an earlier run of this task).
				// Identify it now.
				$rounds = json_decode(json_encode($misc->seating->rounds), true);
				if (is_array($rounds))
				{
					$user_to_index = array();
					if (isset($misc->seating->mapping))
					{
						// A mapping means the rounds already hold 0-based player numbers and it
						// says who each number is. Renumbering them would be wrong twice over:
						// they need none, and 0 is an ordinary player here rather than the empty
						// seat that seating_has_valid_player_ids() takes it for.
						foreach ((array)$misc->seating->mapping as $slot => $user_id)
						{
							$user_to_index[(int)$user_id] = (int)$slot;
						}
					}
					else
					{
						// No mapping: the rounds are written in user ids. Check them before
						// renumbering, because afterwards a placeholder value is indistinguishable
						// from a player number. See seating_has_valid_player_ids().
						if (!seating_has_valid_player_ids($rounds))
						{
							$this->log('Tournament ' . $tid . ' event ' . $event_id .
								' has a damaged seating in misc (a seat holds no real player, or a player sits twice in one round) - skipped.');
							continue;
						}
						$rounds = normalize_seating_to_indices($rounds, $user_to_index);
					}
					$teams = teams_in_indexes($teams_by_user, $team_size, $user_to_index);
					$restrictions = restrictions_in_indexes($pairs_by_user, $user_to_index);
					$r = ensure_seating_existance($rounds, $team_size, $teams, $restrictions, true);
					$this->_log_extracted($tid, $event_id, 'misc', $r);
					$this->_write_hash_to_event_misc($event_id, $misc, $r->hash);
					continue;
				}
			}

			// No misc.seating, or one the games did not follow - the seating is read off the games.
			$extracted = ($played !== null) ? $played : $this->_seating_from_games($tid, $event_id);
			if ($extracted !== null)
			{
				// $extracted->mapping is slot => user_id, the other way round from what the
				// team lookup needs.
				$user_to_index = array();
				foreach ($extracted->mapping as $slot => $user_id)
				{
					$user_to_index[(int)$user_id] = (int)$slot;
				}
				$teams = teams_in_indexes($teams_by_user, $team_size, $user_to_index);
				$restrictions = restrictions_in_indexes($pairs_by_user, $user_to_index);
				$r = ensure_seating_existance($extracted->rounds, $team_size, $teams, $restrictions, true);
				$this->_log_extracted($tid, $event_id, 'games', $r);
				if ($r->hash !== null)
				{
					$this->_write_seating_to_event_misc($event_id, $misc, $r->hash, $extracted->rounds, $extracted->mapping);
				}
			}
		}
	}

	// Name the seating an event already carries, without touching anything else in misc.
	//
	// This is for seatings that were already in misc and only had to be identified. Their rounds
	// are the event's own and stay exactly as they are, so _write_seating_to_event_misc() - which
	// replaces rounds and mapping - must not be used here. No version is written either: a version
	// says the seating was taken from the seatings table at that point in its optimization history,
	// and this one was not. Without it, a later run simply identifies the event again, which is
	// what makes this self-healing if the hash format changes; the write below is skipped when the
	// hash still matches, so repeated runs cost nothing.
	private function _write_hash_to_event_misc($event_id, $misc, $hash)
	{
		if ($hash === null || (isset($misc->seating->hash) && $misc->seating->hash === $hash))
		{
			return;
		}
		$misc->seating->hash = $hash;
		Db::exec('event', 'UPDATE events SET misc = ? WHERE id = ?', json_encode($misc), $event_id);
	}

	// Build misc.seating from the extracted seating and persist it on the event so future
	// runs (and other code that reads misc.seating) can use it directly.
	//
	// No version is written. A version says the seating was taken from the seatings table at a
	// given point in its optimization history; this one was read off the game records, which is
	// a different thing, and the loop above skips any event that carries one. Writing it here
	// froze the extractor's own output: a hash derived once could never be derived again, so
	// when the rules for deriving it changed the event kept the old answer for good. Without it
	// the event is simply identified again on the next run, and corrects itself.
	private function _write_seating_to_event_misc($event_id, $misc, $hash, $rounds, $mapping)
	{
		if ($misc === null)
		{
			$misc = new stdClass();
		}
		$misc->seating          = new stdClass();
		$misc->seating->hash    = $hash;
		$misc->seating->rounds  = $rounds;
		$misc->seating->mapping = $mapping;
		Db::exec('event', 'UPDATE events SET misc = ? WHERE id = ?', json_encode($misc), $event_id);
	}

	private function _log_extracted($tid, $event_id, $source, $r)
	{
		$prefix = 'Tournament ' . $tid . ' event ' . $event_id;
		if ($r->hash === null)
		{
			$this->log($prefix . ' has invalid seating in ' . $source . ' (unequal play counts).');
		}
		else if ($r->created)
		{
			$this->log($prefix . ' extracted seating ' . $r->hash . ' from ' . $source . '.');
		}
		else if ($r->replaced)
		{
			$this->log($prefix . ' extracted seating ' . $r->hash . ' from ' . $source . ' - better than ours, taken.');
		}
		else
		{
			$this->log($prefix . ' extracted seating ' . $r->hash . ' from ' . $source . ' — already exists.');
		}
	}

	// Whether a round was played to its seating. A played game is taken to follow it when the
	// players of the seating who sat at it were all at one table of that game in the seating -
	// anybody the seating does not name is a substitute and is left out of it, so a round played
	// to its seating with a substitute or two still follows it. Games are taken in the order of
	// their numbers rather than by the numbers themselves, so that a final numbered on from the
	// main round lines up with its own seating; a table may have had another number than the
	// seating gave it.
	//
	// Measured on the finished rounds of the local database: seven of some three hundred and sixty
	// do not follow their seating this way, substitutes and all. Among them a round seated in
	// iMafia, where not one game of 33 was played at a table of ours, and one where two games of
	// 30 went otherwise.
	//
	// A round without numbered games has nothing to contradict its seating, and follows it.
	private function _round_follows_seating($event_id, $seating)
	{
		$rounds = reindex_seating(json_decode(json_encode($seating->rounds), true));
		$mapping = isset($seating->mapping) ? (array)$seating->mapping : null;
		$planned = array();   // planned[round][table][user_id] = true
		$named = array();     // everybody the seating names
		foreach ($rounds as $r => $round)
		{
			foreach ($round as $t => $table)
			{
				foreach ($table as $seat)
				{
					$user_id = (int)$seat;
					if (!is_null($mapping))
					{
						$entry = isset($mapping[$user_id]) ? $mapping[$user_id] : 0;
						$user_id = is_object($entry) ? (isset($entry->id) ? (int)$entry->id : 0) : (int)$entry;
					}
					if ($user_id > 0)
					{
						$planned[$r][$t][$user_id] = true;
						$named[$user_id] = true;
					}
				}
			}
		}

		// The games are the ones _seating_from_games() reads a seating off - rated, not canceled,
		// a full table of ten - so that the two never disagree about what was played. A round is
		// full of other games: tried and abandoned, played short-handed, not counted. Asked about
		// them, the test said a round had left its seating when it had not, and the round was
		// given back the very seating it had, only without its version.
		$games = array();   // game id => (game number, players)
		$query = new DbQuery(
			'SELECT g.id, g.game_num, p.user_id FROM games g JOIN players p ON p.game_id = g.id' .
			' WHERE g.event_id = ? AND (g.flags & ' . (GAME_FLAG_CANCELED | GAME_FLAG_COUNTED) . ') = ' . GAME_FLAG_COUNTED .
			' AND g.game_num IS NOT NULL AND g.table_num IS NOT NULL',
			$event_id);
		while ($row = $query->next())
		{
			$games[(int)$row[0]][0] = (int)$row[1];
			$games[(int)$row[0]][1][] = (int)$row[2];
		}
		foreach ($games as $id => $game)
		{
			if (count($game[1]) != 10)
			{
				unset($games[$id]);
			}
		}
		if (empty($games))
		{
			return true;
		}

		$numbers = array();
		foreach ($games as $game)
		{
			$numbers[$game[0]] = true;
		}
		ksort($numbers);
		$rank = array_flip(array_keys($numbers));

		foreach ($games as $game)
		{
			$r = $rank[$game[0]];
			if (!isset($planned[$r]))
			{
				return false;
			}
			$fits_a_table = false;
			foreach ($planned[$r] as $table)
			{
				$fits = true;
				foreach ($game[1] as $user_id)
				{
					if (isset($named[$user_id]) && !isset($table[$user_id]))
					{
						$fits = false;
						break;
					}
				}
				if ($fits)
				{
					$fits_a_table = true;
					break;
				}
			}
			if (!$fits_a_table)
			{
				return false;
			}
		}
		return true;
	}

	// Reconstruct a [round][table][seat]=slot seating from the games of one event.
	// Returns null when no valid uniform seating can be built.
	private function _seating_from_games($tid, $event_id)
	{
		// Load all rated, non-canceled games with their seated players in one query.
		// $games[i] = ['tnum' => ?, 'gnum' => ?, 'seats' => [0..9 => user_id]]
		$games = array();
		$q = new DbQuery(
			'SELECT g.id, g.table_num, g.game_num, p.number, p.user_id' .
			' FROM games g JOIN players p ON p.game_id = g.id' .
			' WHERE g.event_id = ? AND (g.flags & ' . (GAME_FLAG_CANCELED | GAME_FLAG_COUNTED) . ') = ' . GAME_FLAG_COUNTED .
			' ORDER BY g.id, p.number',
			$event_id);
		while ($row = $q->next())
		{
			$gid = (int)$row[0];
			if (!isset($games[$gid]))
			{
				$games[$gid] = array(
					'tnum'  => $row[1] !== null ? (int)$row[1] : null,
					'gnum'  => $row[2] !== null ? (int)$row[2] : null,
					'seats' => array(),
				);
			}
			$games[$gid]['seats'][(int)$row[3] - 1] = (int)$row[4];
		}
		// Keep only games with a full table of 10 players, re-index sequentially.
		foreach ($games as $gid => $g)
		{
			if (count($g['seats']) != 10)
			{
				unset($games[$gid]);
			}
		}
		$games = array_values($games);
		if (empty($games))
		{
			$this->log('Tournament ' . $tid . ' event ' . $event_id . ' has no rated games with a full table.');
			return null;
		}

		if ($games[0]['tnum'] === null || $games[0]['gnum'] === null)
		{
			$this->log('Tournament ' . $tid . ' event ' . $event_id . ' has no table/game numbers — seating cannot be extracted.');
			return null;
		}

		// Build raw seating: [round][table][seat] = user_id
		$raw = array();
		foreach ($games as $g)
		{
			if ($g['tnum'] !== null && $g['gnum'] !== null)
			{
				$raw[$g['gnum'] - 1][$g['tnum'] - 1] = $g['seats'];
			}
		}

		if (empty($raw))
		{
			$this->log('Tournament ' . $tid . ' event ' . $event_id . ' produced no rounds.');
			return null;
		}
		ksort($raw);
		foreach ($raw as &$round)
		{
			ksort($round);
		}
		unset($round);

		// Count how many rounds each user participated in.
		$user_rounds = array(); // user_id → [round => true]
		foreach ($raw as $r => $round)
		{
			foreach ($round as $table)
			{
				foreach ($table as $uid)
				{
					$user_rounds[$uid][$r] = true;
				}
			}
		}

		$round_counts = array_map('count', $user_rounds);

		if (count(array_unique($round_counts)) != 1)
		{
			// Substitute players: merge users with disjoint round sets summing to expected.
			$merge_map = $this->_merge_substitute_players($user_rounds, $round_counts, max($round_counts));
			if ($merge_map === null)
			{
				$this->log('Tournament ' . $tid . ' event ' . $event_id . ' unable to merge players with different number of games.');
				return null;
			}

			foreach ($raw as $r => $round)
			{
				foreach ($round as $t => $table)
				{
					foreach ($table as $seat => $uid)
					{
						if (isset($merge_map[$uid]))
						{
							$raw[$r][$t][$seat] = $merge_map[$uid];
						}
					}
				}
			}

			// Remap user_rounds via merge_map.
			$merged = array();
			foreach ($user_rounds as $uid => $rounds)
			{
				$canonical = isset($merge_map[$uid]) ? $merge_map[$uid] : $uid;
				$merged[$canonical] = isset($merged[$canonical]) ? $merged[$canonical] + $rounds : $rounds;
			}
			$user_rounds = $merged;
			if (count(array_unique(array_map('count', $user_rounds))) != 1)
			{
				$this->log('Tournament ' . $tid . ' event ' . $event_id . ' player round counts still uneven after merge.');
				return null;
			}
		}

		// Convert user_ids to 0-based slot indices.
		$users = array_keys($user_rounds);
		sort($users);
		$u2s = array_flip($users);

		$seating = array();
		foreach ($raw as $r => $round)
		{
			$seating[$r] = array();
			foreach ($round as $t => $table)
			{
				$seating[$r][$t] = array();
				foreach ($table as $uid)
				{
					$seating[$r][$t][] = $u2s[$uid];
				}
			}
		}
		$result = new stdClass();
		$result->rounds  = reindex_seating($seating); // dense 0-based; games may be numbered from >1
		$result->mapping = $users; // slot → user_id
		return $result;
	}

	// Greedy merge for substitute players.
	// Partial users (< $expected rounds) are grouped so that each group's round sets are
	// pairwise disjoint and their combined round count equals $expected.
	// Returns merge_map [user_id → canonical_user_id] for non-canonical members, or null on failure.
	private function _merge_substitute_players($user_rounds, $round_counts, $expected)
	{
		$partial = array_keys(array_filter($round_counts, function($c) use ($expected) {
			return $c < $expected;
		}));

		$merge_map = array();
		$assigned  = array();

		foreach ($partial as $uid)
		{
			if (isset($assigned[$uid]))
			{
				continue;
			}
			$group      = array($uid);
			$grp_rounds = $user_rounds[$uid];
			$grp_count  = $round_counts[$uid];
			$assigned[$uid] = true;

			while ($grp_count < $expected)
			{
				$found = false;
				foreach ($partial as $uid2)
				{
					if (isset($assigned[$uid2]))
					{
						continue;
					}
					if ($grp_count + $round_counts[$uid2] > $expected)
					{
						continue;
					}
					// Round sets must be disjoint.
					if (!empty(array_intersect_key($grp_rounds, $user_rounds[$uid2])))
					{
						continue;
					}
					$group[]    = $uid2;
					$grp_rounds += $user_rounds[$uid2];
					$grp_count  += $round_counts[$uid2];
					$assigned[$uid2] = true;
					$found = true;
					break;
				}
				if (!$found)
				{
					return null;
				}
			}
			if ($grp_count !== $expected)
			{
				return null;
			}

			$canonical = $group[0];
			foreach ($group as $gm)
			{
				if ($gm !== $canonical)
				{
					$merge_map[$gm] = $canonical;
				}
			}
		}
		return $merge_map;
	}
}

$updater = new SeatingOptimization();
$updater->run();

?>
