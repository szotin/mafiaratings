<?php

require_once 'include/updater.php';
require_once 'include/game.php';
require_once 'include/votings.php';

//-------------------------------------------------------------------------------------------------------
// Counts the votes of the games already written down the way the stats of the voting count them now.
//
// db/alter247.sql added to the players table the votes without round 0 and without the rounds where
// the votes were split (include/votings.php): votes_*, votes_by_*, the deciding ones out_votes_*, and
// the ones in the critical rounds crit_votes_*. A game saved since fills them in itself; for every game
// written down before, they are NULL. This script:
//
//  - sets them to 0 for everybody who has them NULL: a game without the voting entered has none;
//  - counts them from the json of every game with the voting entered and writes what differs.
//
// voted_* and voted_by_* are not touched: the scoring gives points by them. Nothing is rescored. What it
// writes was NULL before, so there is nothing to back up. Running it twice changes nothing the second time.
//
//     php recount_votes.php -test -time 300 -log_level 3 -dry
//     php recount_votes.php -test -time 300 -log_level 3
//
// or in the browser, signed in as an administrator: recount_votes.php?dry=1, then recount_votes.php?time=120
// again until it says "Complete." (runs=0 reloads it by itself).
//
// -dry (or dry=1) reports what would change without writing anything.
//-------------------------------------------------------------------------------------------------------
class RecountVotes extends Updater
{
	private $dryRun = false;
	private static $columns = array(
		'votes_civil', 'votes_mafia', 'votes_sheriff', 'votes_by_civil', 'votes_by_mafia', 'votes_by_sheriff',
		'out_votes_civil', 'out_votes_mafia', 'out_votes_sheriff', 'crit_votes_civil', 'crit_votes_mafia', 'crit_votes_sheriff');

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
		if (isset($_SERVER['argv']))
		{
			foreach ($_SERVER['argv'] as $arg)
			{
				if ($arg == '-dry')
				{
					$this->dryRun = true;
				}
			}
		}
	}

	function recount_task_start()
	{
		$this->vars->last_id = 0;
		$this->vars->games = 0;
		$this->vars->players = 0;
		$this->vars->broken = 0;

		if ($this->dryRun)
		{
			$this->log('DRY RUN - nothing will be written.');
		}
		else
		{
			$set = array();
			foreach (RecountVotes::$columns as $column)
			{
				$set[] = $column . ' = 0';
			}
			Db::exec(get_label('player'), 'UPDATE players SET ' . implode(', ', $set) . ' WHERE votes_civil IS NULL');
		}

		list($total) = Db::record(get_label('game'), 'SELECT COUNT(*) FROM games WHERE ' . $this->_condition());
		$this->log('Games with the voting entered: ' . (int)$total . '.');
	}

	private function _condition()
	{
		return '(feature_flags & ' . GAME_FEATURE_FLAG_VOTING . ') <> 0';
	}

	private static function _role_column($role)
	{
		switch ($role)
		{
			case 'sheriff':
				return 'sheriff';
			case 'maf':
			case 'don':
				return 'mafia';
		}
		return 'civil';
	}

	function recount_task($items_count)
	{
		// Read the batch out before touching anything: the updates below would otherwise run while
		// this query is still being walked.
		$rows = array();
		$query = new DbQuery('SELECT id, json FROM games WHERE id > ? AND ' . $this->_condition() . ' ORDER BY id LIMIT ' . $items_count, $this->vars->last_id);
		while ($row = $query->next())
		{
			$rows[] = $row;
		}

		$count = 0;
		foreach ($rows as $row)
		{
			list ($game_id, $json) = $row;
			$game_id = (int)$game_id;
			$this->vars->last_id = $game_id;
			++$count;

			$data = json_decode($json);
			if (!is_object($data) || !isset($data->players) || !is_array($data->players))
			{
				++$this->vars->broken;
				$this->log('Game ' . $game_id . ' is not readable json - skipped.', LOG_ALL, LOG_LEVEL_ERROR);
				continue;
			}

			// what each number should have
			$new = array();
			foreach ($data->players as $i => $player)
			{
				$new[$i + 1] = array_fill_keys(RecountVotes::$columns, 0);
			}
			foreach (stats_votings($data->players) as $voting)
			{
				foreach ($voting->votes as $src => $dst)
				{
					$column = RecountVotes::_role_column(isset($data->players[$dst - 1]->role) ? $data->players[$dst - 1]->role : 'civ');
					$by = RecountVotes::_role_column(isset($data->players[$src - 1]->role) ? $data->players[$src - 1]->role : 'civ');
					++$new[$src]['votes_' . $column];
					++$new[$dst]['votes_by_' . $by];
					if ($dst == $voting->out)
					{
						++$new[$src]['out_votes_' . $column];
					}
					if ($voting->critical)
					{
						++$new[$src]['crit_votes_' . $column];
					}
				}
			}

			// what they have now, and what differs
			$changes = array();
			$query = new DbQuery('SELECT number, ' . implode(', ', RecountVotes::$columns) . ' FROM players WHERE game_id = ?', $game_id);
			while ($r = $query->next())
			{
				$number = (int)$r[0];
				if (!isset($new[$number]))
				{
					continue;
				}
				foreach (RecountVotes::$columns as $j => $column)
				{
					if (is_null($r[$j + 1]) || (int)$r[$j + 1] != $new[$number][$column])
					{
						$changes[] = $number;
						break;
					}
				}
			}
			if (count($changes) == 0)
			{
				continue;
			}

			++$this->vars->games;
			$this->vars->players += count($changes);
			$this->log('Game ' . $game_id . ': players ' . implode(', ', $changes) . '.', LOG_ALL, LOG_LEVEL_DEBUG);
			if ($this->dryRun)
			{
				continue;
			}

			Db::begin();
			foreach ($changes as $number)
			{
				$set = array();
				$args = array();
				foreach (RecountVotes::$columns as $column)
				{
					$set[] = $column . ' = ?';
					$args[] = $new[$number][$column];
				}
				$args[] = $game_id;
				$args[] = $number;
				Db::exec(get_label('player'), 'UPDATE players SET ' . implode(', ', $set) . ' WHERE game_id = ? AND number = ?', $args);
			}
			Db::commit();

			if (!$this->canDoOneMoreItem())
			{
				break;
			}
		}
		return $count;
	}

	function recount_task_end()
	{
		$this->log('Games ' . ($this->dryRun ? 'that would be changed' : 'changed') . ': ' . (int)$this->vars->games .
			'; players: ' . (int)$this->vars->players . '.');
		if ((int)$this->vars->broken > 0)
		{
			$this->log('Games skipped: ' . (int)$this->vars->broken . '.', LOG_ALL, LOG_LEVEL_ERROR);
		}
	}
}

$updater = new RecountVotes();
$updater->run();

?>