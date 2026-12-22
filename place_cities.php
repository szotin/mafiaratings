<?php

require_once 'include/place.php';
require_once 'include/pages.php';

define('PAGE_SIZE', DEFAULT_ROW_COUNT * DEFAULT_COLUMN_COUNT);

// The cities where the game is played, in the tiles of the list of clubs, the most players first: of
// a region or of a country on its page, of the whole site otherwise. A city where nobody plays and no
// club is open is left out (place_live_city_condition()).
class Page extends PlacePageBase
{
	protected function show_body()
	{
		global $_lang, $_profile, $_page;

		$condition = new SQL(' WHERE TRUE');
		$condition->add(place_live_city_condition());
		$search = card_search_condition($condition, 'i.name_id');

		// On the page of a place the filter is fixed on it and not drawn (see include/place.php).
		$ccc_filter = new CCCFilter('ccc', CCCF_CLUB . CCCF_ALL);
		echo '<div class="toolbar">' . card_search_field($search, get_label('City name'));
		echo '<div class="tb-field">';
		$ccc_filter->show(get_label('Filter [0] by club/city/country.', get_label('cities')));
		echo '</div></div>';

		$ccc_id = $ccc_filter->get_id();
		switch ($ccc_filter->get_type())
		{
		case CCCF_CLUB:
			if ($ccc_id > 0)
			{
				$condition->add(' AND i.id IN (SELECT city_id FROM clubs WHERE id = ?)', $ccc_id);
			}
			else if ($ccc_id == 0 && $_profile != NULL)
			{
				$condition->add(' AND i.id IN (SELECT c.city_id FROM clubs c JOIN club_regs r ON r.club_id = c.id WHERE r.user_id = ?)', $_profile->user_id);
			}
			break;
		case CCCF_CITY:
			if ($ccc_id > 0)
			{
				$condition->add(' AND i.id IN (SELECT id FROM cities WHERE id = ? OR area_id = ?)', $ccc_id, $ccc_id);
			}
			break;
		case CCCF_COUNTRY:
			if ($ccc_id > 0)
			{
				$condition->add(' AND i.country_id = ?', $ccc_id);
			}
			break;
		}

		list ($count) = Db::record(get_label('city'), 'SELECT count(*) FROM cities i', $condition);
		show_pages_navigation(PAGE_SIZE, $count);

		$query = new DbQuery(
			'SELECT i.id, ni.name, a.id, na.name, o.id, no.name,' .
			' (SELECT count(*) FROM users u WHERE u.city_id = i.id AND u.games > 0) as players,' .
			' (SELECT count(*) FROM clubs c WHERE c.city_id = i.id AND (c.flags & ' . CLUB_FLAG_CLOSED . ') = 0) as clubs FROM cities i' .
			' JOIN names ni ON ni.id = i.name_id AND (ni.langs & '.$_lang.') <> 0' .
			' JOIN countries o ON o.id = i.country_id' .
			' JOIN names no ON no.id = o.name_id AND (no.langs & '.$_lang.') <> 0' .
			' LEFT OUTER JOIN cities a ON a.id = i.area_id AND a.id <> i.id' .
			' LEFT OUTER JOIN names na ON na.id = a.name_id AND (na.langs & '.$_lang.') <> 0',
			$condition);
		$query->add(' ORDER BY players DESC, clubs DESC, ni.name LIMIT ' . ($_page * PAGE_SIZE) . ',' . PAGE_SIZE);

		$shown = 0;
		while ($row = $query->next())
		{
			list ($city_id, $city_name, $region_id, $region_name, $country_id, $country_name, $players, $clubs) = $row;
			if ($shown++ == 0)
			{
				echo '<div class="tiles wide">';
			}
			echo '<div class="tile"><span class="logo is-empty t' . (($city_id % 6) + 1) . '" aria-hidden="true">' . card_initials($city_name) . '</span>';
			echo '<div class="who-txt"><a class="who-name" href="place_main.php?bck=1&city=' . $city_id . '">' . $city_name . '</a>';
			// Where the city is, as much as the page does not say already: its region but in the
			// region itself, its country but in the country itself.
			$where = array();
			if ($this->place != PLACE_REGION && $this->place != PLACE_CITY && !is_null($region_id))
			{
				$where[] = '<a href="place_main.php?bck=1&city=' . $region_id . '">' . $region_name . '</a>';
			}
			if ($this->place == PLACE_NONE)
			{
				$where[] = '<a href="place_main.php?bck=1&country=' . $country_id . '">' . $country_name . '</a>';
			}
			if (count($where) > 0)
			{
				echo '<span class="who-sub">' . PageBase::icon('pin') . '<span>' . implode(', ', $where) . '</span></span>';
			}
			if ($clubs > 0)
			{
				echo '<span class="tile-meta"><a href="clubs.php?bck=1&city=' . $city_id . '">' . get_label('Clubs') . ': ' . $clubs . '</a></span>';
			}
			echo '</div>';
			echo '<div class="tile-side"><a class="tile-num" href="ratings.php?bck=1&city=' . $city_id . '" title="' . get_label('Players') . '"><b>' . number_format($players) . '</b><span>' . get_label('Players') . '</span></a></div>';
			echo '</div>';
		}
		if ($shown > 0)
		{
			echo '</div>';
		}
		else
		{
			echo '<p class="empty">' . get_label('No cities found.') . '</p>';
		}
		show_pages_navigation(PAGE_SIZE, $count);
	}
}

$page = new Page();
$page->run(get_label('Cities'));

?>
