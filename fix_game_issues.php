<?php

require_once 'include/updater.php';
require_once 'include/game.php';

//-------------------------------------------------------------------------------------------------------
// Fixes the games already written down the way Game::check() now fixes a game when it is saved: the
// winner by who is left at the table, the referee and a doubled player taken off their seats, the vote
// of a player who did not vote, the shots of a night nobody was killed in, the checks made after the
// checker left, the legacy, the times, and the rest.
//
// A game is saved through Game::update(), as if it were saved again from the site: the stats of its
// players are counted again, the ratings are rebuilt from it, the results of its event and tournament
// are worked out again, and its original json is kept in game_issues with what was fixed, to be seen in
// Game Issues. The administrator is not told about every game - this log tells about all of them.
//
// A game whose fix changes nothing is left as it is and written to the log: what is wrong in it has to
// be corrected by hand (a winner that who is left at the table does not decide). A game whose fix takes
// a whole part of it away - all of its votings, say - is fixed too, and the log says what is taken.
//
// Before it saves a game it appends what was there to fix_game_issues.backup.sql - the statement that
// puts the json back (saving the game again then puts the rest back). Running it twice changes nothing
// the second time.
//
//     php fix_game_issues.php -time 300 -log_level 4 -dry
//     php fix_game_issues.php -time 300 -log_level 4
//
// -dry (or dry=1) reports what would change without writing anything.
//-------------------------------------------------------------------------------------------------------
class FixGameIssues extends Updater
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
		$this->vars->fixed = 0;
		$this->vars->winner = 0;
		$this->vars->by_hand = 0;
		$this->vars->features = 0; // of the fixed ones, the games that lose a whole part
		$this->vars->failed = 0;

		if ($this->dryRun)
		{
			$this->log('DRY RUN - nothing will be written.');
		}

		list($total) = Db::record(get_label('game'), 'SELECT COUNT(*) FROM games');
		$this->log('Games to look at: ' . (int)$total . '.');
	}

	function fix_task($items_count)
	{
		// Read the batch out before touching anything: the updates below would otherwise run while
		// this query is still being walked.
		$rows = array();
		$query = new DbQuery('SELECT id, json, feature_flags FROM games WHERE id > ? ORDER BY id LIMIT ' . $items_count, $this->vars->last_id);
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

			try
			{
				$before = new Game($json, $feature_flags);
				$after = new Game($json, $feature_flags);
				$after->check(true);
			}
			catch (Throwable $e)
			{
				++$this->vars->failed;
				$this->log('Game ' . $game_id . ': ' . $e->getMessage() . ' - skipped.', LOG_ALL, LOG_LEVEL_ERROR);
				continue;
			}
			if (!isset($after->issues))
			{
				continue;
			}
			$issues = implode(' ', $after->issues);

			if ($before->to_json() == $after->to_json() && $before->flags == $after->flags)
			{
				++$this->vars->by_hand;
				$this->log('Game ' . $game_id . ' is left as it is, to be corrected by hand: ' . $issues, LOG_ALL, LOG_LEVEL_ERROR);
				continue;
			}

			$lost = $before->flags & ~$after->flags;
			if ($lost != 0)
			{
				++$this->vars->features;
			}

			$winner_changes = (isset($before->data->winner) ? $before->data->winner : '') != (isset($after->data->winner) ? $after->data->winner : '');
			if ($winner_changes)
			{
				++$this->vars->winner;
			}
			++$this->vars->fixed;
			$this->log('Game ' . $game_id . ($winner_changes ? ' (the winner changes)' : '') . ($lost != 0 ? ' (takes away "' . Game::feature_flags_to_leters($lost) . '")' : '') . ': ' . $issues, LOG_ALL, LOG_LEVEL_DEBUG);

			if ($this->dryRun)
			{
				continue;
			}

			// what was there, to put it back
			$backup = 'UPDATE games SET json = \'' . addslashes($json) . '\', feature_flags = ' . $feature_flags . ' WHERE id = ' . $game_id . ";\n";
			if (file_put_contents($this->_backup_file(), $backup, FILE_APPEND) === false)
			{
				throw new Exc('Can not write ' . $this->_backup_file() . ' - stopped before game ' . $game_id . '.');
			}

			try
			{
				Db::begin();
				$game = new Game($json, $feature_flags);
				$game->notify_admins = false;
				$game->update();
				Db::commit();
			}
			catch (Throwable $e)
			{
				Db::rollback();
				--$this->vars->fixed;
				if ($winner_changes)
				{
					--$this->vars->winner;
				}
				if ($lost != 0)
				{
					--$this->vars->features;
				}
				++$this->vars->failed;
				$this->log('Game ' . $game_id . ' is not saved: ' . $e->getMessage(), LOG_ALL, LOG_LEVEL_ERROR);
			}
		}
		return $count;
	}

	function fix_task_end()
	{
		$this->log('Games ' . ($this->dryRun ? 'that would be fixed' : 'fixed') . ': ' . (int)$this->vars->fixed .
			', of them with the winner changed: ' . (int)$this->vars->winner . '.');
		if ((int)$this->vars->by_hand > 0)
		{
			$this->log('Games left to be corrected by hand: ' . (int)$this->vars->by_hand . '.', LOG_ALL, LOG_LEVEL_ERROR);
		}
		if ((int)$this->vars->features > 0)
		{
			$this->log('Of them, games that lose a whole part (all of their votings, say): ' . (int)$this->vars->features . '.');
		}
		if ((int)$this->vars->failed > 0)
		{
			$this->log('Games that failed: ' . (int)$this->vars->failed . '.', LOG_ALL, LOG_LEVEL_ERROR);
		}
	}

	private function _backup_file()
	{
		return __DIR__ . '/fix_game_issues.backup.sql';
	}
}

$updater = new FixGameIssues();
$updater->run();

?>
