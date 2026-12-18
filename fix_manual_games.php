<?php

require_once 'include/updater.php';
require_once 'include/game.php';
require_once 'include/rules.php';

//-------------------------------------------------------------------------------------------------------
// Corrects by hand seven games that fix_game_issues.php could not fix: games whose winner who is left at
// the table does not decide.
//
// 733, 6473, 8458 - the mafia won with one of them against two of the town after the day. The clubs
// played by the rule that the black win when the night falls with one red more than black, but the
// rules of these old games say 0 there. The rule is set in the game.
//
// 10625 - the town won with the don (2) and two of the town left. On day 4 only 2 and 8 were nominated,
// so the don was voted out that day; his death was not written down.
//
// 14541 - the game was written down in under a minute: only the first night, one death in the day, the
// roles and the bonuses. The feature "only the first night of the deaths is known" (f) is added, so the
// checks and the stats of deaths do not judge by the rest.
//
// 29045, 29255 - the game stops being written down in the middle (after day 3, after night 3) with the
// town winning and two of the mafia alive. What happened after is not known, so only what is known
// whole wherever the record stopped is kept: the result (as games.result has it), the roles, the
// bonuses, the arrangement (made before the game), the legacy and the first night (f). The rest - the
// checks, the votings, the nominations, the shots, the warnings, the other deaths - is taken away.
//
// A game is changed only if it still is what it was looked at, and only if after the change it has no
// issues. It is saved through Game::update(), as if it were saved again from the site. What was there is
// appended to fix_manual_games.backup.sql first. Running it twice changes nothing the second time.
//
//     php fix_manual_games.php -log_level 4 -dry
//     php fix_manual_games.php -log_level 4
//
// -dry (or dry=1) reports what would change without writing anything.
//-------------------------------------------------------------------------------------------------------
class FixManualGames extends Updater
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

	private static function games()
	{
		return array(733, 6473, 8458, 10625, 14541, 29045, 29255);
	}

	// Changes $data the way the game has to be changed. Returns what is done, or NULL if the game is not
	// what it was when it was looked at (then it is left alone) or is already corrected.
	private static function change($game_id, $data, $result)
	{
		switch ($game_id)
		{
			case 29045:
			case 29255:
				if (!isset($data->features) || strpos($data->features, 'f') !== false)
				{
					return NULL;
				}
				switch ((int)$result)
				{
					case GAME_RESULT_TOWN:
						$winner = 'civ';
						break;
					case GAME_RESULT_MAFIA:
						$winner = 'maf';
						break;
					default:
						return NULL;
				}
				$old_features = $data->features;
				$old_winner = isset($data->winner) ? $data->winner : '';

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
				$data->winner = $winner;
				return 'features ' . $old_features . ' -> ' . $data->features . ' (only the result and the first night are known), winner ' . $old_winner . ' -> ' . $winner . ' (games.result = ' . (int)$result . ')';

			case 733:
			case 6473:
			case 8458:
				if (!isset($data->rules) || !isset($data->winner) || $data->winner != 'maf' || get_rule($data->rules, RULES_BLACK_WIN) != RULES_BLACK_WIN_EQUAL)
				{
					return NULL;
				}
				$old = $data->rules;
				$data->rules = set_rule($data->rules, RULES_BLACK_WIN, RULES_BLACK_WIN_BEFORE_NIGHT);
				return 'rules ' . $old . ' -> ' . $data->rules . ' (the black win when the night falls with one red more)';

			case 10625:
				$p = $data->players[1];
				if (!isset($data->winner) || $data->winner != 'civ' || $p->id != 3284 || !isset($p->role) || $p->role != 'don' || isset($p->death))
				{
					return NULL;
				}
				$p->death = new stdClass();
				$p->death->round = 4;
				$p->death->type = 'day';
				return 'player 2 (the don) is voted out on day 4';

			case 14541:
				if (!isset($data->features) || strpos($data->features, 'f') !== false)
				{
					return NULL;
				}
				$old = $data->features;
				$data->features .= 'f';
				return 'features ' . $old . ' -> ' . $data->features . ' (only the first night of the deaths is known)';
		}
		return NULL;
	}

	function fix_task_start()
	{
		$this->vars->index = 0;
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
		$games = FixManualGames::games();
		$count = 0;
		while ($count < $items_count && $this->vars->index < count($games))
		{
			$game_id = $games[$this->vars->index];
			++$this->vars->index;
			++$count;

			list ($json, $feature_flags, $result) = Db::record(get_label('game'), 'SELECT json, feature_flags, result FROM games WHERE id = ?', $game_id);
			$feature_flags = (int)$feature_flags;
			$data = json_decode($json);
			$done = FixManualGames::change($game_id, $data, $result);
			if (is_null($done))
			{
				++$this->vars->skipped;
				$this->log('Game ' . $game_id . ' is not what it was, or is already corrected - left as it is.', LOG_ALL, LOG_LEVEL_ERROR);
				continue;
			}

			$new_json = json_encode($data);
			$game = new Game($new_json);
			$game->check(false);
			if (isset($game->issues))
			{
				++$this->vars->skipped;
				$this->log('Game ' . $game_id . ' would still have issues after "' . $done . '": ' . implode(' ', $game->issues) . ' - left as it is.', LOG_ALL, LOG_LEVEL_ERROR);
				continue;
			}

			++$this->vars->fixed;
			$this->log('Game ' . $game_id . ': ' . $done . '.');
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
				$game = new Game($new_json);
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
		return $count;
	}

	function fix_task_end()
	{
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
		return __DIR__ . '/fix_manual_games.backup.sql';
	}
}

$updater = new FixManualGames();
$updater->run();

?>
