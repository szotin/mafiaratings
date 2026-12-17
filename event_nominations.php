<?php

require_once 'include/event.php';
require_once 'include/nominations_view.php';
require_once 'include/user.php';
require_once 'include/scoring.php';
require_once 'include/checkbox_filter.php';
require_once 'include/datetime.php';

define('FLAG_FILTER_RATING', 0x0001);
define('FLAG_FILTER_NO_RATING', 0x0002);

define('FLAG_FILTER_DEFAULT', FLAG_FILTER_RATING);

class Page extends EventPageBase
{
	protected $login_required = true; // see PageBase

	protected function show_body()
	{
		list($timezone) = Db::record(get_label('event'), 'SELECT c.timezone FROM events e JOIN addresses a ON e.address_id = a.id JOIN cities c ON a.city_id = c.id WHERE e.id = ?', $this->id);
		date_default_timezone_set($timezone);
		
		$roles = POINTS_ALL;
		if (isset($_REQUEST['roles']))
		{
			$roles = (int)$_REQUEST['roles'];
		}
		
		$filter = FLAG_FILTER_DEFAULT;
		if (isset($_REQUEST['filter']))
		{
			$filter = (int)$_REQUEST['filter'];
		}
		
		$condition = new SQL(' AND g.event_id = ?', $this->id);
		if ($filter & FLAG_FILTER_RATING)
		{
			$condition->add(' AND (g.flags & '.GAME_FLAG_RATING.') <> 0');
		}
		if ($filter & FLAG_FILTER_NO_RATING)
		{
			$condition->add(' AND (g.flags & '.GAME_FLAG_RATING.') = 0');
		}
		if (isset($_REQUEST['from']) && !empty($_REQUEST['from']))
		{
			$condition->add(' AND g.start_time >= ?', get_datetime($_REQUEST['from'])->getTimestamp());
		}
		if (isset($_REQUEST['to']) && !empty($_REQUEST['to']))
		{
			$condition->add(' AND g.start_time < ?', get_datetime($_REQUEST['to'])->getTimestamp() + 86200);
		}
		
		// The toolbar of a list (see site.css): the place, the dates and how many games a player
		// needs on the first line; on the second the kinds of games. What is counted -
		// the nomination and the role - is over the table (show_nominations()).
		echo '<div class="toolbar">';
		echo '<div class="tb-dates">';
		show_date_filter();
		echo '</div>';
		echo '<div class="tb-line tb-start">';
		show_checkbox_filter(array(get_label('rating games')), $filter, 'filterChanged');
		echo '</div>';
		echo '</div>';
		
		$event_reg_pic =
			new Picture(USER_EVENT_PICTURE,
			new Picture(USER_TOURNAMENT_PICTURE,
			new Picture(USER_CLUB_PICTURE,
			$this->user_pic)));
		$event_id = $this->id;
		$tournament_id = $this->tournament_id;
		$club_id = $this->club_id;
		$player = array(', eu.nickname, eu.icon, tu.icon, cu.icon', new SQL(
				' LEFT OUTER JOIN event_regs eu ON eu.event_id = ? AND eu.user_id = u.id' .
				' LEFT OUTER JOIN tournament_regs tu ON tu.tournament_id = ? AND tu.user_id = u.id' .
				' LEFT OUTER JOIN club_regs cu ON cu.club_id = ? AND cu.user_id = u.id', $this->id, $this->tournament_id, $this->club_id),
			function($row, $extra) use ($event_reg_pic, $event_id, $tournament_id, $club_id)
		{
			list($id, $name, $icon) = $row;
			list($nickname, $event_reg_icon, $tournament_reg_icon, $club_reg_icon) = $extra;
			$event_reg_pic->
				set($id, $nickname, 0, $event_reg_icon, 'e' . $event_id)->
				set($id, $name, 0, $tournament_reg_icon, 't' . $tournament_id)->
				set($id, $name, 0, $club_reg_icon, 'c' . $club_id)->
				set($id, $name, 0, $icon);
			return '<a class="who" href="event_player.php?id=' . $event_id . '&user_id=' . $id . '&bck=1">' . card_avatar_of($event_reg_pic, $id, $name, '') . '<span class="who-txt"><span class="who-name">' . $name . '</span></span></a>';
		});
		
		show_nominations($condition, $roles, 0, $player);
	}
	
	protected function js()
	{
		parent::js();
?>
		function filterChanged()
		{
			goTo({ filter: checkboxFilterFlags() });
		}
<?php
	}
}

$page = new Page();
$page->run(get_label('Nomination Winners'));

?>