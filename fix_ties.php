<?php

require_once 'include/updater.php';
require_once 'include/game.php';

//-------------------------------------------------------------------------------------------------------
// Two games saved as a tie where a team gave up: the moderator stopped entering the game and only clicked it
// on to a tie. As the game screen does now when the moderator says a team gave up (see gameTeamGivesUp() in
// js/src/game.js), every player of that team still at the table gives up at the moment the last thing was
// entered, and the other team wins.
//
// 21602 - the mafia gave up. The last thing entered is the check of the sheriff (4) in night 4: player 2,
//         the last mafioso, is black. Player 2 gives up there.
// 27117 - the town gave up: four of them against three of the mafia, a night before the mafia win. The last
//         thing entered is the second warning in the speech of player 9 in day 2 (to player 10). Players 1, 2,
//         4 and 9 give up there.
//
// A game is saved through Game::update(), as the game editor saves it; that queues the ratings to be rebuilt
// from it. It is saved only if it is still what it was when it was looked at and has no issues after the
// change. What was there is appended to fix_ties.backup.sql first. Running it twice changes nothing the
// second time.
//
//     fix_ties.php?dry=1
//     fix_ties.php
//
// -dry (or dry=1) reports what would change without writing anything.
//-------------------------------------------------------------------------------------------------------
class FixTies extends Updater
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

	// The games: who gives up (numbers 1-10), whether they are the mafia, and when - the moment the last thing was
	// entered. Their give ups follow it in order, as gamePlayerGiveUp() puts them.
	static function games()
	{
		return array(
			21602 => array('black' => true, 'players' => array(2), 'time' => array('time' => 'sheriff', 'round' => 4), 'order' => 0,
				'what' => 'player 2 gives up in night 4, after the sheriff checked him; the town wins instead of a tie.'),
			27117 => array('black' => false, 'players' => array(1, 2, 4, 9), 'time' => array('time' => 'speaking', 'round' => 2, 'speaker' => 9), 'order' => 2,
				'what' => 'players 1, 2, 4 and 9 give up in the speech of player 9 in day 2; the mafia win instead of a tie.'));
	}

	// Whether the game is still what it was when it was looked at: the last thing entered is where it was.
	static function as_looked_at($game_id, $data)
	{
		$players = $data->players;
		switch ($game_id)
		{
			case 21602:
				return isset($players[1]->sheriff) && $players[1]->sheriff == 4 &&
					isset($players[3]->death->type) && $players[3]->death->type == 'night' && isset($players[3]->death->round) && $players[3]->death->round == 4 &&
					isset($players[1]->shooting) && count($players[1]->shooting) == 4;
			case 27117:
				if (!isset($players[9]->warnings) || count($players[9]->warnings) != 2)
				{
					return false;
				}
				$w = $players[9]->warnings[1];
				return isset($w->time) && $w->time == 'speaking' && isset($w->round) && $w->round == 2 && isset($w->speaker) && $w->speaker == 9 && isset($w->order) && $w->order == 2;
		}
		return false;
	}

	// The json after the change, or a string saying why the game is left as it is.
	static function change($game_id, $json)
	{
		$fix = FixTies::games()[$game_id];
		$data = json_decode($json);
		if (!isset($data->winner) || $data->winner != 'tie')
		{
			return 'it is not a tie any more (' . (isset($data->winner) ? $data->winner : 'no winner') . ').';
		}
		if (!FixTies::as_looked_at($game_id, $data))
		{
			return 'the last thing entered is not where it was when the game was looked at.';
		}

		// those who give up are all of the team who are still at the table
		$alive = array();
		for ($i = 0; $i < 10; ++$i)
		{
			$p = $data->players[$i];
			$black = isset($p->role) && ($p->role == 'maf' || $p->role == 'don');
			if (!isset($p->death) && $black == $fix['black'])
			{
				$alive[] = $i + 1;
			}
		}
		if ($alive != $fix['players'])
		{
			return 'the players of the team at the table are ' . implode(', ', $alive) . ', not ' . implode(', ', $fix['players']) . '.';
		}

		$order = $fix['order'];
		foreach ($fix['players'] as $num)
		{
			$time = (object)$fix['time'];
			$time->order = ++$order;
			$death = new stdClass();
			$death->round = $fix['time']['round'];
			$death->type = 'giveUp';
			$death->time = $time;
			$data->players[$num - 1]->death = $death;
		}
		$data->winner = $fix['black'] ? 'civ' : 'maf';
		$data->endRound = $fix['time']['round'];
		if (isset($data->time) && is_object($data->time) && isset($data->time->time) && $data->time->time == 'end')
		{
			$data->time->round = $data->endRound; // an old game that kept it
		}
		return json_encode($data);
	}

	function fix_task_start()
	{
		$this->vars->done = false;
		if ($this->dryRun)
		{
			$this->log('DRY RUN - nothing will be written.');
		}
	}

	function fix_task($items_count)
	{
		if ($this->vars->done)
		{
			return 0;
		}
		$this->vars->done = true;

		foreach (FixTies::games() as $game_id => $fix)
		{
			list ($json, $feature_flags) = Db::record(get_label('game'), 'SELECT json, feature_flags FROM games WHERE id = ?', $game_id);
			$feature_flags = (int)$feature_flags;
			$new_json = FixTies::change($game_id, $json);
			if (substr($new_json, 0, 1) != '{')
			{
				$this->log('Game ' . $game_id . ' is left as it is: ' . $new_json, LOG_ALL, LOG_LEVEL_ERROR);
				continue;
			}

			$game = new Game($new_json, $feature_flags);
			$game->by_hand = true;
			$game->check(false);
			if (isset($game->issues))
			{
				$this->log('Game ' . $game_id . ' would have issues after the change: ' . implode(' ', $game->issues) . ' - left as it is.', LOG_ALL, LOG_LEVEL_ERROR);
				continue;
			}

			$this->log('Game ' . $game_id . ': ' . $fix['what']);
			if ($this->dryRun)
			{
				continue;
			}

			// what was there, to put it back
			$backup = 'UPDATE games SET json = \'' . addslashes($json) . '\', feature_flags = ' . $feature_flags . ' WHERE id = ' . $game_id . ";\n";
			if (file_put_contents(__DIR__ . '/fix_ties.backup.sql', $backup, FILE_APPEND) === false)
			{
				throw new Exc('Can not write the backup - stopped before game ' . $game_id . '.');
			}

			try
			{
				Db::begin();
				$game = new Game($new_json, $feature_flags);
				$game->notify_admins = false;
				$game->update();
				Db::commit();
				$this->log('Game ' . $game_id . ' is saved. The ratings are queued to be rebuilt from it.');
			}
			catch (Throwable $e)
			{
				Db::rollback();
				$this->log('Game ' . $game_id . ' is not saved: ' . $e->getMessage(), LOG_ALL, LOG_LEVEL_ERROR);
			}
		}
		return 1;
	}
}

$updater = new FixTies();
$updater->run();

?>
