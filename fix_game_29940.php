<?php

require_once 'include/updater.php';
require_once 'include/game.php';

//-------------------------------------------------------------------------------------------------------
// Game 29940 was saved as a tie, but the mafia gave up: the moderator stopped entering the game after the
// last speech of player 5 in round 3 - where player 10 left on the fourth warning and player 7 got a warning
// - and only clicked it on to a tie in round 6. Player 7, the last mafioso at the table, gives up there,
// right after that warning, and the town wins - what the game screen does now when the moderator says a
// team gave up (see gameTeamGivesUp() in js/src/game.js).
//
// The game is saved through Game::update(), as the game editor saves it; that queues the ratings to be
// rebuilt from it. It is saved only if it is still the tie it was and has no issues after the change. What
// was there is appended to fix_game_29940.backup.sql first. Running it twice changes nothing the second time.
//
//     fix_game_29940.php?dry=1
//     fix_game_29940.php
//
// -dry (or dry=1) reports what would change without writing anything.
//-------------------------------------------------------------------------------------------------------
define('FIX_GAME_ID', 29940);

class FixGame29940 extends Updater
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

	// The json after the change, or a string saying why the game is left as it is.
	static function change($json)
	{
		$data = json_decode($json);
		if (!isset($data->winner) || $data->winner != 'tie')
		{
			return 'it is not a tie any more (' . (isset($data->winner) ? $data->winner : 'no winner') . ').';
		}
		$p = $data->players[6];
		if (isset($p->death) || !isset($p->role) || $p->role != 'maf')
		{
			return 'player 7 is not the mafioso at the table it was.';
		}
		if (!isset($p->warnings) || count($p->warnings) != 3)
		{
			return 'player 7 does not have the three warnings it had.';
		}
		$w = $p->warnings[2];
		if (!isset($w->time) || $w->time != 'night kill speaking' || !isset($w->round) || $w->round != 3 || !isset($w->speaker) || $w->speaker != 5 || !isset($w->order) || $w->order != 2)
		{
			return 'the last warning of player 7 is not the one in the last speech of player 5 in round 3.';
		}

		$time = new stdClass();
		$time->time = 'night kill speaking';
		$time->round = 3;
		$time->speaker = 5;
		$time->order = 3;
		$p->death = new stdClass();
		$p->death->round = 3;
		$p->death->type = 'giveUp';
		$p->death->time = $time;
		$data->winner = 'civ';
		$data->endRound = 3;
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

		list ($json, $feature_flags) = Db::record(get_label('game'), 'SELECT json, feature_flags FROM games WHERE id = ?', FIX_GAME_ID);
		$feature_flags = (int)$feature_flags;
		$new_json = FixGame29940::change($json);
		if (substr($new_json, 0, 1) != '{')
		{
			$this->log('Game ' . FIX_GAME_ID . ' is left as it is: ' . $new_json, LOG_ALL, LOG_LEVEL_ERROR);
			return 1;
		}

		$game = new Game($new_json, $feature_flags);
		$game->by_hand = true;
		$game->check(false);
		if (isset($game->issues))
		{
			$this->log('Game ' . FIX_GAME_ID . ' would have issues after the change: ' . implode(' ', $game->issues) . ' - left as it is.', LOG_ALL, LOG_LEVEL_ERROR);
			return 1;
		}

		$this->log('Game ' . FIX_GAME_ID . ': player 7 gives up in the last speech of player 5 in round 3; the town wins instead of a tie.');
		if ($this->dryRun)
		{
			return 1;
		}

		// what was there, to put it back
		$backup = 'UPDATE games SET json = \'' . addslashes($json) . '\', feature_flags = ' . $feature_flags . ' WHERE id = ' . FIX_GAME_ID . ";\n";
		if (file_put_contents(__DIR__ . '/fix_game_29940.backup.sql', $backup, FILE_APPEND) === false)
		{
			throw new Exc('Can not write the backup - nothing is changed.');
		}

		Db::begin();
		$game = new Game($new_json, $feature_flags);
		$game->notify_admins = false;
		$game->update();
		Db::commit();
		$this->log('Game ' . FIX_GAME_ID . ' is saved. The ratings are queued to be rebuilt from it.');
		return 1;
	}
}

$updater = new FixGame29940();
$updater->run();

?>
