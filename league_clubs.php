<?php

require_once 'include/league.php';
require_once 'include/club.php';
require_once 'include/city.php';
require_once 'include/country.php';
require_once 'include/image.php';
require_once 'include/user_location.php';
require_once 'include/checkbox_filter.php';
require_once 'include/club_cards.php';
require_once 'include/league_criteria.php';

define('FLAG_FILTER_CLOSED', 0x0001);
define('FLAG_FILTER_NOT_CLOSED', 0x0002);

class Page extends LeaguePageBase
{
	// Making a club that joins the league, beside its menu "≡". See PageBase::create_button(). A club
	// made here joins the league only where whoever makes it may add clubs to it; elsewhere it is
	// just a club.
	protected function create_action()
	{
		if ($this->is_manager || LeagueCriteria::load($this->id)->self_join)
		{
			return PageBase::create_button('club', NULL, array('league_id' => $this->id));
		}
		return PageBase::create_button('club');
	}

	private $filter;
	
	protected function prepare()
	{
		parent::prepare();
		
		// Closed clubs as a filter of three states, as clubs.php has it: all of them, only the
		// closed ones, or none of them - the last is where the list starts. The old address with
		// "flags" in it (1 - the active ones, 2 - the closed ones) still says the same.
		$this->filter = FLAG_FILTER_NOT_CLOSED;
		if (isset($_REQUEST['filter']))
		{
			$this->filter = (int)$_REQUEST['filter'];
		}
		else if (isset($_REQUEST['flags']))
		{
			$flags = (int)$_REQUEST['flags'];
			if (($flags & 3) == 3)
			{
				$this->filter = 0;
			}
			else if ($flags & 2)
			{
				$this->filter = FLAG_FILTER_CLOSED;
			}
		}
	}
	
	protected function show_body()
	{
		global $_profile, $_lang;
		
		$condition = new SQL();
		if ($this->filter & FLAG_FILTER_CLOSED)
		{
			$condition->add(' AND (c.flags & ' . CLUB_FLAG_CLOSED . ') <> 0');
		}
		if ($this->filter & FLAG_FILTER_NOT_CLOSED)
		{
			$condition->add(' AND (c.flags & ' . CLUB_FLAG_CLOSED . ') = 0');
		}
		
		$managed_clubs_not_in_league_count = 0;
		if ($_profile != NULL)
		{
			foreach ($_profile->clubs as $club)
			{
				if (($club->flags & USER_PERM_MANAGER) != 0 && ($club->club_flags & CLUB_FLAG_CLOSED) == 0)
				{
					++$managed_clubs_not_in_league_count;
				}
			}
		}
		
		$rows = array();
		$query = new DbQuery(
			'SELECT c.id, nc.name, c.flags, c.icon, ni.name, i.id, (SELECT count(*) FROM games g WHERE g.club_id = c.id) as games FROM league_clubs l' .
				' JOIN clubs c ON l.club_id = c.id' .
				' JOIN names nc ON nc.id = c.name_id AND (nc.langs & '.$_lang.') <> 0' .
				' JOIN cities i ON c.city_id = i.id' .
				' JOIN names ni ON ni.id = i.name_id AND (ni.langs & '.$_lang.') <> 0' .
				' WHERE l.league_id = ?',
			$this->id, $condition);
		$query->add(' ORDER BY games DESC, nc.name');
		while ($row = $query->next())
		{
			$rows[] = $row;
			if (is_permitted(PERMISSION_CLUB_MANAGER, $row[0]))
			{
				--$managed_clubs_not_in_league_count;
			}
		}
		$criteria = LeagueCriteria::load($this->id);
		$can_add = ($this->is_manager || ($criteria->self_join && $managed_clubs_not_in_league_count > 0)) && ($this->filter & FLAG_FILTER_CLOSED) == 0;

		echo '<div class="toolbar"><div class="tb-line tb-start">';
		show_checkbox_filter(array(get_label('closed~plural')), $this->filter, 'filterClosed');
		if ($can_add)
		{
			echo '<a class="btn tb-create" href="#" onclick="mr.addLeagueClub(' . $this->id . '); return false;">' . PageBase::icon('plus') . '<span>' . get_label('Add [0]', get_label('club')) . '</span></a>';
		}
		echo '</div></div>';

		// The tiles of clubs.php (include/club_cards.php). A club is taken out of the league by the
		// managers of the league and by its own - the place the emails about a club joining the league
		// send them to. Its managers see which clubs do not meet the conditions of the league.
		$failing = $this->is_manager ? $criteria->failing_members($this->id) : array();
		$clubs = array();
		foreach ($rows as $row)
		{
			list ($id, $name, $flags, $icon, $city_name, $city_id, $games) = $row;
			$club = new stdClass();
			$club->id = $id;
			$club->name = $name;
			$club->flags = $flags;
			$club->icon = $icon;
			$club->city = $city_name;
			$club->city_id = $city_id;
			$club->games = $games;
			$club->buttons = '';
			if ($this->is_manager || is_permitted(PERMISSION_CLUB_MANAGER, $id))
			{
				$club->buttons = '<button class="icon" onclick="mr.removeLeagueClub(' . $this->id . ', ' . $id . ')" title="' . get_label('Remove [0] from [1]', $name, $this->name) . '">' . PageBase::icon('trash') . '</button>';
			}
			if (isset($failing[(int)$id]))
			{
				$club->extra = $criteria->chip($id);
			}
			$clubs[] = $club;
		}
		club_tiles_show($clubs, get_label('No clubs found.'));
	}
	
	protected function js()
	{
		parent::js();
?>
		function filterClosed()
		{
			goTo({ filter: checkboxFilterFlags(), flags: undefined, page: undefined });
		}
<?php	
	}
}

$page = new Page();
$page->run(get_label('League clubs'));

?>