<?php

require_once 'include/club.php';
require_once 'include/nominations_view.php';
require_once 'include/user.php';
require_once 'include/scoring.php';
require_once 'include/checkbox_filter.php';
require_once 'include/datetime.php';

define('FLAG_FILTER_TOURNAMENT', 0x0001);
define('FLAG_FILTER_NO_TOURNAMENT', 0x0002);
define('FLAG_FILTER_RATING', 0x0004);
define('FLAG_FILTER_NO_RATING', 0x0008);

define('FLAG_FILTER_DEFAULT', FLAG_FILTER_RATING);

class Page extends ClubPageBase
{
	protected $login_required = true; // see PageBase

	protected function show_body()
	{
		list($timezone) = Db::record(get_label('club'), 'SELECT i.timezone FROM clubs c JOIN cities i ON c.city_id = i.id WHERE c.id = ?', $this->id);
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
		
		$condition = new SQL(' AND g.club_id = ?', $this->id);
		if ($filter & FLAG_FILTER_TOURNAMENT)
		{
			$condition->add(' AND g.tournament_id IS NOT NULL');
		}
		if ($filter & FLAG_FILTER_NO_TOURNAMENT)
		{
			$condition->add(' AND g.tournament_id IS NULL');
		}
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
		
		list($games_count) = Db::record(get_label('game'), 'SELECT COUNT(*) FROM games g WHERE (g.flags & ' . GAME_FLAG_CANCELED . ') = 0 AND g.result > 0', $condition);
		if (isset($_REQUEST['min']))
		{
			$min_games = (int)$_REQUEST['min'];
		}
		else
		{
			// A tenth of the games, in tens: the players who play here, not those who came once.
			$min_games = (int)round($games_count / 100) * 10;
		}
		
		// The toolbar of a list (see site.css): the place, the dates and how many games a player
		// needs on the first line; on the second the kinds of games. What is counted -
		// the nomination and the role - is over the table (show_nominations()).
		echo '<div class="toolbar">';
		echo '<div class="tb-dates">';
		show_date_filter();
		echo '</div>';
		echo '<select id="min" class="tb-end" onchange="filterChanged()" title="' . get_label('Show only players who played not less than a specific number of games.') . '">';
		echo card_min_games_options($min_games, $games_count);
		echo '</select>';
		echo '<div class="tb-line tb-start">';
		show_checkbox_filter(array(get_label('tournament games'), get_label('rating games')), $filter, 'filterChanged');
		echo '</div>';
		echo '</div>';
		
		$club_reg_pic = new Picture(USER_CLUB_PICTURE, $this->user_pic);
		$club_id = $this->id;
		$player = array(', cu.icon', new SQL(' LEFT OUTER JOIN club_regs cu ON cu.club_id = ? AND cu.user_id = u.id', $this->id), function($row, $extra) use ($club_reg_pic, $club_id)
		{
			list($id, $name, $icon) = $row;
			list($club_reg_icon) = $extra;
			$club_reg_pic->set($id, $name, 0, $club_reg_icon, 'c' . $club_id)->set($id, $name, 0, $icon);
			return '<a class="who" href="user_info.php?id=' . $id . '&bck=1">' . card_avatar_of($club_reg_pic, $id, $name, '') . '<span class="who-txt"><span class="who-name">' . $name . '</span></span></a>';
		});
		
		show_nominations($condition, $roles, $min_games, $player);
	}
	
	protected function js()
	{
		parent::js();
?>
		function filterChanged()
		{
			goTo({ filter: checkboxFilterFlags(), min: $('#min').val() });
		}
<?php
	}
}

$page = new Page();
$page->run(get_label('Nomination Winners'));

?>