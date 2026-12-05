<?php

require_once 'include/updater.php';
require_once 'include/scoring.php';

// A one-off: fills in scoring_versions.matters for the versions of the scorings that were saved before it
// existed (db/alter232.sql adds it as -1, "not known"). It is what the scoring gives points for - see
// get_scoring_matter_flags() in include/scoring.php, the same that api/ops/scoring.php uses when a version is
// saved now. Only the versions that still have -1 are touched, so a second run finds nothing to do.
// A version whose scoring can not be read keeps -1, and pages show everything for it, as before.
//
//   php fill_scoring_matters.php -dry     - says what it would do and changes nothing
//   php fill_scoring_matters.php          - does it
//   or fill_scoring_matters.php?dry=1 and fill_scoring_matters.php in the browser.
//
// Run it until it says the task is complete, then delete it and its logs: it is of no use afterwards.
class FillScoringMatters extends Updater
{
	function __construct()
	{
		parent::__construct(__FILE__);
	}

	// Whether this is a rehearsal. Checked on every run rather than kept in vars, so that a dry run and a real
	// one can follow each other without the state file confusing them.
	private function isDry()
	{
		if (isset($_REQUEST['dry']))
		{
			return true;
		}
		if (isset($_SERVER['argv']))
		{
			foreach ($_SERVER['argv'] as $arg)
			{
				if ($arg == '-dry')
				{
					return true;
				}
			}
		}
		return false;
	}

	//-------------------------------------------------------------------------------------------------------
	// FillScoringMatters.matters
	//-------------------------------------------------------------------------------------------------------
	// One version of a scoring is an item, in the order of the scoring and the version; where the task stops
	// it carries on from the next one.
	function matters_task($items_count)
	{
		if (!isset($this->vars->scoring_id))
		{
			$this->vars->scoring_id = 0;
			$this->vars->version = 0;
			$this->vars->filled = 0;
			$this->vars->unreadable = 0;
		}

		$dry = $this->isDry();
		$query = new DbQuery(
			'SELECT scoring_id, version, scoring FROM scoring_versions' .
			' WHERE matters = -1 AND (scoring_id > ? OR (scoring_id = ? AND version > ?))' .
			' ORDER BY scoring_id, version LIMIT ' . (int)$items_count,
			$this->vars->scoring_id, $this->vars->scoring_id, $this->vars->version);

		$count = 0;
		Db::begin();
		while ($row = $query->next())
		{
			list ($scoring_id, $version, $json) = $row;
			$this->vars->scoring_id = (int)$scoring_id;
			$this->vars->version = (int)$version;
			++$count;

			$scoring = json_decode($json);
			if (!is_object($scoring))
			{
				++$this->vars->unreadable;
				$this->info('Scoring ' . $scoring_id . ' version ' . $version . ': the scoring can not be read, left -1.');
				continue;
			}

			$matters = get_scoring_matter_flags($scoring);
			$this->debug('Scoring ' . $scoring_id . ' version ' . $version . ': ' . $matters . ' (0x' . dechex($matters) . ')' .
				(($matters & SCORING_FLAG_BEST_PLAYER) ? '' : ', no best player') .
				(($matters & SCORING_FLAG_BEST_MOVE) ? '' : ', no best move') .
				(($matters & SCORING_FLAG_WORST_MOVE) ? '' : ', no auto-bonus') .
				(($matters & SCORING_FLAG_EXTRA_POINTS) ? '' : ', no bonus'));
			++$this->vars->filled;
			if (!$dry)
			{
				Db::exec(get_label('scoring system'), 'UPDATE scoring_versions SET matters = ? WHERE scoring_id = ? AND version = ? AND matters = -1', $matters, $scoring_id, $version);
			}
		}
		Db::commit();
		return $count;
	}

	function matters_task_end()
	{
		$this->important(($this->isDry() ? 'Dry run: would fill ' : 'Filled ') . $this->vars->filled . ' versions; ' .
			$this->vars->unreadable . ' could not be read and keep -1.');
	}
}

$updater = new FillScoringMatters();
$updater->run();

?>
