<?php

require_once '../../include/api.php';
require_once '../../include/rules.php';
require_once '../../include/datetime.php';
require_once '../../include/picture.php';
require_once '../../include/series.php';

define('CURRENT_VERSION', 0);

class ApiPage extends GetApiPageBase
{
	protected function prepare_response()
	{
		global $_profile, $_lang;
		
		$name_contains = get_optional_param('name_contains');
		$name_starts = get_optional_param('name_starts');
		$started_before = get_optional_param('started_before');
		$ended_before = get_optional_param('ended_before');
		$started_after = get_optional_param('started_after');
		$ended_after = get_optional_param('ended_after');
		$tournament_id = (int)get_optional_param('tournament_id', -1);
		$series_id = (int)get_optional_param('series_id', -1);
		$league_id = (int)get_optional_param('league_id', -1);
		$club_id = (int)get_optional_param('club_id', -1);
		$langs = (int)get_optional_param('langs', 0);
		$canceled = (int)get_optional_param('canceled', 0);
		$can_enter = (int)get_optional_param('can_enter', 0) & SERIES_FLAGS_PLAYS_MASK;
		$types = (int)get_optional_param('types', SERIES_TYPE_FILTER_ALL);
		$lod = (int)get_optional_param('lod', 0);
		$count_only = isset($_REQUEST['count']);
		$page = (int)get_optional_param('page', 0);
		$page_size = (int)get_optional_param('page_size', API_DEFAULT_PAGE_SIZE);
		
		$condition = new SQL(' WHERE TRUE');
		if (!empty($name_contains))
		{
			$name_contains = '%' . $name_contains . '%';
			$condition->add(' AND s.name_id IN (SELECT id FROM names WHERE name LIKE(?))', $name_contains);
		}
		
		if (!empty($name_starts))
		{
			$name_starts1 = '% ' . $name_starts . '%';
			$name_starts2 = $name_starts . '%';
			$condition->add(' AND s.name_id IN (SELECT id FROM names WHERE name LIKE(?) OR name LIKE(?))', $name_starts1, $name_starts2);
		}

		// The date filters below answer four questions about a series, and a recurring tournament has
		// no dates to answer them with: it is already running and it never ends. So it started
		// before any date given, and after none; it ends after any date given, and before none.
		// The last two come out right on their own because such a series is stored with an eternal
		// duration - the two about the start have to say so explicitly.
		//
		// This is what lets a tournament played long before the recurring tournament was created be
		// entered into it: the tournament forms ask for the series overlapping the dates of the
		// tournament, and a series that has no dates overlaps everything.
		if (!empty($started_before))
		{
			if (strpos($started_before, '+') === 0)
			{
				$condition->add(' AND (s.start_time = ' . SERIES_INFINITE_START . ' OR s.start_time <= ?)', get_datetime(trim(substr($started_before, 1)))->getTimestamp());
			}
			else
			{
				$condition->add(' AND (s.start_time = ' . SERIES_INFINITE_START . ' OR s.start_time < ?)', get_datetime($started_before)->getTimestamp());
			}
		}

		if (!empty($ended_before))
		{
			if (strpos($ended_before, '+') === 0)
			{
				$condition->add(' AND s.start_time + s.duration <= ?', get_datetime(trim(substr($ended_before, 1)))->getTimestamp());
			}
			else
			{
				$condition->add(' AND s.start_time + s.duration < ?', get_datetime($ended_before)->getTimestamp());
			}
		}

		if (!empty($started_after))
		{
			$condition->add(' AND s.start_time <> ' . SERIES_INFINITE_START);
			if (strpos($started_after, '+') === 0)
			{
				$condition->add(' AND s.start_time >= ?', get_datetime(trim(substr($started_after, 1)))->getTimestamp());
			}
			else
			{
				$condition->add(' AND s.start_time > ?', get_datetime($started_after)->getTimestamp());
			}
		}

		if (!empty($ended_after))
		{
			if (strpos($ended_after, '+') === 0)
			{
				$condition->add(' AND s.start_time + s.duration >= ?', get_datetime(trim(substr($ended_after, 1)))->getTimestamp());
			}
			else
			{
				$condition->add(' AND s.start_time + s.duration > ?', get_datetime($ended_after)->getTimestamp());
			}
		}

		if ($tournament_id > 0)
		{
			$condition->add(' AND s.id IN (SELECT series_id FROM series_tournaments WHERE tournament_id = ?)', $tournament_id);
		}
		
		if ($series_id > 0)
		{
			$condition->add(' AND s.id = ?', $series_id);
		}
		
		if ($league_id > 0)
		{
			$condition->add(' AND s.league_id = ?', $league_id);
		}
		
		// The series this club may run a tournament in: its own, those of the leagues it belongs
		// to, and those that invited it.
		if ($club_id > 0)
		{
			$condition->add(' AND ' . series_club_condition($club_id));
		}
		
		if ($langs > 0)
		{
			$condition->add(' AND (s.langs & ?) <> 0', $langs);
		}
		
		// Unlike the series lists on the site, the API returns every type unless asked otherwise -
		// a caller that filters nothing expects nothing filtered out.
		$condition->add(series_type_filter_condition($types));
		
		// Only the series the caller may enter the kind of competition they asked about: one it is
		// played in, and one that is not private to somebody else. A series with neither bit set
		// predates them and reads as tournaments - see series_plays(). What a private series
		// leaves out is exactly this list; it is not hidden anywhere else.
		if ($can_enter)
		{
			if ($can_enter == SERIES_FLAG_PLAYS_TOURNAMENTS)
			{
				$condition->add(' AND (s.flags & ?) <> ?', SERIES_FLAGS_PLAYS_MASK, SERIES_FLAG_PLAYS_SERIES);
			}
			else
			{
				$condition->add(' AND (s.flags & ?) = ?', $can_enter, $can_enter);
			}
			$condition->add(' AND ' . series_entry_condition());
		}

		switch ($canceled)
		{
			case 1: // all including canceled
				break;
			case 2: // canceled only
				$condition->add(' AND (s.flags & ' . SERIES_FLAG_CANCELED . ') <> 0');
				break;
			default: // except canceled
				$condition->add(' AND (s.flags & ' . SERIES_FLAG_CANCELED . ') = 0');
				break;
		}
		
		list($count) = Db::record(get_label('series~accusative'), 'SELECT count(*) FROM series s', $condition);
		$this->response['count'] = (int)$count;
		if ($count_only)
		{
			return;
		}
		
		$series_pic = new Picture(SERIES_PICTURE);
		$series = array();
		if ($lod >= 1)
		{
			$query = new DbQuery(
				'SELECT s.id, ns.name, s.flags, s.icon, s.langs, s.start_time, s.duration, s.max_stars, s.stages, s.notes, s.rules, ' . series_owner_fields() . ' FROM series s' .
				' JOIN names ns ON ns.id = s.name_id AND (ns.langs & '.$_lang.') <> 0' .
				series_owner_join(), $condition);
			$query->add(' ORDER BY s.start_time DESC, s.id DESC');
			if ($page_size > 0)
			{
				$query->add(' LIMIT ' . ($page * $page_size) . ',' . $page_size);
			}
			
			$timezone = get_timezone();
			$this->show_query($query);
			while ($row = $query->next())
			{
				$s = new stdClass();
				list ($s->id, $s->name, $s->flags, $series_icon, $s->langs, $s->timestamp, $s->duration, $s->max_stars, $s->stages, $s->notes, $rules, $league_id, $league_name, $league_flags, $league_icon, $club_id, $club_name, $club_flags, $club_icon) = $row;
				$s->id = (int)$s->id;
				$s->langs = (int)$s->langs;
				$s->flags = (int)$s->flags;
				$s->timestamp = (int)$s->timestamp;
				$s->duration = (int)$s->duration;
				$s->max_stars = series_max_stars($s->max_stars);
				$s->stages = series_stage_count($s->stages);
				$s->type = series_type($s->timestamp, $s->max_stars);
				$s->stage_names = series_stage_names($s->type, $s->stages);
				// A series with no dates reports none. The timestamp and the duration below are the
				// stored marker of that - the epoch and an eternal duration - and formatting them
				// would claim it started in 1970 and ends in 2038.
				if (series_is_infinite($s->timestamp))
				{
					$s->start = NULL;
					$s->end = NULL;
				}
				else
				{
					$s->start = timestamp_to_string($s->timestamp, $timezone);
					$s->end = timestamp_to_string($s->timestamp + $s->duration, $timezone);
				}
				$s->rules = json_decode($rules);

				// The owner is either a league or a club. The owner_* fields always describe
				// whichever it is; league_* stays for the callers that already read it.
				$owner = SeriesOwner::from_row($league_id, $league_name, $league_flags, $league_icon, $club_id, $club_name, $club_flags, $club_icon);
				$s->is_manager = is_series_manager($owner, $s->id);
				$s->owner_type = $owner->is_league() ? 'league' : 'club';
				$s->owner_id = $owner->id;
				$s->owner_name = $owner->name;
				$s->league_id = $owner->league_id;
				$s->club_id = $owner->club_id;
				if ($owner->is_league())
				{
					$s->league_name = $owner->name;
				}
				else
				{
					$s->club_name = $owner->name;
				}
				$owner_pic = $owner->picture();
				$s->has_owner_picture = $owner_pic->has_image(true);
				$s->owner_icon = $owner_pic->url(ICONS_DIR);
				$s->owner_picture = $owner_pic->url(TNAILS_DIR);
				$s->has_league_picture = $s->has_owner_picture;
				$s->league_icon = $s->owner_icon;
				$s->league_picture = $s->owner_picture;

				$series_pic->set($s->id, $s->name, $s->flags, $series_icon);
				$s->has_picture = $series_pic->has_image(true);
				$s->icon = $series_pic->url(ICONS_DIR);
				$s->picture = $series_pic->url(TNAILS_DIR);
				$s->flags = (int)$s->flags & SERIES_EDITABLE_MASK;
				
				$series[] = $s;
			}
		}
		else
		{
			$query = new DbQuery(
				'SELECT s.id, ns.name, s.flags, s.icon, s.langs, s.start_time, s.duration, s.max_stars, s.stages, s.notes, s.league_id, s.club_id FROM series s' .
				' JOIN names ns ON ns.id = s.name_id AND (ns.langs & '.$_lang.') <> 0', $condition);
			$query->add(' ORDER BY s.start_time DESC, s.id DESC');
			if ($page_size > 0)
			{
				$query->add(' LIMIT ' . ($page * $page_size) . ',' . $page_size);
			}
			
			$this->show_query($query);
			while ($row = $query->next())
			{
				$s = new stdClass();
				list ($s->id, $s->name, $s->flags, $series_icon, $s->langs, $s->timestamp, $s->duration, $s->max_stars, $s->stages, $s->notes, $league_id, $club_id) = $row;
				$s->id = (int)$s->id;
				$s->langs = (int)$s->langs;
				$owner = new SeriesOwner($league_id, $club_id);
				$s->owner_type = $owner->is_league() ? 'league' : 'club';
				$s->owner_id = $owner->id;
				$s->league_id = $owner->league_id;
				$s->club_id = $owner->club_id;
				$s->timestamp = (int)$s->timestamp;
				$s->duration = (int)$s->duration;
				$s->max_stars = series_max_stars($s->max_stars);
				$s->stages = series_stage_count($s->stages);
				$s->type = series_type($s->timestamp, $s->max_stars);
				$s->stage_names = series_stage_names($s->type, $s->stages);
				$s->is_manager = is_series_manager($owner, $s->id);

				$series_pic->set($s->id, $s->name, $s->flags, $series_icon);
				$s->has_picture = $series_pic->has_image(true);
				$s->icon = $series_pic->url(ICONS_DIR);
				$s->picture = $series_pic->url(TNAILS_DIR);
				$s->flags = (int)$s->flags & SERIES_EDITABLE_MASK;
				
				$series[] = $s;
			}
		}
		$this->response['series'] = $series;
	}
	
	protected function get_help()
	{
		$help = new ApiHelp(PERMISSION_EVERYONE);
		$help->request_param('name_contains', 'Search pattern. For example: <a href="series.php?name_contains=so">' . PRODUCT_URL . '/api/get/series.php?name_contains=so</a> returns series containing "so" in their name.', '-');
		$help->request_param('name_starts', 'Search pattern. For example: <a href="series.php?name_starts=so">' . PRODUCT_URL . '/api/get/series.php?name_starts=so</a> returns series with names starting with "so".', '-');
		$help->request_param('started_before', 'Unix timestamp, or datetime, or <q>now</q>. Returns series that are started before a certain time. For example: <a href="series.php?started_before=2017-01-01%2000:00">' . PRODUCT_URL . '/api/get/series.php?started_before=2017-01-01%2000:00</a> returns all series started before January 1, 2017. Logged user timezone is used for converting dates. If it starts from "+" (for example "+2017-01-01%2000:00"), the search is inclusive.', '-');
		$help->request_param('ended_before', 'Unix timestamp, or datetime, or <q>now</q>. Returns series that are ended before a certain time. For example: <a href="series.php?ended_before=1483228800">' . PRODUCT_URL . '/api/get/series.php?ended_before=1483228800</a> returns all series ended before January 1, 2017; <a href="series.php?ended_before=now">' . PRODUCT_URL . '/api/get/series.php?ended_before=now</a> returns all series that are already ended. Logged user timezone is used for converting dates.  If starts from "+" (for example "+2017-01-01%2000:00"), the search is inclusive.', '-');
		$help->request_param('started_after', 'Unix timestamp, or datetime, or <q>now</q>. Returns series that are started after a certain time. For example: <a href="series.php?started_after=2017-01-01%2000:00">' . PRODUCT_URL . '/api/get/series.php?started_after=2017-01-01%2000:00</a> returns all series started after January 1, 2017. Logged user timezone is used for converting dates. If starts from "+" (for example "+2017-01-01%2000:00"), the search is inclusive.', '-');
		$help->request_param('ended_after', 'Unix timestamp, or datetime, or <q>now</q>. Returns series that are ended after a certain time. For example: <a href="series.php?ended_after=1483228800">' . PRODUCT_URL . '/api/get/series.php?ended_after=1483228800</a> returns all series ended after January 1, 2017; <a href="series.php?ended_after=now&ended_after=now">' . PRODUCT_URL . '/api/get/series.php?ended_after=now&ended_after=now</a> returns all series that happening now. Logged user timezone is used for converting dates. If starts from "+" (for example "+2017-01-01%2000:00"), the search is inclusive.', '-');
		$help->request_param('tournament_id', 'Tournament id. For example: <a href="series.php?tournament_id=1">' . PRODUCT_URL . '/api/get/series.php?tournament_id=1</a> returns the series of the tournament with id 1.', '-');
		$help->request_param('series_id', 'Series id. For example: <a href="series.php?serie_id=1">' . PRODUCT_URL . '/api/get/series.php?serie_id=1</a> returns the serie with id 1.', '-');
		$help->request_param('league_id', 'League id. For example: <a href="series.php?league_id=2">' . PRODUCT_URL . '/api/get/series.php?league_id=2</a> returns all series of the American Mafia League.', '-');
		$help->request_param('club_id', 'Club id.  For example: <a href="series.php?club_id=1">' . PRODUCT_URL . '/api/get/series.php?club_id=1</a> returns the series that Russian Mafia of Vancouver runs itself plus all series of the leagues it belongs to.', '-');
		$help->request_param('langs', 'Languages filter. A bit combination of language ids. For example: <a href="series.php?langs=1">' . PRODUCT_URL . '/api/get/series.php?langs=1</a> returns all series that support English as their language.' . valid_langs_help(), '-');
		$help->request_param('canceled', '0 - exclude canceled series (default); 1 - incude canceled series; 2 - canceled series only. For example: <a href="series.php?canceled=2">' . PRODUCT_URL . '/api/get/series.php?canceled=2</a> returns all canceled series.', '-');
		$help->request_param('can_enter', 'What the caller means to enter into the series, as a bit combination of: ' . SERIES_FLAG_PLAYS_TOURNAMENTS . ' - a tournament; ' . SERIES_FLAG_PLAYS_SERIES . ' - a subseries. The same two bits of <q>flags</q> that say what is played in a series. Only the series that take all of it, and that the logged in user may enter, are returned: a private series takes entries only from the people who run it - a manager of the league or of the club it belongs to, a manager of the series itself, or an admin. 0 - no such filter (default).', 'is 0.');
		$help->request_param('types', 'What series types to return. A bit combination of: ' . SERIES_TYPE_FILTER_SEASON . ' - seasons; ' . SERIES_TYPE_FILTER_SERIES . ' - tours; ' . SERIES_TYPE_FILTER_RECURRING . ' - annuals. For example: <a href="series.php?types=' . SERIES_TYPE_FILTER_RECURRING . '">' . PRODUCT_URL . '/api/get/series.php?types=' . SERIES_TYPE_FILTER_RECURRING . '</a> returns annuals only.', 'all types.');
		$help->request_param('page', 'Page number. For example: <a href="series.php?page=1">' . PRODUCT_URL . '/api/get/series.php?page=1</a> returns the second page of series by time from newest to oldest.', '-');
		$help->request_param('page_size', 'Page size. Default page_size is ' . API_DEFAULT_PAGE_SIZE . '. For example: <a href="series.php?page_size=32">' . PRODUCT_URL . '/api/get/series.php?page_size=32</a> returns first 32 series; <a href="series.php?page_size=0">' . PRODUCT_URL . '/api/get/series.php?page_size=0</a> returns series in one page; <a href="series.php">' . PRODUCT_URL . '/api/get/series.php</a> returns first ' . API_DEFAULT_PAGE_SIZE . ' series by alphabet.', '-');

		$param = $help->response_param('series', 'The array of series. Series are always sorted in time order from newest to oldest. There is no way to change sorting order in the current version of the API.');
			$param->sub_param('id', 'Series id.');
			$param->sub_param('name', 'Series name.');
			$param->sub_param('has_league_picture', 'True if series have unique picture; false if default one is used.');
			$param->sub_param('icon', 'Series icon URL.');
			$param->sub_param('picture', 'Series picture URL.');
			$param->sub_param('langs', 'A bit combination of languages used in the series.' . valid_langs_help());
			$param->sub_param('timestamp', 'Unix timestamp for the start of the series.');
			$param->sub_param('duration', 'Duration of the series in seconds.');
			$param->sub_param('max_stars', 'How many stars this series gives a tournament or a subseries entered into it. Between 0 and ' . SERIES_MAX_STARS_LIMIT . '. Zero means the series does not grade its tournaments at all: it says which stage each of them belongs to instead.');
			$param->sub_param('stages', 'How many stages the series has. One means there is no ladder. The stages of a series with n of them are ' . SERIES_STAGE_BASE . ' - the base stage - and 1..n-1, numbered the way tournaments number the rounds of their own playoff: ' . SERIES_STAGE_FINAL . ' - the final, ' . SERIES_STAGE_SEMIFINAL . ' - the semifinal, ' . SERIES_STAGE_QUARTERFINAL . ' - the quarterfinal, and so on.');
			$param->sub_param('stage_names', 'The stages of the series, in the order they are played. Each entry has <q>stage</q> - the number above - and <q>name</q> - what this series calls that stage in the language of the request.');
			$param->sub_param('is_manager', 'True if the user of the request manages this series, and may therefore say which stage of it a tournament belongs to.');
			$param->sub_param('type', 'What the series is called, derived from <q>max_stars</q>, <q>stages</q> and whether it has dates: ' . SERIES_TYPE_SEASON . ' - a season; ' . SERIES_TYPE_SERIES . ' - a tour; ' . SERIES_TYPE_RECURRING . ' - an annual, which has no dates and never ends. The timestamp and the duration of a series with no dates are an implementation detail - it simply runs.');
			$param->sub_param('start', 'Formatted date "yyyy-mm-dd HH:MM" for the start of the series. User timezone is used.', 1);
			$param->sub_param('end', 'Formatted date "yyyy-mm-dd HH:MM" for the end of the series. User timezone is used.', 1);
			$param->sub_param('notes', 'Series notes.');
			$param->sub_param('canceled', 'True for canceled series, false for others.');
			$param->sub_param('owner_type', 'Who the series belongs to: <q>league</q> or <q>club</q>.');
			$param->sub_param('owner_id', 'Id of the league or the club the series belongs to.');
			$param->sub_param('owner_name', 'Name of the league or the club the series belongs to.', 1);
			$param->sub_param('has_owner_picture', 'True if the owner has a unique picture; false if the default one is used.', 1);
			$param->sub_param('owner_icon', 'Owner icon URL.', 1);
			$param->sub_param('owner_picture', 'Owner picture URL.', 1);
			$param->sub_param('league_id', 'League id of the series. 0 when the series belongs to a club.');
			$param->sub_param('club_id', 'Club id of the series. 0 when the series belongs to a league.');
			$param->sub_param('league_name', 'League name. Missing when the series belongs to a club.', 1);
			$param->sub_param('club_name', 'Club name. Missing when the series belongs to a league.', 1);
			$param->sub_param('has_league_picture', 'Deprecated alias of has_owner_picture.', 1);
			$param->sub_param('league_icon', 'Deprecated alias of owner_icon.', 1);
			$param->sub_param('league_picture', 'Deprecated alias of owner_picture.', 1);
			api_rules_filter_help($param->sub_param('rules', 'Game rules of the series. For a series of a league it is a rules filter, specifying what rules are allowed in the series. Example: { "split_on_four": true, "extra_points": ["fiim", "maf-club"] } - linching 2 players on 4 must be allowed; extra points assignment is allowed in ФИИМ or maf-club styles, but no others. A club has no rules filter, so for a series of a club this is the rules code string of the club instead.', 1));
		$help->response_param('count', 'Total number of series satisfying the request parameters.');
		return $help;
	}
}

$page = new ApiPage();
$page->run('Get Series', CURRENT_VERSION);

?>