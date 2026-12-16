<?php

require_once 'include/updater.php';
require_once 'include/game.php';
require_once 'include/game_players_stats.php';

//-------------------------------------------------------------------------------------------------------
// Fixes the splits of the games already written down: a split with no revote after it, and a repeated
// split with no voting to lift them - the way Game::check_splitting() fixes a game when it is saved.
// The old game client left hundreds of games like that, 5548 among them.
//
// Only the voting is touched, not the rest of the game: the game is not saved through Game::update(),
// which would recount all the stats of its players, fix whatever else is wrong in it, keep it in
// game_issues and tell the administrators. Here:
//
//  - the voting of the players changes in games.json, and nothing else in it;
//  - voted_civil, voted_mafia, voted_sheriff, voted_by_civil, voted_by_mafia, voted_by_sheriff of the
//    players change by as much as the added votes make - the first day is not counted in them, so
//    most of the games change in the json only;
//  - the scoring flags are left alone: they are what the points were given for, and nothing is
//    rescored. A player whose "all votes against mafia/town" would change is written to the log.
//
// A game with no even share of the votes (an odd number of voters, see get_repeating_revote()) has no
// fix but removing its voting, so it is left as it is and written to the log.
//
// Before it changes a game it appends what was there to fix_splits.backup.sql - the statements that put
// it back. Running it twice changes nothing the second time.
//
//     php fix_splits.php -time 300 -log_level 3 -dry
//     php fix_splits.php -time 300 -log_level 3
//
// -dry (or dry=1) reports what would change without writing anything.
//-------------------------------------------------------------------------------------------------------
class FixSplits extends Updater
{
	private $dryRun = false;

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

	function fix_task_start()
	{
		$this->vars->last_id = 0;
		$this->vars->games = 0;
		$this->vars->players = 0;
		$this->vars->flags = 0;
		$this->vars->left = 0;
		$this->vars->broken = 0;

		if ($this->dryRun)
		{
			$this->log('DRY RUN - nothing will be written.');
		}

		list($total) = Db::record(get_label('game'), 'SELECT COUNT(*) FROM games WHERE ' . $this->_condition());
		$this->log('Games to look at: ' . (int)$total . '.');
	}

	private function _condition()
	{
		return '(feature_flags & ' . GAME_FEATURE_FLAG_VOTING . ') <> 0';
	}

	function fix_task($items_count)
	{
		// Read the batch out before touching anything: the updates below would otherwise run while
		// this query is still being walked.
		$rows = array();
		$query = new DbQuery('SELECT id, json, feature_flags FROM games WHERE id > ? AND ' . $this->_condition() . ' ORDER BY id LIMIT ' . $items_count, $this->vars->last_id);
		while ($row = $query->next())
		{
			$rows[] = $row;
		}

		$count = 0;
		foreach ($rows as $row)
		{
			list ($game_id, $json, $feature_flags) = $row;
			$game_id = (int)$game_id;
			$feature_flags = (int)$feature_flags;
			$this->vars->last_id = $game_id;
			++$count;

			$data = json_decode($json);
			if (!is_object($data) || !isset($data->players) || !is_array($data->players) || count($data->players) != 10)
			{
				++$this->vars->broken;
				$this->log('Game ' . $game_id . ' is not readable json - skipped.', LOG_ALL, LOG_LEVEL_ERROR);
				continue;
			}

			// the splits only, not the other checks of the game
			try
			{
				$game = new Game($json, $feature_flags);
				$game->init_votings(true);
				for ($i = 0; $i < 10 && !$game->check_splitting(true); ++$i)
				{
					$game->init_votings(true);
				}
			}
			catch (Throwable $e)
			{
				++$this->vars->broken;
				$this->log('Game ' . $game_id . ': ' . $e->getMessage() . ' - skipped.', LOG_ALL, LOG_LEVEL_ERROR);
				continue;
			}
			if (!isset($game->issues))
			{
				continue;
			}
			if (($game->flags & GAME_FEATURE_FLAG_VOTING) == 0)
			{
				++$this->vars->left;
				$this->log('Game ' . $game_id . ' is left as it is: ' . implode(' ', $game->issues), LOG_ALL, LOG_LEVEL_ERROR);
				continue;
			}

			// The voting of the players goes into the json as it is stored; nothing else in it changes.
			$new_data = json_decode($json);
			$changed = false;
			for ($i = 0; $i < 10; ++$i)
			{
				$old_voting = isset($data->players[$i]->voting) ? $data->players[$i]->voting : NULL;
				$new_voting = isset($game->data->players[$i]->voting) ? $game->data->players[$i]->voting : NULL;
				if (json_encode($old_voting) != json_encode($new_voting))
				{
					$new_data->players[$i]->voting = $new_voting;
					$changed = true;
				}
			}
			if (!$changed)
			{
				continue;
			}
			$new_json = json_encode($new_data);

			// What the added votes change in the stats of the players: the difference between the stats
			// of the game before and after, put over what is stored.
			$old_stats = new GamePlayersStats(new Game($json, $feature_flags));
			$new_stats = new GamePlayersStats(new Game($new_json, $feature_flags));
			$columns = array('voted_civil', 'voted_mafia', 'voted_sheriff', 'voted_by_civil', 'voted_by_mafia', 'voted_by_sheriff');
			$player_changes = array();
			for ($i = 0; $i < 10; ++$i)
			{
				$old_p = $old_stats->players[$i];
				$new_p = $new_stats->players[$i];
				$delta = array();
				foreach ($columns as $column)
				{
					$d = (isset($new_p->$column) ? $new_p->$column : 0) - (isset($old_p->$column) ? $old_p->$column : 0);
					if ($d != 0)
					{
						$delta[$column] = $d;
					}
				}
				if (count($delta) > 0)
				{
					$player_changes[$i + 1] = $delta;
				}
				$mask = SCORING_FLAG_ALL_VOTES_VS_MAF | SCORING_FLAG_ALL_VOTES_VS_CIV;
				if (isset($old_p->scoring_flags) && isset($new_p->scoring_flags) && ($old_p->scoring_flags & $mask) != ($new_p->scoring_flags & $mask))
				{
					++$this->vars->flags;
					$this->log('Game ' . $game_id . ', player ' . ($i + 1) . ': "all votes against" would change - the scoring flags are left as they are.', LOG_ALL, LOG_LEVEL_ERROR);
				}
			}

			++$this->vars->games;
			$this->vars->players += count($player_changes);
			$this->log('Game ' . $game_id . ': ' . implode(' ', $game->issues) . (count($player_changes) > 0 ? ' Stats of players ' . implode(', ', array_keys($player_changes)) . ' change.' : ''), LOG_ALL, LOG_LEVEL_DEBUG);

			if ($this->dryRun)
			{
				continue;
			}

			// what was there, to put it back
			$old_rows = array();
			$query = new DbQuery('SELECT number, ' . implode(', ', $columns) . ' FROM players WHERE game_id = ?', $game_id);
			while ($r = $query->next())
			{
				$old_rows[(int)$r[0]] = $r;
			}
			$backup = 'UPDATE games SET json = \'' . addslashes($json) . '\' WHERE id = ' . $game_id . ";\n";
			foreach ($player_changes as $number => $delta)
			{
				if (!isset($old_rows[$number]))
				{
					continue;
				}
				$r = $old_rows[$number];
				$sets = array();
				foreach ($columns as $j => $column)
				{
					$sets[] = $column . ' = ' . (int)$r[$j + 1];
				}
				$backup .= 'UPDATE players SET ' . implode(', ', $sets) . ' WHERE game_id = ' . $game_id . ' AND number = ' . $number . ";\n";
			}
			if (file_put_contents($this->_backup_file(), $backup, FILE_APPEND | LOCK_EX) === false)
			{
				throw new Exc('Can not write ' . $this->_backup_file());
			}

			Db::begin();
			Db::exec(get_label('game'), 'UPDATE games SET json = ? WHERE id = ?', $new_json, $game_id);
			foreach ($player_changes as $number => $delta)
			{
				$sets = array();
				foreach ($delta as $column => $d)
				{
					$sets[] = $column . ' = ' . $column . ' + (' . (int)$d . ')';
				}
				Db::exec(get_label('player'), 'UPDATE players SET ' . implode(', ', $sets) . ' WHERE game_id = ? AND number = ?', $game_id, $number);
			}
			Db::commit();

			if (!$this->canDoOneMoreItem())
			{
				break;
			}
		}
		return $count;
	}

	function fix_task_end()
	{
		$this->log('Games ' . ($this->dryRun ? 'that would be fixed' : 'fixed') . ': ' . (int)$this->vars->games .
			'; players whose voting stats change: ' . (int)$this->vars->players .
			'; players whose "all votes against" would change (left as is): ' . (int)$this->vars->flags . '.');
		if ((int)$this->vars->left > 0)
		{
			$this->log('Games left as they are, with no even share of the votes: ' . (int)$this->vars->left . '.', LOG_ALL, LOG_LEVEL_ERROR);
		}
		if ((int)$this->vars->broken > 0)
		{
			$this->log('Games skipped: ' . (int)$this->vars->broken . '.', LOG_ALL, LOG_LEVEL_ERROR);
		}
	}

	private function _backup_file()
	{
		return __DIR__ . '/fix_splits.backup.sql';
	}
}

$updater = new FixSplits();
$updater->run();

?>
