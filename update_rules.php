<?php

require_once 'include/updater.php';
require_once 'include/rules.php';

//-------------------------------------------------------------------------------------------------------
// The rules code is one digit longer: 8.3 "Shooting" (RULES_SHOOTING) is back at its end - whether the numbers
// from 1 to 10 are called every night, only those at the table, or none. This puts upgrade_rules_code() through every
// code kept in the database: the rules of the clubs, the named rules of the clubs and of the site (the rules of
// the leagues are filters, not codes - they are not touched), of the events and of the tournaments, the games
// (the rules column and the code in their json), the games being played and the bug reports. The new digit is
// 0 - all the numbers, as every game had it before. A code is changed only by adding that digit, so it is
// undone by cutting it off; the json is changed in that one place and nowhere else.
//
//     php update_rules.php -dry
//     php update_rules.php
//
// update_rules.php?dry=1 and update_rules.php in the browser, by an administrator. Each load works for half a
// minute; load it again until it says "Complete.". Running it twice changes nothing the second time.
//-------------------------------------------------------------------------------------------------------
class RulesUpdater extends Updater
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

	// Every rules code in a json - a game, or a list of games - upgraded in place.
	private static function upgrade_json($json)
	{
		if (is_null($json))
		{
			return NULL;
		}
		return preg_replace_callback('/("rules"\s*:\s*")(\d+)(")/', function($m)
		{
			return $m[1] . upgrade_rules_code($m[2]) . $m[3];
		}, $json);
	}

	private function begin($what)
	{
		if (!isset($this->vars->last_id))
		{
			$this->vars->last_id = 0;
			$this->vars->scanned = 0;
			$this->vars->changed = 0;
			if ($this->dryRun)
			{
				$this->log('DRY RUN - nothing will be written.');
			}
		}
	}

	private function finish($what)
	{
		$this->log(ucfirst($what) . ': ' . (int)$this->vars->scanned . ' looked at, ' . (int)$this->vars->changed . ($this->dryRun ? ' would be upgraded.' : ' upgraded.'));
		unset($this->vars->last_id);
		unset($this->vars->scanned);
		unset($this->vars->changed);
	}

	// A table with an id and a column of rules codes.
	private function upgrade_codes($table, $where, $items_count)
	{
		$this->begin($table);
		$count = 0;
		$query = new DbQuery('SELECT id, rules FROM ' . $table . ' WHERE id > ?' . $where . ' ORDER BY id LIMIT ' . (int)$items_count, $this->vars->last_id);
		while ($row = $query->next())
		{
			++$count;
			++$this->vars->scanned;
			list($id, $rules_code) = $row;
			$new_rules_code = upgrade_rules_code($rules_code);
			if ($new_rules_code !== $rules_code)
			{
				++$this->vars->changed;
				if (!$this->dryRun)
				{
					Db::exec($table, 'UPDATE ' . $table . ' SET rules = ? WHERE id = ?', $new_rules_code, $id);
				}
			}
			$this->vars->last_id = (int)$id;
			if (!$this->canDoOneMoreItem())
			{
				break;
			}
		}
		return $count;
	}

	// A table with an id and two columns of games in json.
	private function upgrade_games_json($table, $col1, $col2, $items_count)
	{
		$this->begin($table);
		$count = 0;
		$query = new DbQuery('SELECT id, ' . $col1 . ', ' . $col2 . ' FROM ' . $table . ' WHERE id > ? ORDER BY id LIMIT ' . (int)$items_count, $this->vars->last_id);
		while ($row = $query->next())
		{
			++$count;
			++$this->vars->scanned;
			list($id, $value1, $value2) = $row;
			$new_value1 = RulesUpdater::upgrade_json($value1);
			$new_value2 = RulesUpdater::upgrade_json($value2);
			if ($new_value1 !== $value1 || $new_value2 !== $value2)
			{
				++$this->vars->changed;
				if (!$this->dryRun)
				{
					Db::exec($table, 'UPDATE ' . $table . ' SET ' . $col1 . ' = ?, ' . $col2 . ' = ? WHERE id = ?', $new_value1, $new_value2, $id);
				}
			}
			$this->vars->last_id = (int)$id;
			if (!$this->canDoOneMoreItem())
			{
				break;
			}
		}
		return $count;
	}

	function clubs_task($items_count) { return $this->upgrade_codes('clubs', '', $items_count); }
	function clubs_task_end() { $this->finish('clubs'); }

	function club_rules_task($items_count) { return $this->upgrade_codes('rules', ' AND league_id IS NULL', $items_count); }
	function club_rules_task_end() { $this->finish('named rules'); }

	function events_task($items_count) { return $this->upgrade_codes('events', '', $items_count); }
	function events_task_end() { $this->finish('events'); }

	function tournaments_task($items_count) { return $this->upgrade_codes('tournaments', '', $items_count); }
	function tournaments_task_end() { $this->finish('tournaments'); }

	// The column is the code of the json, and the games are found by it - api/get/games.php - so both are upgraded.
	function games_task($items_count)
	{
		$this->begin('games');
		$count = 0;
		$query = new DbQuery('SELECT id, json, rules FROM games WHERE id > ? ORDER BY id LIMIT ' . (int)$items_count, $this->vars->last_id);
		while ($row = $query->next())
		{
			++$count;
			++$this->vars->scanned;
			list($id, $json, $rules_code) = $row;
			$new_json = RulesUpdater::upgrade_json($json);
			$new_rules_code = upgrade_rules_code($rules_code);
			if ($new_json !== $json || $new_rules_code !== $rules_code)
			{
				++$this->vars->changed;
				if (!$this->dryRun)
				{
					Db::exec('game', 'UPDATE games SET json = ?, rules = ? WHERE id = ?', $new_json, $new_rules_code, $id);
				}
			}
			$this->vars->last_id = (int)$id;
			if (!$this->canDoOneMoreItem())
			{
				break;
			}
		}
		return $count;
	}
	function games_task_end() { $this->finish('games'); }

	// There are a few of them - the games being played now - and they have no id: all of them in one go.
	function current_games_task($items_count)
	{
		if (isset($this->vars->current_done))
		{
			return 0;
		}
		$this->begin('current games');
		$query = new DbQuery('SELECT event_id, table_num, game_num, game, log FROM current_games');
		while ($row = $query->next())
		{
			++$this->vars->scanned;
			list($event_id, $table_num, $game_num, $game, $log) = $row;
			$new_game = RulesUpdater::upgrade_json($game);
			$new_log = RulesUpdater::upgrade_json($log);
			if ($new_game !== $game || $new_log !== $log)
			{
				++$this->vars->changed;
				if (!$this->dryRun)
				{
					Db::exec('game', 'UPDATE current_games SET game = ?, log = ? WHERE event_id = ? AND table_num = ? AND game_num = ?', $new_game, $new_log, $event_id, $table_num, $game_num);
				}
			}
		}
		$this->vars->current_done = true;
		return max($this->vars->scanned, 1);
	}
	function current_games_task_end()
	{
		unset($this->vars->current_done);
		$this->finish('current games');
	}

	function bug_reports_task($items_count) { return $this->upgrade_games_json('bug_reports', 'game', 'log', $items_count); }
	function bug_reports_task_end() { $this->finish('bug reports'); }
}

$updater = new RulesUpdater();
$updater->run();

?>
