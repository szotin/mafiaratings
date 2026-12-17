<?php

require_once 'include/tournament.php';
require_once 'include/nominations_view.php';
require_once 'include/user.php';
require_once 'include/scoring.php';
require_once 'include/checkbox_filter.php';
require_once 'include/datetime.php';

define('FLAG_FILTER_RATING', 0x0001);
define('FLAG_FILTER_NO_RATING', 0x0002);

define('FLAG_FILTER_DEFAULT', FLAG_FILTER_RATING);

class Page extends TournamentPageBase
{
	protected $login_required = true; // see PageBase

	protected function show_body()
	{
		list($timezone) = Db::record(get_label('tournament'), 'SELECT c.timezone FROM tournaments t JOIN addresses a ON t.address_id = a.id JOIN cities c ON a.city_id = c.id WHERE t.id = ?', $this->id);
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
		
		$condition = new SQL(' AND g.tournament_id = ?', $this->id);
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
		
		$tournament_reg_pic =
			new Picture(USER_TOURNAMENT_PICTURE,
			new Picture(USER_CLUB_PICTURE,
			$this->user_pic));
		$tournament_id = $this->id;
		$club_id = $this->club_id;
		$player = array(', tu.icon, cu.icon', new SQL(
				' LEFT OUTER JOIN tournament_regs tu ON tu.tournament_id = ? AND tu.user_id = u.id' .
				' LEFT OUTER JOIN club_regs cu ON cu.club_id = ? AND cu.user_id = u.id', $this->id, $this->club_id),
			function($row, $extra) use ($tournament_reg_pic, $tournament_id, $club_id)
		{
			list($id, $name, $icon) = $row;
			list($tournament_reg_icon, $club_reg_icon) = $extra;
			$tournament_reg_pic->
				set($id, $name, 0, $tournament_reg_icon, 't' . $tournament_id)->
				set($id, $name, 0, $club_reg_icon, 'c' . $club_id)->
				set($id, $name, 0, $icon);
			return '<a class="who" href="tournament_player.php?id=' . $tournament_id . '&user_id=' . $id . '&bck=1">' . card_avatar_of($tournament_reg_pic, $id, $name, '') . '<span class="who-txt"><span class="who-name">' . $name . '</span></span></a>';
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