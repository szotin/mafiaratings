<?php

require_once 'include/event.php';
require_once 'include/club.php';
require_once 'include/user.php';
require_once 'include/scoring.php';
require_once 'include/player_stats_view.php';

define('VIEW_GAMES', 0);
define('VIEW_STATS', 1);
define('VIEW_COUNT', 2);

class Page extends EventPageBase
{
	protected function prepare()
	{
		global $_lang, $_profile;
		
		parent::prepare();
		
		$this->view = VIEW_GAMES;
		if (isset($_REQUEST['view']))
		{
			$this->view = (int)$_REQUEST['view'];
			if ($this->view < 0 || $this->view >= VIEW_COUNT)
			{
				$this->view = VIEW_GAMES;
			}
		}
		
		if (isset($_REQUEST['scoring_id']))
		{
			$this->scoring_id = (int)$_REQUEST['scoring_id'];
			if (isset($_REQUEST['scoring_version']))
			{
				$this->scoring_version = (int)$_REQUEST['scoring_version'];
				list($this->scoring) =  Db::record(get_label('scoring'), 'SELECT scoring FROM scoring_versions WHERE scoring_id = ? AND version = ?', $this->scoring_id, $this->scoring_version);
			}
			else
			{
				list($this->scoring, $this->scoring_version) = Db::record(get_label('scoring'), 'SELECT scoring, version FROM scoring_versions WHERE scoring_id = ? ORDER BY version DESC LIMIT 1', $this->scoring_id);
			}
		}
		else
		{
			list($this->scoring) =  Db::record(get_label('scoring'), 'SELECT scoring FROM scoring_versions WHERE scoring_id = ? AND version = ?', $this->scoring_id, $this->scoring_version);
		}
		$this->scoring = json_decode($this->scoring);
		
		$this->scoring_options = json_decode($this->scoring_options);
		if (isset($_REQUEST['scoring_ops']))
		{
			$ops = json_decode($_REQUEST['scoring_ops']);
			foreach($ops as $key => $value) 
			{
				$this->scoring_options->$key = $value;
			}
		}
		
		$this->user_id = 0;
		if (isset($_REQUEST['user_id']))
		{
			$this->user_id = (int)$_REQUEST['user_id'];
		}
		$this->is_me = ($_profile != NULL && $_profile->user_id == $this->user_id);
		
		if ($this->user_id > 0)
		{
			if ($this->is_me)
			{
				$this->tournament_flags &= ~(TOURNAMENT_HIDE_TABLE_MASK | TOURNAMENT_HIDE_BONUS_MASK);
			}
			$data = event_scores($this->id, $this->user_id, SCORING_LOD_PER_POLICY | SCORING_LOD_PER_GAME | SCORING_LOD_NO_SORTING, $this->scoring, $this->scoring_options, $this->tournament_flags, $this->round_num);
			if (isset($data[$this->user_id]))
			{
				$this->player = $data[$this->user_id];
			}
			else
			{
				$this->player = new stdClass();
				$this->player->id = $this->user_id;
				$this->player->games = array();
				init_unscored_player($this->player, $this->scoring);
				list ($this->player->name, $this->player->flags, $this->player->nickname, $this->player->event_reg_flags, $this->player->tournament_reg_flags, $this->player->club_reg_flags) = 
					Db::record(get_label('user'), 
						'SELECT nu.name, u.flags, eu.nickname, eu.flags, tu.flags, cu.flags FROM users u' .
						' JOIN names nu ON nu.id = u.name_id AND (nu.langs & '.$_lang.') <> 0'.
						' LEFT OUTER JOIN event_regs eu ON eu.user_id = u.id AND eu.event_id = ?' .
						' LEFT OUTER JOIN tournament_regs tu ON tu.user_id = u.id AND tu.tournament_id = ?' .
						' LEFT OUTER JOIN club_regs cu ON cu.user_id = u.id AND cu.club_id = ?' .
						' WHERE u.id = ?', $this->id, $this->tournament_id, $this->club_id, $this->user_id);
			}
		}
		else
		{
			$this->player = new stdClass();
			$this->player->id = $this->user_id;
			$this->player->games = array();
			init_unscored_player($this->player, $this->scoring);
			$this->player->nickname = $this->player->name = '';
			$this->player->flags = $this->player->event_reg_flags = $this->player->tournament_reg_flags = $this->player->club_reg_flags = 0;
		}
		
		
		$this->player_pic =
			new Picture(USER_EVENT_PICTURE, 
			new Picture(USER_TOURNAMENT_PICTURE,
			new Picture(USER_CLUB_PICTURE,
			new Picture(USER_PICTURE))));
		$this->player_pic->
			set($this->player->id, $this->player->nickname, $this->player->event_reg_flags, 'e' . $this->id)->
			set($this->player->id, $this->player->name, $this->player->tournament_reg_flags, 't' . $this->tournament_id)->
			set($this->player->id, $this->player->name, $this->player->club_reg_flags, 'c' . $this->club_id)->
			set($this->player->id, $this->player->name, $this->player->flags);
	}
	
	protected function show_body()
	{
		if (!$this->is_me && !$this->show_hidden_table_message())
		{
			return;
		}
		
		echo '<table class="transp" width="100%">';
		echo '<tr><td align="right">';
		echo get_label('Select a player') . ': ';
		show_user_input('user_name', '', 'must&event=' . $this->id, get_label('Select a player'), 'selectPlayer');
		if ($this->player->id > 0 && is_permitted(PERMISSION_CLUB_MANAGER | PERMISSION_EVENT_MANAGER | PERMISSION_TOURNAMENT_MANAGER, $this->club_id, $this->id, $this->tournament_id))
		{
			echo '</td><td align="right" width="20"><button class="icon" onclick="changeEventPlayer(' . $this->id . ', ' . $this->player->id . ', \'' . $this->player->name . '\')" title="' . get_label('Replace [0] with someone else in [1].', $this->player->name, $this->name) . '">';
			echo '<img src="images/user_change.png" border="0"></button>';
		}
		echo '</td></tr></table>';
		
		echo '<div class="tab">';
		echo '<button ' . ($this->view == VIEW_GAMES ? 'class="active" ' : '') . 'onclick="goTo({view:' . VIEW_GAMES . ',page:undefined})">' . get_label('Games') . '</button>';
		echo '<button ' . ($this->view == VIEW_STATS ? 'class="active" ' : '') . 'onclick="goTo({view:' . VIEW_STATS . ',page:undefined})">' . get_label('Stats') . '</button>';
		echo '</div>';

		switch ($this->view)
		{
			case VIEW_GAMES:
				$this->show_games();
				break;
			case VIEW_STATS:
				$this->show_stats();
				break;
		}
	}
	
	private function show_games()
	{
		global $_profile, $_scoring_groups;
		
		echo '<p>';
		echo '<table class="transp" width="100%">';
		echo '<tr><td>';
		show_scoring_select($this->club_id, $this->scoring_id, $this->scoring_version, 0, 0, $this->scoring_options, ' ', 'submitScoring', SCORING_SELECT_FLAG_NO_WEIGHT_OPTION | SCORING_SELECT_FLAG_NO_GROUP_OPTION | SCORING_SELECT_FLAG_NO_NORMALIZER);
		echo '</td></tr></table></p>';
		
		if ($this->player->id <= 0)
		{
			return; // no player is chosen yet
		}

		// The player over the table, not in its head: on a phone a picture there took the room of the columns.
		echo '<div class="pg-player">';
		echo '<a href="user_info.php?bck=1&id=' . $this->player->id . '">';
		$this->player_pic->show(ICONS_DIR, false, 48);
		echo '</a><b>';
		if (empty($this->player->nickname))
		{
			echo $this->player->name;
		}
		else
		{
			echo $this->player->nickname;
			if (!empty($this->player->name) && $this->player->name != $this->player->nickname)
			{
				echo ' (' . $this->player->name . ')';
			}
		}
		echo '</b></div>';

		// The role and the game stay on the left when the table scrolls sideways; the result and the sum
		// come right after them, the parts of the sum last.
		$columns = get_scoring_columns($this->scoring, $this->scoring_options, $legend);
		echo '<div class="sheet scroll-narrow"><table class="tbl mid all-cols pg-games">';
		echo '<thead><tr><th class="rk" scope="col">' . get_label('Role') . '</th>';
		echo '<th scope="col">' . get_label('Game') . '</th>';
		echo '<th class="num" scope="col">' . get_label('Result') . '</th>';
		echo '<th class="num" scope="col">' . get_label('Sum') . '</th>';
		foreach ($columns as $column)
		{
			echo '<th class="num" scope="col" title="' . $column[3] . '">' . $column[2] . '</th>';
		}
		echo '</tr></thead><tbody>';

		foreach ($this->player->games as $game)
		{
			echo '<tr><td class="rk">' . get_player_game_role_pic($game->role) . '</td>';
			echo '<td><a class="who" href="view_game.php?user_id=' . $this->player->id . '&event_id=' . $this->id . '&id=' . $game->game_id . $this->show_all . '&bck=1"><span class="who-txt"><span class="who-name">';
			if (!isset($game->game_num))
			{
				echo get_label('Game #[0]', $game->game_id);
			}
			else if (!isset($game->table_num))
			{
				echo get_label('Game [0]', $game->game_num);
			}
			else
			{
				echo get_label('Table [0], Game [1]', $game->table_num, $game->game_num);
			}
			echo '</span></span></a></td>';
			echo '<td class="num">' . get_player_game_result_chip($game->won) . '</td>';
			echo '<td class="num strong">' . format_score($game->points, false) . '</td>';
			foreach ($columns as $column)
			{
				list($group, $i) = $column;
				$points = $game->$group;
				$show_zeroes = ($group == SCORING_GROUP_NIGHT1 && ($game->flags & SCORING_FLAG_KILLED_FIRST_NIGHT) != 0);
				echo '<td class="num dim">' . format_score($points[$i], $show_zeroes) . '</td>';
			}
			echo '</tr>';
		}

		$query = new DbQuery('SELECT points, reason FROM event_extra_points WHERE event_id = ? AND user_id = ?', $this->id, $this->user_id);
		while ($row = $query->next())
		{
			list($extra_points, $extra_reason) = $row;
			if (isset($this->scoring_options->weight))
			{
				$extra_points *= $this->scoring_options->weight;
			}
			echo '<tr class="extra"><td class="rk"></td>';
			echo '<td><span class="who-txt"><span class="who-name">' . $extra_reason . '</span></span></td>';
			echo '<td class="num"></td>';
			echo '<td class="num strong">' . format_score($extra_points, false) . '</td>';
			if (count($columns) > 0)
			{
				echo '<td colspan="' . count($columns) . '"></td>';
			}
			echo '</tr>';
		}

		echo '<tr class="total"><td class="rk"></td><td>' . get_label('Total') . '</td><td class="num"></td>';
		echo '<td class="num strong">' . format_score($this->player->points, false) . '</td>';
		foreach ($columns as $column)
		{
			list($group, $i) = $column;
			$points = $this->player->$group;
			echo '<td class="num">' . format_score($points[$i], false) . '</td>';
		}
		echo '</tr>';
		echo '</tbody></table></div>';

		show_scoring_columns_legend($legend);
		//print_json($this->player);
	}
	
	private function show_stats()
	{
		if (LOCK_DATE != NULL && !is_permitted(PERMISSION_ADMIN))
		{
			$dt = new DateTime(LOCK_DATE, new DateTimeZone(get_timezone()));
			if (time() < $dt->getTimestamp())
			{
				throw new Exc(get_label('Page is temporarily inavalable until [0].', LOCK_DATE));
			}
		}
			
		$roles = POINTS_ALL;
		if (isset($_REQUEST['roles']))
		{
			$roles = (int)$_REQUEST['roles'];
		}
		
		echo '<p><table class="transp" width="100%"><tr><td>';
		show_roles_select($roles, 'rolesChanged()', get_label('Use stats of a specific role.'), ROLE_NAME_FLAG_SINGLE);
		echo '</td></tr></table></p>';
		
		$condition = new SQL(' AND (g.flags & '.(GAME_FLAG_COUNTED | GAME_FLAG_CANCELED).') = '.GAME_FLAG_COUNTED.' AND g.event_id = ?', $this->id);
		if ($this->user_id <= 0)
		{
			return; // no player is chosen yet
		}
		
		// the player over the cards, as over the games on the other tab
		echo '<div class="pg-player"><a href="user_info.php?bck=1&id=' . $this->user_id . '">';
		$this->player_pic->show(ICONS_DIR, false, 48);
		echo '</a><b>' . $this->player->name . '</b></div>';
		
		show_player_stats($this->user_id, $roles, $condition);
	}
	
	protected function js()
	{
		parent::js();
?>
		function selectPlayer(data)
		{
			goTo({ 'user_id': data.id });
		}
		
		function submitScoring(s)
		{
			goTo({ scoring_id: s.sId, scoring_version: s.sVer, scoring_ops: s.ops });
		}
		
		function changeEventPlayer(eventId, userId, nickname)
		{
			dlg.form("form/event_change_player.php?event_id=" + eventId + "&user_id=" + userId + "&nick=" + nickname, function(r)
			{
				goTo({ 'user_id': r.user_id });
			});
		}
		
		function rolesChanged()
		{
			goTo({roles: $('#roles').val(), page: undefined});
		}
<?php	
	}
}

$page = new Page();
$page->run(get_label('player details'));

?>
