<?php

require_once 'include/general_page_base.php';
require_once 'include/ccc_filter.php';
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

class Page extends GeneralPageBase
{
	protected $login_required = true; // see PageBase

	protected function show_body()
	{
		global $_profile;
		
		date_default_timezone_set(get_timezone());
		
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
		
		$ccc_filter = new CCCFilter('ccc', CCCF_CLUB . CCCF_ALL);
		
		$condition = new SQL();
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
		$ccc_id = $ccc_filter->get_id();
		switch ($ccc_filter->get_type())
		{
		case CCCF_CLUB:
			if ($ccc_id > 0)
			{
				$condition->add(' AND g.club_id = ?', $ccc_id);
			}
			else if ($ccc_id == 0 && $_profile != NULL)
			{
				$condition->add(' AND g.club_id IN (SELECT club_id FROM club_regs WHERE user_id = ?)', $_profile->user_id);
			}
			break;
		case CCCF_CITY:
			$condition->add(' AND g.event_id IN (SELECT e.id FROM events e JOIN addresses a ON a.id = e.address_id JOIN cities c ON c.id = a.city_id WHERE c.id = ? OR c.area_id = ?)', $ccc_id, $ccc_id);
			break;
		case CCCF_COUNTRY:
			$condition->add(' AND g.event_id IN (SELECT e.id FROM events e JOIN addresses a ON a.id = e.address_id JOIN cities c ON c.id = a.city_id WHERE c.country_id = ?)', $ccc_id);
			break;
		}
		
		list($games_count) = Db::record(get_label('game'), 'SELECT COUNT(*) FROM games g WHERE (g.flags & ' . GAME_FLAG_CANCELED . ') = 0 AND g.result > 0', $condition);
		if (isset($_REQUEST['min']))
		{
			$min_games = (int)$_REQUEST['min'];
		}
		else
		{
			// Those who played 1000 games or more: everyone else is a player of a few evenings. Fewer when
			// the filters leave fewer games, so that the list is not empty.
			$min_games = min(1000, (int)round($games_count / 100) * 10);
		}
		
		// The toolbar of a list (see site.css): the place, the dates and how many games a player
		// needs on the first line; on the second the kinds of games. What is counted -
		// the nomination and the role - is over the table (show_nominations()).
		echo '<div class="toolbar">';
		$ccc_filter->show(get_label('Filter [0] by club/city/country.', get_label('players')));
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
		
		$user_pic = $this->user_pic;
		$player = array('', new SQL(), function($row, $extra) use ($user_pic)
		{
			list($id, $name, $icon) = $row;
			$user_pic->set($id, $name, 0, $icon);
			return '<a class="who" href="user_info.php?id=' . $id . '&bck=1">' . card_avatar_of($user_pic, $id, $name, '') . '<span class="who-txt"><span class="who-name">' . $name . '</span></span></a>';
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