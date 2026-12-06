<?php

require_once 'include/seating.php';
require_once 'include/seating_matrix.php';
require_once 'include/seating_view.php';
require_once 'include/tournament.php';
require_once 'include/pages.php';
require_once 'include/address.php';
require_once 'include/event.php';
require_once 'include/checkbox_filter.php';
require_once 'include/cards.php';

define('PAGE_SIZE', EVENTS_PAGE_SIZE);

class Page extends TournamentPageBase
{
	use SeatingView;

	protected function prepare()
	{
		global $_profile, $_lang;
		
		parent::prepare();
		
		$this->round_id = 0;
		if (isset($_REQUEST['round_id']))
		{
			$this->round_id = (int)$_REQUEST['round_id'];
		}
		
		$this->seating_tournament_id = $this->id;
		$this->prepareSeatingView();

		// The event's own name labels its tab, so it is fetched here along with the date that
		// tells two identically named events apart, and the address the date is read in.
		// Ordering within a round used to be left to the database; a tournament's main round
		// often holds dozens of events, and they belong in the order they were played.
		$query = new DbQuery(
			'SELECT e.id, e.round, e.misc, ne.name, e.start_time, ct.timezone'.
			' FROM events e'.
			' JOIN names ne ON ne.id = e.name_id AND (ne.langs & '.$_lang.') <> 0'.
			' JOIN addresses a ON a.id = e.address_id'.
			' JOIN cities ct ON ct.id = a.city_id'.
			' WHERE e.tournament_id = ? ORDER BY e.round, e.start_time, e.id', $this->id);
		$tmp_rounds = array();
		$this->rounds = array();
		while ($row = $query->next())
		{
			// A round with no seating has nothing for this page to show - clicking its tab only
			// ever reached "Seating is not generated for this round", and a club season can carry
			// dozens of them. The test is the same one show_body() uses to decide whether there
			// is anything to display, so the tabs and the page below them cannot disagree.
			$misc = $row[2] !== null ? json_decode($row[2]) : null;
			if (is_null($misc) || !isset($misc->seating))
			{
				continue;
			}

			if ($row[1] == 0)
			{
				$this->rounds[] = $row;
			}
			else
			{
				$tmp_rounds[] = $row;
			}
		}
		for ($i = count($tmp_rounds) - 1; $i >= 0; --$i)
		{
			$this->rounds[] = $tmp_rounds[$i];
		}
	}

	// Whoever this page has always shown the notes and the buttons to.
	protected function seatingIsManager()
	{
		return is_permitted(PERMISSION_CLUB_MANAGER | PERMISSION_TOURNAMENT_MANAGER | PERMISSION_TOURNAMENT_REFEREE, ANY_ID, ANY_ID);
	}

	// A finished tournament is past changing its seating, and so is one where a single game has
	// been played - the seating it was played under is a record of what happened.
	protected function seatingIsSettled()
	{
		return tournament_seating_is_settled($this->id, $this->flags);
	}

	// The bare name of a round's tab, before any date is added to disambiguate it. Falls back to
	// the round number for an event with no name of its own.
	private function roundName($row)
	{
		list($event_id, $round_num, $misc, $event_name, $start_time, $timezone) = $row;
		$event_name = trim((string)$event_name);
		return $event_name === '' ? get_round_name($round_num) : $event_name;
	}

	protected function show_body()
	{
		$this->misc = NULL;
		$this->round_num = 0;

		// A tab is named after its event. Most tournaments name their events usefully, but a
		// club season often runs dozens of them through create_tournament_round(), which names
		// an event after its round - so a tournament can hold fourteen events all called "main
		// round". Only those ambiguous names get a date appended; a name that already identifies
		// its event is left to speak for itself.
		$name_counts = array();
		foreach ($this->rounds as $row)
		{
			$name = $this->roundName($row);
			$name_counts[$name] = isset($name_counts[$name]) ? $name_counts[$name] + 1 : 1;
		}

		echo '<div class="tab">';
		foreach ($this->rounds as $row)
		{
			list($event_id, $round_num, $misc, $event_name, $start_time, $timezone) = $row;
			if ($this->round_id <= 0)
			{
				$this->round_id = $event_id;
			}
			
			$disabled = $this->is_manager ? '' : ' disabled';
			if (!is_null($misc))
			{
				$misc = json_decode($misc);
				if (isset($misc->mwt_schema))
				{
					$disabled = '';
				}
			}
			
			$active = '';
			if ($event_id == $this->round_id)
			{
				$this->misc = $misc;
				$this->round_num = $round_num;
				$active = ' class="active"';
			}
			
			$name = $this->roundName($row);
			if ($name_counts[$name] > 1)
			{
				$name .= ' (' . format_date((int)$start_time, $timezone) . ')';
			}

			echo '<button' . $active . ' onclick="goTo({round_id:' . $event_id . '})"' . $disabled . '>';
			echo htmlspecialchars($name);
			echo '</button>';
		}
		echo '</div>';

		$this->showSeatingViews();
	}
}

$page = new Page();
$page->run(get_label('Seating'));

?>