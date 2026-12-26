<?php

require_once 'include/page_base.php';
require_once 'include/game.php';
require_once 'include/game_log.php';
require_once 'include/series.php';
require_once 'include/table_hiding.php';
require_once 'include/cards.php';
require_once 'include/game_rows.php';
require_once 'include/scoring.php';
require_once 'include/objection.php';

define('VIEW_GENERAL', 0);
define('VIEW_LOG', 1);
define('VIEW_ROUND', 2);
define('VIEW_PLAYER', 3);
define('VIEW_MR_POINTS', 4);
define('VIEW_MR_POINTS_LOG', 5);
define('VIEW_RULES', 6);
define('VIEW_OBJECTIONS', 7);
define('VIEW_COUNT', 8);

define('REDNESS_WIDTH', 150);

function get_player_number_html($game, $num)
{
	if (!is_numeric($num) || $num < 1 || $num > 10)
	{
		return get_label('no one');
	}
	
	$player = $game->data->players[$num-1];
	$role_add = '';
	if (!isset($player->role) || $player->role == 'civ')
	{
		$role = get_label('civilian');
	}
	else if ($player->role == 'maf')
	{
		$role = get_label('maf');
		$role_add = ' (' . $role . ')';
	}
	else if ($player->role == 'don')
	{
		$role = get_label('don');
		$role_add = ' (' . $role . ')';
	}
	else if ($player->role == 'sheriff')
	{
		$role = get_label('sheriff');
		$role_add = ' (' . $role . ')';
	}
	else
	{
		$role = get_label('invalid');
	}
	return '<a href="javascript:viewPlayer(' . $num . ')" title="' . (isset($player->name) ? $player->name : $num) . ' (' . $role . ')">' . $num . $role_add . '</a>';
}

function get_list_string($list)
{
	$str = '';
	$delim = '';
	foreach ($list as $num)
	{
		$str .= $delim . $num;
		$delim = ', ';
	}
	return $str;
}

function get_on_rec_string($list)
{
	$str = '';
	$delim = '';
	foreach ($list as $num)
	{
		$str .= $delim;
		if ($num < 0)
		{
			$str .= get_label('[0] black', -$num);
		}
		else
		{
			$str .= get_label('[0] red', $num);
		}
		$delim = ', ';
	}
	return $str;
}

class Page extends PageBase
{
	function generate_title()
	{
		$title = '';
		$state = '';
		switch ($this->result)
		{
			case GAME_RESULT_TOWN:
				$state = get_label('Town wins.');
				break;
			case GAME_RESULT_MAFIA:
				$state = get_label('Mafia wins.');
				break;
			case GAME_RESULT_TIE:
				$state = get_label('Tie.');
				break;
		}
		if ($this->tournament_name == NULL)
		{
			$title = $this->event_name . '. ';
		}
		else
		{
			$title = $this->tournament_name . ': ' . $this->event_name . '. ';
		}
		
		$game_num = is_null($this->game_num) ? ('#' . $this->id) : $this->game_num;
		$rating = $this->is_counted ? '.' : (' (' . get_label('out of competition') . ').');
		if (is_null($this->table_num))
		{
			$title .= get_label('Game [0]. [1][2]', $game_num, $state, $rating);
		}
		else
		{
			$title .= get_label('Table [0], game [1][2] [3]', $this->table_num, $game_num, $rating, $state);
		}
		return $title;
	}
	
	protected function prepare()
	{
		global $_lang, $_profile;
		
		$this->id = -1;
		if (isset($_REQUEST['id']))
		{
			$this->id = (int)$_REQUEST['id'];
		}
		
		$this->view = VIEW_GENERAL;
		if (isset($_REQUEST['view']))
		{
			$this->view = (int)$_REQUEST['view'];
			if ($this->view < 0 || $this->view >= VIEW_COUNT)
			{
				$this->view = VIEW_GENERAL;
			}
		}
		
		$this->round = -1;
		if (isset($_REQUEST['round']))
		{
			$this->round = (int)$_REQUEST['round'];
		}
		
		$this->player_num = 0;
		if (isset($_REQUEST['player_num']))
		{
			$this->player_num = (int)$_REQUEST['player_num'];
		}
		
		$this->url_params = '';
		$this->show_all = '';
		$this->on_delete = '';
		
		if ($this->id <= 0)
		{
			if (!isset($_REQUEST['event_id']) || !isset($_REQUEST['table_num']) || !isset($_REQUEST['game_num']))
			{
				throw new FatalExc(get_label('Unknown [0]', get_label('game')));
			}
			
			$this->event_id = (int)$_REQUEST['event_id'];
			$this->table_num = (int)$_REQUEST['table_num'];
			$this->game_num = (int)$_REQUEST['game_num'];
			
			$query = new DbQuery('SELECT id FROM games WHERE event_id = ? AND table_num = ? AND game_num = ?', $this->event_id, $this->table_num, $this->game_num);
			if ($row = $query->next())
			{
				list ($this->id) = $row;
				$this->id = (int)$this->id;
			}
			
			if ($this->id <= 0)
			{
				$sql = 	'SELECT g.user_id, ne.name, e.flags, e.icon, ct.timezone, e.start_time, t.id, nt.name, t.flags, t.icon, e.round,'.
						' c.id, nc.name, c.flags, c.icon, a.id, na.name, a.flags, a.icon, g.game, g.game_num'.
						' FROM current_games g'.
						' JOIN events e ON e.id = g.event_id' .
						' JOIN names ne ON ne.id = e.name_id AND (ne.langs & '.$_lang.') <> 0' .
						' LEFT OUTER JOIN tournaments t ON t.id = e.tournament_id' .
						' LEFT OUTER JOIN names nt ON nt.id = t.name_id AND (nt.langs & '.$_lang.') <> 0' .
						' JOIN clubs c ON c.id = e.club_id' . 
						' JOIN names nc ON nc.id = c.name_id AND (nc.langs & '.$_lang.') <> 0' .
						' JOIN addresses a ON a.id = e.address_id' .
						' JOIN names na ON na.id = a.name_id AND (na.langs & '.$_lang.') <> 0' .
						' JOIN cities ct ON ct.id = a.city_id' .
						' WHERE g.event_id = ? AND g.table_num = ?';
				list (
					$this->user_id, $this->event_name, $this->event_flags, $this->event_icon, $this->timezone, $this->event_time, $this->tournament_id, $this->tournament_name, $this->tournament_flags, $this->tournament_icon, $this->round_num, 
					$this->club_id, $this->club_name, $this->club_flags, $this->club_icon, $this->address_id, $this->address, $this->address_flags, $this->address_icon, $json, $this->game_num) =
				is_null($this->game_num) ? 
					Db::record(get_label('game'),  $sql . '  ORDER BY g.game_num DESC LIMIT 1', $this->event_id, $this->table_num) :
					Db::record(get_label('game'),  $sql . ' AND g.game_num = ?', $this->event_id, $this->table_num, $this->game_num);
					
				$feature_flags = GAME_FEATURE_MASK_ALL;
				$this->video_id = NULL;
				$this->flags = false;
				$this->civ_odds = -1; // for the future calculate it when roles are shown
			}
		}
		
		if ($this->id > 0)
		{
			list (
				$this->user_id, $this->event_id, $this->event_name, $this->event_flags, $this->event_icon, $this->timezone, $this->event_time, $this->tournament_id, $this->tournament_name, $this->tournament_flags, $this->tournament_icon, $this->round_num, 
				$this->club_id, $this->club_name, $this->club_flags, $this->club_icon, $this->address_id, $this->address, $this->address_flags, $this->address_icon, 
				$this->moder_id, $this->moder_name, $this->moder_icon, $this->event_moder_nickname, $this->event_moder_icon, $this->tournament_moder_icon, $this->club_moder_icon,
				$this->civ_odds, $this->video_id, $this->flags, $json, $this->game_num, $this->table_num, $feature_flags) =
			Db::record(
				get_label('game'),
				'SELECT g.user_id, e.id, ne.name, e.flags, e.icon, ct.timezone, e.start_time, t.id, nt.name, t.flags, t.icon, e.round,' .
				' c.id, nc.name, c.flags, c.icon, a.id, na.name, a.flags, a.icon,' .
				' m.id, nm.name, m.icon, eu.nickname, eu.icon, tu.icon, cu.icon,' .
				' g.civ_odds, g.video_id, g.flags, g.json, g.game_num, g.table_num, g.feature_flags' .
					' FROM games g' .
					' JOIN events e ON e.id = g.event_id' .
					' JOIN names ne ON ne.id = e.name_id AND (ne.langs & '.$_lang.') <> 0' .
					' LEFT OUTER JOIN tournaments t ON t.id = g.tournament_id' .
					' LEFT OUTER JOIN names nt ON nt.id = t.name_id AND (nt.langs & '.$_lang.') <> 0' .
					' JOIN clubs c ON c.id = g.club_id' . 
					' JOIN names nc ON nc.id = c.name_id AND (nc.langs & '.$_lang.') <> 0' .
					' JOIN addresses a ON a.id = e.address_id' .
					' JOIN names na ON na.id = a.name_id AND (na.langs & '.$_lang.') <> 0' .
					' JOIN cities ct ON ct.id = a.city_id' .
					' JOIN users m ON m.id = g.moderator_id' .
					' JOIN names nm ON nm.id = m.name_id AND (nm.langs & '.$_lang.') <> 0'.
					' LEFT OUTER JOIN event_regs eu ON eu.user_id = m.id AND eu.event_id = g.event_id' .
					' LEFT OUTER JOIN tournament_regs tu ON tu.user_id = m.id AND tu.tournament_id = g.tournament_id' .
					' LEFT OUTER JOIN club_regs cu ON cu.user_id = m.id AND cu.club_id = g.club_id' .
					' WHERE g.id = ?',
				$this->id);
			$this->url_params = '?game_id=' . $this->id;
		}
		else
		{
			$this->url_params = '?event_id=' . $this->event_id . '&table_num=' . $this->table_num . '&game_num=' . $this->game_num;
		}
			
		$this->is_editor = is_permitted(PERMISSION_OWNER | PERMISSION_CLUB_REFEREE | PERMISSION_EVENT_REFEREE | PERMISSION_TOURNAMENT_REFEREE, $this->user_id, $this->club_id, $this->event_id, $this->tournament_id);
		if ($this->is_editor && isset($_REQUEST['show_all']))
		{
			$this->show_all = '&show_all';
			$this->tournament_flags &= ~(TOURNAMENT_HIDE_TABLE_MASK | TOURNAMENT_HIDE_BONUS_MASK);
		}

		// The objections to the game: a game still being played has none, and its tab is not there.
		$this->objections_count = 0;
		if ($this->id > 0)
		{
			list ($this->objections_count) = Db::record(get_label('objection'), 'SELECT count(*) FROM objections WHERE game_id = ? AND objection_id IS NULL', $this->id);
		}
		else if ($this->view == VIEW_OBJECTIONS)
		{
			$this->view = VIEW_GENERAL;
		}

		// See include/table_hiding.php: a game is hidden by the round it is played in and by
		// its tour.
		$this->hide_bonus = is_game_hidden(bonus_hiding($this->tournament_id, $this->tournament_flags), $this->round_num, $this->game_num);
		
		$this->player_pic =
			new Picture(USER_EVENT_PICTURE, 
			new Picture(USER_TOURNAMENT_PICTURE,
			new Picture(USER_CLUB_PICTURE,
			new Picture(USER_PICTURE))));
		$this->event_pic = new Picture($this->tournament_id == NULL ? EVENT_PICTURE : TOURNAMENT_PICTURE);
		$this->address_pic = new Picture(ADDRESS_PICTURE);
		
		$this->game = new Game($json, $feature_flags);
		
		if (!isset($this->moder_id) && isset($this->game->data->moderator->id))
		{
			list ($this->moder_id, $this->moder_name, $this->moder_icon, $this->event_moder_nickname, $this->event_moder_icon, $this->tournament_moder_icon, $this->club_moder_icon) = Db::record(get_label('user'), 
				'SELECT u.id, nu.name, u.icon, eu.nickname, eu.icon, tu.icon, cu.icon'.
				' FROM users u'.
				' JOIN names nu ON nu.id = u.name_id AND (nu.langs & '.$_lang.') <> 0'.
				' LEFT OUTER JOIN event_regs eu ON eu.user_id = u.id AND eu.event_id = ?' .
				' LEFT OUTER JOIN tournament_regs tu ON tu.user_id = u.id AND tu.tournament_id = ?' .
				' LEFT OUTER JOIN club_regs cu ON cu.user_id = u.id AND cu.club_id = ?' .
				' WHERE u.id = ?',
				$this->event_id, $this->tournament_id, $this->club_id, $this->game->data->moderator->id);
		}
		
		if ($this->game->flags & GAME_FEATURE_FLAG_TIME_ESTIMATED)
		{
			// an imported game: only the day is known, its hour and length were made up
			$this->start_time = format_date($this->game->data->startTime, $this->timezone, false);
			$this->duration = '<span title="' . get_label('The time of this game is not known.') . '">&mdash;</span>';
		}
		else
		{
			$this->start_time = format_date($this->game->data->startTime, $this->timezone, true);
			$this->duration = '';
			if (isset($this->game->data->endTime))
			{
				$this->duration = format_time($this->game->data->endTime - $this->game->data->startTime);
			}
		}
		$this->lang = get_lang_by_code($this->game->data->language);
		// "rating": false in the json is a game out of competition; whether it is a rating game is worked
		// out from its players and kept in the flags. A game that is not saved yet is neither.
		$this->is_counted = isset($this->game->data->rating) ? $this->game->data->rating : true;
		$this->is_rating = ($this->flags !== false) && ($this->flags & GAME_FLAG_RATING) != 0;
		
		$this->result = 0;
		if (isset($this->game->data->winner))
		{
			if ($this->game->data->winner == 'maf')
			{
				$this->result = GAME_RESULT_MAFIA;
			}
			else if ($this->game->data->winner == 'civ')
			{
				$this->result = GAME_RESULT_TOWN;
			}
			else if ($this->game->data->winner == 'tie')
			{
				$this->result = GAME_RESULT_TIE;
			}
		}
		
		if ($this->flags & GAME_FLAG_CANCELED)
		{
			$this->_title = '<s>' . $this->generate_title() . '</s> <big><span style="color:blue;">' . get_label('Game canceled') . '.</span></big>';
		}
		else
		{
			$this->_title = $this->generate_title();
		}
		
		// Players
		$plist = '';
		$delim = '';
		foreach ($this->game->data->players as $player)
		{
			if (isset($player->id) && $player->id > 0)
			{
				$plist .= $delim . $player->id;
				$delim = ',';
			}
		}
		
		$this->my_user_id = 0;
		$this->players = array();
		if (!empty($plist))
		{
			$query = new DbQuery(
				'SELECT u.id, nu.name, u.icon, eu.nickname, eu.icon, tu.icon, cu.icon' . 
					' FROM users u' .
					' JOIN events e ON e.id = ?'.
					' JOIN names nu ON nu.id = u.name_id AND (nu.langs & '.$_lang.') <> 0'.
					' LEFT OUTER JOIN event_regs eu ON eu.user_id = u.id AND eu.event_id = e.id' . 
					' LEFT OUTER JOIN tournament_regs tu ON tu.user_id = u.id AND tu.tournament_id = e.tournament_id' . 
					' LEFT OUTER JOIN club_regs cu ON cu.user_id = u.id AND cu.club_id = e.club_id' . 
					' WHERE u.id IN (' . $plist . ')', $this->event_id);
			while ($row = $query->next())
			{
				$players[$row[0]] = $row;
				$uid = (int)$row[0];
				$this->players[$uid] = $row;
				if (!is_null($_profile) && $_profile->user_id == $uid)
				{
					$this->my_user_id = $uid;
				}
			}
		}
		
		// Find next and prev games
		$this->url_base = 'view_game.php';
		$separator = '?';
		$condition = new SQL();
		if (isset($_REQUEST['event_id']))
		{
			$event_id = (int)$_REQUEST['event_id'];
			$condition->add(' AND g.event_id = ?', $event_id);
			$this->url_base .= $separator . 'event_id=' . $event_id;
			$separator = '&';
			if (isset($_REQUEST['table']))
			{
				$table_num = (int)$_REQUEST['table'];
				$condition->add(' AND g.table_num = ?', $table_num);
				$this->url_base .= $separator . 'table=' . $table_num;
			}
		}
		
		if (isset($_REQUEST['tournament_id']))
		{
			$tournament_id = (int)$_REQUEST['tournament_id'];
			$condition->add(' AND g.tournament_id = ?', $tournament_id);
			$this->url_base .= $separator . 'tournament_id=' . $tournament_id;
			$separator = '&';
		}
		
		if (isset($_REQUEST['series_id']))
		{
			$series_id = (int)$_REQUEST['series_id'];
			$subseries_csv = get_subseries_csv($series_id);
			$condition->add(' AND g.tournament_id IN (SELECT tournament_id FROM series_tournaments WHERE series_id IN ('.$subseries_csv.'))');
			$this->url_base .= $separator . 'series_id=' . $series_id;
			$separator = '&';
		}
		
		if (isset($_REQUEST['league_id']))
		{
			$league_id = (int)$_REQUEST['league_id'];
			$condition->add(' AND g.tournament_id IN (SELECT st.tournament_id FROM series_tournaments st JOIN series s ON s.id = st.series_id WHERE s.league_id = ?)', $league_id);
			$this->url_base .= $separator . 'league_id=' . $league_id;
			$separator = '&';
		}
		
		if (isset($_REQUEST['address_id']))
		{
			$address_id = (int)$_REQUEST['address_id'];
			$condition->add(' AND g.event_id IN (SELECT id FROM events WHERE address_id = ?)', $address_id);
			$this->url_base .= $separator . 'address_id=' . $address_id;
			$separator = '&';
		}
		
		if (isset($_REQUEST['club_id']))
		{
			$club_id = (int)$_REQUEST['club_id'];
			$condition->add(' AND g.club_id = ?', $club_id);
			$this->url_base .= $separator . 'club_id=' . $club_id;
			$separator = '&';
		}
		
		if (isset($_REQUEST['user_id']))
		{
			$user_id = (int)$_REQUEST['user_id'];
			// From the games of a player (user_games.php) narrowed to their role or to their wins or losses.
			$player_condition = new SQL(' AND g.id IN (SELECT p.game_id FROM players p WHERE p.user_id = ?', $user_id);
			if (isset($_REQUEST['roles']))
			{
				$player_condition->add(get_roles_condition((int)$_REQUEST['roles']));
			}
			if (isset($_REQUEST['won']))
			{
				$player_condition->add((int)$_REQUEST['won'] ? ' AND p.won > 0' : ' AND p.won = 0');
			}
			$player_condition->add(')');
			$condition->add($player_condition);
			$this->url_base .= $separator . 'user_id=' . $user_id;
			$separator = '&';
		}
		
		if (isset($_REQUEST['moderator_id']))
		{
			$moderator_id = (int)$_REQUEST['moderator_id'];
			$condition->add(' AND g.moderator_id = ?', $moderator_id);
			$this->url_base .= $separator . 'moderator_id=' . $moderator_id;
			$separator = '&';
		}
		
		// The filters of the list the game was opened from - with video, the result, the dates and the
		// rest (games_list_url()) - so that the previous and the next game are of that list.
		games_list_condition($condition);

		$this->url_base .= $separator . 'id=';
		$this->prev_game_id = $this->next_game_id = 0;
		// The games before and after are found by when this one ended, and a game still being played (one of
		// current_games) has not ended yet: it has no endTime, and no games before and after it either.
		// Among the games that ended at the same time the order is by id, as in the lists: with <= and >=
		// two such games were each other's previous and next.
		$end_time = NULL;
		if (isset($this->game->data->endTime))
		{
			// The end of the row the lists are sorted by, for a game whose json says another time.
			$query = new DbQuery('SELECT end_time FROM games WHERE id = ?', $this->id);
			if ($row = $query->next())
			{
				list($end_time) = $row;
			}
		}
		if (!is_null($end_time))
		{
			$query = new DbQuery('SELECT g.id FROM games g WHERE (g.end_time < ? OR (g.end_time = ? AND g.id < ?))', $end_time, $end_time, $this->id, $condition);
			$query->add(' ORDER BY g.end_time DESC, g.id DESC');
			if ($row = $query->next())
			{
				list($this->prev_game_id) = $row;
			}

			$query = new DbQuery('SELECT g.id FROM games g WHERE (g.end_time > ? OR (g.end_time = ? AND g.id > ?))', $end_time, $end_time, $this->id, $condition);
			$query->add(' ORDER BY g.end_time, g.id');
			if ($row = $query->next())
			{
				list($this->next_game_id) = $row;
			}
		}

		if ($this->next_game_id > 0)
		{
			$this->on_delete = 'goTo({"id":' . $this->next_game_id . '});';
		}
		else if ($this->prev_game_id > 0)
		{
			$this->on_delete = 'goTo({"id":' . $this->prev_game_id . '});';
		}
		else
		{
			$back_url = get_back_page();
			if (empty($back_url))
			{
				$back_url = 'games.php';
			}
			$this->on_delete = 'goTo("' . $back_url . '");';
		}
		
	}
	
	private function show_bonus($bonus, $comment)
	{
		if (is_numeric($bonus))
		{
			if ($bonus > 0)
			{
				echo '<td align="right" title="' . $comment . '"><big><b>+' . $bonus . '</b></big></td>';
			}
			else if ($bonus < 0)
			{
				echo '<td align="right" title="' . $comment . '"><big><b>' . $bonus . '</b></big></td>';
			}
		}
		else if ($bonus == 'bestPlayer')
		{
			echo '<td align="right" width="24" title="' . $comment . '"><img src="images/best_player.png"></td>';
		}
		else if ($bonus == 'bestMove')
		{
			echo '<td align="right" width="24" title="' . $comment . '"><img src="images/best_move.png"></td>';
		}
		else if ($bonus == 'worstMove')
		{
			echo '<td align="right" width="24" title="' . get_label('Auto-bonus removed') . ': ' . $comment . '"><img src="images/worst_move.png"></td>';
		}
	}
	
	// How many warnings and how many technical fouls a player ended the game with. Either is
	// written down as a count or as the list of the times it happened, depending on how much
	// the game recorded - see the feature flags of the log.
	private function count_fouls($fouls)
	{
		if (!isset($fouls))
		{
			return 0;
		}
		return is_array($fouls) ? count($fouls) : (int)$fouls;
	}

	// The marks the round view of this page already uses for them: a tick for a warning, a cross
	// for a technical foul, one after another with nothing between them. Empty when the player
	// collected neither, so that a caller can leave the whole line out.
	private function fouls_html($player)
	{
		$html = '';
		$warnings = $this->count_fouls(isset($player->warnings) ? $player->warnings : NULL);
		$tech_fouls = $this->count_fouls(isset($player->techFouls) ? $player->techFouls : NULL);
		if ($warnings > 0)
		{
			$html .= '<span title="' . get_label('Warnings') . '">' . str_repeat('✔', $warnings) . '</span>';
		}
		if ($tech_fouls > 0)
		{
			$html .= '<span title="' . get_label('Technical fouls') . '">' . str_repeat('✘', $tech_fouls) . '</span>';
		}
		return $html;
	}

	private function show_player_html($num)
	{
		$player = $this->game->data->players[$num-1];
		echo '<table class="transp" width="100%"><tr><td width="54"><a href="javascript:viewPlayer(' . $num . ')">';
		if (isset($player->id) && isset($this->players[$player->id]))
		{
			list($player_id, $player_name, $player_icon, $event_player_nickname, $event_player_icon, $tournament_player_icon, $club_player_icon) = $this->players[$player->id];
			if ($player_name != $player->name)
			{
				$player_name = $player->name . ' (' . $player_name . ')';
			}
			
			$this->player_pic->
				set($player_id, $event_player_nickname, 0, $event_player_icon, 'e' . $this->event_id)->
				set($player_id, $player_name, 0, $tournament_player_icon, 't' . $this->tournament_id)->
				set($player_id, $player_name, 0, $club_player_icon, 'c' . $this->club_id)->
				set($player_id, $player_name, 0, $player_icon);
			$this->player_pic->show(ICONS_DIR, false, 48);
			echo '</a>';
		}
		else
		{
			echo '<img src="images/icons/user_null.png" width="48" height="48">';
			$player_name = '';
			if (isset($player->name))
			{
				$player_name = $player->name;
			}
		}
		echo '</a></td><td><a href="javascript:viewPlayer(' . $num . ')">' . $player_name . '</a></td><td align="right"';

		$comment = isset($player->comment) ? str_replace('"', '&quot;', $player->comment) : '';
		if (isset($player->bonus) && (!$this->hide_bonus || $this->my_user_id == $player->id))
		{
			if (is_array($player->bonus))
			{
				foreach ($player->bonus as $bonus)
				{
					$this->show_bonus($bonus, $comment);
				}
			}
			else
			{
				$this->show_bonus($player->bonus, $comment);
			}
		}
		echo '</td>';
		if ($this->is_editor)
		{
			echo '<td width="40" align="center"><button class="icon" onclick="';
			if ($this->id > 0)
			{
				echo 'gameBonus(' . $this->id . ', ' . $num . ')';
			}
			else
			{
				echo 'currentGameBonus(' . $this->event_id . ', ' . $this->table_num . ', ' . $this->game_num . ', ' . $num . ')';
			}
			echo '" title="' . get_label('Set bonus for [0]', $player_name) . '">' . PageBase::icon('award') . '</button></td>';
		}
		echo '</tr></table>';
	}
	
	// The heading of the game on the band, as the heading of a tournament: where it was played, its
	// table and number, how it ended; its facts in a line under it; the games before and after it
	// beside it with the menu "≡" of what can be done with it; its views as the tabs.
	protected function show_title()
	{
		if (is_null($this->tournament_id))
		{
			$h = new EntityHeader($this->short_title(), $this->event_name, 'event.php?bck=1&id=' . $this->event_id);
			$this->event_pic->set($this->event_id, $this->event_name, $this->event_flags, $this->event_icon);
		}
		else
		{
			$h = new EntityHeader($this->short_title(), $this->tournament_name . ': ' . $this->event_name, 'tournament.php?bck=1&id=' . $this->tournament_id);
			$this->event_pic->set($this->tournament_id, $this->tournament_name, $this->tournament_flags, $this->tournament_icon);
		}
		$event_pic = $this->event_pic;
		$h->art = card_art($event_pic, $this->event_name);

		// A canceled game says so first and loud; its result is crossed out - it counts nowhere -, and that
		// it is not rated goes without saying.
		$canceled = ($this->flags & GAME_FLAG_CANCELED) != 0;
		$sub = '';
		if ($canceled)
		{
			$sub .= '<span class="chip canceled">' . PageBase::icon('ban') . get_label('Game canceled') . '</span>';
			$h->off = true;
		}
		$void = $canceled ? ' void' : '';
		switch ($this->result)
		{
			case GAME_RESULT_TOWN:
				$sub .= '<span class="chip win-town' . $void . '">' . get_label('Town wins~result') . '</span>';
				break;
			case GAME_RESULT_MAFIA:
				$sub .= '<span class="chip win-maf' . $void . '">' . get_label('Mafia wins~result') . '</span>';
				break;
			case GAME_RESULT_TIE:
				$sub .= '<span class="chip' . $void . '">' . get_label('Tie') . '</span>';
				break;
		}
		if (!$this->is_counted)
		{
			$sub .= '<span class="chip">' . get_label('out of competition') . '</span>';
		}
		if ($this->flags !== false && !$this->is_rating && !$canceled)
		{
			$sub .= '<span class="chip">' . get_label('non-rating') . '</span>';
		}
		$h->sub = $sub;

		$this->club_pic->set($this->club_id, $this->club_name, $this->club_flags, $this->club_icon);
		$h->fact('users', '<a href="club_main.php?bck=1&id=' . $this->club_id . '">' . $this->club_name . '</a>');
		if (!is_null($this->tournament_id))
		{
			$h->fact('trophy', '<a href="tournament.php?bck=1&id=' . $this->tournament_id . '">' . $this->tournament_name . '</a>');
		}
		$h->fact('cal', '<a href="event.php?bck=1&id=' . $this->event_id . '">' . $this->event_name . '</a>');
		$h->fact('pin', '<a href="address_info.php?bck=1&id=' . $this->address_id . '">' . $this->address . '</a>');
		if (isset($this->moder_id))
		{
			$h->fact('user', get_label('Referee') . ': <a href="user_info.php?bck=1&id=' . $this->moder_id . '">' . $this->moder_name . '</a>');
		}
		$when = $this->start_time;
		if (!empty($this->duration))
		{
			$when .= ' · ' . $this->duration;
		}
		$h->fact('status', $when);
		$h->fact('lang', get_short_lang_str($this->lang));
		if ($this->civ_odds >= 0 && $this->civ_odds <= 1)
		{
			$odds = number_format($this->civ_odds * 100, 1) . '%';
			$text = get_label('The chances to win for the town estimated by [0] before the game were [1].', PRODUCT_NAME, $odds);
			$h->fact('coin', '<span class="odds" title="' . $text . '">' . get_label('Civs odds') . ': ' . $odds .
				'<span class="odds-bar"><span style="width:' . round($this->civ_odds * 100) . '%"></span></span></span>');
		}
		if ($this->video_id != NULL)
		{
			$h->fact('video', '<a href="javascript:mr.watchGameVideo(' . $this->id . ')">' . get_label('Video') . '</a>');
		}

		// The games before and after it, in the list it was opened from.
		$side = '';
		if ($this->prev_game_id > 0)
		{
			$side .= '<a class="btn game-step" href="javascript:goTo({id:' . $this->prev_game_id . '})" title="' . get_label('Previous game') . '">' . PageBase::icon('chev-l') . '<span>' . get_label('Previous game') . '</span></a>';
		}
		if ($this->next_game_id > 0)
		{
			$side .= '<a class="btn game-step" href="javascript:goTo({id:' . $this->next_game_id . '})" title="' . get_label('Next game') . '"><span>' . get_label('Next game') . '</span>' . PageBase::icon('chev-r') . '</a>';
		}
		if ($side != '')
		{
			$h->side = '<div class="game-steps">' . $side . '</div>';
		}

		// What can be done with the game: under "≡", see manage_menu(). The objections are not here: all
		// of them is in their tab.
		$actions = '';
		if ($this->id > 0 && $this->is_editor)
		{
			$actions .= '<button class="icon" onclick="mr.editGame(' . $this->id . ')" title="' . get_label('Edit game [0]', $this->id) . '">' . PageBase::icon('edit') . '</button>';
			if ($this->video_id == NULL)
			{
				$actions .= '<button class="icon" onclick="mr.setGameVideo(' . $this->id . ')" title="' . get_label('Add game [0] video', $this->id) . '">' . PageBase::icon('video') . '</button>';
			}
			else
			{
				$actions .= '<button class="icon" onclick="mr.setGameVideo(' . $this->id . ')" title="' . get_label('Change game [0] video', $this->id) . '">' . PageBase::icon('video') . '</button>';
				$actions .= '<button class="icon" onclick="mr.deleteVideo(' . $this->video_id . ', \'' . get_label('Are you sure you want to remove video from the game [0]?', $this->id) . '\')" title="' . get_label('Remove game [0] video', $this->id) . '">' . PageBase::icon('video') . '</button>';
			}
			$actions .= '<button class="icon" onclick="deleteGame(' . $this->id . ')" title="' . get_label('Delete game [0]', $this->id) . '">' . PageBase::icon('trash') . '</button>';
		}
		$h->actions = $actions;

		$this->show_entity_header($h, array());

		// The views of the game, as the tabs of an entity.
		$views = array(
			VIEW_GENERAL => get_label('General info'),
			VIEW_LOG => get_label('Log'),
			VIEW_ROUND => get_label('Per round'),
			VIEW_PLAYER => get_label('Per player'),
			VIEW_RULES => get_label('Rules'));
		if ($this->id > 0)
		{
			// How many there are, beside the name of the tab: an objection should not wait unseen.
			$views[VIEW_OBJECTIONS] = get_label('Objections') . ($this->objections_count > 0 ? '<span class="tab-n">' . $this->objections_count . '</span>' : '');
		}
		echo '<nav class="tabs"><div class="tabs-inner">';
		foreach ($views as $view => $text)
		{
			echo '<a href="javascript:goTo({view:' . $view . '})"' . ($this->view == $view ? ' aria-current="page"' : '') . '><span>' . $text . '</span></a>';
		}
		echo '</div></nav>';
	}

	// The name of the game on its own: its table and number.
	private function short_title()
	{
		$game_num = is_null($this->game_num) ? ('#' . $this->id) : $this->game_num;
		if (is_null($this->table_num))
		{
			return get_label('Game [0]', $game_num);
		}
		return get_label('Table [0]', $this->table_num) . ', ' . mb_strtolower(get_label('Game [0]', $game_num), 'UTF-8');
	}

	// Over every tab of a canceled game: what it means, and the objection it was canceled by, if it was.
	private function show_canceled_notice()
	{
		$text = '<b>' . get_label('Game canceled') . '.</b> ' . get_label('As if it was not played: it is in no stats and no ratings, and does not count in its game day and tournament.');
		$query = new DbQuery('SELECT IFNULL(objection_id, id) FROM objections WHERE game_id = ? AND accept = ' . OBJECTION_ACCEPT_CANCEL . ' ORDER BY id LIMIT 1', $this->id);
		if ($row = $query->next())
		{
			$by = get_label('Canceled by the objection #[0].', $row[0]);
			if ($this->view != VIEW_OBJECTIONS)
			{
				$by = '<a href="#" onclick="goTo({view:' . VIEW_OBJECTIONS . '}); return false;">' . $by . '</a>';
			}
			$text .= ' ' . $by;
		}
		echo '<div class="game-note is-canceled">' . PageBase::icon('ban') . '<span>' . $text . '</span></div>';
	}

	// Over every tab of a game that is not in the ratings: why. A game is a rating one when all ten at the
	// table are rating players - see update_game_rating_flag() in include/game_ratings.php. Worked out when
	// the page is shown, not written down anywhere: whether a player is a rating one moves when games are
	// added before theirs (an imported tournament), and what was written would stop being true.
	private function show_non_rating_notice()
	{
		global $_lang;

		$text = '<b>' . get_label('Non-rating game.') . '</b> ' .
			get_label('Only the games where all ten players are rating players go into the ratings. A player becomes one having played [0] games on the site, or with their first game in a tournament.', RATING_PLAYER_GAMES);

		// The seats whose players are not registered on the site
		$seats = array();
		$ids = array();
		foreach ($this->game->data->players as $i => $player)
		{
			if (isset($player->id) && $player->id > 0)
			{
				$ids[(int)$player->id] = $i + 1;
			}
			else
			{
				$seats[] = $i + 1;
			}
		}
		if (count($seats) > 0)
		{
			$text .= ' ' . get_label('Seats where the player is not registered on the site: [0].', implode(', ', $seats));
		}

		// The players who were not rating players yet when the game was played, with the number of the games
		// they had on the site by then, this one included. The players table holds only the games that were
		// not canceled - so does the count of RATING_PLAYER_GAMES.
		if (count($ids) > 0)
		{
			$not_yet = array();
			$query = new DbQuery(
				'SELECT u.id, nu.name, p.number,' .
				' (SELECT COUNT(*) FROM players p1 WHERE p1.user_id = u.id AND (p1.game_end_time < p.game_end_time OR (p1.game_end_time = p.game_end_time AND p1.game_id <= p.game_id)))' .
				' FROM players p' .
				' JOIN users u ON u.id = p.user_id' .
				' JOIN names nu ON nu.id = u.name_id AND (nu.langs & ' . $_lang . ') <> 0' .
				' WHERE p.game_id = ? AND (u.rating_since IS NULL OR u.rating_since > p.game_end_time)' .
				' ORDER BY p.number', $this->id);
			while ($row = $query->next())
			{
				list($user_id, $user_name, $seat, $games) = $row;
				$not_yet[] = get_label('[0] (seat [1], games on the site: [2])', '<a href="user_info.php?bck=1&id=' . $user_id . '">' . $user_name . '</a>', (int)$seat, (int)$games);
			}
			if (count($not_yet) > 0)
			{
				$text .= ' ' . get_label('Not rating players yet: [0].', implode(', ', $not_yet));
			}
		}
		echo '<div class="game-note">' . PageBase::icon('status') . '<span>' . $text . '</span></div>';
	}

	// A notice over the game: it or its bonus points are hidden until the tournament ends.
	private function show_hidden_notice($text)
	{
		echo '<div class="game-note">' . PageBase::icon('status') . '<span>' . $text . '</span>';
		if ($this->is_editor)
		{
			echo '<button type="button" class="btn" onclick="goTo({show_all: null})">' . get_label('Show all about this game.') . '</button>';
		}
		echo '</div>';
	}

	protected function show_body()
	{
		global $_profile;

		if ($this->flags & GAME_FLAG_CANCELED)
		{
			$this->show_canceled_notice();
		}
		else if ($this->flags !== false && !$this->is_rating)
		{
			$this->show_non_rating_notice();
		}

		if (($this->tournament_flags & TOURNAMENT_FLAG_FINISHED) == 0)
		{
			$hidden = is_game_hidden(table_hiding($this->tournament_id, $this->tournament_flags), $this->round_num, $this->game_num);
			if ($hidden)
			{
				if ($this->my_user_id <= 0)
				{
					$this->show_hidden_notice(get_label('This game is hidden until the tournament ends.'));
					return;
				}
				$this->hide_bonus = true;
			}
			if ($this->hide_bonus)
			{
				$this->show_hidden_notice(get_label('Bonus points are hidden for this game until the tournament ends.'));
			}
		}

		switch ($this->view)
		{
		case VIEW_GENERAL:
			$this->show_general();
			break;
		case VIEW_LOG:
			$this->show_log();
			break;
		case VIEW_ROUND:
			$this->show_round();
			break;
		case VIEW_PLAYER:
			$this->show_player();
			break;
		case VIEW_MR_POINTS:
			$this->show_mr_points();
			break;
		case VIEW_MR_POINTS_LOG:
			$this->show_mr_points_log();
			break;
		case VIEW_RULES:
			$this->show_game_rules();
			break;
		case VIEW_OBJECTIONS:
			$this->show_objections();
			break;
		}
		echo '<section class="comments-sec"><div id="comments"></div></section>';
	}

	// The rules the game was played by - those written into it, not the rules its event or club has
	// now. Shorter by default: what a game is told apart by is the choice made in each option, not
	// the whole text of the rules around it.
	private function show_game_rules()
	{
		$view = RULES_VIEW_SHORT;
		if (isset($_REQUEST['rules_view']))
		{
			$view = min(max((int)$_REQUEST['rules_view'], RULES_VIEW_FULL), RULES_VIEW_SHORTEST);
		}
		echo '<div class="toolbar">' . card_seg(array(
			array(card_url(array('rules_view' => RULES_VIEW_FULL)), get_label('detailed'), $view == RULES_VIEW_FULL),
			array(card_url(array('rules_view' => NULL)), get_label('shorter'), $view == RULES_VIEW_SHORT),
			array(card_url(array('rules_view' => RULES_VIEW_SHORTEST)), get_label('shortest'), $view == RULES_VIEW_SHORTEST)), get_label('Game Rules')) . '</div>';
		show_rules(upgrade_rules_code($this->game->get_rules()), $view);
	}

	// The objections to the results of the game, each with what is written under it. Whoever is logged in
	// files one from their own account; the referees of the game answer and decide - accept it, canceling
	// the game or not, or decline it -, a declined one may be appealed once. Who may do what is in
	// include/objection.php.
	private function show_objections()
	{
		global $_lang, $_profile;

		$me = is_null($_profile) ? 0 : $_profile->user_id;
		if ($me > 0)
		{
			echo '<div class="toolbar"><button type="button" class="btn" onclick="createObjection(' . $this->id . ')" title="' . get_label('File an objection to the game [0] results.', $this->id) . '">' . PageBase::icon('alert') . '<span>' . get_label('File an objection') . '</span></button></div>';
		}

		$threads = array();
		$query = new DbQuery(
			'SELECT o.id, o.timestamp, o.objection_id, o.accept, u.id, nu.name, u.icon, o.message' .
			' FROM objections o' .
			' JOIN users u ON u.id = o.user_id' .
			' JOIN names nu ON nu.id = u.name_id AND (nu.langs & ' . $_lang . ') <> 0' .
			' WHERE o.game_id = ?' .
			' ORDER BY o.timestamp, o.id', $this->id);
		while ($row = $query->next())
		{
			$o = new stdClass();
			list ($o->id, $o->timestamp, $o->parent_id, $o->accept, $o->user_id, $o->user_name, $o->user_icon, $o->message) = $row;
			if (is_null($o->parent_id))
			{
				$o->replies = array();
				$threads[$o->id] = $o;
			}
			else if (isset($threads[$o->parent_id]))
			{
				$threads[$o->parent_id]->replies[] = $o;
			}
		}

		if (count($threads) == 0)
		{
			echo '<p class="empty">' . get_label('No objections to this game.') . '</p>';
			return;
		}

		$judge = objection_judge($me, objection_game($this->id));
		$user_pic = new Picture(USER_PICTURE);
		echo '<div class="objections">';
		foreach ($threads as $o)
		{
			$messages = array_merge(array($o), $o->replies);
			$status = objection_status($messages);
			switch ($status)
			{
				case OBJECTION_ACCEPTED:
					$class = 'is-accepted';
					$chip = $this->objection_accepted_chip(OBJECTION_ACCEPT);
					foreach ($messages as $m)
					{
						if ($m->accept == OBJECTION_ACCEPT_CANCEL)
						{
							$chip = $this->objection_accepted_chip(OBJECTION_ACCEPT_CANCEL);
							break;
						}
					}
					break;
				case OBJECTION_DECLINED:
					$class = 'is-declined';
					$chip = '<span class="chip obj-declined">' . get_label('declined~objection') . '</span>';
					break;
				case OBJECTION_FINAL:
					$class = 'is-declined';
					$chip = '<span class="chip obj-declined">' . get_label('declined finally~objection') . '</span>';
					break;
				case OBJECTION_APPEALED:
					$class = 'is-waiting';
					$chip = '<span class="chip">' . ($judge->has_appeal_referees ? get_label('appealed to the chief and the video referees') : get_label('appealed, waiting for a decision')) . '</span>';
					break;
				default:
					$class = 'is-waiting';
					$chip = '<span class="chip">' . get_label('waiting for a decision') . '</span>';
					break;
			}
			echo '<article class="objection ' . $class . '">';
			$this->show_objection_message($user_pic, $messages, $o, $chip, $me);
			if (count($o->replies) > 0)
			{
				echo '<div class="obj-replies">';
				foreach ($o->replies as $reply)
				{
					$chip = '';
					if ($reply->accept > 0)
					{
						$chip = $this->objection_accepted_chip($reply->accept);
					}
					else if ($reply->accept < 0)
					{
						$chip = '<span class="chip obj-declined">' . get_label('declined~objection') . '</span>';
					}
					$this->show_objection_message($user_pic, $messages, $reply, $chip, $me);
				}
				echo '</div>';
			}

			switch (objection_write_mode($messages, $me, $judge))
			{
				case OBJECTION_WRITE_DECIDE:
				case OBJECTION_WRITE_REPLY:
					echo '<div class="obj-actions"><button type="button" class="btn" onclick="replyObjection(' . $o->id . ')">' . PageBase::icon('reply') . '<span>' . get_label('Reply') . '</span></button></div>';
					break;
				case OBJECTION_WRITE_APPEAL:
					echo '<div class="obj-actions"><button type="button" class="btn" onclick="replyObjection(' . $o->id . ')" title="' . get_label('An objection can be appealed only once. If it is declined again, the decision is final.') . '">' . PageBase::icon('alert') . '<span>' . get_label('Appeal') . '</span></button></div>';
					break;
			}
			echo '</article>';
		}
		echo '</div>';
	}

	// The mark of an accepted objection: accepting it and canceling the game are two decisions.
	private function objection_accepted_chip($accept)
	{
		if ($accept == OBJECTION_ACCEPT_CANCEL)
		{
			return '<span class="chip obj-accepted">' . get_label('accepted, the game is canceled') . '</span>';
		}
		return '<span class="chip obj-accepted">' . get_label('accepted~objection') . '</span>';
	}

	// One message of the objections: the objection, an answer to it or the appeal - who, when, what was
	// decided ($chip), and the words. Its author changes or deletes it while it is the last one.
	private function show_objection_message($user_pic, $messages, $o, $chip, $me)
	{
		$is_reply = !is_null($o->parent_id);
		if (!$is_reply)
		{
			$what = get_label('Objection #[0]', $o->id);
		}
		else if ($o->is_appeal)
		{
			$what = get_label('Appeal of the objection #[0]', $o->parent_id);
		}
		else
		{
			$what = get_label('Response to the objection #[0]', $o->parent_id);
		}
		echo '<div class="obj-msg">';
		echo '<div class="obj-head">';
		echo '<a class="who" href="user_info.php?bck=1&id=' . $o->user_id . '">' . card_avatar($user_pic, $o->user_id, $o->user_name, $o->user_icon) . '<span class="who-txt"><span class="who-name">' . $o->user_name . '</span>';
		echo '<span class="who-sub">' . $what . ' · ' . format_date($o->timestamp, $this->timezone, true) . '</span></span></a>';
		echo $chip;

		if (objection_can_change($messages, $o->id, $me))
		{
			$items = array();
			if ($is_reply)
			{
				$items[] = array('editObjection(' . $o->id . ')', 'edit.png', get_label('Edit response to the objection #[0].', $o->parent_id));
				$items[] = array('deleteObjection(' . $o->id . ', \'' . get_label('Are you sure you want to delete response to the objection #[0]?', $o->parent_id) . '\')', 'delete.png', get_label('Delete response to the objection #[0].', $o->parent_id));
			}
			else
			{
				$items[] = array('editObjection(' . $o->id . ')', 'edit.png', get_label('Edit objection #[0].', $o->id));
				$items[] = array('deleteObjection(' . $o->id . ', \'' . get_label('Are you sure you want to delete objection #[0]?', $o->id) . '\')', 'delete.png', get_label('Delete objection #[0].', $o->id));
			}
			echo '<span class="obj-menu">' . card_row_menu($items) . '</span>';
		}
		echo '</div>';
		echo '<div class="obj-text">' . nl2br(htmlspecialchars(stripslashes($o->message), ENT_QUOTES, 'UTF-8')) . '</div>';
		echo '</div>';
	}

	// The bonus of a player as it is shown in the table: points with their sign, or the mark of the
	// best player, the best move, a removed auto-bonus.
	private function bonus_html($bonus, $comment)
	{
		if (is_numeric($bonus))
		{
			if ($bonus == 0)
			{
				return '';
			}
			return '<span class="bonus' . ($bonus < 0 ? ' minus' : '') . '" title="' . $comment . '">' . ($bonus > 0 ? '+' : '') . $bonus . '</span>';
		}
		switch ($bonus)
		{
			case 'bestPlayer':
				return '<img src="images/best_player.png" title="' . get_label('Best player') . ($comment != '' ? ': ' . $comment : '') . '" alt="">';
			case 'bestMove':
				return '<img src="images/best_move.png" title="' . get_label('Best move') . ($comment != '' ? ': ' . $comment : '') . '" alt="">';
			case 'worstMove':
				return '<img src="images/worst_move.png" title="' . get_label('Auto-bonus removed') . ': ' . $comment . '" alt="">';
		}
		return '';
	}

	// How the player left the game, in words: "in night 2", "four warnings in round 3".
	private function death_text($player)
	{
		if (!isset($player->death))
		{
			return '';
		}
		$death_round = -1;
		$death_type = '';
		if (is_numeric($player->death))
		{
			$death_round = $player->death;
		}
		else if (is_string($player->death))
		{
			$death_type = $player->death;
		}
		else if (isset($player->death->round))
		{
			$death_round = $player->death->round;
		}
		if (isset($player->death->type))
		{
			$death_type = $player->death->type;
		}

		switch ($death_type)
		{
		case DEATH_TYPE_GIVE_UP:
			return get_label('gave up [0]', $death_round >= 0 ? get_label('in round [0]', $death_round) : '' );
		case DEATH_TYPE_WARNINGS:
			return get_label('four warnings [0]', $death_round >= 0 ? get_label('in round [0]', $death_round) : '' );
		case DEATH_TYPE_TECH_FOULS:
			return get_label('two technical fouls [0]', $death_round >= 0 ? get_label('in round [0]', $death_round) : '' );
		case DEATH_TYPE_KICK_OUT:
			return get_label('kicked out [0]', $death_round >= 0 ? get_label('in round [0]', $death_round) : '' );
		case DEATH_TYPE_TEAM_KICK_OUT:
			return get_label('team defeat [0]', $death_round >= 0 ? get_label('in round [0]', $death_round) : '' );
		case DEATH_TYPE_NIGHT:
			return get_label('in night [0]', $death_round >= 0 ? $death_round : '' );
		case DEATH_TYPE_DAY:
			return get_label('in day [0]', $death_round >= 0 ? $death_round : '' );
		}
		if ($death_round > 0)
		{
			return get_label('[0] round', $death_round);
		}
		return get_label('Killed');
	}

	// The ten players as a table of the new look: the number, the player, the role, the fouls, how
	// they left the game and their bonus. The rows of the mafia are dark, as the side they play.
	function show_general()
	{
		$comment = '';
		if (!$this->hide_bonus)
		{
			if (isset($this->game->data->comment))
			{
				$comment = str_replace("\n", '<br>', $this->game->data->comment);
			}
			for ($i = 1; $i <= 10; ++$i)
			{
				$player = $this->game->data->players[$i-1];
				if (!isset($player->comment) || empty($player->comment))
				{
					continue;
				}
				if (!empty($comment))
				{
					$comment .= '<br>';
				}
				$comment .= $i . ': ' . $player->comment;
			}
		}
		else if ($this->my_user_id > 0)
		{
			for ($i = 1; $i <= 10; ++$i)
			{
				$player = $this->game->data->players[$i-1];
				if ($player->id == $this->my_user_id && isset($player->comment) && !empty($player->comment))
				{
					$comment = $i . ': ' . $player->comment;
					break;
				}
			}
		}
		if (!empty($comment))
		{
			echo '<div class="game-comment">' . $comment . '</div>';
		}

		echo '<div class="sheet"><table class="tbl game-players"><thead><tr>';
		echo '<th class="num">#</th><th>' . get_label('Player') . '</th><th>' . get_label('Role') . '</th>';
		echo '<th class="p3" title="' . get_label('Warnings') . '"></th><th class="p2">' . get_label('Killed') . '</th><th class="num">' . get_label('Bonus') . '</th>';
		if ($this->is_editor)
		{
			echo '<th></th>';
		}
		echo '</tr></thead><tbody>';
		for ($i = 1; $i <= 10; ++$i)
		{
			$player = $this->game->data->players[$i-1];
			$role = isset($player->role) ? $player->role : 'civ';
			echo '<tr class="role-' . $role . (isset($player->death) ? ' is-out' : '') . '"><td class="num"><b>' . $i . '</b></td><td>';

			// The player: the picture of the event, the tournament, the club or their own.
			if (isset($player->id) && isset($this->players[$player->id]))
			{
				list($player_id, $player_name, $player_icon, $event_player_nickname, $event_player_icon, $tournament_player_icon, $club_player_icon) = $this->players[$player->id];
				if ($player_name != $player->name)
				{
					$player_name = $player->name . ' (' . $player_name . ')';
				}
				$this->player_pic->
					set($player_id, $event_player_nickname, 0, $event_player_icon, 'e' . $this->event_id)->
					set($player_id, $player_name, 0, $tournament_player_icon, 't' . $this->tournament_id)->
					set($player_id, $player_name, 0, $club_player_icon, 'c' . $this->club_id)->
					set($player_id, $player_name, 0, $player_icon);
				$avatar = card_avatar_of($this->player_pic, $player_id, $player_name, '');
			}
			else
			{
				$player_name = isset($player->name) ? $player->name : '';
				$avatar = '<span class="av t5" aria-hidden="true">' . $i . '</span>';
			}
			echo '<a class="who" href="javascript:viewPlayer(' . $i . ')">' . $avatar . '<span class="who-txt"><span class="who-name">' . $player_name . '</span></span></a></td>';

			switch ($role)
			{
				case 'sheriff':
					echo '<td><span class="role sheriff"><img src="images/sheriff.png" alt="">' . get_label('sheriff') . '</span></td>';
					break;
				case 'don':
					echo '<td><span class="role don"><img src="images/don.png" alt="">' . get_label('don') . '</span></td>';
					break;
				case 'maf':
					echo '<td><span class="role maf"><img src="images/maf.png" alt="">' . get_label('mafia') . '</span></td>';
					break;
				default:
					echo '<td><span class="role civ">' . get_label('civilian') . '</span></td>';
					break;
			}
			echo '<td class="p3 fouls">' . $this->fouls_html($player) . '</td>';
			echo '<td class="p2 dim">' . $this->death_text($player) . '</td>';

			echo '<td class="num bonuses">';
			$player_comment = isset($player->comment) ? str_replace('"', '&quot;', $player->comment) : '';
			if (isset($player->bonus) && (!$this->hide_bonus || $this->my_user_id == $player->id))
			{
				$bonuses = is_array($player->bonus) ? $player->bonus : array($player->bonus);
				foreach ($bonuses as $bonus)
				{
					echo $this->bonus_html($bonus, $player_comment);
				}
			}
			echo '</td>';
			if ($this->is_editor)
			{
				$onclick = $this->id > 0 ?
					'gameBonus(' . $this->id . ', ' . $i . ')' :
					'currentGameBonus(' . $this->event_id . ', ' . $this->table_num . ', ' . $this->game_num . ', ' . $i . ')';
				echo '<td class="tb-btns">' . card_row_menu(array(array($onclick, 'award.png', get_label('Set bonus for [0]', $player_name)))) . '</td>';
			}
			echo '</tr>';
		}
		echo '</tbody></table></div>';
	}

	// What happened in the game, in the words include/game_log.php puts it in - the same words
	// a text broadcast shows while it is still being played. Only the table around the lines is
	// this page's own, with the heading of each day and night leading to it.
	function show_log()
	{
		$options = new stdClass();
		$options->player = function ($num) { return get_player_number_html($this->game, $num); };

		$first = true;
		foreach (game_log_sections($this->game, $options) as $section)
		{
			if ($first)
			{
				echo '<table class="bordered light" width="100%">';
				$first = false;
			}
			else
			{
				echo '</ul></td></tr>';
			}

			if ($section->is_night)
			{
				echo '<tr class="dark"><td><a href="javascript:viewNight(' . $section->round . ')"><b>' . get_label('Night [0]', $section->round) . '</b></a><ul>';
			}
			else
			{
				echo '<tr><td valign="top"><a href="javascript:viewDay(' . $section->round . ')"><b>' . get_label('Day [0]', $section->round) . '</b></a><ul>';
			}

			foreach ($section->lines as $line)
			{
				echo '<li>' . $line . '</li>';
			}
		}
		if (!$first)
		{
			echo '</ul></td></tr></table>';
		}
	}

	function show_round()
	{
		$is_day = isset($_REQUEST['day']);
		// Opened with no round asked for, the view starts at the beginning of the game - night 0 -
		// rather than at the -1 that means "none" everywhere else on the page.
		if ($this->round < 0)
		{
			$this->round = 0;
		}

		if ($is_day)
		{
			$start = new stdClass();
			$start->round = $this->round;
			$start->time = GAMETIME_DAY_START;
			
			$end = new stdClass();
			$end->round = $this->round + 1;
			$end->time = GAMETIME_SHOOTING;
		}
		else
		{
			$start = new stdClass();
			$start->round = $this->round;
			$start->time = GAMETIME_SHOOTING;
			
			$end = new stdClass();
			$end->round = $this->round;
			$end->time = GAMETIME_DAY_START;
		}
		
		echo '<table class="transp" width="100%"><tr><td width="48">';
		if ($is_day)
		{
			echo '<button class="icon" onclick="goTo({day:undefined})">' . PageBase::icon('chev-l') . '</button>';
		}
		else if ($this->round > 0)
		{
			echo '<button class="icon" onclick="goTo({day:1,round:' . ($this->round - 1) . '})">' . PageBase::icon('chev-l') . '</button>';
		}
		echo '</td><td align="center"><h3>';
		if ($is_day)
		{
			echo get_label('Day [0].', $this->round);
		}
		else
		{
			echo get_label('Night [0].', $this->round);
		}
		echo '</h3></td><td align="right" width="48">';
		if ($this->game->compare_gametimes($this->game->get_last_gametime(true), $end) >= 0)
		{
			if ($is_day)
			{
				echo '<button class="icon" onclick="goTo({day:undefined,round:' . ($this->round + 1) . '})">' . PageBase::icon('chev-r') . '</button>';
			}
			else
			{
				echo '<button class="icon" onclick="goTo({day:1})">' . PageBase::icon('chev-r') . '</button>';
			}
		}
		echo '</td></tr></table>';
		
		
		echo '<table class="bordered light" width="100%">';
		// The column names of the round, as the dark bar every other table of the site wears -
		// class="header" was the old grey-green one, and nothing draws it any more. The two
		// columns the players stand in are headed by nothing, so the cell over them is empty
		// rather than missing: a row that is a cell short is a row the browser has to guess at.
		echo '<tr class="th" align="center"><td colspan="2"></td>';
		if ($is_day)
		{
			echo '<td width="80">' . get_label('Nominated') . '</td><td width="80">' . get_label('Voted') . '</td>';
		}
		else if ($this->round > 0)
		{
			echo '<td width="80">' . get_label('Shot') . '</td><td width="80">' . get_label('Checked') . '</td>';
		}
		else
		{
			echo '<td width="160">' . get_label('Arranged') . '</td>';
		}
		echo '<td width="100">' . get_label('Warnings') . '</td><td width="100">' . get_label('Killed') . '</td><td width="36">' . get_label('Role') . '</td></tr>';
		for ($i = 1; $i <= 10; ++$i)
		{
			$player = $this->game->data->players[$i-1];
			$death_time = $this->game->get_player_death_time($i);
			$dead_already = $death_time != NULL && $this->game->compare_gametimes($death_time, $start) < 0;
			if ($dead_already)
			{
				echo '<tr class="darker"><td width="20" class="darkest" align="center">' . $i . '</td>';
			}
			else
			{
				echo '<tr><td width="20" class="darker" align="center">' . $i . '</td>';
			}
			
			echo '<td>';
			$this->show_player_html($i);
			echo '</td>';
			
			if ($is_day)
			{
				echo '<td align="center">';
				if (isset($player->nominating[$this->round]))
				{
					echo $player->nominating[$this->round];
				}
				echo '</td>';
				
				echo '<td align="center">';
				if (isset($player->voting[$this->round]))
				{
					if (is_array($player->voting[$this->round]))
					{
						$delim = '';
						foreach ($player->voting[$this->round] as $vote)
						{
							echo $delim;
							$delim = ', ';
							if (is_bool($vote))
							{
								echo get_label('kill');
							}
							else
							{
								echo $vote;
							}
						}
					}
					else
					{
						echo $player->voting[$this->round];
					}
				}
				echo '</td>';
			}
			else if ($this->round > 0)
			{
				echo '<td align="center">';
				if (isset($player->shooting[$this->round - 1]))
				{
					echo $player->shooting[$this->round - 1];
				}
				echo '</td>';
				
				echo '<td align="center">';
				if (isset($player->role))
				{
					if ($player->role == 'don')
					{
						for ($j = 0; $j < 10; ++$j)
						{
							$p = $this->game->data->players[$j];
							if (isset($p->don) && $p->don == $this->round)
							{
								echo $j + 1;
								break;
							}
						}
					}
					else if ($player->role == 'sheriff')
					{
						for ($j = 0; $j < 10; ++$j)
						{
							$p = $this->game->data->players[$j];
							if (isset($p->sheriff) && $p->sheriff == $this->round)
							{
								echo $j + 1;
								break;
							}
						}
					}
				}
				echo '</td>';
			}
			else 
			{
				echo '<td align="center">';
				if (isset($player->arranged))
				{
					echo get_label('In round [0]', $player->arranged);
				}
				echo '</td>';
			}
			
			echo '<td>';
			if (isset($player->warnings))
			{
				$prev_rounds = 0;
				$this_round = 0;
				if (is_numeric($player->warnings))
				{
					$prev_rounds = $player->warnings;
				}
				else foreach ($player->warnings as $warning)
				{
					if ($this->game->compare_gametimes($warning, $start) < 0)
					{
						++$prev_rounds;
					}
					else if ($this->game->compare_gametimes($warning, $end) < 0)
					{
						++$this_round;
					}
				}
				echo '<big><table class="transp" width="100%"><tr><td>';
				for ($j = 0; $j < $prev_rounds; ++$j)
				{
					echo '✔';
				}
				echo '</td><td align="right">';
				for ($j = 0; $j < $this_round; ++$j)
				{
					echo '✔';
				}
				echo '</td></tr></table></big>';
			}
			if (isset($player->techFouls))
			{
				$prev_rounds = 0;
				$this_round = 0;
				if (is_numeric($player->techFouls))
				{
					$prev_rounds = $player->techFouls;
				}
				else foreach ($player->techFouls as $techFoul)
				{
					if ($this->game->compare_gametimes($techFoul, $start) < 0)
					{
						++$prev_rounds;
					}
					else if ($this->game->compare_gametimes($techFoul, $end) < 0)
					{
						++$this_round;
					}
				}
				echo '<big><table class="transp" width="100%"><tr><td>';
				for ($j = 0; $j < $prev_rounds; ++$j)
				{
					echo '✘';
				}
				echo '</td><td align="right">';
				for ($j = 0; $j < $this_round; ++$j)
				{
					echo '✘';
				}
				echo '</td></tr></table></big>';
			}
			echo '</td>';
			
			echo '<td>';
			if ($dead_already || $this->game->compare_gametimes($death_time, $end) < 0)
			{
				echo '<table class="transp"><tr><td width="30"><img src="images/dead.png" width="24" height="24"></td><td>';
				$death_round = -1;
				$death_type = '';
				if (isset($player->death))
				{
					if (is_numeric($player->death))
					{
						$death_round = $player->death;
					}
					else if (is_string($player->death))
					{
						$death_type = $player->death;
					}
					else 
					{
						if (isset($player->death->round))
						{
							$death_round = $player->death->round;
						}
						if (isset($player->death->type))
						{
							$death_type = $player->death->type;
						}
					}
				}
				
				switch ($death_type)
				{
				case DEATH_TYPE_GIVE_UP:
					echo get_label('gave up [0]', $death_round >= 0 ? get_label('in round [0]', $death_round) : '' );
					break;
				case DEATH_TYPE_WARNINGS:
					echo get_label('four warnings [0]', $death_round >= 0 ? get_label('in round [0]', $death_round) : '' );
					break;
				case DEATH_TYPE_TECH_FOULS:
					echo get_label('two technical fouls [0]', $death_round >= 0 ? get_label('in round [0]', $death_round) : '' );
					break;
				case DEATH_TYPE_KICK_OUT:
					echo get_label('kicked out [0]', $death_round >= 0 ? get_label('in round [0]', $death_round) : '' );
					break;
				case DEATH_TYPE_TEAM_KICK_OUT:
					echo get_label('team defeat [0]', $death_round >= 0 ? get_label('in round [0]', $death_round) : '' );
					break;
				case DEATH_TYPE_NIGHT:
					echo get_label('in night [0]', $death_round >= 0 ? $death_round : '' );
					break;
				case DEATH_TYPE_DAY:
					echo get_label('in day [0]', $death_round >= 0 ? $death_round : '' );
					break;
				default:
					if ($death_round > 0)
					{
						echo get_label('[0] round', $player->death);
					}
					break;
				}
				echo '</td></tr></table>';
			}
			echo '</td>';
			
			echo '<td align="center">';
			if (isset($player->role))
			{
				switch ($player->role)
				{
					case 'sheriff':
						echo '<img src="images/sheriff.png" title="' . get_label('sheriff') . '" style="opacity: 0.5;">';
						break;
					case 'don':
						echo '<img src="images/don.png" title="' . get_label('don') . '" style="opacity: 0.5;">';
						break;
					case 'maf':
						echo '<img src="images/maf.png" title="' . get_label('mafia') . '" style="opacity: 0.5;">';
						break;
				}
			}
			echo '</td>';
			
			echo '</tr>';
		}
		echo '</table>';
	}

	function show_player()
	{
		global $_lang, $_profile;
		
		$this->player_num = min(max($this->player_num,1),10);
		
		echo '<table class="transp" width="100%"><tr>';
		if ($this->player_num > 1)
		{
			echo '<td><button class="icon" onclick="goTo({player_num:'.($this->player_num-1).'})" title="' . get_label('Player #[0]', $this->player_num - 1) . '">' . PageBase::icon('chev-l') . '</button></td>';
		}
		if ($this->player_num < 10)
		{
			echo '<td align="right"><button class="icon" onclick="goTo({player_num:'.($this->player_num+1).'})" title="' . get_label('Player #[0]', $this->player_num + 1) . '">' . PageBase::icon('chev-r') . '</button></td>';
		}
		echo '</tr></table>';
		
		$player = $this->game->data->players[$this->player_num-1];
		$player_id = 0;
		$full_player_name = isset($player->name) ? $player->name : '';
		$player_name = '<b>' . $full_player_name . '</b>';
		$player_icon = NULL;
		if (isset($player->id) && $player->id > 0)
		{
			list($player_id, $pname, $player_icon, $event_player_nickname, $event_player_icon, $tournament_player_icon, $club_player_icon) = Db::record(get_label('user'), 
				'SELECT u.id, nu.name, u.icon, eu.nickname, eu.icon, tu.icon, cu.icon' . 
					' FROM users u' .
					' JOIN names nu ON nu.id = u.name_id AND (nu.langs & '.$_lang.') <> 0'.
					' JOIN events e ON e.id = ?' . 
					' LEFT OUTER JOIN event_regs eu ON eu.user_id = u.id AND eu.event_id = e.id' . 
					' LEFT OUTER JOIN tournament_regs tu ON tu.user_id = u.id AND tu.tournament_id = e.tournament_id' . 
					' LEFT OUTER JOIN club_regs cu ON cu.user_id = u.id AND cu.club_id = e.club_id' . 
					' WHERE u.id = ?', $this->event_id, $player->id);
			if (empty($player_name))
			{
				$full_player_name = $player_name = $pname;
			}
			else if ($pname != $full_player_name)
			{
				$full_player_name .= ' (' . $pname . ')';
			}
		}
		if (empty($player_name))
		{
			$full_player_name = $player_name = $this->player_num;
		}
		
		if (isset($_REQUEST['show_all']) && 
			is_permitted(PERMISSION_CLUB_MANAGER | PERMISSION_TOURNAMENT_MANAGER | PERMISSION_CLUB_REFEREE | PERMISSION_TOURNAMENT_REFEREE, $club_id, $tournament_id))
		{
			$this->tournament_flags &= ~(TOURNAMENT_HIDE_TABLE_MASK | TOURNAMENT_HIDE_BONUS_MASK);
		}
		
		$show_bonus = true;
		if (($this->tournament_flags & TOURNAMENT_FLAG_FINISHED) == 0 && ($_profile == NULL || $_profile->user_id != $player_id))
		{
			if (is_game_hidden(table_hiding($this->tournament_id, $this->tournament_flags), $this->round_num, $this->game_num))
			{
				return;
			}
			$show_bonus = !is_game_hidden(bonus_hiding($this->tournament_id, $this->tournament_flags), $this->round_num, $this->game_num);
		}
		
		// A fixed height, and everything hung from the top of it: the lines under the picture
		// come and go - a player with no warnings has one line fewer - and the block would
		// otherwise shift up and down as one steps from player to player.
		echo '<table class="bordered" width="100%"><tr height="200"><td width="1" valign="top">';
		if ($player_id > 0)
		{
			$user_pic =
				new Picture(USER_EVENT_PICTURE, 
				new Picture(USER_TOURNAMENT_PICTURE,
				new Picture(USER_CLUB_PICTURE,
				new Picture(USER_PICTURE))));
			$user_pic->
				set($player_id, $event_player_nickname, 0, $event_player_icon, 'e' . $this->game->data->eventId)->
				set($player_id, $full_player_name, 0, $tournament_player_icon, 't' . (isset($this->game->data->tournamentId) ? $this->game->data->tournamentId : ''))->
				set($player_id, $full_player_name, 0, $club_player_icon, 'c' . $this->game->data->clubId)->
				set($player_id, $full_player_name, 0, $player_icon);
			echo '<a href="user_info.php?bck=1&id=' . $player_id . '">';
			$user_pic->show(TNAILS_DIR, false);
			echo '</a>';
		}
		else
		{
			echo '<img src="images/tnails/user.png">';
		}
		echo '</td><td align="center" valign="top"><h3><p>' . get_label('Number [0]', $this->player_num) . '</p><p>' . $full_player_name . '</p><p>';
		if (!isset($player->role) || $player->role == 'civ')
		{
			echo get_label('Civilian') . '</p><p><img src="images/civ.png" title="' . get_label('sheriff') . '" style="opacity: 0.5;">';
		}
		else if ($player->role == 'sheriff')
		{
			echo get_label('Sheriff') . '</p><p><img src="images/sheriff.png" title="' . get_label('don') . '" style="opacity: 0.5;"> ';
		}
		else if ($player->role == 'maf')
		{
			echo get_label('Mafia') . '</p><p><img src="images/maf.png" title="' . get_label('mafia') . '" style="opacity: 0.5;"> ';
		}
		else if ($player->role == 'don')
		{
			echo get_label('Don') . '</p><p><img src="images/don.png" title="' . get_label('don') . '" style="opacity: 0.5;"> ';
		}
		echo '</p>';

		// What the player collected over the game, on the line under their role. The log below
		// says when each of them happened; this is the total, which is what decides whether
		// they left the game over it - four warnings or two technical fouls.
		$fouls = $this->fouls_html($player);
		if ($fouls != '')
		{
			echo '<p>' . get_label('Warnings') . ': ' . $fouls . '</p>';
		}
		echo '</h3></td></tr>';

		if ($show_bonus)
		{
			if (isset($player->bonus))
			{
				$comment = isset($player->comment) ? str_replace('"', '&quot;', $player->comment) : '';
				echo '<tr><td align="center">';
				echo '<table class="transp"><tr>';
				if (is_array($player->bonus))
				{
					foreach ($player->bonus as $bonus)
					{
						$this->show_bonus($bonus, $comment);
					}
				}
				else
				{
					$this->show_bonus($player->bonus, $comment);
				}
				echo '</tr></table>';
				echo '</td><td>';
				if (isset($player->comment))
				{
					echo '<i>' . $player->comment . '</i></td></tr>';
				}	
				echo '</td></tr>';
			}
			else if (isset($player->comment))
			{
				echo '<tr><td colspan="2"><i>' . $player->comment . '</i></td></tr>';
			}
		}

		$alive = array(true, true, true, true, true, true, true, true, true, true);
		$maf_alive = 3;
		$civ_alive = 7;
		$warnings = array(0, 0, 0, 0, 0, 0, 0, 0, 0, 0);
		$techFouls = array(0, 0, 0, 0, 0, 0, 0, 0, 0, 0);
		$round = -1;
		$is_night = true;
		$actions = $this->game->get_actions();
		$players = $this->game->data->players;
		
		// Game
		foreach ($actions as $action)
		{
			$action_text = NULL;
			switch ($action->action)
			{
				case GAME_ACTION_ARRANGEMENT:
					if (isset($player->role) && $player->role == 'don')
					{
						$arrangement = '';
						for ($i = 0; $i < count($action->players); ++$i)
						{
							if ($i > 0)
							{
								$arrangement .= get_label(', then ');
							}
							$arrangement .= get_player_number_html($this->game, $action->players[$i]);
						}
						$action_text = get_label('[0] statically arranges [1].', $player_name, $arrangement);
					}
					else
					{
						for ($i = 0; $i < count($action->players); ++$i)
						{
							if ($action->players[$i] == $this->player_num)
							{
								break;
							}
						}
						if ($i < count($action->players))
						{
							$action_text = get_label('[0] is statically arranged for night [1].', $player_name, $i + 1);
						}
					}
					break;
				case GAME_ACTION_LEAVING:
					$alive[$action->player-1] = false;
					$p = $players[$action->player-1];
					$is_maf = false;
					if (isset($p->role) && ($p->role == 'maf' || $p->role == 'don'))
					{
						$is_maf = true;
						--$maf_alive;
					}
					else
					{
						--$civ_alive;
					}
					if ($action->player == $this->player_num)
					{
						$info = '';
						if ($maf_alive <= 0)
						{
							$info = get_label('Town wins.');
						}
						else if ($maf_alive >= $civ_alive)
						{
							$info = get_label('Mafia wins.');
						}
						else
						{
							for ($i = 0; $i < 10; ++$i)
							{
								if (!$alive[$i])
								{
									continue;
								}
								if (!empty($info))
								{
									$info .= ', ';
								}
								$info .= get_player_number_html($this->game, $i + 1);
							}
							$info = get_label('[0] are still playing.', $info);
						}
						if (isset($player->death) && isset($player->death->type))
						{
							switch ($player->death->type)
							{
								case DEATH_TYPE_GIVE_UP:
									$action_text = get_label('[0] gives up and leaves the game [2]. [1]', $player_name, $info, $this->game->get_gametime_text($action));
									break;
								case DEATH_TYPE_WARNINGS:
									$action_text = get_label('[0] gets fourth warning and leaves the game. [1]', $player_name, $info);
									break;
								case DEATH_TYPE_TECH_FOULS:
									$action_text = get_label('[0] gets the second technical foul and leaves the game. [1]', $player_name, $info);
									break;
								case DEATH_TYPE_KICK_OUT:
									$action_text = get_label('[0] is kicked out from the game [2]. [1]', $player_name, $info, $this->game->get_gametime_text($action));
									break;
								case DEATH_TYPE_TEAM_KICK_OUT:
									$action_text = get_label('[0] is kicked out from the game with team defeat [2]. [1]', $player_name, $is_maf ? get_label('Town wins.') : get_label('Mafia wins.'), $this->game->get_gametime_text($action));
									break;
								case DEATH_TYPE_NIGHT:
									$action_text = get_label('[0] is shot and leaves the game. [1]', $player_name, $info);
									break;
								case DEATH_TYPE_DAY:
									$action_text = get_label('[0] is voted out and leaves the game. [1]', $player_name, $info);
									break;
								default:
									$action_text = get_label('[0] leaves the game. [1]', $player_name, $info);
									break;
							}
						}
						else
						{
							$action_text = get_label('[0] leaves the game. [1]', $player_name, $info);
						}
					}
					break;
				case GAME_ACTION_KILL_ALL:
					$is_voter = false;
					foreach ($action->votes as $v)
					{
						if ($v == $this->player_num)
						{
							$is_voter = true;
							break;
						}
					}
					
					$noms = '';
					foreach ($action->nominees as $n)
					{
						if (!empty($noms))
						{
							$noms .= ', ';
						}
						$noms .= get_player_number_html($this->game, $n);
					}
					
					if ($is_voter)
					{
						$action_text = get_label('[0] votes to kill all [1]', $player_name, $noms);
					}
					else
					{
						$action_text = get_label('[0] does not vote to kill all [1]', $player_name, $noms);
					}
					break;
				case GAME_ACTION_ON_RECORD:
					if ($action->speaker == $this->player_num)
					{
						$r = '';
						foreach ($action->record as $rec)
						{
							if (!empty($r))
							{
								$r .= ', ';
							}
							
							if ($rec < 0)
							{
								$r .= get_label('[0] black', get_player_number_html($this->game, -$rec));
							}
							else
							{
								$r .= get_label('[0] red', get_player_number_html($this->game, $rec));
							}
						}
						$action_text = get_label('[0] leaves on record: [1]', $player_name, $r);
					}
					else foreach ($action->record as $rec)
					{
						if ($this->player_num == abs($rec))
						{
							if ($rec > 0)
							{
								$action_text = get_label('[0] leaves [1] red', get_player_number_html($this->game, $action->speaker), $player_name);
							}
							else
							{
								$action_text = get_label('[0] leaves [1] black', get_player_number_html($this->game, $action->speaker), $player_name);
							}
							break;
						}
					}
					break;
				case GAME_ACTION_WARNING:
					if ($action->player == $this->player_num)
					{
						switch (++$warnings[$action->player-1])
						{
							case 2:
								$action_text = get_label('[0] gets second warning [1].', $player_name, $this->game->get_gametime_text($action));
								break;
							case 3:
								$action_text = get_label('[0] gets third warning [1].', $player_name, $this->game->get_gametime_text($action));
								break;
							case 4:
								$action_text = get_label('[0] gets fourth warning [1].', $player_name, $this->game->get_gametime_text($action));
								break;
							default:
								$action_text = get_label('[0] gets a warning [1].', $player_name, $this->game->get_gametime_text($action));
								break;
						}
					}
					break;
				case GAME_ACTION_TECH_FOUL:
					if ($action->player == $this->player_num)
					{
						switch (++$techFouls[$action->player-1])
						{
							case 2:
								$action_text = get_label('[0] gets the second technical foul [1].', $player_name, $this->game->get_gametime_text($action));
								break;
							default:
								$action_text = get_label('[0] gets a technical foul [1].', $player_name, $this->game->get_gametime_text($action));
								break;
						}
					}
					break;
				case GAME_ACTION_DON:
					if (isset($player->role) && $player->role == 'don')
					{
						$action_text = get_label('[0] checks [1].', $player_name, get_player_number_html($this->game, $action->player));
					}
					else if ($action->player == $this->player_num)
					{
						$action_text = get_label('[0] is checked by don.', $player_name, get_player_number_html($this->game, $action->player), isset($players[$action->player-1]->role) && $players[$action->player-1]->role == 'sheriff' ? get_label('Finds the sheriff') : get_label('Not the sheriff'));
					}
					break;
				case GAME_ACTION_SHERIFF:
					if (isset($player->role) && $player->role == 'sheriff')
					{
						$action_text = get_label('[0] checks [1].', $player_name, get_player_number_html($this->game, $action->player));
					}
					else if ($action->player == $this->player_num)
					{
						$action_text = get_label('[0] is checked by sheriff.', $player_name, get_player_number_html($this->game, $action->player), isset($players[$action->player-1]->role) && $players[$action->player-1]->role == 'sheriff' ? get_label('Finds the sheriff') : get_label('Not the sheriff'));
					}
					break;
					break;
				case GAME_ACTION_LEGACY:
					if ($action->player == $this->player_num)
					{
						if (is_array($action->legacy))
						{
							$legacy = '';
							foreach ($action->legacy as $leg)
							{
								if (!empty($legacy))
								{
									$legacy .= ', ';
								}
								$legacy .= get_player_number_html($this->game, $leg);
							}
							$action_text = get_label('[0] leaves the legacy [1].', $player_name, $legacy);
						}
						else
						{
							$action_text = get_label('[0] leaves [1] mafs in the legacy.', $player_name, (int)$action->legacy);
						}
					}
					break;
				case GAME_ACTION_NOMINATING:
					if ($action->speaker == $this->player_num)
					{
						$action_text = get_label('[0] nominates [1].', $player_name, get_player_number_html($this->game, $action->nominee));
					}
					else if ($action->nominee == $this->player_num)
					{
						$action_text = get_label('[0] nominates [1].', get_player_number_html($this->game, $action->speaker), $player_name);
					}
					break;
				case GAME_ACTION_VOTING:
					if ($action->nominee == $this->player_num)
					{
						switch (count($action->votes))
						{
							case 0:
								$action_text = get_label('No one votes for [0].', get_player_number_html($this->game, $action->nominee));
								break;
							case 1:
								$action_text = get_label('Only [0] votes for [1].', get_player_number_html($this->game, $action->votes[0]), $player_name);
								break;
							default:
								$voters = '';
								foreach ($action->votes as $vote)
								{
									if (!empty($voters))
									{
										$voters .= ', ';
									}
									$voters .= get_player_number_html($this->game, $vote);
								}
								$action_text = get_label('[0] vote for [1].', $voters, $player_name);
						}
					}
					else
					{
						$output = false;
						$voters = '';
						foreach ($action->votes as $vote)
						{
							if ($vote == $this->player_num)
							{
								$output = true;
							}
							else
							{
								if (!empty($voters))
								{
									$voters .= ', ';
								}
								$voters .= get_player_number_html($this->game, $vote);
							}
						}
						if ($output)
						{
							if (empty($voters))
							{
								$action_text = get_label('[0] votes for [1] alone.', $player_name, get_player_number_html($this->game, $action->nominee));
							}
							else
							{
								$action_text = get_label('[0] with [1] vote for [2].', $player_name, $voters, get_player_number_html($this->game, $action->nominee));
							}
						}
					}
					break;
				case GAME_ACTION_SHOOTING:
					if (!is_array($action->shooting))
					{
						if ($action->shooting == $this->player_num)
						{
							$action_text = get_label('Mafia shoots [0].', $player_name);
						}
					}
					else if (count($action->shooting) == 1)
					{
						$shooting = key($action->shooting);
						if (!empty($shooting))
						{
							if ($shooting == $this->player_num)
							{
								$action_text = get_label('Mafia shoots [0].', $player_name);
							}
							else foreach ($action->shooting[$shooting] as $shooter)
							{
								if ($shooter == $this->player_num)
								{
									$shooters_count = count($action->shooting[$shooting]);
									switch ($shooters_count)
									{
										case 1:
											$action_text = get_label('[0] kills [1].', $player_name, get_player_number_html($this->game, $shooting));
											break;
										case 2:
											$action_text = get_label('[0] with [2] other maf kills [1].', $player_name, get_player_number_html($this->game, $shooting), $shooters_count - 1);
											break;
										default:
											$action_text = get_label('[0] with [2] other mafs kills [1].', $player_name, get_player_number_html($this->game, $shooting), $shooters_count - 1);
											break;
									}
									break;
								}
							}
						}
					}
					else
					{
						$miss_details = '';
						foreach ($action->shooting as $victim => $shot)
						{
							if ($victim == $this->player_num)
							{
								if (count($shot) == 1)
								{
									$action_text = get_label('[0] shoots [1] but misses.', get_player_number_html($this->game, $shot[0]), $player_name);
								}
								else
								{
									$action_text = get_label('[0] and [1] shoot [2] but miss.', get_player_number_html($this->game, $shot[0]), get_player_number_html($this->game, $shot[1]), $player_name);
								}
							}
							else
							{
								foreach ($shot as $shooter)
								{
									if ($shooter == $this->player_num)
									{
										$action_text = get_label('[0] shoots [1] but misses.', $player_name, get_player_number_html($this->game, $victim));
										break;
									}
								}
							}
						}
					}
					break;
			}
			
			if (is_null($action_text))
			{
				continue;
			}
			
			$night = Game::is_night($action);
			if ($action->round != $round || $is_night != $night)
			{
				if ($round >= 0)
				{
					echo '</ul>';
				}
				if ($night)
				{
					echo '</td></tr><tr class="dark"><td colspan="2"><a href="javascript:viewNight(' . $action->round . ')"><b>' . get_label('Night [0]', $action->round) . '</b></a><ul>';
				}
				else
				{
					echo '</td></tr><tr class="light"><td colspan="2" valign="top"><a href="javascript:viewDay(' . $action->round . ')"><b>' . get_label('Day [0]', $action->round) . '</b></a><ul>';
				}
				$round = $action->round;
				$is_night = $night;
			}
			
			echo '<li>' . $action_text . '</li>';
		}
		if ($round >= 0)
		{
			echo '</ul>';
		}
		echo '</td></tr></table>';
	}
	
	function show_player_pic($i)
	{
		$player = $this->game->data->players[$i];
		if (isset($player->id) && isset($this->players[$player->id]))
		{
			list($player_id, $player_name, $player_icon, $event_player_nickname, $event_player_icon, $tournament_player_icon, $club_player_icon) = $this->players[$player->id];
			if ($player_name != $player->name)
			{
				$player_name = $player->name . ' (' . $player_name . ')';
			}
			
			$this->player_pic->
				set($player_id, $event_player_nickname, 0, $event_player_icon, 'e' . $this->event_id)->
				set($player_id, $player_name, 0, $tournament_player_icon, 't' . $this->tournament_id)->
				set($player_id, $player_name, 0, $club_player_icon, 'c' . $this->club_id)->
				set($player_id, $player_name, 0, $player_icon);
			$this->player_pic->show(ICONS_DIR, false, 48);
			echo '</a>';
		}
		else
		{
			echo '<img src="images/icons/user_null.png" width="48" height="48">';
			$player_name = '';
			if (isset($player->name))
			{
				$player_name = $player->name;
			}
		}
		echo '<br><b>' . ($i + 1) . '</b>';
	}

	function show_mr_points()
	{
		$p = $this->game->get_mafiaratings_points();
		// print_json($p->red_stats);
		// print_json($p->black_stats);
		// echo 'black_scale = ' . $p->black_scale . '<br>';
		// echo 'black_shift = ' . $p->black_shift . '<br>';
		
		echo '<p><table class="bordered light" width="100%">';
		echo '<tr class="darker"><td width="64"></td>';
		for ($i = 0; $i < 10; ++$i)
		{
			echo '<td width="64" align="center"';
			if ($this->game->is_maf($i+1))
			{
				echo ' class="darkest"';
			}
			echo '>';
			$this->show_player_pic($i);
			echo '</td>';
		}
		echo '<td align="center"><b>'.get_label('Sum').'</b></td></tr>';
		
		for ($i = 0; $i < 10; ++$i)
		{
			$normal = '';
			$highlight = ' class="darker"';
			if ($this->game->is_maf($i+1))
			{
				$highlight = ' class="darkest"';
				$normal = ' class="dark"';
			}
			
			echo '<tr'.$normal.'><td align="center"'.$highlight.'>';
			$this->show_player_pic($i);
			echo '</td>';
			$sum = 0;
			for ($j = 0; $j < 10; ++$j)
			{
				$class = '';
				if ($i == $j)
				{
					$class = $highlight;
				}
				else if ($this->game->is_maf($j+1))
				{
					$class = ' class="dark"';
				}
				echo '<td align="center"'.$class.'>';
				$pts = $p->pos_points[$i][$j] + $p->neg_points[$i][$j];
				if ($pts != 0)
				{
					echo number_format($pts, 2);
				}
				echo '</td>';
				$sum += $pts;
			}
			echo '<td align="center"><b><a href="javascript:goTo({view:'.VIEW_MR_POINTS_LOG.',player_num:'.($i+1).'})">' . number_format($sum, 2) . '</a></b></td></tr>';
		}
		echo '</table></p>';
	}
	
	private function is_in_action($player_num, $action)
	{
		if ($player_num == 0)
		{
			return true;
		}
		
		switch ($action->time)
		{
		case GAMETIME_SHOOTING:
		case GAMETIME_SHERIFF:
			return $player_num == $action->player;
			
		case GAMETIME_VOTING_KILL_ALL: // voted out
			foreach ($action->voting as $dst => $votes)
			{
				if ($player_num == $dst)
				{
					return true;
				}
				foreach ($votes as $v)
				{
					if ($player_num == $v)
					{
						return true;
					}
				}
			}
			break;
			
		case GAMETIME_NIGHT_KILL_SPEAKING: // legacy and or on record
		case GAMETIME_SPEAKING:
		case GAMETIME_VOTING: // splitting speach
		case GAMETIME_DAY_KILL_SPEAKING:
			if ($player_num == $action->speaker)
			{
				return true;
			}
			foreach ($action->record as $r)
			{
				if ($player_num == abs($r))
				{
					return true;
				}
			}
			break;
		}
		return false;
	}

	function show_mr_points_log()
	{
		$p = $this->game->get_mafiaratings_points();
		
		echo '<p><table class="transp" width="100%"><tr><td align="center"><select id="player" onchange="viewPlayerMrLog()">';
		show_option(0, $this->player_num, '');
		for ($i = 1; $i <= 10; ++$i)
		{
			$player = $this->game->data->players[$i-1];
			if (isset($player->name))
			{
				show_option($i, $this->player_num, $i . ': ' . $player->name);
			}
			else
			{
				show_option($i, $this->player_num, $i);
			}
		}
		echo '</select></td></tr></table></p>';
		
		echo '<p><table class="bordered light" width="100%">';
		echo '<tr class="darker"><th>'.get_label('Action').'</th><th width="' . (REDNESS_WIDTH + 40) . '">'.get_label('Redness').'</th><th width="450">'.get_label('Points').'</th></tr>';
		foreach ($p->actions as $action)
		{
			if (!$this->is_in_action($this->player_num, $action))
			{
				continue;
			}
			
			switch ($action->time)
			{
			case GAMETIME_SHOOTING:
				echo '<tr><td><a href="javascript:viewNight(' . $action->round . ')"><b>'.get_label('Night [0]', $action->round).'</b></a><p>';
				echo get_label('Mafia shoots [0].', $action->player).'</p>';
				break;
			case GAMETIME_SHERIFF:
				echo '<tr><td><a href="javascript:viewNight(' . $action->round . ')"><b>'.get_label('Night [0]', $action->round).'</b></a><p>';
				echo get_label('Sheriff checks [0].', abs($action->player)).'</p>';
				break;
			case GAMETIME_VOTING_KILL_ALL: // voted out
				echo '<tr><td><a href="javascript:viewDay(' . $action->round . ')"><b>'.get_label('Day [0] voting', $action->round).'</b></a><p>';
				$delim = '';
				foreach ($action->voting as $dst => $votes)
				{
					if ($this->player_num == 0 || $dst == $this->player_num)
					{
						echo $delim . get_list_string($votes).' '.get_label('vote for [0].', $dst);
					}
					else foreach ($votes as $v)
					{
						if ($v == $this->player_num)
						{
							echo $delim . $v .' '.get_label('votes for [0].', $dst);
						}
					}
					$delim = '<br>';
				}
				if (isset($action->kill_all))
				{
					if ($this->player_num == 0)
					{
						echo '</p>'.get_list_string($action->kill_all).' '.get_label('vote to kill all.').'<p>';
					}
					else foreach ($action->kill_all as $v)
					{
						if ($v == $this->player_num)
						{
							echo '</p>'.$v.' '.get_label('votes to kill all.').'<p>';
							break;
						}
					}
				}
				echo '</p>';
				break;
			case GAMETIME_NIGHT_KILL_SPEAKING: // legacy and or on record
			case GAMETIME_SPEAKING:
			case GAMETIME_VOTING: // splitting speach
			case GAMETIME_DAY_KILL_SPEAKING:
				echo '<tr><td><a href="javascript:viewDay(' . $action->round . ')"><b>'.get_label('Day [0]', $action->round).'</b></a><p>';
				if ($this->player_num == 0 || $this->player_num == $action->speaker)
				{
					echo get_label('[0] leaves on record: [1]', $action->speaker, get_on_rec_string($action->record)).'</p>';
				}
				else foreach ($action->record as $r)
				{
					if ($r == $this->player_num)
					{
						echo get_label('[0] leaves on record: [1]', $action->speaker, get_label('[0] red', $r)).'</p>';
						break;
					}
				}
				break;
			default:
				echo '<tr><td>' . $action->time;
				break;
			}
			echo '</td><td align="center">';
			echo '<table class="transp">';
			for ($i = 1; $i <= 10; ++$i)
			{
				$redness = $action->redness[$i-1];
				$player = $this->game->data->players[$i-1];
				$red_width = round(REDNESS_WIDTH * $redness);
				$text = get_label('Redness of player [0] is [1]%.', $i, number_format($redness * 100, 1));
				echo '<tr><td width="20">'.$i.'</td><td><img src="images/red_dot.png" width="' . $red_width . '" height="12" title="' . $text . '">';
				echo '<img src="images/black_dot.png" width="' . (REDNESS_WIDTH - $red_width) . '" height="12" title="' . $text . '">';
				if (isset($player->role))
				{
					switch ($player->role)
					{
					case 'sheriff':
						echo ' <img src="images/sheriff.png" width="12" title="' . get_label('sheriff') . '" style="opacity: 0.5;">';
						break;
					case 'don':
						echo ' <img src="images/don.png" width="12" title="' . get_label('don') . '" style="opacity: 0.5;">';
						break;
					case 'maf':
						echo ' <img src="images/maf.png" width="12" title="' . get_label('mafia') . '" style="opacity: 0.5;">';
						break;
					}
				}
				echo '</td></tr>';
			}
			echo '</table></td>';
			echo '<td>';
			if (isset($action->points))
			{
				$delim = '';
				foreach ($action->points as $points)
				{
					$src = $points[0];
					$dst = $points[1];
					$pts = $points[2];
					if ($this->player_num == 0 || $this->player_num == $src || $this->player_num == $dst)
					{
						$active_points = $pts < 0 ? $p->neg_points[$src-1][$dst-1] : $p->pos_points[$src-1][$dst-1];
						echo $delim;
						if ($pts == $active_points)
						{
							echo '<b>' . get_label('[0] receives [1] points for giving color to [2].', $src, number_format($pts, 2), $dst) . '</b>';
						}
						else
						{
							echo get_label('[0] could receive [1] points for giving color to [2] but they already have [3] points for it.', $src, number_format($pts, 2), $dst, number_format($active_points, 2));
						}
						$delim = '<br>';
					}
				}
			}
			echo '</td></tr>';
		}
		echo '</table></p>';
	}
	
	protected function js_on_load()
	{
		if (isset($this->id) && $this->id > 0)
		{
?>
			mr.showComments("game", <?php echo $this->id; ?>, 20, false, "wider_comment");
<?php
		}
	}
	
	protected function js()
	{
?>
		function gameBonus(gameId, playerNum)
		{
			dlg.form("form/game_bonus.php?game_id=" + gameId + '&player_num=' + playerNum, refr, 500);
		}

		function currentGameBonus(eventId, tableNum, gameNum, playerNum)
		{
			dlg.form("form/game_bonus.php?event_id=" + eventId + '&table_num=' + tableNum + '&game_num=' + gameNum + '&player_num=' + playerNum, refr, 500);
		}

		// The objections, in their tab: a new one, an answer, a change, deleting. After any of them the
		// tab is drawn again - and so is the band, which says whether the game is canceled.
		function createObjection(gameId)
		{
			dlg.form("form/objection_create.php?game_id=" + gameId, refr, 600);
		}

		function replyObjection(objectionId)
		{
			dlg.form("form/objection_create.php?parent_id=" + objectionId, refr, 600);
		}

		function editObjection(objectionId)
		{
			dlg.form("form/objection_edit.php?objection_id=" + objectionId, refr, 600);
		}

		function deleteObjection(objectionId, confirmMessage)
		{
			dlg.yesNo(confirmMessage, null, null, function()
			{
				json.post("api/ops/objection.php", { op: 'delete', objection_id: objectionId }, refr);
			});
		}

		function viewPlayer(num)
		{
			goTo({view:<?php echo VIEW_PLAYER; ?>,player_num:num});
		}
		
		function viewDay(round)
		{
			goTo({view:<?php echo VIEW_ROUND; ?>,round:round,day:1});
		}
		
		function viewNight(round)
		{
			goTo({view:<?php echo VIEW_ROUND; ?>,round:round,day:undefined});
		}
		
		function deleteGame(id)
		{
			mr.deleteGame(id, '<?php echo get_label('Are you sure you want to delete the game [0]?', $this->id); ?>', function()
			{
				<?php echo $this->on_delete; ?>
			});
		}
		
		function viewPlayerMrLog()
		{
			let p = $('#player').val();
			if (p < 1 || p > 10)
				goTo({player_num:undefined});
			else
				goTo({player_num:p});
		}
<?php
	}
}

$page = new Page();
$page->run(get_label('Game'));

?>