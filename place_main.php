<?php

require_once 'include/place.php';
require_once 'include/tournament.php';
require_once 'include/club_cards.php';

define('PLACE_NEXT_COUNT', 8);      // tournaments to come
define('PLACE_RECENT_COUNT', 6);    // finished tournaments
define('PLACE_CLUBS_COUNT', 6);     // clubs, the most games first
define('PLACE_PLAYERS_COUNT', 10);  // the top of the rating
define('PLACE_CITIES_COUNT', 10);   // the cities of a region or a country

// The main page of a city, a region or a country, made of the pieces of the main page of a league: the
// tournaments to come and the ones just played there, its clubs; the best players and its cities beside
// them.
class Page extends PlacePageBase
{
	private $tournament_pic;

	protected function prepare()
	{
		parent::prepare();
		if ($this->place == PLACE_NONE)
		{
			throw new FatalExc(get_label('Unknown [0]', get_label('city')));
		}
	}

	// The tournaments played there: $future - the ones to come and on now, the earliest first;
	// otherwise the finished ones, the latest first.
	private function select_tournaments($future, $limit)
	{
		global $_lang;

		$query = new DbQuery(
			'SELECT t.id, nt.name, t.flags, t.icon, t.start_time, t.duration, t.num_players, (SELECT MAX(st.stars) FROM series_tournaments st WHERE st.tournament_id = t.id), nct.name, ct.id, ct.timezone, a.address, na.name, c.id, nc.name, c.flags, c.icon,' .
			' (SELECT nu.name FROM tournament_places p JOIN users u ON u.id = p.user_id JOIN names nu ON nu.id = u.name_id AND (nu.langs & '.$_lang.') <> 0' .
				' WHERE p.tournament_id = t.id AND p.place = 1 LIMIT 1)' .
			' FROM tournaments t' .
			' JOIN names nt ON nt.id = t.name_id AND (nt.langs & '.$_lang.') <> 0' .
			' JOIN addresses a ON t.address_id = a.id' .
			' JOIN names na ON na.id = a.name_id AND (na.langs & '.$_lang.') <> 0' .
			' JOIN cities ct ON a.city_id = ct.id' .
			' JOIN names nct ON nct.id = ct.name_id AND (nct.langs & '.$_lang.') <> 0' .
			' JOIN clubs c ON c.id = t.club_id' .
			' JOIN names nc ON nc.id = c.name_id AND (nc.langs & '.$_lang.') <> 0' .
			' WHERE (t.flags & ' . TOURNAMENT_FLAG_CANCELED . ') = 0',
			$this->place_condition('a.city_id'));
		if ($future)
		{
			$query->add(' AND t.start_time + t.duration > UNIX_TIMESTAMP() AND (t.flags & ' . TOURNAMENT_FLAG_FINISHED . ') = 0 ORDER BY t.start_time, t.id');
		}
		else
		{
			$query->add(' AND (t.start_time + t.duration <= UNIX_TIMESTAMP() OR (t.flags & ' . TOURNAMENT_FLAG_FINISHED . ') <> 0) ORDER BY t.start_time DESC, t.id DESC');
		}
		$query->add(' LIMIT ' . $limit);

		$list = array();
		while ($row = $query->next())
		{
			$t = new stdClass();
			list ($t->id, $t->name, $t->flags, $t->icon, $t->start_time, $t->duration, $t->num_players, $t->stars, $t->city, $t->city_id, $t->timezone, $addr, $addr_name, $t->club_id, $t->club_name, $t->club_flags, $t->club_icon, $t->winner) = $row;
			if ($t->name == $addr_name)
			{
				$t->name = $addr;
			}
			$list[] = $t;
		}
		return $list;
	}

	// The tournaments to come, as "Next up" of the main page of a league.
	private function show_next()
	{
		$list = $this->select_tournaments(true, PLACE_NEXT_COUNT);
		if (count($list) == 0)
		{
			return;
		}
		$now = time();
		echo '<section aria-labelledby="h-next"><div class="sec-hd"><h2 id="h-next">' . get_label('Next up') . '</h2>';
		echo '<a class="more" href="' . $this->place_url('tournaments.php?bck=1&future=1') . '">' . get_label('All upcoming tournaments') . '</a></div>';
		echo '<div class="rail-box"><ul class="elist">';
		foreach ($list as $t)
		{
			echo '<li>' . card_dstamp($t->start_time, $t->timezone) . '<div class="t"><a href="tournament.php?bck=1&id=' . $t->id . '">' . $t->name . '</a>';
			if ($t->start_time <= $now)
			{
				echo ' <span class="chip live">' . get_label('playing now') . '</span>';
			}
			echo '<div class="meta"><span>' . PageBase::icon('cal') . format_date_period($t->start_time, $t->duration, $t->timezone) . '</span>';
			echo '<span>' . PageBase::icon('pin') . $t->city . '</span><span>' . PageBase::icon('users') . $t->club_name . '</span></div></div>';
			echo '<div class="end">';
			if ($t->stars > 0)
			{
				echo '<span class="stars">' . tournament_stars_str($t->stars, false) . '</span>';
			}
			echo '</div></li>';
		}
		echo '</ul></div></section>';
	}

	// The tournaments just played, as the recent tournaments of the main page of a league.
	private function show_recent()
	{
		$list = $this->select_tournaments(false, PLACE_RECENT_COUNT);
		if (count($list) == 0)
		{
			return;
		}
		echo '<section aria-labelledby="h-recent"><div class="sec-hd"><h2 id="h-recent">' . get_label('Recent tournaments') . '</h2>';
		echo '<a class="more" href="' . $this->place_url('tournaments.php?bck=1') . '">' . get_label('All tournaments') . '</a></div>';
		echo '<div class="posters">';
		foreach ($list as $t)
		{
			$this->tournament_pic->set($t->id, $t->name, $t->flags, $t->icon);
			$this->club_pic->set($t->club_id, $t->club_name, $t->club_flags, $t->club_icon);
			echo '<article class="pcard"><div class="pc-cover">' . card_cover($this->tournament_pic, $this->club_pic, $t->name);
			echo '<span class="pc-date">' . card_short_period($t->start_time, $t->duration, $t->timezone) . '</span>';
			if ($t->stars > 0)
			{
				echo '<span class="pc-stars"><span class="stars">' . tournament_stars_str($t->stars, false) . '</span></span>';
			}
			echo '</div><div class="pc-body"><h3><a href="tournament.php?bck=1&id=' . $t->id . '">' . $t->name . '</a></h3>';
			echo '<div class="pc-meta">' . card_city($t->city, $t->city_id) . '<span>' . PageBase::icon('users') . $t->club_name . '</span></div>';
			echo '<div class="pc-foot">';
			if (!is_null($t->winner))
			{
				echo '<span class="pc-win" title="' . get_label('Winner') . ': ' . $t->winner . '">' . PageBase::icon('trophy') . '<b>' . $t->winner . '</b></span>';
			}
			else if ($t->num_players > 0)
			{
				echo '<span class="dim" title="' . get_label('Players') . '">' . PageBase::icon('users') . '<b>' . $t->num_players . '</b></span>';
			}
			echo '</div></div></article>';
		}
		echo '</div></section>';
	}

	// The clubs of the place that are open, the most games first, in the tiles of the list of clubs.
	private function show_clubs()
	{
		global $_lang;

		$query = new DbQuery(
			'SELECT c.id, nc.name, c.flags, c.icon, ni.name, i.id, (SELECT count(*) FROM games g WHERE g.club_id = c.id) as games FROM clubs c' .
			' JOIN names nc ON nc.id = c.name_id AND (nc.langs & '.$_lang.') <> 0' .
			' JOIN cities i ON i.id = c.city_id' .
			' JOIN names ni ON ni.id = i.name_id AND (ni.langs & '.$_lang.') <> 0' .
			' WHERE (c.flags & ' . CLUB_FLAG_CLOSED . ') = 0',
			$this->place_condition('c.city_id'));
		$query->add(' ORDER BY games DESC, nc.name LIMIT ' . PLACE_CLUBS_COUNT);
		$clubs = array();
		while ($row = $query->next())
		{
			$club = new stdClass();
			list ($club->id, $club->name, $club->flags, $club->icon, $club->city, $club->city_id, $club->games) = $row;
			$clubs[] = $club;
		}
		if (count($clubs) == 0)
		{
			return;
		}
		echo '<section aria-labelledby="h-clubs"><div class="sec-hd"><h2 id="h-clubs">' . get_label('Clubs') . '</h2>';
		echo '<a class="more" href="' . $this->place_url('clubs.php?bck=1') . '">' . get_label('All clubs') . '</a></div>';
		club_tiles_show($clubs, '');
		echo '</section>';
	}

	// The top of the rating of the players of the place, as the best players of the main page of the site.
	private function show_players()
	{
		global $_lang;

		$query = new DbQuery(
			'SELECT u.id, nu.name, u.icon, u.rating, nc.name FROM users u' .
			' JOIN names nu ON nu.id = u.name_id AND (nu.langs & '.$_lang.') <> 0' .
			' LEFT OUTER JOIN clubs c ON c.id = u.club_id' .
			' LEFT OUTER JOIN names nc ON nc.id = c.name_id AND (nc.langs & '.$_lang.') <> 0' .
			' WHERE u.games > 0',
			$this->place_condition('u.city_id'));
		$query->add(' ORDER BY u.rating DESC, u.games_won DESC, u.games DESC, u.id LIMIT ' . PLACE_PLAYERS_COUNT);
		$row = $query->next();
		if (!$row)
		{
			return;
		}
		echo '<section class="rail-box" aria-labelledby="h-players"><div class="sec-hd"><h2 id="h-players">' . get_label('Best players') . '</h2>';
		echo '<a class="more" href="' . $this->place_url('ratings.php?bck=1') . '">' . get_label('Full rating') . '</a></div><ol class="rank-list">';
		$number = 0;
		do
		{
			list ($user_id, $user_name, $user_icon, $rating, $club_name) = $row;
			echo '<li><span class="n">' . (++$number) . '</span><a class="who" href="user_info.php?bck=1&id=' . $user_id . '">' . card_avatar($this->user_pic, $user_id, $user_name, $user_icon);
			echo '<span class="who-txt"><span class="who-name">' . $user_name . '</span><span class="who-sub">' . $club_name . '</span></span></a>';
			echo '<span class="v">' . format_rating($rating + USER_INITIAL_RATING) . '</span></li>';
		} while ($row = $query->next());
		echo '</ol></section>';
	}

	// The cities of a region or a country, the most players first.
	private function show_cities()
	{
		global $_lang;

		if ($this->place == PLACE_CITY)
		{
			return;
		}
		$query = new DbQuery(
			'SELECT i.id, ni.name, (SELECT count(*) FROM users u WHERE u.city_id = i.id AND u.games > 0) as players, (SELECT count(*) FROM clubs c WHERE c.city_id = i.id AND (c.flags & ' . CLUB_FLAG_CLOSED . ') = 0) as clubs FROM cities i' .
			' JOIN names ni ON ni.id = i.name_id AND (ni.langs & '.$_lang.') <> 0' .
			' WHERE (i.flags & ' . CITY_FLAG_NOT_CONFIRMED . ') = 0',
			$this->place_condition('i.id'));
		$query->add(' HAVING players > 0 OR clubs > 0 ORDER BY players DESC, clubs DESC, ni.name LIMIT ' . PLACE_CITIES_COUNT);
		$row = $query->next();
		if (!$row)
		{
			return;
		}
		echo '<section class="rail-box" aria-labelledby="h-cities"><div class="sec-hd"><h2 id="h-cities">' . get_label('Cities') . '</h2>';
		echo '<a class="more" href="' . $this->place_url('place_cities.php?bck=1') . '">' . get_label('All cities') . '</a></div><ol class="rank-list">';
		$number = 0;
		do
		{
			list ($city_id, $city_name, $players, $clubs) = $row;
			echo '<li><span class="n">' . (++$number) . '</span><a class="who" href="place_main.php?bck=1&city=' . $city_id . '">';
			echo '<span class="av sm t' . (($city_id % 6) + 1) . '" aria-hidden="true">' . card_initials($city_name, false) . '</span>';
			echo '<span class="who-txt"><span class="who-name">' . $city_name . '</span>' . ($clubs > 0 ? '<span class="who-sub">' . get_label('Clubs') . ': ' . $clubs . '</span>' : '') . '</span></a>';
			echo '<span class="v" title="' . get_label('Players') . '">' . number_format($players) . '</span></li>';
		} while ($row = $query->next());
		echo '</ol></section>';
	}

	protected function show_body()
	{
		$this->tournament_pic = new Picture(TOURNAMENT_PICTURE);

		echo '<div class="cols wide-rail league-home"><div class="stack">';
		$this->show_next();
		$this->show_recent();
		$this->show_clubs();
		echo '</div><aside class="rail">';
		$this->show_players();
		$this->show_cities();
		echo '</aside></div>';
	}
}

$page = new Page();
$page->run(get_label('Main Page'));

?>
