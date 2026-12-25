<?php

require_once 'include/updater.php';
require_once 'include/game.php';

//-------------------------------------------------------------------------------------------------------
// Takes away from the games already written down the nominations and votes that come after the game was
// over - the check that finds them is Game::check_after_game_end(). Mostly the game ended in a speech: the
// last mafioso left on his fourth warning, gave up or was kicked out, or the town fell to as many as the
// mafia; and the voting of that day was written down all the same. Game 1252 is one of them.
//
// A game is changed only if what is wrong with it is that and nothing else - a game with other issues as
// well is left alone and listed - and only if after the change it has no issues. Canceled games are not
// looked at. A game is saved through Game::update(), as if it were saved again from the site; for a rating
// game that queues the ratings to be rebuilt from it, as any save does. What was there is appended to
// fix_votes_after_end.backup.sql first. Running it twice changes nothing the second time.
//
//     php fix_votes_after_end.php -log_level 4 -dry
//     php fix_votes_after_end.php -log_level 4
//
// -dry (or dry=1) reports what would change without writing anything.
//-------------------------------------------------------------------------------------------------------
class FixVotesAfterEnd extends Updater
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
		$this->vars->scanned = 0;
		$this->vars->fixed = 0;
		$this->vars->skipped = 0;
		$this->vars->failed = 0;
		if ($this->dryRun)
		{
			$this->log('DRY RUN - nothing will be written.');
		}
	}

	function fix_task($items_count)
	{
		$rows = array();
		$query = new DbQuery('SELECT id, json, feature_flags FROM games WHERE id > ? AND (flags & ' . GAME_FLAG_CANCELED . ') = 0 ORDER BY id LIMIT ' . (int)$items_count, $this->vars->last_id);
		while ($row = $query->next())
		{
			$rows[] = $row;
		}

		foreach ($rows as $row)
		{
			list ($game_id, $json, $feature_flags) = $row;
			$game_id = (int)$game_id;
			$feature_flags = (int)$feature_flags;
			$this->vars->last_id = $game_id;
			++$this->vars->scanned;

			try
			{
				$game = new Game($json, $feature_flags);
				$game->check(false);
			}
			catch (Throwable $e)
			{
				continue; // a game the checks can not even read is not this script's business
			}
			if (!isset($game->issues))
			{
				continue;
			}
			$mine = 0;
			$others = array();
			foreach ($game->issues as $issue)
			{
				if (strpos($issue, 'after the game was over') === false)
				{
					$others[] = $issue;
				}
				else
				{
					++$mine;
				}
			}
			if ($mine == 0)
			{
				continue;
			}
			if (count($others) > 0)
			{
				++$this->vars->skipped;
				$this->log('Game ' . $game_id . ' has other issues as well: ' . implode(' ', $others) . ' - left as it is.', LOG_ALL, LOG_LEVEL_ERROR);
				continue;
			}

			$game = new Game($json, $feature_flags);
			$game->check(true);
			$done = implode(' ', $game->issues);
			if (!isset($game->data->id))
			{
				$game->data->id = $game_id;
			}
			$new_json = $game->to_json();
			$game = new Game($new_json, $feature_flags);
			$game->check(false);
			if (isset($game->issues))
			{
				++$this->vars->skipped;
				$this->log('Game ' . $game_id . ' would still have issues after the change: ' . implode(' ', $game->issues) . ' - left as it is.', LOG_ALL, LOG_LEVEL_ERROR);
				continue;
			}

			++$this->vars->fixed;
			$this->log('Game ' . $game_id . ': ' . $done);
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
				$game = new Game($new_json, $feature_flags);
				$game->notify_admins = false;
				$game->update();
				Db::commit();
			}
			catch (Throwable $e)
			{
				Db::rollback();
				--$this->vars->fixed;
				++$this->vars->failed;
				$this->log('Game ' . $game_id . ' is not saved: ' . $e->getMessage(), LOG_ALL, LOG_LEVEL_ERROR);
			}
		}
		return count($rows);
	}

	function fix_task_end()
	{
		$this->log('Games looked at: ' . (int)$this->vars->scanned . '.');
		$this->log('Games ' . ($this->dryRun ? 'that would be corrected' : 'corrected') . ': ' . (int)$this->vars->fixed . '.');
		if ((int)$this->vars->skipped > 0)
		{
			$this->log('Games left as they are: ' . (int)$this->vars->skipped . '.', LOG_ALL, LOG_LEVEL_ERROR);
		}
		if ((int)$this->vars->failed > 0)
		{
			$this->log('Games that failed: ' . (int)$this->vars->failed . '.', LOG_ALL, LOG_LEVEL_ERROR);
		}
	}

	private function _backup_file()
	{
		return __DIR__ . '/fix_votes_after_end.backup.sql';
	}
}

$updater = new FixVotesAfterEnd();
$updater->run();

?>
