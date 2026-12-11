<?php

// One-off: counts the traveling distance and the guest coefficient of every tournament again, from
// the coordinates its address and its players' cities have now (update_tournament_travel() in
// include/tournament.php). Until December 2026 they were counted only when a tournament was
// finished or its registrations changed, so a tournament whose address or whose players' cities
// were put on the map later kept the sums counted from the wrong place - tournament 633 had 42478
// miles where its players traveled 1749.
//
// A finished tournament gets only the two sums, and its series are marked to be counted again by
// complete_competitions.php: their sums are made of the tournaments', and the points of their
// players may move with them. A tournament that is not finished is counted again whole, the way
// every change of its registrations counts it.
//
// Run it with dry first: it counts everything and writes nothing, and the log names every
// tournament that would change, with its sums before and after.
//   CLI:  php recount_tournament_travel.php -dry 1
//   URL:  recount_tournament_travel.php?dry=1
// Then for real:
//   CLI:  php recount_tournament_travel.php
//   URL:  recount_tournament_travel.php
// As many runs as it takes, until the log says Complete. A tournament written is first written to
// logs/recount_tournament_travel.backup.sql as it was, as a statement that puts it back. A second
// pass over everything changes nothing, and says so.
//
// Delete the script, its logs and the backup once it has run on production.

require_once 'include/updater.php';
require_once 'include/tournament.php';

define('BACKUP_FILE', 'logs/recount_tournament_travel.backup.sql');

class RecountTournamentTravel extends Updater
{
	function __construct()
	{
		parent::__construct(__FILE__);
	}

	private function isDry()
	{
		$dry = $this->getArg('dry');
		return !is_null($dry) && $dry !== '0' && $dry !== '';
	}

	//-------------------------------------------------------------------------------------------------------
	// RecountTournamentTravel.tournaments
	//-------------------------------------------------------------------------------------------------------
	function tournaments_task_start()
	{
		$this->vars->tournament = 0;
		$this->vars->changed = 0;
		$this->vars->same = 0;
		$this->vars->series = array();
		$this->important($this->isDry() ? 'Dry run: nothing is written.' : 'Writing.');
	}

	function tournaments_task($items_count)
	{
		$dry = $this->isDry();
		$ids = array();
		$query = new DbQuery('SELECT id FROM tournaments WHERE id > ? ORDER BY id LIMIT ' . $items_count, $this->vars->tournament);
		while ($row = $query->next())
		{
			$ids[] = (int)$row[0];
		}

		$count = 0;
		foreach ($ids as $id)
		{
			++$count;
			$this->vars->tournament = $id;
			$sql = 'SELECT traveling_distance, guest_coeff, num_regs, rating_sum, rating_sum_20, flags FROM tournaments WHERE id = ?';
			list($d0, $g0, $n0, $r0, $r20, $flags) = Db::record(get_label('tournament'), $sql, $id);

			Db::begin();
			update_tournament_travel($id);
			list($d1, $g1, $n1) = Db::record(get_label('tournament'), $sql, $id);
			if (abs($d1 - $d0) < 0.001 && abs($g1 - $g0) < 0.000001 && $n1 == $n0)
			{
				Db::rollback();
				++$this->vars->same;
			}
			else
			{
				if ($dry)
				{
					Db::rollback();
				}
				else
				{
					$backup = 'UPDATE tournaments SET traveling_distance = ' . $d0 . ', guest_coeff = ' . $g0 . ', num_regs = ' . $n0 . ', rating_sum = ' . $r0 . ', rating_sum_20 = ' . $r20 . ' WHERE id = ' . $id . ";\n";
					if (file_put_contents(BACKUP_FILE, $backup, FILE_APPEND) === false)
					{
						Db::rollback();
						throw new Exc('Unable to write ' . BACKUP_FILE);
					}
					Db::commit();
				}
				++$this->vars->changed;

				$finished = ($flags & TOURNAMENT_FLAG_FINISHED) != 0;
				if ($finished)
				{
					$series = new DbQuery('SELECT series_id FROM series_tournaments WHERE tournament_id = ?', $id);
					while ($row = $series->next())
					{
						$this->vars->series[] = (int)$row[0];
					}
					$this->vars->series = array_values(array_unique($this->vars->series));
				}
				$this->info('Tournament ' . $id . ($finished ? '' : ' (not finished)') . ': miles ' . round($d0, 1) . ' -> ' . round($d1, 1) . ', guest coefficient ' . round($g0, 3) . ' -> ' . round($g1, 3) . '.');
			}

			if (!$this->canDoOneMoreItem())
			{
				break;
			}
		}
		return $count;
	}

	function tournaments_task_end()
	{
		$series = count(array_unique($this->vars->series));
		if ($this->vars->changed == 0)
		{
			$this->important('Nothing to change: all ' . $this->vars->same . ' tournaments are counted right.');
		}
		else if ($this->isDry())
		{
			$this->important('Dry run. Would change ' . $this->vars->changed . ' tournaments, ' . $this->vars->same . ' are counted right. Series to count again: ' . $series . '.');
		}
		else
		{
			$this->important('Changed ' . $this->vars->changed . ' tournaments, ' . $this->vars->same . ' were counted right. Series marked to count again: ' . $series . '. The old sums are in ' . BACKUP_FILE . '.');
		}
	}
}

$updater = new RecountTournamentTravel();
$updater->run();

?>
