<?php

require_once __DIR__ . '/db.php';

// The conditions a club has to meet to join a league by itself - leagues.club_criteria, a json
// object. Every field is optional; a missing one asks for nothing:
//   self_join    - false: only the managers of the league add clubs to it; true (the default):
//                  a manager of a club adds it, if it meets the rest;
//   countries    - ids of countries, and
//   cities       - ids of cities: the club is in one of the countries or in one of the cities.
//                  A city takes in the towns of its area (cities.area_id), the way the site groups
//                  the towns around a big city;
//   period       - months the activity below is counted over, 12 when not set;
//   games        - games the club played in the period;
//   events       - its game days in the period - events that are not rounds of a tournament;
//   tournaments  - its tournaments that started in the period;
//   players      - players who played at least player_games games (1 when not set) in the club
//                  in the period - how many people really play there;
//   age          - months since the first game of the club on the site;
//   langs        - true: the club uses at least one language of the league.
//
// The managers of a league are not held by them: they add any club, and the clubs of the league
// that do not meet them are only marked. A club is checked when it joins, never afterwards.
class LeagueCriteria
{
	public $self_join = true;
	public $countries = array();
	public $cities = array();
	public $period = 12;
	public $games = 0;
	public $events = 0;
	public $tournaments = 0;
	public $players = 0;
	public $player_games = 1;
	public $age = 0;
	public $langs = false;

	private $league_langs;

	// $json - leagues.club_criteria, NULL or a string; $league_langs - leagues.langs.
	function __construct($json, $league_langs)
	{
		$this->league_langs = (int)$league_langs;
		if (!empty($json))
		{
			$this->set(json_decode($json, true));
		}
	}

	static function load($league_id)
	{
		list($json, $langs) = Db::record(get_label('league'), 'SELECT club_criteria, langs FROM leagues WHERE id = ?', $league_id);
		return new LeagueCriteria($json, $langs);
	}

	// Takes the fields from an array - the stored json or what the form sent - keeping only what
	// makes sense: ids and numbers as non-negative integers.
	function set($a)
	{
		if (!is_array($a))
		{
			return;
		}
		if (isset($a['self_join']))
		{
			$this->self_join = (bool)$a['self_join'];
		}
		foreach (array('countries', 'cities') as $field)
		{
			if (isset($a[$field]) && is_array($a[$field]))
			{
				$ids = array();
				foreach ($a[$field] as $id)
				{
					$id = (int)$id;
					if ($id > 0)
					{
						$ids[$id] = $id;
					}
				}
				$this->$field = array_values($ids);
			}
		}
		foreach (array('period', 'games', 'events', 'tournaments', 'players', 'player_games', 'age') as $field)
		{
			if (isset($a[$field]))
			{
				$this->$field = max(0, (int)$a[$field]);
			}
		}
		if ($this->period <= 0)
		{
			$this->period = 12;
		}
		if ($this->player_games <= 0)
		{
			$this->player_games = 1;
		}
		if (isset($a['langs']))
		{
			$this->langs = (bool)$a['langs'];
		}
	}

	// What is stored: only what asks for something, NULL when nothing does.
	function to_json()
	{
		$a = array();
		if (!$this->self_join)
		{
			$a['self_join'] = false;
		}
		if (count($this->countries) > 0)
		{
			$a['countries'] = $this->countries;
		}
		if (count($this->cities) > 0)
		{
			$a['cities'] = $this->cities;
		}
		if ($this->games > 0 || $this->events > 0 || $this->tournaments > 0 || $this->players > 0)
		{
			$a['period'] = $this->period;
		}
		foreach (array('games', 'events', 'tournaments', 'players', 'age') as $field)
		{
			if ($this->$field > 0)
			{
				$a[$field] = $this->$field;
			}
		}
		if ($this->players > 0 && $this->player_games > 1)
		{
			$a['player_games'] = $this->player_games;
		}
		if ($this->langs)
		{
			$a['langs'] = true;
		}
		return count($a) > 0 ? json_encode($a) : NULL;
	}

	// The conditions as SQL on a club - "$alias" is the alias of the table clubs - each with the words
	// that say it: array(array(sql, words), ...). Only integers go into the SQL.
	function conditions($alias = 'c')
	{
		$result = array();
		if (count($this->countries) > 0 || count($this->cities) > 0)
		{
			$or = array();
			if (count($this->countries) > 0)
			{
				$or[] = 'ci.country_id IN (' . implode(',', $this->countries) . ')';
			}
			if (count($this->cities) > 0)
			{
				$ids = implode(',', $this->cities);
				$or[] = 'ci.id IN (' . $ids . ')';
				$or[] = 'ci.area_id IN (' . $ids . ')';
			}
			$result[] = array(
				$alias . '.city_id IN (SELECT ci.id FROM cities ci WHERE ' . implode(' OR ', $or) . ')',
				get_label('It is in [0].', $this->places_str()));
		}

		$since = strtotime('-' . $this->period . ' months');
		$now = time();
		$games = 'SELECT g.club_id FROM games g WHERE g.result > 0 AND (g.flags & ' . GAME_FLAG_CANCELED . ') = 0 AND g.start_time >= ' . $since;
		if ($this->games > 0)
		{
			$result[] = array(
				$alias . '.id IN (' . $games . ' GROUP BY g.club_id HAVING COUNT(*) >= ' . $this->games . ')',
				get_label('At least [0] games in the last [1] months.', $this->games, $this->period));
		}
		if ($this->events > 0)
		{
			$result[] = array(
				$alias . '.id IN (SELECT e.club_id FROM events e WHERE e.tournament_id IS NULL AND (e.flags & ' . EVENT_FLAG_CANCELED . ') = 0 AND e.start_time >= ' . $since . ' AND e.start_time <= ' . $now . ' GROUP BY e.club_id HAVING COUNT(*) >= ' . $this->events . ')',
				get_label('At least [0] game days in the last [1] months.', $this->events, $this->period));
		}
		if ($this->tournaments > 0)
		{
			$result[] = array(
				$alias . '.id IN (SELECT t.club_id FROM tournaments t WHERE (t.flags & ' . TOURNAMENT_FLAG_CANCELED . ') = 0 AND t.start_time >= ' . $since . ' AND t.start_time <= ' . $now . ' GROUP BY t.club_id HAVING COUNT(*) >= ' . $this->tournaments . ')',
				get_label('At least [0] tournaments in the last [1] months.', $this->tournaments, $this->period));
		}
		if ($this->players > 0)
		{
			$result[] = array(
				$alias . '.id IN (SELECT x.club_id FROM (SELECT g.club_id, p.user_id FROM players p JOIN games g ON g.id = p.game_id WHERE p.user_id IS NOT NULL AND g.result > 0 AND (g.flags & ' . GAME_FLAG_CANCELED . ') = 0 AND g.start_time >= ' . $since . ' GROUP BY g.club_id, p.user_id HAVING COUNT(*) >= ' . $this->player_games . ') x GROUP BY x.club_id HAVING COUNT(*) >= ' . $this->players . ')',
				$this->player_games > 1 ?
					get_label('At least [0] players with [1] or more games each in the last [2] months.', $this->players, $this->player_games, $this->period) :
					get_label('At least [0] players in the last [1] months.', $this->players, $this->period));
		}
		if ($this->age > 0)
		{
			$result[] = array(
				$alias . '.id IN (SELECT g.club_id FROM games g WHERE g.result > 0 AND (g.flags & ' . GAME_FLAG_CANCELED . ') = 0 GROUP BY g.club_id HAVING MIN(g.start_time) <= ' . strtotime('-' . $this->age . ' months') . ')',
				get_label('Its first game on the site was at least [0] months ago.', $this->age));
		}
		if ($this->langs && $this->league_langs != 0)
		{
			$result[] = array(
				'(' . $alias . '.langs & ' . $this->league_langs . ') <> 0',
				get_label('It uses at least one of the languages of the league.'));
		}
		return $result;
	}

	// All the conditions together, for the WHERE of a list of clubs.
	function sql($alias = 'c')
	{
		$sql = '';
		foreach ($this->conditions($alias) as $c)
		{
			$sql .= ' AND ' . $c[0];
		}
		return $sql == '' ? 'TRUE' : '(TRUE' . $sql . ')';
	}

	// The words of the conditions the club does not meet; an empty array when it meets them all.
	function failures($club_id)
	{
		$conditions = $this->conditions('c');
		if (count($conditions) == 0)
		{
			return array();
		}
		$select = '';
		foreach ($conditions as $c)
		{
			$select .= ($select == '' ? '' : ', ') . '(' . $c[0] . ')';
		}
		$row = Db::record(get_label('club'), 'SELECT ' . $select . ' FROM clubs c WHERE c.id = ?', $club_id);
		$failures = array();
		foreach ($conditions as $i => $c)
		{
			if (!$row[$i])
			{
				$failures[] = $c[1];
			}
		}
		return $failures;
	}

	// The ids of the clubs of the league that do not meet the conditions, as keys.
	function failing_members($league_id)
	{
		$ids = array();
		if (count($this->conditions('c')) > 0)
		{
			$query = new DbQuery('SELECT c.id FROM league_clubs l JOIN clubs c ON c.id = l.club_id WHERE l.league_id = ? AND NOT ' . $this->sql('c'), $league_id);
			while ($row = $query->next())
			{
				$ids[(int)$row[0]] = true;
			}
		}
		return $ids;
	}

	// The chip on the tile of a club of the league that does not meet the conditions, for the
	// managers of the league; what it does not meet is in its title.
	function chip($club_id)
	{
		$title = htmlspecialchars(implode(' ', $this->failures($club_id)), ENT_QUOTES, 'UTF-8');
		return '<span class="tile-meta"><span class="chip pending" title="' . $title . '">' . get_label('Does not meet the conditions') . '</span></span>';
	}

	// The countries and the cities, by name, in the language of the page.
	function places_str()
	{
		global $_lang;

		$names = array();
		if (count($this->countries) > 0)
		{
			$query = new DbQuery('SELECT n.name FROM countries o JOIN names n ON n.id = o.name_id AND (n.langs & '.$_lang.') <> 0 WHERE o.id IN (' . implode(',', $this->countries) . ') ORDER BY n.name');
			while ($row = $query->next())
			{
				$names[] = $row[0];
			}
		}
		if (count($this->cities) > 0)
		{
			$query = new DbQuery('SELECT n.name FROM cities i JOIN names n ON n.id = i.name_id AND (n.langs & '.$_lang.') <> 0 WHERE i.id IN (' . implode(',', $this->cities) . ') ORDER BY n.name');
			while ($row = $query->next())
			{
				$names[] = $row[0];
			}
		}
		return implode(', ', $names);
	}
}

?>
