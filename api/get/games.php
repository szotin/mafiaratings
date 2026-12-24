<?php

require_once '../../include/api.php';
require_once '../../include/game.php';
require_once '../../include/datetime.php';

define('CURRENT_VERSION', 0);

define('FLAG_FILTER_VIDEO', 0x0001);
define('FLAG_FILTER_NO_VIDEO', 0x0002);
define('FLAG_FILTER_TOURNAMENT', 0x0004);
define('FLAG_FILTER_NO_TOURNAMENT', 0x0008);
define('FLAG_FILTER_RATING', 0x0010);
define('FLAG_FILTER_NO_RATING', 0x0020);
define('FLAG_FILTER_CANCELED', 0x0040);
define('FLAG_FILTER_NO_CANCELED', 0x0080);

define('FLAG_FILTER_DEFAULT', FLAG_FILTER_NO_CANCELED);

// Letters of game features (must_have, exclude) as flags. A letter that is not a feature is an error rather than
// nothing, so that a typo does not quietly return all the games.
function features_param($name)
{
	$letters = get_optional_param($name, '');
	if (!is_string($letters) || $letters === '')
	{
		return 0;
	}
	$flags = Game::leters_to_feature_flags($letters);
	if (strlen(Game::feature_flags_to_leters($flags)) != count(array_unique(str_split($letters))))
	{
		throw new Exc(get_label('Unknown game features "[0]".', $letters));
	}
	return $flags;
}

class ApiPage extends GetApiPageBase
{
	protected function prepare_response()
	{
		global $_profile;
		
		$started_before = get_optional_param('started_before');
		$ended_before = get_optional_param('ended_before');
		$started_after = get_optional_param('started_after');
		$ended_after = get_optional_param('ended_after');
		// Written as started_before[]=... in the address, a date arrives as a list instead,
		// and the four of them are handed to strpos and substr below. PHP 7 made a string of
		// the list and said so in a warning nobody was reading; PHP 8 refuses it, and the
		// request answers with a fatal error instead of with games. A date that is not a date
		// names no date, which is what leaving it out of the address means.
		$started_before = is_string($started_before) ? $started_before : '';
		$ended_before = is_string($ended_before) ? $ended_before : '';
		$started_after = is_string($started_after) ? $started_after : '';
		$ended_after = is_string($ended_after) ? $ended_after : '';
		$game_id = (int)get_optional_param('game_id', -1);
		$club_id = (int)get_optional_param('club_id', -1);
		$league_id = (int)get_optional_param('league_id', -1);
		$series_id = (int)get_optional_param('series_id', -1);
		$event_id = (int)get_optional_param('event_id', -1);
		$tournament_id = (int)get_optional_param('tournament_id', -1);
		$address_id = (int)get_optional_param('address_id', -1);
		$city_id = (int)get_optional_param('city_id', -1);
		$area_id = (int)get_optional_param('area_id', -1);
		$country_id = (int)get_optional_param('country_id', -1);
		$user_id = (int)get_optional_param('user_id', -1);
		$langs = (int)get_optional_param('langs', 0);
		$filter_flags = (int)get_optional_param('filter_flags', FLAG_FILTER_DEFAULT);
		$rules_code = get_optional_param('rules_code');
		$rules = get_optional_param('rules', '');
		$must_have = features_param('must_have');
		// What a feature's data is in goes out with it: the round, the type and the time of a death are in the
		// death, all of a vote is in the votes, the details of the fouls are the fouls.
		$exclude = features_param('exclude');
		if ($exclude & GAME_FEATURE_FLAG_DEATH)
		{
			$exclude |= GAME_FEATURE_FLAG_DEATH_ROUND | GAME_FEATURE_FLAG_DEATH_TYPE | GAME_FEATURE_FLAG_DEATH_TIME | GAME_FEATURE_FLAG_DEATH_FIRST_NIGHT_ONLY;
		}
		if ($exclude & GAME_FEATURE_FLAG_VOTING)
		{
			$exclude |= GAME_FEATURE_FLAG_VOTING_KILL_ALL;
		}
		if (($exclude & (GAME_FEATURE_FLAG_WARNINGS | GAME_FEATURE_FLAG_TECH_FOULS)) == (GAME_FEATURE_FLAG_WARNINGS | GAME_FEATURE_FLAG_TECH_FOULS))
		{
			$exclude |= GAME_FEATURE_FLAG_WARNINGS_DETAILS;
		}
		$lod = (int)get_optional_param('lod', 0);
		$count_only = isset($_REQUEST['count']);
		$page = (int)get_optional_param('page', 0);
		$page_size = (int)get_optional_param('page_size', API_DEFAULT_PAGE_SIZE);
		
		$condition = new SQL('');
		if (!empty($started_before))
		{
			if (strpos($started_before, '+') === 0)
			{
				$condition->add(' AND g.start_time <= ?', get_datetime(trim(substr($started_before, 1)))->getTimestamp());
			}
			else
			{
				$condition->add(' AND g.start_time < ?', get_datetime($started_before)->getTimestamp());
			}
		}

		if (!empty($ended_before))
		{
			if (strpos($ended_before, '+') === 0)
			{
				$condition->add(' AND g.end_time <= ?', get_datetime(trim(substr($ended_before, 1)))->getTimestamp());
			}
			else
			{
				$condition->add(' AND g.end_time < ?', get_datetime($ended_before)->getTimestamp());
			}
		}

		if (!empty($started_after))
		{
			if (strpos($started_after, '+') === 0)
			{
				$condition->add(' AND g.start_time >= ?', get_datetime(trim(substr($started_after, 1)))->getTimestamp());
			}
			else
			{
				$condition->add(' AND g.start_time > ?', get_datetime($started_after)->getTimestamp());
			}
		}

		if (!empty($ended_after))
		{
			if (strpos($ended_after, '+') === 0)
			{
				$condition->add(' AND g.end_time >= ?', get_datetime(trim(substr($ended_after, 1)))->getTimestamp());
			}
			else
			{
				$condition->add(' AND g.end_time > ?', get_datetime($ended_after)->getTimestamp());
			}
		}

		if ($game_id > 0)
		{
			$condition->add(' AND g.id = ?', $game_id);
		}
		
		if ($club_id > 0)
		{
			$condition->add(' AND g.club_id = ?', $club_id);
		}

		if ($league_id > 0)
		{
			$condition->add(' AND g.tournament_id IN (SELECT _st.tournament_id FROM series_tournaments _st JOIN series _s ON _s.id = _st.series_id WHERE _s.league_id = ?)', $league_id);
		}

		if ($series_id == 0)
		{
			$condition->add(' AND g.tournament_id NOT IN (SELECT tournament_id FROM series_tournaments)');
		}
		else if ($series_id > 0)
		{
			$condition->add(' AND g.tournament_id IN (SELECT tournament_id FROM series_tournaments WHERE series_id = ?)', $series_id);
		}

		if ($event_id > 0)
		{
			$condition->add(' AND g.event_id = ?', $event_id);
		}

		if ($tournament_id == 0)
		{
			$condition->add(' AND g.event_id IN (SELECT id FROM events WHERE tournament_id IS NULL)');
		}
		else if ($tournament_id > 0)
		{
			$condition->add(' AND g.event_id IN (SELECT id FROM events WHERE tournament_id = ?)', $tournament_id);
		}
		
		if ($address_id > 0)
		{
			$condition->add(' AND g.event_id IN (SELECT id FROM events WHERE address_id = ?)', $address_id);
		}
		
		if ($city_id > 0)
		{
			$condition->add(' AND g.event_id IN (SELECT e1.id FROM events e1 JOIN addresses a1 ON e1.address_id = a1.id WHERE a1.city_id = ?)', $city_id);
		}
		
		if ($area_id > 0)
		{
			$condition->add(' AND g.event_id IN (SELECT e1.id FROM events e1 JOIN addresses a1 ON e1.address_id = a1.id JOIN cities c1 ON a1.city_id = c1.id WHERE c1.area_id = (SELECT area_id FROM cities WHERE id = ?))', $area_id);
		}
		
		if ($country_id > 0)
		{
			$condition->add(' AND g.event_id IN (SELECT e1.id FROM events e1 JOIN addresses a1 ON e1.address_id = a1.id JOIN cities c1 ON a1.city_id = c1.id WHERE c1.country_id = ?)', $country_id);
		}
		
		if ($langs != 0)
		{
			$condition->add(' AND (g.language & ?) <> 0', $langs);
		}

		if ($filter_flags & FLAG_FILTER_VIDEO)
		{
			$condition->add(' AND g.video_id IS NOT NULL');
		}
		if ($filter_flags & FLAG_FILTER_NO_VIDEO)
		{
			$condition->add(' AND g.video_id IS NULL');
		}
		if ($filter_flags & FLAG_FILTER_TOURNAMENT)
		{
			$condition->add(' AND g.tournament_id IS NOT NULL');
		}
		if ($filter_flags & FLAG_FILTER_NO_TOURNAMENT)
		{
			$condition->add(' AND g.tournament_id IS NULL');
		}
		if ($filter_flags & FLAG_FILTER_RATING)
		{
			$condition->add(' AND (g.flags & '.GAME_FLAG_RATING.') <> 0');
		}
		if ($filter_flags & FLAG_FILTER_NO_RATING)
		{
			$condition->add(' AND (g.flags & '.GAME_FLAG_RATING.') = 0');
		}
		if ($filter_flags & FLAG_FILTER_CANCELED)
		{
			$condition->add(' AND (g.flags & '.GAME_FLAG_CANCELED.') <> 0');
		}
		if ($filter_flags & FLAG_FILTER_NO_CANCELED)
		{
			$condition->add(' AND (g.flags & '.GAME_FLAG_CANCELED.') = 0');
		}
		
		if (!empty($rules_code))
		{
			$condition->add(' AND g.rules = ?', $rules_code);
		}

		// A rules code with * for any value: *******1***3 - the 8th rule is 1 and the 12th is 3, whatever the others
		// are. The rules after the end of the pattern are any too.
		if (is_string($rules) && $rules !== '')
		{
			if (!preg_match('/^[0-9*]+$/', $rules))
			{
				throw new Exc(get_label('Invalid rules pattern "[0]". It can have only digits and *.', $rules));
			}
			$condition->add(' AND g.rules LIKE ?', str_replace('*', '_', $rules) . '%');
		}

		if ($must_have != 0)
		{
			$condition->add(' AND (g.feature_flags & ' . $must_have . ') = ' . $must_have);
		}

		$condition->add(' ORDER BY g.start_time DESC, g.id DESC');
		
		if ($user_id > 0)
		{
			$count_query = new DbQuery('SELECT count(*) FROM players p JOIN games g ON p.game_id = g.id WHERE p.user_id = ?', $user_id, $condition);
			$query = new DbQuery('SELECT g.id, g.json, g.feature_flags, c.timezone FROM players p JOIN games g ON p.game_id = g.id JOIN events e ON g.event_id = e.id JOIN addresses a ON e.address_id = a.id JOIN cities c ON a.city_id = c.id WHERE p.user_id = ?', $user_id, $condition);
		}
		else
		{
			$count_query = new DbQuery('SELECT count(*) FROM games g WHERE 1', $condition);
			$query = new DbQuery('SELECT g.id, g.json, g.feature_flags, c.timezone FROM games g JOIN events e ON g.event_id = e.id JOIN addresses a ON e.address_id = a.id JOIN cities c ON a.city_id = c.id WHERE 1', $condition);
		}
		
		list ($count) = $count_query->record('game');
		$this->response['count'] = (int)$count;
		if ($count_only)
		{
			return;
		}
		
		if ($page_size > 0)
		{
			$query->add(' LIMIT ' . ($page * $page_size) . ',' . $page_size);
		}
			
		$games = array();
		$this->show_query($query);
		while ($row = $query->next())
		{
			list ($id, $json, $feature_flags, $timezone) = $row;
			$game = new Game($json, $feature_flags);
			if ($game->flags & $exclude)
			{
				$game->remove_flags($exclude);
			}

			date_default_timezone_set($timezone);
			$game->data->startTime = date("Y-m-d\TH:i:sO", $game->data->startTime);
			$game->data->endTime = date("Y-m-d\TH:i:sO", $game->data->endTime);
			$game->data->timezone = $timezone;
			//$game->data->rules = rules_code_to_object($game->data->rules);
			$games[] = $game->data;
		}
		$this->response['games'] = $games;
	}
	
	protected function get_help()
	{
		$help = new ApiHelp(PERMISSION_EVERYONE);
		$help->request_param('started_before', 'Unix timestamp, or datetime, or <q>now</q>. Returns games that are started before a certain time. For example: <a href="games.php?started_before=2017-01-01%2000:00">' . PRODUCT_URL . '/api/get/games.php?started_before=2017-01-01%2000:00</a> returns all games started before January 1, 2017. Logged user timezone is used for converting dates. If it starts from "+" (for example "+2017-01-01%2000:00"), the search is inclusive.', '-');
		$help->request_param('ended_before', 'Unix timestamp, or datetime, or <q>now</q>. Returns games that are ended before a certain time. For example: <a href="games.php?ended_before=1483228800">' . PRODUCT_URL . '/api/get/games.php?ended_before=1483228800</a> returns all games ended before January 1, 2017; <a href="games.php?ended_before=now">' . PRODUCT_URL . '/api/get/games.php?ended_before=now</a> returns all games that are already ended. Logged user timezone is used for converting dates. If it starts from "+" (for example "+2017-01-01%2000:00"), the search is inclusive.', '-');
		$help->request_param('started_after', 'Unix timestamp, or datetime, or <q>now</q>. Returns games that are started after a certain time. For example: <a href="games.php?started_after=2017-01-01%2000:00">' . PRODUCT_URL . '/api/get/games.php?started_after=2017-01-01%2000:00</a> returns all games started after January 1, 2017. Logged user timezone is used for converting dates. If it starts from "+" (for example "+2017-01-01%2000:00"), the search is inclusive.', '-');
		$help->request_param('ended_after', 'Unix timestamp, or datetime, or <q>now</q>. Returns games that are ended after a certain time. For example: <a href="games.php?ended_after=1483228800">' . PRODUCT_URL . '/api/get/games.php?ended_after=1483228800</a> returns all games ended after January 1, 2017; <a href="games.php?started_before=now&ended_after=now">' . PRODUCT_URL . '/api/get/games.php?started_before=now&ended_after=now</a> returns all games that happening now. Logged user timezone is used for converting dates. If it starts from "+" (for example "+2017-01-01%2000:00"), the search is inclusive.', '-');
		$help->request_param('game_id', 'Game id. For example: <a href="games.php?game_id=1299">/api/get/games.php?game_id=1299</a> returns only one game played in VaWaCa-2017 tournament.', '-');
		$help->request_param('club_id', 'Club id. For example: <a href="games.php?club_id=1">/api/get/games.php?club_id=1</a> returns all games for Vancouver Mafia Club.', '-');
		$help->request_param('league_id', 'League id. For example: <a href="games.php?league_id=2">/api/get/games.php?league_id=2</a> returns all games played in American Mafia League.', '-');
		$help->request_param('series_id', 'Series id. For example: <a href="games.php?series_id=1">/api/get/games.php?series_id=1</a> returns all games played in American Mafia League 2022 season. <a href="games.php?series_id=0">/api/get/games.php?series_id=0</a> returns all games that were played outside of any series.', '-');
		$help->request_param('event_id', 'Event id. For example: <a href="games.php?event_id=7927">/api/get/games.php?event_id=7927</a> returns all games for VaWaCa-2017 tournament.', '-');
		$help->request_param('tournament_id', 'Tournament id. For example: <a href="games.php?tournament_id=8">/api/get/games.php?tournament_id=8</a> returns all games for VaWaCa-2017 tournament. <a href="games.php?tournament_id=0">/api/get/games.php?tournament_id=0</a> returns all non tournament games.', '-');
		$help->request_param('address_id', 'Address id. For example: <a href="games.php?address_id=10">/api/get/games.php?address_id=10</a> returns all games played in Tafs Cafe by Vancouver Mafia Club.', '-');
		$help->request_param('city_id', 'City id. For example: <a href="games.php?city_id=49">/api/get/games.php?city_id=49</a> returns all games played in Seattle. List of the cities and their ids can be obtained using <a href="cities.php?help">/api/get/cities.php</a>.', '-');
		$help->request_param('area_id', 'City id. The difference with city is that when area_id is set, the games from all nearby cities are also returned. For example: <a href="games.php?area_id=1">/api/get/games.php?area_id=1</a> returns all games played in Vancouver and nearby cities. Though <a href="games.php?city_id=1">/api/get/games.php?city_id=1</a> returns only the games played in Vancouver itself.', '-');
		$help->request_param('country_id', 'Country id. For example: <a href="games.php?country_id=2">/api/get/games.php?country_id=2</a> returns all games played in Russia. List of the countries and their ids can be obtained using <a href="countries.php?help">/api/get/countries.php</a>.', '-');
		$help->request_param('rules_code', 'Rules code. For example: <a href="games.php?rules_code=' . DEFAULT_RULES . '">' . PRODUCT_URL . '/api/get/games.php?rules_code=' . DEFAULT_RULES . '</a> returns all games played by the rules with the code ' . DEFAULT_RULES . ' was used. Please check <a href="rules.php?help">' . PRODUCT_URL . '/api/get/rules.php?help</a> for the meaning of rules codes and getting rules list.', '-');
		$help->request_param('rules', 'Rules code with <b>*</b> for any value. For example: <a href="games.php?rules=*******1***3">' . PRODUCT_URL . '/api/get/games.php?rules=*******1***3</a> returns the games where the 8th rule is 1 and the 12th one is 3, whatever the others are. The rules after the end of the pattern can be anything. Please check <a href="rules.php?help">' . PRODUCT_URL . '/api/get/rules.php?help</a> for the meaning of the positions of rules codes.', '-');
		$help->request_param('must_have', 'Game features the game must have, as letters - see "features" of a game below. For example: <a href="games.php?must_have=vnd">' . PRODUCT_URL . '/api/get/games.php?must_have=vnd</a> returns only the games where the votes, the nominations and the deaths are written down.', '-');
		$help->request_param('exclude', 'Game features to leave out of the games returned, as letters - see "features" of a game below. Their data is removed and their letters are taken out of "features". It does not filter the games. What is a part of a feature goes with it: <b>d</b> takes <b>u</b>, <b>t</b>, <b>c</b>, <b>f</b> with it, <b>v</b> takes <b>k</b>, and <b>w</b> with <b>x</b> take <b>r</b>. For example: <a href="games.php?exclude=vd">' . PRODUCT_URL . '/api/get/games.php?exclude=vd</a> returns the games without the votes and the deaths.', '-');
		$help->request_param('user_id', 'User id. For example: <a href="games.php?user_id=25">/api/get/games.php?user_id=25</a> returns all games where Fantomas played. If missing, all games for all users are returned.', '-');
		$help->request_param('langs', 'Languages filter. A bit combination of language ids. For example: <a href="games.php?langs=1">/api/get/games.php?langs=1</a> returns all games played in English; <a href="games.php?club=1&langs=3">/api/get/games.php?club=1&langs=3</a> returns all English and Russian games of Vancouver Mafia Club' . valid_langs_help(), '-');
		$param = $help->request_param('filter_flags', 'Bit flags helping to filter games. For example <a href="games.php?filter_flags=5">' . PRODUCT_URL . '/api/get/games.php?filter_flags=5</a> returns only tournament games with video. The flags are:', '-');
			$param->sub_param('1', 'Return only the games with video.', '-');
			$param->sub_param('2', 'Return only the games without video.', '-');
			$param->sub_param('4', 'Return only tournament games.', '-');
			$param->sub_param('8', 'Return only non-tournament games.', '-');
			$param->sub_param('16', 'Return only rating games.', '-');
			$param->sub_param('32', 'Return only non-rating games.', '-');
			$param->sub_param('64', 'Return only canceled games.', '-');
			$param->sub_param('128', 'Return only non-canceled games.', '-');
		$help->request_param('count', 'Returns game count but does not return the games. For example: <a href="games.php?user_id=25&count">/api/get/games.php?user_id=25&count</a> returns how many games Fantomas have played; <a href="games.php?event=7927&count">/api/get/games.php?event=7927&count</a> returns how many games were played in VaWaCa-2017 tournament.', '-');
		$help->request_param('page', 'Page number. For example: <a href="games.php?club=1&page=1">/api/get/games.php?club=1&page=1</a> returns the second page for Vancouver Mafia Club.', '-');
		$help->request_param('page_size', 'Page size. Default page_size is ' . API_DEFAULT_PAGE_SIZE . '. For example: <a href="games.php?club=1&page_size=32">/api/get/games.php?club=1&page_size=32</a> returns last 32 games for Vancouver Mafia Club; <a href="games.php?club=6&page_size=0">/api/get/games.php?club=6&page_size=0</a> returns all games for Empire of Mafia club in one page; <a href="games.php?club=1">/api/get/games.php?club=1</a> returns last ' . API_DEFAULT_PAGE_SIZE . ' games for Vancouver Mafia Club;', '-');

		$param = $help->response_param('games', 'The array of games. Games are always sorted from latest to oldest. There is no way to change sorting order in the current version of the API.');
		Game::api_help($param, false);
		$help->response_param('count', 'The total number of games sutisfying the request parameters. It is set only when the parameter <i>count</i> is set.');
		return $help;
	}
}

$page = new ApiPage();
$page->run('Get Games', CURRENT_VERSION);

?>