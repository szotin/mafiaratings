<?php

require_once 'include/updater.php';
require_once 'include/game.php';

//-------------------------------------------------------------------------------------------------------
// Cuts off from the games already written down what was played after the game was over - the check that
// finds it is Game::check_after_game_end(). Mostly the game ended in a speech - the last mafioso left on his
// fourth warning, gave up or was kicked out - and the old game client wrote down the voting of that day all
// the same (game 1252). Sometimes the game went on after the mafia were as many as the town: a day voted a
// mafioso out, a night shot (games 6638, 11591).
//
// Two games are corrected by hand first - they were written down after they were played, and their shots
// do not agree with their result:
//
// 19995 - the town won, but the deaths have the mafia as many as the town after night 4. Only what agrees
// with the result is kept: the result, the roles and the first night (f). The deaths, the votings, the
// nominations and the shots are taken away.
//
// 20000 - the mafia won; the shots are taken away (the mafia shot their own twice), and what is after the
// mafia were as many as the town after night 3 is cut off as in the other games.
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

	// The games corrected by hand - see the top. Returns the json after the change and what is done, or NULL if
	// the game is not what it was when it was looked at (then it is left to the check), or is already corrected.
	private static function manual_change($game_id, $json)
	{
		$data = json_decode($json);
		switch ($game_id)
		{
			case 19995:
				if (!isset($data->winner) || $data->winner != 'civ' || !isset($data->features) || strpos($data->features, 'f') !== false)
				{
					return NULL;
				}
				$old_features = $data->features;
				$game = new Game($data); // works on $data itself
				$keep = GAME_FEATURE_FLAG_ARRANGEMENT | GAME_FEATURE_FLAG_DEATH | GAME_FEATURE_FLAG_DEATH_ROUND | GAME_FEATURE_FLAG_DEATH_TYPE | GAME_FEATURE_FLAG_LEGACY;
				$game->remove_flags($game->flags & ~$keep);
				foreach ($data->players as $player)
				{
					if (isset($player->death) && !(is_object($player->death) && isset($player->death->round) && $player->death->round == 1 && isset($player->death->type) && $player->death->type == DEATH_TYPE_NIGHT))
					{
						unset($player->death);
					}
				}
				$game->flags |= GAME_FEATURE_FLAG_DEATH_FIRST_NIGHT_ONLY;
				$data->features = Game::feature_flags_to_leters($game->flags);
				return array(json_encode($data), 'features ' . $old_features . ' -> ' . $data->features . ' (only the result, the roles and the first night are kept).');

			case 20000:
				if (!isset($data->winner) || $data->winner != 'maf' || !isset($data->features) || strpos($data->features, 'h') === false)
				{
					return NULL;
				}
				$old_features = $data->features;
				$game = new Game($data); // works on $data itself
				$game->remove_flags(GAME_FEATURE_FLAG_SHOOTING);
				return array(json_encode($data), 'features ' . $old_features . ' -> ' . $data->features . ' (the shots are taken away).');
		}
		return NULL;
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

	// The issues that are not this script's business.
	private static function other_issues($game)
	{
		$others = array();
		if (isset($game->issues))
		{
			foreach ($game->issues as $issue)
			{
				if (strpos($issue, 'after the game was over') === false)
				{
					$others[] = $issue;
				}
			}
		}
		return $others;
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

			$done = '';
			$new_json = $json;
			$manual = FixVotesAfterEnd::manual_change($game_id, $json);
			if (!is_null($manual))
			{
				list ($new_json, $done) = $manual;
			}

			try
			{
				$game = new Game($new_json, $feature_flags);
				$game->check(false);
			}
			catch (Throwable $e)
			{
				if (!is_null($manual))
				{
					++$this->vars->skipped;
					$this->log('Game ' . $game_id . ' can not be read after "' . $done . '": ' . $e->getMessage() . ' - left as it is.', LOG_ALL, LOG_LEVEL_ERROR);
				}
				continue; // a game the checks can not even read is not this script's business
			}

			if (isset($game->issues))
			{
				$others = FixVotesAfterEnd::other_issues($game);
				if (count($others) == count($game->issues) && is_null($manual))
				{
					continue; // nothing is after the end: the game is not this script's business
				}
				if (count($others) > 0)
				{
					++$this->vars->skipped;
					$this->log('Game ' . $game_id . ' has other issues as well: ' . implode(' ', $others) . ' - left as it is.', LOG_ALL, LOG_LEVEL_ERROR);
					continue;
				}

				$game = new Game($new_json, $feature_flags);
				$game->check(true);
				$others = FixVotesAfterEnd::other_issues($game);
				if (count($others) > 0)
				{
					// cutting off is not all the fix would do - it goes on to change more
					++$this->vars->skipped;
					$this->log('Game ' . $game_id . ' would be changed more than that: ' . implode(' ', $others) . ' - left as it is.', LOG_ALL, LOG_LEVEL_ERROR);
					continue;
				}
				$done .= ($done == '' ? '' : ' ') . implode(' ', $game->issues);
				if (!isset($game->data->id))
				{
					$game->data->id = $game_id;
				}
				$new_json = $game->to_json();
			}
			else if (is_null($manual))
			{
				continue;
			}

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
