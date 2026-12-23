<?php

require_once __DIR__ . '/cards.php';
require_once __DIR__ . '/ccc_filter.php';
require_once __DIR__ . '/datetime.php';
require_once __DIR__ . '/localization.php';

// The cells of the lists of games, the way games.php shows them (the preview of the v3 design):
// the game - its table and number over its tournament, round and time - its result as a chip, the
// club, the tournament and the referee with their names, the actions of an administrator under
// "≡". Every list of games builds its rows of these and of whatever cells of its own it has - the
// round of a tournament, the role and the rating of a player - so that they all look alike and
// none loses what it shows.
//
// A game is an object with these fields:
//   id, table_num, game_num, start, timezone, result, flags, video_id,
//   event_id, event_name, event_icon, tournament_id, tournament_name, tournament_flags, tournament_icon,
//   club_id, club_name, club_icon, moder_id, moder_name, moder_icon
// Whatever a page does not read may be left out where it does not show that cell.

// What a game is called: "Table 1, Game 4", "Game 4", "Game #123".
function game_row_title($g)
{
	if (is_null($g->game_num))
	{
		return get_label('Game #[0]', $g->id);
	}
	if (is_null($g->table_num))
	{
		return get_label('Game [0]', $g->game_num);
	}
	return get_label('Table [0], Game [1]', $g->table_num, $g->game_num);
}

// The game: its name, and under it where and when it was played. $show is what the line under it
// names - a page of a tournament does not repeat the tournament on every row, nor a page of a round
// the round: 'tournament', 'event', 'time'. $url_extra is added to the address of the game, so that
// it opens in the context of the list: '&club_id=59', '&user_id=1269'.
function game_row_cell($g, $show = array('tournament', 'event', 'time'), $url_extra = '')
{
	$sub = array();
	if (in_array('tournament', $show) && isset($g->tournament_name) && !is_null($g->tournament_name))
	{
		$sub[] = $g->tournament_name;
	}
	if (in_array('event', $show) && isset($g->event_name))
	{
		$sub[] = $g->event_name;
	}
	if (in_array('time', $show))
	{
		$sub[] = format_date($g->start, $g->timezone, true);
	}
	$html = '<td><span class="game-cell"><a class="who" href="view_game.php?id=' . $g->id . $url_extra . '&bck=1"><span class="who-txt"><span class="who-name">' . game_row_title($g) . '</span>';
	if (count($sub) > 0)
	{
		$html .= '<span class="who-sub">' . implode(', ', $sub) . '</span>';
	}
	$html .= '</span></a>';
	if (!is_null($g->video_id))
	{
		$html .= '<a class="icon video" href="javascript:mr.watchGameVideo(' . $g->id . ')" title="' . get_label('Watch game [0] video', $g->id) . '">' . PageBase::icon('video') . '</a>';
	}
	return $html . '</span></td>';
}

// The result as a chip - town red, mafia dark, a tie grey - and under it what makes the game count
// less: canceled, non-rating.
function game_result_cell($g)
{
	// The result of a canceled game is struck through, and the mark of it stands out of the dimmed row.
	$canceled = ($g->flags & GAME_FLAG_CANCELED) != 0;
	$void = $canceled ? ' void' : '';
	$html = '<td class="res">';
	switch ($g->result)
	{
		case GAME_RESULT_TOWN:
			$html .= '<span class="chip res town' . $void . '">' . get_label('Town wins~game') . '</span>';
			break;
		case GAME_RESULT_MAFIA:
			$html .= '<span class="chip res maf' . $void . '">' . get_label('Mafia wins~game') . '</span>';
			break;
		case GAME_RESULT_TIE:
			$html .= '<span class="chip res tie' . $void . '">' . get_label('Tie') . '</span>';
			break;
	}
	if ($canceled)
	{
		$html .= '<span class="chip res canceled">' . PageBase::icon('ban') . get_label('Canceled~game') . '</span>';
	}
	else
	{
		// Two different things: out of competition is set by hand in the game, non-rating comes from who
		// played it.
		if (($g->flags & GAME_FLAG_COUNTED) == 0)
		{
			$html .= '<span class="chip res note">' . get_label('Out of competition') . '</span>';
		}
		if (($g->flags & GAME_FLAG_RATING) == 0)
		{
			$html .= '<span class="chip res note">' . get_label('Non-rating') . '</span>';
		}
	}
	return $html . '</td>';
}

// The club with its logo and name.
function game_club_cell($g, $class = 'p2')
{
	static $club_pic = NULL;
	if (is_null($club_pic))
	{
		$club_pic = new Picture(CLUB_PICTURE);
	}
	return '<td class="' . $class . '">' . card_club($club_pic, $g->club_id, $g->club_name, $g->club_icon) . '</td>';
}

// The tournament with its logo and name, a dash for a game of no tournament.
function game_tournament_cell($g, $class = 'p3')
{
	static $tournament_pic = NULL;
	if (is_null($tournament_pic))
	{
		$tournament_pic = new Picture(TOURNAMENT_PICTURE);
	}
	if (is_null($g->tournament_id))
	{
		return '<td class="' . $class . '"><span class="dim">&ndash;</span></td>';
	}
	$tournament_pic->set($g->tournament_id, $g->tournament_name, $g->tournament_flags, $g->tournament_icon);
	$logo = $tournament_pic->has_image() ? '<img src="' . $tournament_pic->url(ICONS_DIR) . '" alt="" loading="lazy" decoding="async">' : '<span class="club-ini" aria-hidden="true">' . card_initials($g->tournament_name) . '</span>';
	return '<td class="' . $class . '"><a class="club" href="tournament.php?bck=1&id=' . $g->tournament_id . '" title="' . strip_tags($g->tournament_name) . '">' . $logo . '<span>' . $g->tournament_name . '</span></a></td>';
}

// A round of a tournament or an event, linked, with its picture.
function game_event_cell($g, $class = 'p3')
{
	static $event_pic = NULL;
	if (is_null($event_pic))
	{
		$event_pic = new Picture(EVENT_PICTURE);
	}
	$event_pic->set($g->event_id, $g->event_name, isset($g->event_flags) ? $g->event_flags : 0, isset($g->event_icon) ? $g->event_icon : NULL);
	$logo = $event_pic->has_image() ? '<img src="' . $event_pic->url(ICONS_DIR) . '" alt="" loading="lazy" decoding="async">' : '<span class="club-ini" aria-hidden="true">' . card_initials($g->event_name) . '</span>';
	return '<td class="' . $class . '"><a class="club" href="event.php?bck=1&id=' . $g->event_id . '" title="' . strip_tags($g->event_name) . '">' . $logo . '<span>' . $g->event_name . '</span></a></td>';
}

// The referee with their picture and name.
function game_referee_cell($g, $class = 'p2')
{
	static $user_pic = NULL;
	if (is_null($user_pic))
	{
		$user_pic = new Picture(USER_PICTURE);
	}
	if (is_null($g->moder_id))
	{
		return '<td class="' . $class . '"><span class="dim">&ndash;</span></td>';
	}
	return '<td class="' . $class . '"><a class="who" href="user_info.php?bck=1&id=' . $g->moder_id . '">' . card_avatar($user_pic, $g->moder_id, $g->moder_name, $g->moder_icon) . '<span class="who-txt"><span class="who-name">' . $g->moder_name . '</span></span></a></td>';
}

// The actions of whoever may change the game, under "≡": edit, the video, delete. $can_edit is
// whether the viewer may; an empty cell otherwise, so that the columns stay in their places.
function game_actions_cell($g, $can_edit)
{
	if (!$can_edit)
	{
		return '<td class="tb-btns"></td>';
	}
	$items = array();
	$items[] = array('mr.editGame(' . $g->id . ')', 'edit.png', get_label('Edit game [0]', $g->id));
	if (is_null($g->video_id))
	{
		$items[] = array('mr.setGameVideo(' . $g->id . ')', 'film-add.png', get_label('Add game [0] video', $g->id));
	}
	else
	{
		$items[] = array('mr.setGameVideo(' . $g->id . ')', 'film.png', get_label('Change game [0] video', $g->id));
		$items[] = array('mr.deleteVideo(' . $g->video_id . ', \'' . get_label('Are you sure you want to remove video from the game [0]?', $g->id) . '\')', 'film-delete.png', get_label('Remove game [0] video', $g->id));
	}
	$items[] = array('mr.deleteGame(' . $g->id . ', \'' . get_label('Are you sure you want to delete the game [0]?', $g->id) . '\')', 'delete.png', get_label('Delete game [0]', $g->id));
	return '<td class="tb-btns">' . card_row_menu($items) . '</td>';
}

// The three-state filters of the lists of games (show_checkbox_filter()), in the order of the lists
// that have the one of tournament games: with video, tournament games, rating games, canceled games.
// Each filter has two bits - only the games that are, only the ones that are not.
define('GAMES_FILTER_VIDEO', 0x0001);
define('GAMES_FILTER_NO_VIDEO', 0x0002);
define('GAMES_FILTER_TOURNAMENT', 0x0004);
define('GAMES_FILTER_NO_TOURNAMENT', 0x0008);
define('GAMES_FILTER_RATING', 0x0010);
define('GAMES_FILTER_NO_RATING', 0x0020);
define('GAMES_FILTER_CANCELED', 0x0040);
define('GAMES_FILTER_NO_CANCELED', 0x0080);

// The lists of a tournament, a round, a series and a league have no filter of tournament games, and
// their rating and canceled games are two bits lower. This gives their filter the bits above.
function games_filter_without_tournament($filter)
{
	return ($filter & 0x03) | (($filter & 0x3c) << 2);
}

// Adds to $condition (a list of games aliased g) what the three-state filters ask, $filter in the
// bits above.
function games_filter_condition($condition, $filter)
{
	if ($filter & GAMES_FILTER_VIDEO)
	{
		$condition->add(' AND g.video_id IS NOT NULL');
	}
	if ($filter & GAMES_FILTER_NO_VIDEO)
	{
		$condition->add(' AND g.video_id IS NULL');
	}
	if ($filter & GAMES_FILTER_TOURNAMENT)
	{
		$condition->add(' AND g.tournament_id IS NOT NULL');
	}
	if ($filter & GAMES_FILTER_NO_TOURNAMENT)
	{
		$condition->add(' AND g.tournament_id IS NULL');
	}
	if ($filter & GAMES_FILTER_RATING)
	{
		$condition->add(' AND (g.flags & ' . GAME_FLAG_RATING . ') <> 0');
	}
	if ($filter & GAMES_FILTER_NO_RATING)
	{
		$condition->add(' AND (g.flags & ' . GAME_FLAG_RATING . ') = 0');
	}
	if ($filter & GAMES_FILTER_CANCELED)
	{
		$condition->add(' AND (g.flags & ' . GAME_FLAG_CANCELED . ') <> 0');
	}
	if ($filter & GAMES_FILTER_NO_CANCELED)
	{
		$condition->add(' AND (g.flags & ' . GAME_FLAG_CANCELED . ') = 0');
	}
}

// Adds to $condition the dates of show_date_filter(): the games started from the day "from" to the
// day "to" of the request, both included.
function games_dates_condition($condition)
{
	if (isset($_REQUEST['from']) && !empty($_REQUEST['from']))
	{
		$condition->add(' AND g.start_time >= ?', get_datetime($_REQUEST['from'])->getTimestamp());
	}
	if (isset($_REQUEST['to']) && !empty($_REQUEST['to']))
	{
		$condition->add(' AND g.start_time < ?', get_datetime($_REQUEST['to'])->getTimestamp() + 86200);
	}
}

// Adds to $condition the club, city or country of a CCCFilter: a club, the clubs of the viewer, a
// city with the cities of its region, a country. All of them adds nothing.
function games_ccc_condition($condition, $ccc_filter)
{
	global $_profile;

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
			$condition->add(' AND g.club_id IN (' . $_profile->get_comma_sep_clubs() . ')');
		}
		break;
	case CCCF_CITY:
		$condition->add(' AND g.event_id IN (SELECT e.id FROM events e JOIN addresses a ON a.id = e.address_id JOIN cities i ON i.id = a.city_id WHERE i.id = ? OR i.area_id = ?)', $ccc_id, $ccc_id);
		break;
	case CCCF_COUNTRY:
		$condition->add(' AND g.event_id IN (SELECT e.id FROM events e JOIN addresses a ON a.id = e.address_id JOIN cities i ON i.id = a.city_id WHERE i.country_id = ?)', $ccc_id);
		break;
	}
}

// What a list hands to view_game.php with every game it links to, so that the previous and the next
// game there are the previous and the next of the list, not of all the games of its club or round:
// a list of games with video leads from one game with video to another. view_game.php applies it
// with games_list_condition(). $filter is in the bits above; $result is the result of the switch
// (GAME_RESULT_*, anything else is all); $ccc_filter the club/city/country, if the list has one. The
// dates and the filter by name are taken from the request, where they have the same names. Returns
// the part of the address to add after the context of the list ('&club_id=59').
function games_list_url($filter, $result, $ccc_filter = NULL)
{
	$params = array();
	if ($filter != 0)
	{
		$params['gf'] = $filter;
	}
	if ($result == GAME_RESULT_TOWN || $result == GAME_RESULT_MAFIA || $result == GAME_RESULT_TIE)
	{
		$params['results'] = $result;
	}
	if (!is_null($ccc_filter) && !($ccc_filter->get_type() == CCCF_CLUB && $ccc_filter->get_id() < 0))
	{
		$params['ccc'] = $ccc_filter->get_code();
	}
	foreach (array('from', 'to', 'search') as $name)
	{
		if (isset($_REQUEST[$name]) && trim($_REQUEST[$name]) != '')
		{
			$params[$name] = trim($_REQUEST[$name]);
		}
	}
	if (count($params) == 0)
	{
		return '';
	}
	return '&' . http_build_query($params);
}

// The other half: the condition of what games_list_url() handed over, for view_game.php.
function games_list_condition($condition)
{
	if (isset($_REQUEST['gf']))
	{
		games_filter_condition($condition, (int)$_REQUEST['gf']);
	}
	if (isset($_REQUEST['results']))
	{
		$result = (int)$_REQUEST['results'];
		if ($result == GAME_RESULT_TOWN || $result == GAME_RESULT_MAFIA || $result == GAME_RESULT_TIE)
		{
			$condition->add(' AND g.result = ?', $result);
		}
	}
	if (isset($_REQUEST['ccc']))
	{
		games_ccc_condition($condition, new CCCFilter('ccc', CCCF_CLUB . CCCF_ALL));
	}
	games_dates_condition($condition);
	game_search_condition($condition);
}

// The filter by name of the preview, asked of the database rather than of the rows on the page:
// a list is a page of a hundred out of thousands. It finds the games whose tournament, round, club
// or referee is called so. Adds the condition to $condition (a list of games aliased g) and returns
// the words searched for.
function game_search_condition($condition)
{
	$search = isset($_REQUEST['search']) ? trim($_REQUEST['search']) : '';
	if ($search != '')
	{
		$like = '%' . str_replace(array('\\', '%', '_'), array('\\\\', '\\%', '\\_'), $search) . '%';
		$condition->add(
			' AND (g.club_id IN (SELECT c.id FROM clubs c JOIN names n ON n.id = c.name_id WHERE n.name LIKE ?)' .
			' OR g.event_id IN (SELECT e.id FROM events e JOIN names n ON n.id = e.name_id WHERE n.name LIKE ?)' .
			' OR g.tournament_id IN (SELECT t.id FROM tournaments t JOIN names n ON n.id = t.name_id WHERE n.name LIKE ?)' .
			' OR g.moderator_id IN (SELECT u.id FROM users u JOIN names n ON n.id = u.name_id WHERE n.name LIKE ?))',
			$like, $like, $like, $like);
	}
	return $search;
}

// Its field, for the toolbar. Its id is not "search": that is the search of the site in the header.
function game_search_field($search)
{
	$html = '<div class="field grow">' . PageBase::icon('search');
	$html .= '<input type="text" id="games-search" value="' . htmlspecialchars($search, ENT_QUOTES, 'UTF-8') . '" placeholder="' . get_label('Filter by name') . '" title="' . get_label('Tournament, round, club or referee') . '" onkeydown="if (event.key == \'Enter\') gamesSearch()">';
	$html .= '<button class="small_icon" onclick="$(\'#games-search\').val(\'\'); gamesSearch()" title="' . get_label('Clear') . '">' . PageBase::icon('close') . '</button>';
	$html .= '</div>';
	$html .= '<script>function gamesSearch() { var s = $.trim($("#games-search").val()); goTo({search: (s == "" ? undefined : s), page: undefined}); }</script>';
	return $html;
}

// The switch of the result of the toolbar: all, town, mafia, ties.
function game_result_seg($result_filter)
{
	$results = array();
	foreach (array(-1 => get_label('All games'), GAME_RESULT_TOWN => get_label('Town wins'), GAME_RESULT_MAFIA => get_label('Mafia wins'), GAME_RESULT_TIE => get_label('Ties')) as $r => $words)
	{
		$results[] = array(card_url(array('results' => ($r > 0 ? $r : NULL), 'page' => NULL)), $words, ($r > 0 ? $result_filter == $r : $result_filter <= 0));
	}
	return card_seg($results, get_label('Filter games by result.'));
}

?>
