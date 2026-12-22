<?php

require_once 'include/general_page_base.php';
require_once 'include/place.php';
require_once 'include/country.php';
require_once 'include/cards.php';

// The countries where the game is played, in the tiles of the list of clubs, the most players first:
// the way to the pages of the countries (place_main.php?country=). A country is here when it has a
// city of the lists of cities (place_live_city_condition()). countries.php is where an administrator
// manages them.
class Page extends GeneralPageBase
{
	protected function show_body()
	{
		global $_lang;

		$condition = new SQL(' WHERE (o.flags & ' . COUNTRY_FLAG_NOT_CONFIRMED . ') = 0');
		$search = card_search_condition($condition, 'o.name_id');
		echo '<div class="toolbar">' . card_search_field($search, get_label('Country name')) . '</div>';

		$query = new DbQuery(
			'SELECT o.id, no.name, o.code,' .
			' (SELECT count(*) FROM users u JOIN cities ui ON ui.id = u.city_id WHERE ui.country_id = o.id AND u.games > 0) as players,' .
			' (SELECT count(*) FROM clubs c JOIN cities ci ON ci.id = c.city_id WHERE ci.country_id = o.id AND (c.flags & ' . CLUB_FLAG_CLOSED . ') = 0) as clubs,' .
			' (SELECT count(*) FROM cities i WHERE i.country_id = o.id' . place_live_city_condition() . ') as cities' .
			' FROM countries o' .
			' JOIN names no ON no.id = o.name_id AND (no.langs & '.$_lang.') <> 0',
			$condition);
		$query->add(' HAVING cities > 0 ORDER BY players DESC, clubs DESC, no.name');

		$shown = 0;
		while ($row = $query->next())
		{
			list ($country_id, $country_name, $code, $players, $clubs, $cities) = $row;
			if ($shown++ == 0)
			{
				echo '<div class="tiles wide">';
			}
			$flag = country_flag_url($code);
			echo '<div class="tile">';
			if ($flag != '')
			{
				echo '<img class="logo place-flag" src="' . $flag . '" alt="" loading="lazy" decoding="async">';
			}
			else
			{
				echo '<span class="logo is-empty t' . (($country_id % 6) + 1) . '" aria-hidden="true">' . card_initials($country_name) . '</span>';
			}
			echo '<div class="who-txt"><a class="who-name" href="place_main.php?bck=1&country=' . $country_id . '">' . $country_name . '</a>';
			echo '<span class="tile-meta"><a href="place_cities.php?bck=1&country=' . $country_id . '">' . get_label('Cities') . ': ' . $cities . '</a>';
			if ($clubs > 0)
			{
				echo '<a href="clubs.php?bck=1&country=' . $country_id . '">' . get_label('Clubs') . ': ' . $clubs . '</a>';
			}
			echo '</span></div>';
			echo '<div class="tile-side"><a class="tile-num" href="ratings.php?bck=1&country=' . $country_id . '" title="' . get_label('Players') . '"><b>' . number_format($players) . '</b><span>' . get_label('Players') . '</span></a></div>';
			echo '</div>';
		}
		if ($shown > 0)
		{
			echo '</div>';
		}
		else
		{
			echo '<p class="empty">' . get_label('No countries found.') . '</p>';
		}
	}
}

$page = new Page();
$page->run(get_label('Countries'));

?>
