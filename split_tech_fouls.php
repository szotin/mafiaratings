<?php

require_once 'include/updater.php';
require_once 'include/game.php';

//-------------------------------------------------------------------------------------------------------
// Tells the technical fouls of the games already written down apart from the warnings.
//
// Until December 2026 the letter 'w' of a game said both the warnings and the technical fouls were
// entered, and the technical fouls were not counted anywhere. Now they have the letter 'x' and the
// column players.tech_fouls. For every game written down before that this script:
//
//  - gives the letter 'x' (GAME_FEATURE_FLAG_TECH_FOULS) to a game that has 'w' and whose rules have
//    the technical fouls - in the json and in games.feature_flags. A game whose rules have none gets
//    nothing: there was nothing to enter;
//  - writes the technical fouls of each player of it to players.tech_fouls;
//  - makes the players who left such a game over two technical fouls KILL_TYPE_TECH_FOULS - they are
//    KILL_TYPE_WARNINGS in the games written down before October 2026.
//
// The scoring flags are left alone: they are what the points were given for, and nothing is rescored.
//
// Before it changes a game it appends what was there to split_tech_fouls.backup.sql - the statements
// that put it back. Running it twice changes nothing the second time.
//
//     php split_tech_fouls.php -test -time 300 -log_level 3
//     php split_tech_fouls.php -test -time 300 -log_level 3 -dry
//
// -dry (or dry=1) reports what would change without writing anything.
//-------------------------------------------------------------------------------------------------------
class SplitTechFouls extends Updater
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

	function split_task_start()
	{
		$this->vars->last_id = 0;
		$this->vars->games = 0;
		$this->vars->flagged = 0;
		$this->vars->players = 0;
		$this->vars->kill_types = 0;
		$this->vars->broken = 0;

		if ($this->dryRun)
		{
			$this->log('DRY RUN - nothing will be written.');
		}
		else
		{
			// Everybody else has none: a game with technical fouls in it is given its numbers below.
			Db::exec(get_label('player'), 'UPDATE players SET tech_fouls = 0 WHERE tech_fouls IS NULL');
		}

		list($total) = Db::record(get_label('game'), 'SELECT COUNT(*) FROM games WHERE ' . $this->_condition());
		$this->log('Games to look at: ' . (int)$total . '.');
	}

	// The games that may need something: the ones whose rules have the technical fouls, and the ones with
	// any technical fouls in them whatever the rules say now.
	private function _condition()
	{
		return '(SUBSTRING(rules, ' . (RULES_TECH_FAUL + 1) . ', 1) = \'' . RULES_TECH_FAUL_YES . '\' OR json LIKE \'%"techFouls"%\')';
	}

	function split_task($items_count)
	{
		// Read the batch out before touching anything: the updates below would otherwise run while
		// this query is still being walked.
		$rows = array();
		$query = new DbQuery('SELECT id, json, feature_flags, rules FROM games WHERE id > ? AND ' . $this->_condition() . ' ORDER BY id LIMIT ' . $items_count, $this->vars->last_id);
		while ($row = $query->next())
		{
			$rows[] = $row;
		}

		$count = 0;
		foreach ($rows as $row)
		{
			list ($game_id, $json, $feature_flags, $rules) = $row;
			$game_id = (int)$game_id;
			$feature_flags = (int)$feature_flags;
			$this->vars->last_id = $game_id;
			++$count;

			$data = json_decode($json);
			if (!is_object($data) || !isset($data->players) || !is_array($data->players))
			{
				++$this->vars->broken;
				$this->log('Game ' . $game_id . ' is not readable json - skipped.', LOG_ALL, LOG_LEVEL_ERROR);
				continue;
			}

			// the technical fouls of each player, and who left over them
			$fouls = array();
			$tech_deaths = array();
			foreach ($data->players as $i => $player)
			{
				$n = 0;
				if (isset($player->techFouls))
				{
					$n = is_array($player->techFouls) ? count($player->techFouls) : (int)$player->techFouls;
				}
				if ($n > 0)
				{
					$fouls[$i + 1] = $n;
				}
				if (isset($player->death) && is_object($player->death) && isset($player->death->type) && $player->death->type == DEATH_TYPE_TECH_FOULS)
				{
					$tech_deaths[] = $i + 1;
				}
			}

			// the letter: what fix_tech_fouls_flag() would say of the game
			$new_json = $json;
			$new_flags = $feature_flags;
			$letters = isset($data->features) ? $data->features : NULL;
			$flags = is_null($letters) ? $feature_flags : Game::leters_to_feature_flags($letters);
			$rules_yes = (get_rule(isset($data->rules) ? $data->rules : $rules, RULES_TECH_FAUL) == RULES_TECH_FAUL_YES);
			if (($flags & GAME_FEATURE_FLAG_TECH_FOULS) == 0 && ($flags & GAME_FEATURE_FLAG_WARNINGS) != 0 && ($rules_yes || count($fouls) > 0))
			{
				$new_flags |= GAME_FEATURE_FLAG_TECH_FOULS;
				if (!is_null($letters))
				{
					// The json is changed in the one place, not encoded again: what is stored is left as it was.
					$old = '"features":' . json_encode($letters);
					if (substr_count($json, $old) != 1)
					{
						++$this->vars->broken;
						$this->log('Game ' . $game_id . ': the features are not found in the json - skipped.', LOG_ALL, LOG_LEVEL_ERROR);
						continue;
					}
					$new_json = str_replace($old, '"features":' . json_encode(Game::feature_flags_to_leters($flags | GAME_FEATURE_FLAG_TECH_FOULS)), $json);
				}
			}

			// the players as they are now
			$old_players = array();
			$query = new DbQuery('SELECT number, tech_fouls, kill_type FROM players WHERE game_id = ?', $game_id);
			while ($r = $query->next())
			{
				list ($number, $tech_fouls, $kill_type) = $r;
				$old_players[(int)$number] = array($tech_fouls, (int)$kill_type);
			}

			$player_changes = array();
			foreach ($old_players as $number => $p)
			{
				list ($tech_fouls, $kill_type) = $p;
				$new_fouls = isset($fouls[$number]) ? $fouls[$number] : 0;
				$new_kill_type = ($kill_type == KILL_TYPE_WARNINGS && in_array($number, $tech_deaths)) ? KILL_TYPE_TECH_FOULS : $kill_type;
				if ((is_null($tech_fouls) ? 0 : (int)$tech_fouls) != $new_fouls || $new_kill_type != $kill_type)
				{
					$player_changes[$number] = array($tech_fouls, $kill_type, $new_fouls, $new_kill_type);
				}
			}

			if ($new_flags == $feature_flags && count($player_changes) == 0)
			{
				continue;
			}

			++$this->vars->games;
			$what = array();
			if ($new_flags != $feature_flags)
			{
				++$this->vars->flagged;
				$what[] = 'x';
			}
			foreach ($player_changes as $number => $c)
			{
				list ($tech_fouls, $kill_type, $new_fouls, $new_kill_type) = $c;
				++$this->vars->players;
				if ($new_kill_type != $kill_type)
				{
					++$this->vars->kill_types;
				}
				$what[] = 'player ' . $number . ': ' . $new_fouls . ' fouls' . ($new_kill_type != $kill_type ? ', left over them' : '');
			}
			$this->log('Game ' . $game_id . ': ' . implode('; ', $what) . '.', LOG_ALL, LOG_LEVEL_DEBUG);

			if ($this->dryRun)
			{
				continue;
			}

			// what was there, to put it back
			$backup = '';
			if ($new_flags != $feature_flags)
			{
				$backup .= 'UPDATE games SET feature_flags = ' . $feature_flags . ', json = \'' . addslashes($json) . '\' WHERE id = ' . $game_id . ";\n";
			}
			foreach ($player_changes as $number => $c)
			{
				list ($tech_fouls, $kill_type) = $c;
				$backup .= 'UPDATE players SET tech_fouls = ' . (is_null($tech_fouls) ? 'NULL' : (int)$tech_fouls) . ', kill_type = ' . $kill_type . ' WHERE game_id = ' . $game_id . ' AND number = ' . $number . ";\n";
			}
			if (file_put_contents($this->_backup_file(), $backup, FILE_APPEND | LOCK_EX) === false)
			{
				throw new Exc('Can not write ' . $this->_backup_file());
			}

			Db::begin();
			if ($new_flags != $feature_flags)
			{
				Db::exec(get_label('game'), 'UPDATE games SET feature_flags = ?, json = ? WHERE id = ?', $new_flags, $new_json, $game_id);
			}
			foreach ($player_changes as $number => $c)
			{
				list (, , $new_fouls, $new_kill_type) = $c;
				Db::exec(get_label('player'), 'UPDATE players SET tech_fouls = ?, kill_type = ? WHERE game_id = ? AND number = ?', $new_fouls, $new_kill_type, $game_id, $number);
			}
			Db::commit();

			if (!$this->canDoOneMoreItem())
			{
				break;
			}
		}
		return $count;
	}

	function split_task_end()
	{
		$this->log('Games ' . ($this->dryRun ? 'that would be changed' : 'changed') . ': ' . (int)$this->vars->games .
			'; given the letter x: ' . (int)$this->vars->flagged .
			'; players given their technical fouls: ' . (int)$this->vars->players .
			', of them left the game over them: ' . (int)$this->vars->kill_types . '.');
		if ((int)$this->vars->broken > 0)
		{
			$this->log('Games skipped: ' . (int)$this->vars->broken . '.', LOG_ALL, LOG_LEVEL_ERROR);
		}
	}

	private function _backup_file()
	{
		return __DIR__ . '/split_tech_fouls.backup.sql';
	}
}

$updater = new SplitTechFouls();
$updater->run();

?>
