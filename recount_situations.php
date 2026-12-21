<?php

require_once 'include/updater.php';
require_once 'include/game.php';
require_once 'include/red_wins.php';

//-------------------------------------------------------------------------------------------------------
// Works out what happened in the games already written down, for the page of the red wins.
//
// db/alter251.sql added games.situations: the bits of what the town's chances may turn on - broken or killed
// all in day 0, the sheriff shot in night 1, a miss, a self-shot, and so on (game_situations() in
// include/red_wins.php). A game saved since fills it in itself; for every game written down before, it is NULL.
// This script works it out of the json of every game and writes what differs.
//
// Nothing else is touched and nothing is rescored. What it writes was NULL before, so there is nothing to back
// up. Running it twice changes nothing the second time.
//
//     php recount_situations.php -test -time 300 -log_level 3 -dry
//     php recount_situations.php -test -time 300 -log_level 3
//
// or in the browser, signed in as an administrator: recount_situations.php?dry=1, then
// recount_situations.php?time=120 again until it says "Complete.".
//
// -dry (or dry=1) reports what would change without writing anything.
//-------------------------------------------------------------------------------------------------------
class RecountSituations extends Updater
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

	function recount_task_start()
	{
		$this->vars->last_id = 0;
		$this->vars->games = 0;
		$this->vars->known = 0;
		$this->vars->broken = 0;
		$this->vars->counts = array_fill(0, 18, 0);

		if ($this->dryRun)
		{
			$this->log('DRY RUN - nothing will be written.');
		}
		list($total) = Db::record(get_label('game'), 'SELECT COUNT(*) FROM games');
		$this->log('Games: ' . (int)$total . '.');
	}

	function recount_task($items_count)
	{
		// Read the batch out before touching anything: the updates below would otherwise run while
		// this query is still being walked.
		$rows = array();
		$query = new DbQuery('SELECT id, json, feature_flags, situations FROM games WHERE id > ? ORDER BY id LIMIT ' . $items_count, $this->vars->last_id);
		while ($row = $query->next())
		{
			$rows[] = $row;
		}

		$count = 0;
		foreach ($rows as $row)
		{
			list ($game_id, $json, $feature_flags, $old) = $row;
			$game_id = (int)$game_id;
			$this->vars->last_id = $game_id;
			++$count;

			$data = json_decode($json);
			if (!is_object($data))
			{
				++$this->vars->broken;
				$this->log('Game ' . $game_id . ' is not readable json - skipped.', LOG_ALL, LOG_LEVEL_ERROR);
				continue;
			}

			$new = game_situations($data, (int)$feature_flags);
			if (!is_null($new))
			{
				++$this->vars->known;
				for ($i = 0; $i < 18; ++$i)
				{
					if (($new & (1 << $i)) != 0)
					{
						++$this->vars->counts[$i];
					}
				}
			}
			if (is_null($old) ? is_null($new) : (!is_null($new) && (int)$old == $new))
			{
				continue;
			}

			++$this->vars->games;
			$this->log('Game ' . $game_id . ': ' . (is_null($new) ? 'NULL' : $new) . '.', LOG_ALL, LOG_LEVEL_DEBUG);
			if ($this->dryRun)
			{
				continue;
			}
			Db::exec(get_label('game'), 'UPDATE games SET situations = ? WHERE id = ?', $new, $game_id);

			if (!$this->canDoOneMoreItem())
			{
				break;
			}
		}
		return $count;
	}

	function recount_task_end()
	{
		$this->log('Games ' . ($this->dryRun ? 'that would be changed' : 'changed') . ': ' . (int)$this->vars->games .
			'; with the deaths entered: ' . (int)$this->vars->known . '.');
		$this->log('Games with each situation, from bit 0: ' . implode(', ', $this->vars->counts) . '.');
		if ((int)$this->vars->broken > 0)
		{
			$this->log('Games skipped: ' . (int)$this->vars->broken . '.', LOG_ALL, LOG_LEVEL_ERROR);
		}
	}
}

$updater = new RecountSituations();
$updater->run();

?>
