<?php

require_once 'include/seating.php';
require_once 'include/seating_view.php';
require_once 'include/event.php';

// The seating of an event: what tournament_seating.php shows for each round of a tournament, for
// this event alone - an event of its own has no tournament page to show it, and a round of one is
// easier to find from the round itself. The menu of the event has the page only when the event
// has a seating.
class Page extends EventPageBase
{
	use SeatingView;

	protected function prepare()
	{
		parent::prepare();

		$this->round_id = $this->id;
		$this->seating_tournament_id = $this->tournament_id;
		$this->prepareSeatingView();
	}

	// Who EventPageBase lets manage the event or referee it - the same who may put a seating into
	// it (set_seating in api/ops/event.php).
	protected function seatingIsManager()
	{
		return $this->is_manager || $this->is_referee;
	}

	// A round of a tournament keeps to the tournament's rule, so that this page and the
	// tournament's say the same of it. An event of its own is past changing its seating once it
	// is finished or a game of it has been played.
	protected function seatingIsSettled()
	{
		if (!is_null($this->tournament_id))
		{
			return tournament_seating_is_settled($this->tournament_id, $this->tournament_flags);
		}
		list ($games_played) = Db::record(get_label('event'), 'SELECT COUNT(*) FROM games WHERE event_id = ?', $this->id);
		return ((int)$games_played > 0) || (($this->flags & EVENT_FLAG_FINISHED) != 0);
	}

	protected function show_body()
	{
		// Decoded anew rather than shared with the test of the menu: the views rewrite the
		// seating in it into what they show.
		$this->misc = is_null($this->misc_json) ? NULL : json_decode($this->misc_json);
		$this->showSeatingViews();
	}
}

$page = new Page();
$page->run(get_label('Seating'));

?>
