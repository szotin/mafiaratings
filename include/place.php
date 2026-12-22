<?php

require_once __DIR__ . '/general_page_base.php';
require_once __DIR__ . '/country.php';
require_once __DIR__ . '/cards.php';

define('PLACE_NONE', 0);
define('PLACE_CITY', 1);    // a city, alone or as a part of a region
define('PLACE_REGION', 2);  // a city other cities are a part of: the whole region
define('PLACE_COUNTRY', 3);

// The pages of a city, a region and a country. They are not pages of their own but the lists of the
// whole site - the ratings, the clubs, the tournaments, the games, the stats - which have always been
// able to show one place: given ?city=<id> or ?country=<id>, the page draws the band of the place with
// its tabs instead of its title, and its filter of club/city/country is fixed on the place
// (CCCFilter::$fixed) rather than shown. Without either the page is the list of the whole site it was.
//
// The cities the lists of cities show: confirmed ones where somebody has played or a club is open.
// The others are only names typed once in a form. The query must have the city as i.
function place_live_city_condition()
{
	return
		' AND (i.flags & ' . CITY_FLAG_NOT_CONFIRMED . ') = 0' .
		' AND (EXISTS (SELECT 1 FROM users _u WHERE _u.city_id = i.id AND _u.games > 0)' .
		' OR EXISTS (SELECT 1 FROM clubs _c WHERE _c.city_id = i.id AND (_c.flags & ' . CLUB_FLAG_CLOSED . ') = 0))';
}

// A region is a city other cities are a part of (cities.area_id): Vancouver with Burnaby, Surrey and
// the rest. The filter of a city has always taken the city with the cities of its region, so the page
// of such a city is the page of the region, and it lists its cities.
class PlacePageBase extends GeneralPageBase
{
	protected $place = PLACE_NONE;
	protected $place_id;
	protected $place_name;
	protected $place_param;    // 'city=5' - what every link between the pages of the place carries
	protected $country_id;
	protected $country_name;
	protected $country_code;
	protected $region_id;      // the region a city is a part of, NULL when it is not
	protected $region_name;
	protected $timezone;
	protected $cities_count;   // the cities other cities point to as their region: a region when > 0

	protected function prepare()
	{
		global $_lang;

		parent::prepare();

		if (isset($_REQUEST['city']))
		{
			$this->place_id = (int)$_REQUEST['city'];
			list ($this->place_name, $this->timezone, $this->region_id, $this->region_name, $this->country_id, $this->country_name, $this->country_code) = Db::record(get_label('city'),
				'SELECT ni.name, i.timezone, a.id, na.name, o.id, no.name, o.code FROM cities i' .
				' JOIN countries o ON o.id = i.country_id' .
				' JOIN names ni ON ni.id = i.name_id AND (ni.langs & '.$_lang.') <> 0' .
				' JOIN names no ON no.id = o.name_id AND (no.langs & '.$_lang.') <> 0' .
				' LEFT OUTER JOIN cities a ON a.id = i.area_id AND a.id <> i.id' .
				' LEFT OUTER JOIN names na ON na.id = a.name_id AND (na.langs & '.$_lang.') <> 0' .
				' WHERE i.id = ?', $this->place_id);
			list ($this->cities_count) = Db::record(get_label('city'), 'SELECT count(*) FROM cities WHERE area_id = ? AND id <> ?', $this->place_id, $this->place_id);
			$this->place = ($this->cities_count > 0) ? PLACE_REGION : PLACE_CITY;
			$this->place_param = 'city=' . $this->place_id;
			$_REQUEST['ccc'] = CCCF_CITY . $this->place_id;
		}
		else if (isset($_REQUEST['country']))
		{
			$this->place_id = (int)$_REQUEST['country'];
			list ($this->place_name, $this->country_code) = Db::record(get_label('country'),
				'SELECT no.name, o.code FROM countries o' .
				' JOIN names no ON no.id = o.name_id AND (no.langs & '.$_lang.') <> 0' .
				' WHERE o.id = ?', $this->place_id);
			$this->country_id = $this->place_id;
			$this->country_name = $this->place_name;
			$this->place = PLACE_COUNTRY;
			$this->place_param = 'country=' . $this->place_id;
			$_REQUEST['ccc'] = CCCF_COUNTRY . $this->place_id;
		}
		else
		{
			// The list of the whole site: a city or a country chosen in its filter leads to this list
			// on the page of the place.
			CCCFilter::$place_page = basename($_SERVER['SCRIPT_NAME']);
			return;
		}
		CCCFilter::$fixed = true;
	}

	// " AND $column IN (the cities of the place)".
	protected function place_condition($column)
	{
		$condition = new SQL(' AND ' . $column . ' IN (');
		if ($this->place == PLACE_COUNTRY)
		{
			$condition->add('SELECT id FROM cities WHERE country_id = ?', $this->place_id);
		}
		else
		{
			$condition->add('SELECT id FROM cities WHERE id = ? OR area_id = ?', $this->place_id, $this->place_id);
		}
		$condition->add(')');
		return $condition;
	}

	// A page of the place, or of the whole site when this is not the page of a place. $page may have a
	// query of its own already.
	protected function place_url($page)
	{
		if ($this->place == PLACE_NONE)
		{
			return $page;
		}
		return $page . (strpos($page, '?') === false ? '?' : '&') . $this->place_param;
	}

	protected function show_title()
	{
		if ($this->place == PLACE_NONE)
		{
			parent::show_title();
			return;
		}

		// The first tab is called what the place is, as the one of a club is "Club".
		switch ($this->place)
		{
		case PLACE_COUNTRY:
			$kind = get_label('Country');
			break;
		case PLACE_REGION:
			$kind = get_label('Region');
			break;
		default:
			$kind = get_label('City');
			break;
		}

		$name = $this->place_name;
		$menu = array(new MenuItem($this->place_url('place_main.php'), $kind, get_label('[0] main page', $name)));
		$menu[] = new MenuItem($this->place_url('ratings.php'), get_label('Players'), get_label('Ratings of the players of [0]', $name));
		$menu[] = new MenuItem($this->place_url('clubs.php'), get_label('Clubs'), get_label('Clubs of [0]', $name));
		if ($this->place != PLACE_CITY)
		{
			$menu[] = new MenuItem($this->place_url('place_cities.php'), get_label('Cities'), get_label('Cities of [0]', $name));
		}
		$menu[] = new MenuItem($this->place_url('tournaments.php'), get_label('Tournaments'), get_label('[0] tournaments history', $name));
		$menu[] = new MenuItem($this->place_url('events.php'), get_label('Events'), get_label('[0] events history', $name));
		$menu[] = new MenuItem($this->place_url('games.php'), get_label('Games'), get_label('Games list of [0]', $name));
		$menu[] = new MenuItem('#stats', get_label('Stats'), NULL, array
		(
			new MenuItem($this->place_url('stats.php'), get_label('General~stats'), get_label('General statistics. How many games played, mafia winning percentage, how many players, etc.', PRODUCT_NAME)),
			new MenuItem($this->place_url('town_wins.php'), get_label('Town wins'), get_label('How often the town wins after a broken round 0, a miss, a self-shot, a sheriff shot the first night and more, against how often it wins at all.')),
			new MenuItem($this->place_url('by_numbers.php'), get_label('By numbers'), get_label('Statistics by table numbers. What is the most winning number, or what number is shot more often.')),
			new MenuItem($this->place_url('nominations.php'), get_label('Nomination winners'), get_label('Custom nomination winners. For example who had most warnings, or who was checked by sheriff most often.')),
			new MenuItem($this->place_url('referees.php'), get_label('Referees'), get_label('Referees statistics of [0]', $name)),
			new MenuItem($this->place_url('competition.php'), get_label('Competition chart'), get_label('Competition chart at the top of the rating.')),
		));
		$menu[] = new MenuItem('#resources', get_label('Resources'), NULL, array
		(
			new MenuItem($this->place_url('photo_albums.php'), get_label('Photos'), get_label('Photo albums')),
			new MenuItem($this->place_url('videos.php'), get_label('Videos'), get_label('Videos from various events.')),
		));

		// A city is found in its region, a region and a city of its own in its country.
		if ($this->place == PLACE_COUNTRY)
		{
			$h = new EntityHeader($name, NULL, NULL);
		}
		else if (!is_null($this->region_id))
		{
			$h = new EntityHeader($name, $this->region_name, 'place_main.php?bck=1&city=' . $this->region_id);
		}
		else
		{
			$h = new EntityHeader($name, $this->country_name, 'place_main.php?bck=1&country=' . $this->country_id);
		}
		$h->sub = $kind;

		// A country wears its flag; a city has no picture, so it wears its initials as anything with
		// no picture does.
		$flag = country_flag_url($this->country_code);
		if ($this->place == PLACE_COUNTRY && $flag != '')
		{
			$h->art = '<img class="art-pic place-flag" src="' . $flag . '" alt="">';
		}
		else
		{
			$h->art = '<span class="art-ini t' . (($this->place_id % 6) + 1) . '" aria-hidden="true">' . card_initials($name) . '</span>';
		}

		if ($this->place != PLACE_COUNTRY)
		{
			if (!is_null($this->region_id))
			{
				$h->fact('pin', '<a href="place_main.php?bck=1&city=' . $this->region_id . '">' . $this->region_name . '</a>');
			}
			$country = '<a href="place_main.php?bck=1&country=' . $this->country_id . '">' . $this->country_name . '</a>';
			if ($flag != '')
			{
				$country = '<img class="place-flag-sm" src="' . $flag . '" alt=""> ' . $country;
			}
			$h->fact('globe', $country);
		}
		if ($this->place != PLACE_CITY)
		{
			// As many as the tab of the cities lists.
			$condition = $this->place_condition('i.id');
			$condition->add(place_live_city_condition());
			list ($cities) = Db::record(get_label('city'), 'SELECT count(*) FROM cities i WHERE TRUE', $condition);
			$h->fact('pin', '<a href="' . $this->place_url('place_cities.php') . '">' . get_label('Cities') . ': ' . $cities . '</a>');
		}
		list ($clubs) = Db::record(get_label('club'), 'SELECT count(*) FROM clubs WHERE (flags & ' . CLUB_FLAG_CLOSED . ') = 0', $this->place_condition('city_id'));
		if ($clubs > 0)
		{
			$h->fact('users', '<a href="' . $this->place_url('clubs.php') . '">' . get_label('Clubs') . ': ' . $clubs . '</a>');
		}
		list ($players) = Db::record(get_label('player'), 'SELECT count(*) FROM users WHERE games > 0', $this->place_condition('city_id'));
		if ($players > 0)
		{
			$h->fact('user', '<a href="' . $this->place_url('ratings.php') . '">' . get_label('Players') . ': ' . number_format($players) . '</a>');
		}

		$this->show_entity_header($h, $menu);
	}
}

?>
