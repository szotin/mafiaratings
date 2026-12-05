<?php

require_once 'include/updater.php';

//-------------------------------------------------------------------------------------------------------
// Takes the bonus of 10000 off Феликс (player 6) in game 14722 - GodMother, "13 jula", 2024-05-05,
// refereed by пирaт with the comment "антихайп". The game is not a rating one, so no rating moves;
// the bonus only stood in the stats: the referee's bonus points and the player's.
//
// The bonus goes from the record of the game (games.json) and from the player's row
// (players.extra_points); the event's scores cache is dropped to be counted again. The comment stays.
// The whole old record of the game is written to the log before anything is changed.
//
// A second run finds no such bonus and changes nothing.
//
//     php zero_game_bonus.php -test -dry -log_level 3
//     php zero_game_bonus.php -test -log_level 3
//
//     https://<site>/zero_game_bonus.php?dry=1&log_level=3
//     https://<site>/zero_game_bonus.php?log_level=3
//-------------------------------------------------------------------------------------------------------
define('BONUS_GAME_ID', 14722);
define('BONUS_PLAYER_NUMBER', 6); // 1-based, as on the game page
define('BONUS_USER_ID', 3061);
define('BONUS_VALUE', 10000);

class ZeroGameBonus extends Updater
{
	private $dryRun = false;

	function __construct()
	{
		parent::__construct(__FILE__);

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

	function zero_bonus_task_start()
	{
		$this->vars->done = false;
		if ($this->dryRun)
		{
			$this->log('DRY RUN - nothing will be written.');
		}
	}

	function zero_bonus_task($items_count)
	{
		if ($this->vars->done)
		{
			return 0;
		}
		$this->vars->done = true;

		$query = new DbQuery('SELECT json, event_id FROM games WHERE id = ?', BONUS_GAME_ID);
		$row = $query->next();
		if (!$row)
		{
			$this->log('Game ' . BONUS_GAME_ID . ' is not found - nothing to do.');
			return 1;
		}
		list($json, $event_id) = $row;
		$game = json_decode($json);
		$index = BONUS_PLAYER_NUMBER - 1;
		if (is_null($game) || !isset($game->players[$index]))
		{
			$this->log('Game ' . BONUS_GAME_ID . ' has no readable record of player ' . BONUS_PLAYER_NUMBER . ' - left alone.');
			return 1;
		}
		$player = $game->players[$index];
		if (!isset($player->id) || (int)$player->id != BONUS_USER_ID)
		{
			$this->log('Player ' . BONUS_PLAYER_NUMBER . ' of game ' . BONUS_GAME_ID . ' is not user ' . BONUS_USER_ID . ' - left alone.');
			return 1;
		}

		list($extra_points) = Db::record('player', 'SELECT extra_points FROM players WHERE game_id = ? AND user_id = ?', BONUS_GAME_ID, BONUS_USER_ID);
		$bonus = isset($player->bonus) ? $player->bonus : NULL;
		$this->log('Game ' . BONUS_GAME_ID . ', player ' . BONUS_PLAYER_NUMBER . ': bonus in the record ' . json_encode($bonus) . ', extra_points in the row ' . $extra_points . '.');
		if ((is_null($bonus) || $bonus != BONUS_VALUE) && $extra_points != BONUS_VALUE)
		{
			$this->log('No bonus of ' . BONUS_VALUE . ' there - nothing to do.');
			return 1;
		}

		$this->log('The old record of the game: ' . $json);
		if ($this->dryRun)
		{
			$this->log('Would remove the bonus from the record, set extra_points to 0 and drop the scores cache of event ' . $event_id . '.');
			return 1;
		}

		Db::begin();
		if (!is_null($bonus) && $bonus == BONUS_VALUE)
		{
			unset($player->bonus);
			Db::exec('game', 'UPDATE games SET json = ? WHERE id = ?', json_encode($game), BONUS_GAME_ID);
		}
		Db::exec('player', 'UPDATE players SET extra_points = 0 WHERE game_id = ? AND user_id = ? AND extra_points = ?', BONUS_GAME_ID, BONUS_USER_ID, BONUS_VALUE);
		Db::exec('score', 'DELETE FROM event_scores_cache WHERE event_id = ?', $event_id);
		Db::commit();
		$this->log('Done: the bonus is gone from the record, extra_points is 0, the scores of event ' . $event_id . ' will be counted again.');
		return 1;
	}
}

$updater = new ZeroGameBonus();
$updater->run();

?>
