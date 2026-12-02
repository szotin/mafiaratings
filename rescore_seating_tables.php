<?php

require_once 'include/updater.php';
require_once 'include/seating.php';

//-------------------------------------------------------------------------------------------------------
// Brings seatings.tables_score back in line with what calculateTablesScore() now returns.
//
// The tables score says how evenly each player is spread over the tables. It is now what a
// seating has over the least any seating of its shape can have: ten games over three tables are
// 3, 3 and 4 at best, and that part nobody can remove. It used to be taken off only when a
// seating reached it, so every seating short of perfect is stored with that part still in it -
// 38 where it now scores 16.
//
// Nothing is decided by the stored number - the optimizer measures the seatings themselves - but
// the pages show the percentage it gives, and that stays too low until the row is written anew.
//
// The score is worked out from the stored seating, not from the stored score, so it does not
// matter what the optimizer has stored meanwhile: a row it has already written the new way
// agrees with the formula and is skipped. Besides the rows with something to take off that is
// the odd seating whose stored score drifted from its stored arrangement, which this corrects
// as well.
//
// Run it like any other updater script:
//     php rescore_seating_tables.php -test -time 300 -log_level 3
//     https://<site>/rescore_seating_tables.php?time=120&log_level=3
// Add dry=1 (or -dry) to report what would change without writing anything.
// It is safe to run repeatedly: a row that already agrees is skipped.
//-------------------------------------------------------------------------------------------------------
class RescoreSeatingTables extends Updater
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

	function rescore_tables_task_start()
	{
		$this->vars->last_hash = '';
		$this->vars->rescored = 0;
		$this->vars->skipped = 0;
		if ($this->dryRun)
		{
			$this->log('DRY RUN - nothing will be written.');
		}
	}

	function rescore_tables_task($items_count)
	{
		// Paged by hash so the cursor only moves forward.
		$rows = array();
		$query = new DbQuery(
			'SELECT hash, seating, tables_score FROM seatings WHERE hash > ? ORDER BY hash LIMIT '.$items_count,
			$this->vars->last_hash);
		while ($row = $query->next())
		{
			$rows[] = $row;
		}

		$count = 0;
		foreach ($rows as $row)
		{
			list ($hash, $seating_json, $stored) = $row;
			$this->vars->last_hash = $hash;
			++$count;

			$seating = json_decode($seating_json, true);
			if (!is_array($seating) || !count($seating))
			{
				++$this->vars->skipped;
				$this->log('Seating '.$hash.' has no readable arrangement stored - left alone.');
				continue;
			}

			$def = new SeatingDef($hash);
			$score = $def->calculateTablesScore(reindex_seating($seating));
			$stored = (float)$stored;

			// tables_score is a 4-byte float and MySQL hands it back as a six-digit decimal, so
			// a value like 464/3 never reads back as what was written: 154.667 against
			// 154.666666... Compared absolutely those rows would be rewritten on every run, so
			// the tolerance is relative to the value, which is how the column's precision works.
			if (abs($score - $stored) <= max(0.0001, abs($score) * 1e-5))
			{
				continue;
			}

			++$this->vars->rescored;
			$this->log('Seating '.$hash.' tables score '.round($stored, 2).' -> '.round($score, 2).'.');

			if ($this->dryRun)
			{
				continue;
			}

			Db::exec(get_label('seating'), 'UPDATE seatings SET tables_score = ? WHERE hash = ?', $score, $hash);
		}
		return $count;
	}

	function rescore_tables_task_end()
	{
		$this->log('Seatings '.($this->dryRun ? 'that would be rescored' : 'rescored').': '.
			(int)$this->vars->rescored.'. Left alone: '.(int)$this->vars->skipped.'.');
	}
}

$updater = new RescoreSeatingTables();
$updater->run();

?>
