<?php

require_once 'include/general_page_base.php';
require_once 'include/seating_matrix.php';

// The matrix of a seating on a page of its own, the whole width of the window: where the seating
// tab of the preparation leads. The seating pages carry the same matrix as a view of their own -
// the PvP matrix tab - and all of them draw it with SeatingMatrix in include/seating_matrix.php.
//
// Two kinds of seating end up here:
//
//   seating_matrix.php?event_id=<round>  - the seating of a round, with its players by name
//   seating_matrix.php?hash=<hash>       - a seating out of the seatings table, which knows no
//                                          players at all and numbers its places instead

class Page extends GeneralPageBase
{
	private $event_id = 0;
	private $hash = '';
	private $error = '';
	private $subtitle = '';
	private $names = array();
	private $by_numbers = false;

	protected function prepare()
	{
		parent::prepare();

		$this->event_id = isset($_REQUEST['event_id']) ? (int)$_REQUEST['event_id'] : 0;
		$this->hash = isset($_REQUEST['hash']) ? $_REQUEST['hash'] : '';
	}

	// The whole window rather than the column the other pages are read in: a matrix is as wide as
	// the tournament is, and there is nothing else on the page to keep it company.
	protected function content_class()
	{
		return 'site-look seating-matrix';
	}

	protected function add_headers()
	{
		echo '<style>.wrap.seating-matrix { max-width: none; }</style>';
	}

	protected function show_body()
	{
		$rounds = $this->event_id > 0 ? $this->loadEvent() : $this->loadHash();
		if ($this->error != '')
		{
			echo '<p>' . htmlspecialchars($this->error) . '</p>';
			return;
		}

		echo '<p>' . htmlspecialchars($this->subtitle) . '</p>';
		$matrix = new SeatingMatrix($rounds, $this->names, $this->by_numbers);
		$matrix->show();
	}

	protected function js()
	{
		echo SeatingMatrix::script();
	}

	// The seating of a round, with the players it seats. The seats hold user ids afterwards, and
	// a place nobody is registered for holds 0 - see the mapping in include/seating.php.
	private function loadEvent()
	{
		global $_lang;

		$row = (new DbQuery(
			'SELECT e.misc, ne.name, nt.name FROM events e' .
			' JOIN names ne ON ne.id = e.name_id AND (ne.langs & ' . $_lang . ') <> 0' .
			' LEFT JOIN tournaments t ON t.id = e.tournament_id' .
			' LEFT OUTER JOIN names nt ON nt.id = t.name_id AND (nt.langs & ' . $_lang . ') <> 0' .
			' WHERE e.id = ?', $this->event_id))->next();
		if (!$row)
		{
			$this->error = get_label('Unknown [0]', get_label('event'));
			return null;
		}
		list($misc_str, $event_name, $tournament_name) = $row;

		$misc = is_null($misc_str) ? null : json_decode($misc_str);
		if (is_null($misc) || !isset($misc->seating->rounds))
		{
			$this->error = get_label('There is no seating for this round yet.');
			return null;
		}

		$parts = array();
		foreach (array($tournament_name, $event_name) as $part)
		{
			if (trim((string)$part) != '')
			{
				$parts[] = trim($part);
			}
		}
		$this->subtitle = implode(', ', $parts);

		// Rounds in misc are not always a dense list - a seating rebuilt from the games of a round
		// is keyed by game number, and a canceled game leaves a gap - so they are reindexed the
		// way tournament_seating.php reindexes them.
		$rounds = reindex_seating(json_decode(json_encode($misc->seating->rounds), true));

		// A seating assigned from the seatings table holds places and a mapping that says who each
		// place is; an older one holds the user ids themselves.
		if (isset($misc->seating->mapping))
		{
			$mapping = (array)$misc->seating->mapping;
			foreach ($rounds as $g => $round)
			{
				foreach ($round as $t => $table)
				{
					foreach ($table as $s => $place)
					{
						$place = (int)$place;
						$entry = isset($mapping[$place]) ? $mapping[$place] : 0;
						$user_id = is_object($entry) ? (isset($entry->id) ? (int)$entry->id : 0) : (int)$entry;
						$rounds[$g][$t][$s] = $user_id > 0 ? $user_id : 0;
					}
				}
			}
		}

		$user_ids = array();
		foreach ($rounds as $round)
		{
			foreach ($round as $table)
			{
				foreach ($table as $user_id)
				{
					if ((int)$user_id > 0)
					{
						$user_ids[(int)$user_id] = true;
					}
				}
			}
		}
		$this->names = seating_user_names(array_keys($user_ids), $_lang);
		foreach (array_keys($user_ids) as $user_id)
		{
			if (!isset($this->names[$user_id]) || trim((string)$this->names[$user_id]) == '')
			{
				// Somebody with no name in this language still has to stand somewhere.
				$this->names[$user_id] = '#' . $user_id;
			}
		}
		return $rounds;
	}

	// A seating out of the seatings table. It knows nothing of people - a place is a number, and
	// the same numbers are what seating.php writes in its player_N - so the axes carry those.
	private function loadHash()
	{
		if ($this->hash == '')
		{
			$this->error = get_label('No seating hash specified.');
			return null;
		}

		$row = (new DbQuery('SELECT seating FROM seatings WHERE hash = ?', $this->hash))->next();
		if (!$row)
		{
			$this->error = get_label('Seating not found.');
			return null;
		}
		$seating = json_decode($row[0], true);
		if (!is_array($seating) || count($seating) == 0)
		{
			$this->error = get_label('Seating data is empty.');
			return null;
		}

		$this->by_numbers = true;
		$this->subtitle = $this->hash;
		$this->names = array();

		// Place 0 is a player like any other here, and 0 means nobody to everything downstream,
		// so the places are counted from one and written out as they are numbered on seating.php.
		$rounds = array();
		foreach (reindex_seating($seating) as $round)
		{
			$tables = array();
			foreach ($round as $table)
			{
				$seats = array();
				foreach ($table as $place)
				{
					$place = (int)$place;
					$seats[] = $place + 1;
					$this->names[$place + 1] = (string)$place;
				}
				$tables[] = $seats;
			}
			$rounds[] = $tables;
		}
		return $rounds;
	}
}

$page = new Page();
$page->run(get_label('PvP matrix'));

?>
