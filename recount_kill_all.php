<?php

require_once 'include/updater.php';
require_once 'include/game.php';
require_once 'include/votings.php';

//-------------------------------------------------------------------------------------------------------
// Counts how the players of the games already written down voted for killing all.
//
// db/alter248.sql added to the players table the votings for killing all - the voting a split ends with -
// that a player voted in, and the yes ones of them, in round 0 and in the other rounds apart:
// kill_all_votes_0, kill_all_yes_0, kill_all_votes, kill_all_yes, and apart from those with four left
// kill_all_votes_4, kill_all_yes_4 (kill_all_votes() in include/votings.php).
// A game saved since fills them in itself; for every game written down before, they are NULL. This script:
//
//  - sets them to 0 for everybody who has them NULL: a game without the voting entered has none;
//  - counts them from the json of every game with the voting entered and writes what differs.
//
// Nothing else is touched and nothing is rescored. What it writes was NULL before, so there is nothing to
// back up. Running it twice changes nothing the second time.
//
//     php recount_kill_all.php -test -time 300 -log_level 3 -dry
//     php recount_kill_all.php -test -time 300 -log_level 3
//
// or in the browser, signed in as an administrator: recount_kill_all.php?dry=1, then
// recount_kill_all.php?time=120 again until it says "Complete.".
//
// -dry (or dry=1) reports what would change without writing anything.
//-------------------------------------------------------------------------------------------------------
class RecountKillAll extends Updater
{
	private $dryRun = false;
	private static $columns = array('kill_all_votes_0', 'kill_all_yes_0', 'kill_all_votes', 'kill_all_yes', 'kill_all_votes_4', 'kill_all_yes_4');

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
		$this->vars->sums = array(0, 0, 0, 0, 0, 0);

		if ($this->dryRun)
		{
			$this->log('DRY RUN - nothing will be written.');
		}
		else
		{
			$set = array();
			foreach (RecountKillAll::$columns as $column)
			{
				$set[] = $column . ' = 0';
			}
			Db::exec(get_label('player'), 'UPDATE players SET ' . implode(', ', $set) . ' WHERE kill_all_votes_0 IS NULL OR kill_all_votes_4 IS NULL');
		}

		list($total) = Db::record(get_label('game'), 'SELECT COUNT(*) FROM games WHERE ' . $this->_condition());
		$this->log('Games with the voting entered: ' . (int)$total . '.');
	}

	private function _condition()
	{
		return '(feature_flags & ' . GAME_FEATURE_FLAG_VOTING . ') <> 0';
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
			$kill_all = kill_all_votes($data->players);
			foreach ($data->players as $i => $player)
			{
				$new[$i + 1] = $kill_all[$i];
				for ($j = 0; $j < 6; ++$j)
				{
					$this->vars->sums[$j] += $new[$i + 1][$j];
				}
			}

			// what they have now, and what differs
			$changes = array();
			$query = new DbQuery('SELECT number, ' . implode(', ', RecountKillAll::$columns) . ' FROM players WHERE game_id = ?', $game_id);
			while ($r = $query->next())
			{
				$number = (int)$r[0];
				if (!isset($new[$number]))
				{
					continue;
				}
				for ($j = 0; $j < 6; ++$j)
				{
					if (is_null($r[$j + 1]) || (int)$r[$j + 1] != $new[$number][$j])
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
				$args = $new[$number];
				$args[] = $game_id;
				$args[] = $number;
				Db::exec(get_label('player'), 'UPDATE players SET ' . implode(' = ?, ', RecountKillAll::$columns) . ' = ? WHERE game_id = ? AND number = ?', $args);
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
		list($votes0, $yes0, $votes, $yes, $votes4, $yes4) = $this->vars->sums;
		$this->log('Votes for killing all in round 0: ' . $yes0 . ' of ' . $votes0 . '; in the other rounds: ' . $yes . ' of ' . $votes . '.');
		$this->log('With four left: ' . $yes4 . ' of ' . $votes4 . '.');
		if ((int)$this->vars->broken > 0)
		{
			$this->log('Games skipped: ' . (int)$this->vars->broken . '.', LOG_ALL, LOG_LEVEL_ERROR);
		}
	}
}

$updater = new RecountKillAll();
$updater->run();

?>
