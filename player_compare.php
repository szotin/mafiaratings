<?php

require_once 'include/page_base.php';
require_once 'include/user.php';
require_once 'include/pages.php';
require_once 'include/scoring.php';
require_once 'include/game_rows.php';
require_once 'include/game.php';
require_once 'include/series.php';
require_once 'include/votings.php';

define('PAGE_SIZE', GAMES_PAGE_SIZE);

// Two players side by side: the first on the left, the second on the right, each with the role
// their games are taken in. Three tabs:
//   0 - how each of them played in the games they played at one table;
//   1 - those games, with whether each of them won;
//   2 - how each of them plays, every game they played.
// The games at one table can be narrowed to those where the two played for one team or for the
// opposite ones (the parameter "team").
define('CMP_TAB_TOGETHER', 0);
define('CMP_TAB_GAMES', 1);
define('CMP_TAB_OVERALL', 2);

// Not every game has everything in it: a referee may not have entered the votings, the warnings or
// who was killed when. A number is counted over the games that have what it is counted from - a game
// without warnings entered is not a game without warnings.
define('CMP_HAS_VOTING', '(g.feature_flags & ' . GAME_FEATURE_FLAG_VOTING . ') <> 0');
define('CMP_HAS_WARNINGS', '(g.feature_flags & ' . GAME_FEATURE_FLAG_WARNINGS . ') <> 0');
define('CMP_HAS_TECH_FOULS', '(g.feature_flags & ' . GAME_FEATURE_FLAG_TECH_FOULS . ') <> 0');
define('CMP_HAS_DEATH', '(g.feature_flags & ' . GAME_FEATURE_FLAG_DEATH . ') <> 0');

// The sums of the votes, warnings and technical fouls of the player aliased $p, over the games that
// have them: the games with warnings, the warnings; the votes against blacks and all the votes, the
// deciding ones of them against blacks and all of them, the ones in the critical rounds against blacks
// and all of them; the games with technical fouls and the technical fouls. The votes are the ones the
// stats count (include/votings.php): not in round 0, not where the votes were split. Then the votings
// for killing all the player voted in and the yes ones of them, in round 0, in the other rounds but the
// ones with four left, and with four left.
// cmp_read_sums() reads them back.
function cmp_votes_sql($p, $prefix)
{
	return
		' IFNULL(SUM(IF(' . CMP_HAS_VOTING . ', IFNULL(' . $p . '.' . $prefix . 'mafia, 0), 0)), 0),' .
		' IFNULL(SUM(IF(' . CMP_HAS_VOTING . ', IFNULL(' . $p . '.' . $prefix . 'civil, 0) + IFNULL(' . $p . '.' . $prefix . 'mafia, 0) + IFNULL(' . $p . '.' . $prefix . 'sheriff, 0), 0)), 0),';
}

function cmp_sums_sql($p)
{
	return
		' IFNULL(SUM(' . CMP_HAS_WARNINGS . '), 0), IFNULL(SUM(IF(' . CMP_HAS_WARNINGS . ', IFNULL(' . $p . '.warns, 0), 0)), 0),' .
		cmp_votes_sql($p, 'votes_') . cmp_votes_sql($p, 'out_votes_') . cmp_votes_sql($p, 'crit_votes_') .
		' IFNULL(SUM(' . CMP_HAS_TECH_FOULS . '), 0), IFNULL(SUM(IF(' . CMP_HAS_TECH_FOULS . ', IFNULL(' . $p . '.tech_fouls, 0), 0)), 0),' .
		cmp_kill_all_sql($p, 'kill_all_votes_0') . ',' . cmp_kill_all_sql($p, 'kill_all_yes_0') . ',' .
		cmp_kill_all_sql($p, 'kill_all_votes') . ',' . cmp_kill_all_sql($p, 'kill_all_yes') . ',' .
		cmp_kill_all_sql($p, 'kill_all_votes_4') . ',' . cmp_kill_all_sql($p, 'kill_all_yes_4');
}

function cmp_kill_all_sql($p, $column)
{
	return ' IFNULL(SUM(IF(' . CMP_HAS_VOTING . ', IFNULL(' . $p . '.' . $column . ', 0), 0)), 0)';
}

// Puts the columns of cmp_sums_sql() from $row, starting at $i, into $st.
function cmp_read_sums($st, $row, $i)
{
	list ($st->warn_games, $st->warns, $st->voted_black, $st->votes, $st->out_black, $st->out_votes, $st->crit_black, $st->crit_votes, $st->tech_foul_games, $st->tech_fouls,
		$st->kill_all_0, $st->kill_all_yes_0, $st->kill_all, $st->kill_all_yes, $st->kill_all_4, $st->kill_all_yes_4) = array_slice($row, $i, 16);
	return $i + 16;
}

define('CMP_TEAM_ANY', 0);
define('CMP_TEAM_SAME', 1);
define('CMP_TEAM_OPPOSITE', 2);

// The condition on the role of the player in the table aliased $alias.
function cmp_role_sql($alias, $role)
{
	switch ($role)
	{
		case POINTS_RED:
			return ' AND ' . $alias . '.role < ' . ROLE_MAFIA;
		case POINTS_BLACK:
			return ' AND ' . $alias . '.role >= ' . ROLE_MAFIA;
		case POINTS_CIVIL:
			return ' AND ' . $alias . '.role = ' . ROLE_CIVILIAN;
		case POINTS_SHERIFF:
			return ' AND ' . $alias . '.role = ' . ROLE_SHERIFF;
		case POINTS_MAFIA:
			return ' AND ' . $alias . '.role = ' . ROLE_MAFIA;
		case POINTS_DON:
			return ' AND ' . $alias . '.role = ' . ROLE_DON;
	}
	return '';
}

function cmp_percent($part, $whole)
{
	return $whole > 0 ? $part * 100.0 / $whole : 0;
}

function cmp_format_percent($value)
{
	return number_format($value, $value > 0 && $value < 10 ? 1 : 0) . '%';
}

// A face: smiling for a win, sad for a loss, straight for a tie.
function cmp_face($won, $tie)
{
	if ($tie)
	{
		$class = 'tie';
		$mouth = '<path d="M8.5 15.5h7"/>';
		$title = get_label('Tie');
	}
	else if ($won)
	{
		$class = 'win';
		$mouth = '<path d="M7.5 14q4.5 4.5 9 0"/>';
		$title = get_label('win');
	}
	else
	{
		$class = 'loss';
		$mouth = '<path d="M7.5 17q4.5 -4.5 9 0"/>';
		$title = get_label('loss');
	}
	return '<span class="cmp-face ' . $class . '" title="' . $title . '"><svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="11"/><circle class="eye" cx="8.5" cy="9.5" r="1.4"/><circle class="eye" cx="15.5" cy="9.5" r="1.4"/>' . $mouth . '</svg></span>';
}

function cmp_role_icon($role)
{
	switch ($role)
	{
		case ROLE_CIVILIAN:
			return '<img src="images/civ.png" alt="" title="' . get_label('civil') . '">';
		case ROLE_SHERIFF:
			return '<img src="images/sheriff.png" alt="" title="' . get_label('sheriff') . '">';
		case ROLE_MAFIA:
			return '<img src="images/maf.png" alt="" title="' . get_label('mafia') . '">';
	}
	return '<img src="images/don.png" alt="" title="' . get_label('don') . '">';
}

// One line of the comparison: the value of the left player and a bar growing from the middle to
// the left, the name of what is compared in the middle, the bar and the value of the right player.
// $bar1 and $bar2 are the lengths of the bars from 0 to 1. $better says which value wins: 1 the
// greater, -1 the smaller, 0 neither.
function cmp_row($label, $value1, $value2, $sub1, $sub2, $bar1, $bar2, $better, $cmp1, $cmp2)
{
	$lead1 = $lead2 = false;
	if ($better != 0 && $cmp1 != $cmp2)
	{
		$lead1 = ($cmp1 > $cmp2) == ($better > 0);
		$lead2 = !$lead1;
	}
	echo '<div class="cmp-row">';
	echo '<div class="cmp-val l' . ($lead1 ? ' lead' : '') . '"><b>' . $value1 . '</b>' . ($sub1 == '' ? '' : '<small>' . $sub1 . '</small>') . '</div>';
	echo '<div class="cmp-track l"><i style="width: ' . round(max(0, min(1, $bar1)) * 100, 1) . '%"></i></div>';
	echo '<div class="cmp-lbl">' . $label . '</div>';
	echo '<div class="cmp-track r"><i style="width: ' . round(max(0, min(1, $bar2)) * 100, 1) . '%"></i></div>';
	echo '<div class="cmp-val r' . ($lead2 ? ' lead' : '') . '"><b>' . $value2 . '</b>' . ($sub2 == '' ? '' : '<small>' . $sub2 . '</small>') . '</div>';
	echo '</div>';
}

function cmp_ring($percent, $class, $caption)
{
	return '<div class="cmp-ring ' . $class . '" style="--p: ' . round($percent, 1) . '"><b>' . cmp_format_percent($percent) . '</b><small>' . $caption . '</small></div>';
}

class CmpPlayer
{
	public $id;
	public $name;
	public $icon;
	public $city;
	public $role;

	function __construct($id, $role)
	{
		global $_lang;

		$this->id = $id;
		$this->role = $role;
		if ($id > 0)
		{
			list ($this->name, $this->icon, $this->city) = Db::record(get_label('user'),
				'SELECT nu.name, u.icon, ni.name FROM users u' .
				' JOIN names nu ON nu.id = u.name_id AND (nu.langs & '.$_lang.') <> 0' .
				' JOIN cities i ON i.id = u.city_id' .
				' JOIN names ni ON ni.id = i.name_id AND (ni.langs & '.$_lang.') <> 0' .
				' WHERE u.id = ?', $id);
		}
	}
}

// The games the two are compared in: all of them, or the games of a club, an event, a tournament, a
// series (with its subseries) or a league - the one of these the page is opened from. The parameter
// is the one these pages are linked with: club_id, event_id, tournament_id, series_id, league_id.
class CmpScope
{
	public $param = NULL;
	public $id = 0;
	public $name;
	public $pic;
	public $sql = '';

	function __construct()
	{
		global $_lang;

		$types = array(
			'event_id' => array('events', EVENT_PICTURE),
			'tournament_id' => array('tournaments', TOURNAMENT_PICTURE),
			'series_id' => array('series', SERIES_PICTURE),
			'league_id' => array('leagues', LEAGUE_PICTURE),
			'club_id' => array('clubs', CLUB_PICTURE));
		foreach ($types as $param => $type)
		{
			if (!isset($_REQUEST[$param]) || (int)$_REQUEST[$param] <= 0)
			{
				continue;
			}
			list ($table, $pic_type) = $type;
			$this->param = $param;
			$this->id = (int)$_REQUEST[$param];
			list ($this->name, $flags, $icon) = Db::record(get_label('game'),
				'SELECT n.name, x.flags, x.icon FROM ' . $table . ' x JOIN names n ON n.id = x.name_id AND (n.langs & '.$_lang.') <> 0 WHERE x.id = ?', $this->id);
			$this->pic = new Picture($pic_type);
			$this->pic->set($this->id, $this->name, $flags, $icon);
			switch ($param)
			{
				case 'event_id':
					$this->sql = ' AND g.event_id = ' . $this->id;
					break;
				case 'tournament_id':
					$this->sql = ' AND g.tournament_id = ' . $this->id;
					break;
				case 'series_id':
					$this->sql = ' AND g.tournament_id IN (SELECT tournament_id FROM series_tournaments WHERE series_id IN (' . get_subseries_csv($this->id) . '))';
					break;
				case 'league_id':
					$this->sql = ' AND g.tournament_id IN (SELECT st.tournament_id FROM series_tournaments st JOIN series s ON s.id = st.series_id WHERE s.league_id = ' . $this->id . ')';
					break;
				case 'club_id':
					$this->sql = ' AND g.club_id = ' . $this->id;
					break;
			}
			break;
		}
	}

	// What the list of players under the field to choose one from is narrowed to, where the list can be.
	function user_input_condition()
	{
		switch ($this->param)
		{
			case 'event_id':
				return 'must&event=' . $this->id;
			case 'tournament_id':
				return 'must&tournament=' . $this->id;
		}
		return 'must';
	}
}

class Page extends PageBase
{
	private $scope;
	private $p1;
	private $p2;
	private $tab;
	private $team;
	protected $login_required = true; // see PageBase

	protected function prepare()
	{
		global $_profile;

		$id1 = isset($_REQUEST['id1']) ? (int)$_REQUEST['id1'] : 0;
		$id2 = isset($_REQUEST['id2']) ? (int)$_REQUEST['id2'] : 0;
		$this->scope = new CmpScope();
		if ($id1 <= 0 && $id2 <= 0 && $_profile != NULL)
		{
			// The one who looks is the first player - if they played these games.
			list ($count) = Db::record(get_label('game'),
				'SELECT count(*) FROM players p JOIN games g ON g.id = p.game_id WHERE p.user_id = ?' . $this->scope->sql, $_profile->user_id);
			if ($count > 0)
			{
				$id1 = $_profile->user_id;
			}
		}
		if ($id1 == $id2)
		{
			$id2 = 0;
		}

		$this->p1 = new CmpPlayer(max($id1, 0), isset($_REQUEST['role1']) ? (int)$_REQUEST['role1'] : POINTS_ALL);
		$this->p2 = new CmpPlayer(max($id2, 0), isset($_REQUEST['role2']) ? (int)$_REQUEST['role2'] : POINTS_ALL);
		$this->tab = isset($_REQUEST['tab']) ? (int)$_REQUEST['tab'] : CMP_TAB_TOGETHER;
		if ($this->tab < CMP_TAB_TOGETHER || $this->tab > CMP_TAB_OVERALL)
		{
			$this->tab = CMP_TAB_TOGETHER;
		}
		$this->team = isset($_REQUEST['team']) ? (int)$_REQUEST['team'] : CMP_TEAM_ANY;
		if ($this->team < CMP_TEAM_ANY || $this->team > CMP_TEAM_OPPOSITE)
		{
			$this->team = CMP_TEAM_ANY;
		}
	}

	// The address of this page with some of its parameters changed. The ones at their defaults are left out.
	private function url($changes = array())
	{
		$params = array(
			'id1' => $this->p1->id,
			'id2' => $this->p2->id,
			'tab' => $this->tab,
			'role1' => $this->p1->role,
			'role2' => $this->p2->role,
			'team' => $this->team);
		if (!is_null($this->scope->param))
		{
			$params[$this->scope->param] = $this->scope->id;
		}
		foreach ($changes as $key => $value)
		{
			$params[$key] = $value;
		}
		$url = 'player_compare.php';
		$delim = '?';
		foreach ($params as $key => $value)
		{
			if ($value != 0)
			{
				$url .= $delim . $key . '=' . $value;
				$delim = '&';
			}
		}
		return $url;
	}

	private function show_player($p, $num)
	{
		$side = $num == 1 ? 'l' : 'r';
		echo '<div class="cmp-p ' . $side . '">';
		if ($p->id > 0)
		{
			$pic = new Picture(USER_PICTURE);
			$pic->set($p->id, $p->name, 0, $p->icon);
			echo '<a class="cmp-ava" href="user_info.php?bck=1&id=' . $p->id . '"><img src="' . $pic->url(TNAILS_DIR) . '" alt=""></a>';
			echo '<div class="cmp-who"><h2><a href="user_info.php?bck=1&id=' . $p->id . '">' . $p->name . '</a></h2>';
			echo '<div class="cmp-city">' . $p->city . '</div>';
		}
		else
		{
			echo '<span class="cmp-ava none" aria-hidden="true">?</span>';
			echo '<div class="cmp-who"><h2>' . get_label('Select player') . '</h2>';
		}
		echo '<div class="cmp-pick">';
		show_user_input('cmp-pick' . $num, '', $this->scope->user_input_condition(), get_label('Select player'), 'cmpPick' . $num);
		echo '</div></div>';

		// The role the games of this player are taken in: all the roles beside the two groups, the reds over the
		// blacks (see .cmp-roles in site.css).
		$urls = array();
		foreach (array(POINTS_ALL, POINTS_RED, POINTS_BLACK, POINTS_CIVIL, POINTS_SHERIFF, POINTS_MAFIA, POINTS_DON) as $role)
		{
			$urls[$role] = $this->url(array('role' . $num => $role));
		}
		show_role_groups($p->role, $urls, get_label('Use stats of a specific role.'), 'cmp-roles');
		echo '</div>';
	}

	protected function show_title()
	{
		// Where the games are from, and the way back to all of them.
		echo '<div class="cmp-scope">';
		if (!is_null($this->scope->param))
		{
			echo '<a class="cmp-scope-at" href="' . $this->scope->pic->hyperlink() . '"><img src="' . $this->scope->pic->url(ICONS_DIR) . '" alt="">' . get_label('Games of [0]', $this->scope->name) . '</a>';
			echo '<a class="cmp-scope-x" href="' . $this->url(array($this->scope->param => 0)) . '" title="' . get_label('Compare in all games') . '">&times; ' . get_label('All games') . '</a>';
		}
		else
		{
			echo '<span class="cmp-scope-at">' . get_label('All games') . '</span>';
		}
		echo '</div>';

		echo '<div class="cmp-hd">';
		$this->show_player($this->p1, 1);
		echo '<div class="cmp-vs"><span class="cmp-vs-mark">VS</span>';
		if ($this->p1->id > 0 || $this->p2->id > 0)
		{
			echo '<a class="cmp-swap" href="' . $this->url(array('id1' => $this->p2->id, 'id2' => $this->p1->id, 'role1' => $this->p2->role, 'role2' => $this->p1->role)) . '" title="' . get_label('Swap the players') . '">&#8646;</a>';
		}
		if ($this->tab != CMP_TAB_OVERALL)
		{
			// Whether the two played for one team, for the opposite ones, or either.
			echo '<nav class="cmp-team" aria-label="' . get_label('Filter games by the colors of the players.') . '">';
			$teams = array(
				CMP_TEAM_ANY => get_label('Any colors'),
				CMP_TEAM_SAME => get_label('Same color'),
				CMP_TEAM_OPPOSITE => get_label('Different colors'));
			foreach ($teams as $team => $text)
			{
				echo '<a class="t' . $team . '" href="' . $this->url(array('team' => $team)) . '"' . ($team == $this->team ? ' aria-current="true"' : '') . '><span><i></i><i></i></span>' . $text . '</a>';
			}
			echo '</nav>';
		}
		echo '</div>';
		$this->show_player($this->p2, 2);
		echo '</div>';

		echo '<nav class="tabs"><div class="tabs-inner">';
		$tabs = array(
			CMP_TAB_TOGETHER => get_label('Comparison in games together'),
			CMP_TAB_GAMES => get_label('Games together~tab'),
			CMP_TAB_OVERALL => get_label('Overall comparison'));
		foreach ($tabs as $tab => $text)
		{
			echo '<a href="' . $this->url(array('tab' => $tab)) . '"' . ($tab == $this->tab ? ' aria-current="page"' : '') . '><span>' . $text . '</span></a>';
		}
		echo '</div></nav>';
	}

	protected function show_body()
	{
		if ($this->p1->id <= 0 || $this->p2->id <= 0)
		{
			$this->show_suggestions();
			return;
		}

		switch ($this->tab)
		{
			case CMP_TAB_GAMES:
				$this->show_games();
				break;
			case CMP_TAB_OVERALL:
				$this->show_overall();
				break;
			default:
				$this->show_together();
				break;
		}
	}

	// When one of the players is not chosen: the ones the other played with most.
	private function show_suggestions()
	{
		global $_lang;

		$p = $this->p1->id > 0 ? $this->p1 : $this->p2;
		if ($p->id > 0)
		{
			$query = new DbQuery(
				'SELECT u.id, nu.name, u.icon, count(*) AS cnt FROM players p1' .
				' JOIN players p2 ON p2.game_id = p1.game_id AND p2.user_id <> p1.user_id' .
				' JOIN games g ON g.id = p1.game_id' .
				' JOIN users u ON u.id = p2.user_id' .
				' JOIN names nu ON nu.id = u.name_id AND (nu.langs & '.$_lang.') <> 0' .
				' WHERE p1.user_id = ? AND (g.flags & ' . GAME_FLAG_CANCELED . ') = 0' . $this->scope->sql .
				' GROUP BY u.id ORDER BY cnt DESC LIMIT 24', $p->id);
			$key = $this->p1->id > 0 ? 'id2' : 'id1';
			$title = get_label('[0] played most with', $p->name);
			$together = true;
		}
		else if (!is_null($this->scope->param))
		{
			// Neither is chosen: the ones who played here most, to start with.
			$query = new DbQuery(
				'SELECT u.id, nu.name, u.icon, count(*) AS cnt FROM players p' .
				' JOIN games g ON g.id = p.game_id' .
				' JOIN users u ON u.id = p.user_id' .
				' JOIN names nu ON nu.id = u.name_id AND (nu.langs & '.$_lang.') <> 0' .
				' WHERE (g.flags & ' . GAME_FLAG_CANCELED . ') = 0' . $this->scope->sql .
				' GROUP BY u.id ORDER BY cnt DESC LIMIT 24');
			$key = 'id1';
			$title = get_label('Who played most in [0]', $this->scope->name);
			$together = false;
		}
		else
		{
			echo '<p class="empty">' . get_label('Select two players to compare them.') . '</p>';
			return;
		}

		$pic = new Picture(USER_PICTURE);
		$html = '';
		while ($row = $query->next())
		{
			list ($id, $name, $icon, $count) = $row;
			$pic->set($id, $name, 0, $icon);
			$html .= '<a class="cmp-sugg-item" href="' . $this->url(array($key => $id)) . '"><img src="' . $pic->url(TNAILS_DIR) . '" alt=""><span><b>' . $name . '</b><small>' . ($together ? get_label('[0] games together', $count) : get_label('[0] games played', $count)) . '</small></span></a>';
		}
		if ($html == '')
		{
			echo '<p class="empty">' . get_label('Select a player to compare with.') . '</p>';
			return;
		}
		echo '<h3 class="cmp-h">' . $title . '</h3>';
		echo '<div class="cmp-sugg">' . $html . '</div>';
	}

	private function show_overall()
	{
		$s = array();
		foreach (array($this->p1, $this->p2) as $p)
		{
			$st = new stdClass();
			$row = Db::record(get_label('player'),
				'SELECT count(*), IFNULL(SUM(p.won > 0), 0),' . cmp_sums_sql('p') .
				' FROM players p JOIN games g ON g.id = p.game_id' .
				' WHERE p.user_id = ? AND g.result > 0 AND (g.flags & ' . GAME_FLAG_CANCELED . ') = 0' . $this->scope->sql . cmp_role_sql('p', $p->role), $p->id);
			list ($st->games, $st->wins) = $row;
			cmp_read_sums($st, $row, 2);
			$s[] = $st;
		}
		list ($a, $b) = $s;

		$win_rate1 = cmp_percent($a->wins, $a->games);
		$win_rate2 = cmp_percent($b->wins, $b->games);
		echo '<div class="cmp-hero">';
		echo cmp_ring($win_rate1, 'l', get_label('[0] of [1]', $a->wins, $a->games));
		echo '<div class="cmp-hero-mid"><span>' . get_label('Win rate') . '</span></div>';
		echo cmp_ring($win_rate2, 'r', get_label('[0] of [1]', $b->wins, $b->games));
		echo '</div>';

		echo '<div class="sheet cmp-rows">';
		$max = max($a->games, $b->games, 1);
		cmp_row(get_label('Games played'), $a->games, $b->games, '', '', $a->games / $max, $b->games / $max, 1, $a->games, $b->games);
		// How many, as the line says; who wins more often is the rings above.
		$max = max($a->wins, $b->wins, 1);
		cmp_row(get_label('Wins'), $a->wins, $b->wins, cmp_format_percent($win_rate1), cmp_format_percent($win_rate2), $a->wins / $max, $b->wins / $max, 1, $a->wins, $b->wins);
		$this->warnings_row($a, $b);
		$this->tech_fouls_row($a, $b);
		$this->black_votes_rows($a, $b);
		echo '</div>';
	}

	private function warnings_row($a, $b)
	{
		$this->per_game_row(get_label('Warnings'), $a->warns, $a->warn_games, $b->warns, $b->warn_games);
	}

	// Only where the technical fouls were entered for one of them at least: most games have none in their rules.
	private function tech_fouls_row($a, $b)
	{
		if ($a->tech_foul_games > 0 || $b->tech_foul_games > 0)
		{
			$this->per_game_row(get_label('Technical fouls'), $a->tech_fouls, $a->tech_foul_games, $b->tech_fouls, $b->tech_foul_games);
		}
	}

	// A row of something bad, counted per game over the games where it was entered: less is better.
	private function per_game_row($label, $count1, $games1, $count2, $games2)
	{
		$per_game1 = $games1 > 0 ? $count1 / $games1 : 0;
		$per_game2 = $games2 > 0 ? $count2 / $games2 : 0;
		$max = max($per_game1, $per_game2);
		cmp_row($label, $count1, $count2,
			get_label('[0] per game', number_format($per_game1, 2)), get_label('[0] per game', number_format($per_game2, 2)),
			$max > 0 ? $per_game1 / $max : 0, $max > 0 ? $per_game2 / $max : 0, -1, $per_game1, $per_game2);
	}

	// The votes against blacks: of all the votes, of the ones in the critical rounds, of the deciding ones.
	private function black_votes_rows($a, $b)
	{
		$this->votes_row(get_label('Votes against blacks'), $a->voted_black, $a->votes, $b->voted_black, $b->votes);
		$this->votes_row(get_label('Votes against blacks in critical rounds'), $a->crit_black, $a->crit_votes, $b->crit_black, $b->crit_votes);
		$this->votes_row(get_label('Deciding votes against blacks'), $a->out_black, $a->out_votes, $b->out_black, $b->out_votes);
		// how they voted when a split came to killing all
		$this->votes_row(get_label('For killing all in round 0'), $a->kill_all_yes_0, $a->kill_all_0, $b->kill_all_yes_0, $b->kill_all_0);
		$this->votes_row(get_label('For killing all with four left'), $a->kill_all_yes_4, $a->kill_all_4, $b->kill_all_yes_4, $b->kill_all_4);
		$this->votes_row(get_label('For killing all in other rounds'), $a->kill_all_yes, $a->kill_all, $b->kill_all_yes, $b->kill_all);
	}

	// A row of a share of votes: $n1 of the $d1 votes of the first, $n2 of the $d2 of the second. Neither
	// is better: what a share of votes says depends on the role. Not shown when neither had such votes.
	private function votes_row($label, $n1, $d1, $n2, $d2)
	{
		if ($d1 <= 0 && $d2 <= 0)
		{
			return;
		}
		$percent1 = cmp_percent($n1, $d1);
		$percent2 = cmp_percent($n2, $d2);
		cmp_row($label, cmp_format_percent($percent1), cmp_format_percent($percent2),
			get_label('[0] of [1] votes', $n1, $d1), get_label('[0] of [1] votes', $n2, $d2),
			$percent1 / 100, $percent2 / 100, 0, 0, 0);
	}

	// The games the two played at one table, as a condition after "FROM players p1 JOIN players p2 JOIN games g".
	private function together_condition()
	{
		$condition = new SQL(
			' WHERE p1.user_id = ? AND p2.user_id = ? AND g.result > 0 AND (g.flags & ' . GAME_FLAG_CANCELED . ') = 0' . $this->scope->sql .
			cmp_role_sql('p1', $this->p1->role) . cmp_role_sql('p2', $this->p2->role), $this->p1->id, $this->p2->id);
		switch ($this->team)
		{
			case CMP_TEAM_SAME:
				$condition->add(' AND (p1.role < ' . ROLE_MAFIA . ') = (p2.role < ' . ROLE_MAFIA . ')');
				break;
			case CMP_TEAM_OPPOSITE:
				$condition->add(' AND (p1.role < ' . ROLE_MAFIA . ') <> (p2.role < ' . ROLE_MAFIA . ')');
				break;
		}
		return $condition;
	}

	private function show_games()
	{
		global $_lang, $_page;

		$from = ' FROM players p1 JOIN players p2 ON p2.game_id = p1.game_id JOIN games g ON g.id = p1.game_id';
		$condition = $this->together_condition();
		list ($count) = Db::record(get_label('game'), 'SELECT count(*)' . $from, $condition);
		if ($count == 0)
		{
			echo '<p class="empty">' . get_label('They have not played together.') . '</p>';
			return;
		}

		echo '<p class="cmp-count">' . get_label('Games together') . ': <b>' . $count . '</b></p>';
		show_pages_navigation(PAGE_SIZE, $count);

		echo '<div class="sheet"><table class="tbl games cmp-games">';
		echo '<thead><tr><th class="cmp-me l" scope="col">' . $this->p1->name . '</th>';
		echo '<th scope="col">' . get_label('Game') . '</th>';
		echo '<th scope="col">' . get_label('Result') . '</th>';
		echo '<th class="p2" scope="col">' . get_label('Club') . '</th>';
		echo '<th class="cmp-me r" scope="col">' . $this->p2->name . '</th>';
		echo '</tr></thead><tbody>';

		$query = new DbQuery(
			'SELECT g.id, c.id, nc.name, c.flags, c.icon, ct.timezone, g.start_time, g.result, g.flags, g.video_id, e.id, ne.name, e.flags, e.icon, t.id, nt.name, t.flags, t.icon, g.table_num, g.game_num,' .
			' p1.role, p1.won, p2.role, p2.won' . $from .
			' JOIN clubs c ON c.id = g.club_id' .
			' JOIN names nc ON nc.id = c.name_id AND (nc.langs & '.$_lang.') <> 0' .
			' JOIN events e ON e.id = g.event_id' .
			' JOIN names ne ON ne.id = e.name_id AND (ne.langs & '.$_lang.') <> 0' .
			' LEFT OUTER JOIN tournaments t ON t.id = g.tournament_id' .
			' LEFT OUTER JOIN names nt ON nt.id = t.name_id AND (nt.langs & '.$_lang.') <> 0' .
			' JOIN addresses a ON a.id = e.address_id' .
			' JOIN cities ct ON ct.id = a.city_id', $condition);
		$query->add(' ORDER BY g.end_time DESC, g.id DESC LIMIT ' . ($_page * PAGE_SIZE) . ',' . PAGE_SIZE);
		while ($row = $query->next())
		{
			$g = new stdClass();
			list ($g->id, $g->club_id, $g->club_name, $g->club_flags, $g->club_icon, $g->timezone, $g->start, $g->result, $g->flags, $g->video_id,
				$g->event_id, $g->event_name, $g->event_flags, $g->event_icon, $g->tournament_id, $g->tournament_name, $g->tournament_flags, $g->tournament_icon, $g->table_num, $g->game_num,
				$role1, $won1, $role2, $won2) = $row;
			$tie = ($g->result == GAME_RESULT_TIE);
			echo '<tr>';
			echo '<td class="cmp-me l"><span>' . cmp_face($won1 > 0, $tie) . cmp_role_icon($role1) . '</span></td>';
			echo game_row_cell($g, array('tournament', 'event', 'time'), '&user_id=' . $this->p1->id);
			echo game_result_cell($g);
			echo game_club_cell($g);
			echo '<td class="cmp-me r"><span>' . cmp_role_icon($role2) . cmp_face($won2 > 0, $tie) . '</span></td>';
			echo '</tr>';
		}
		echo '</tbody></table></div>';
		show_pages_navigation(PAGE_SIZE, $count);
	}

	private function show_together()
	{
		$from = ' FROM players p1 JOIN players p2 ON p2.game_id = p1.game_id JOIN games g ON g.id = p1.game_id';
		$condition = $this->together_condition();

		$a = new stdClass();
		$b = new stdClass();
		$row = Db::record(get_label('game'),
			'SELECT count(*), IFNULL(SUM(p1.won > 0), 0), IFNULL(SUM(p2.won > 0), 0),' .
			' IFNULL(SUM(p1.won > 0 AND p2.won = 0), 0), IFNULL(SUM(p2.won > 0 AND p1.won = 0), 0), IFNULL(SUM(p1.won > 0 AND p2.won > 0), 0),' .
			cmp_sums_sql('p1') . ',' . cmp_sums_sql('p2') . ',' .
			' IFNULL(SUM(' . CMP_HAS_DEATH . '), 0),' .
			' IFNULL(SUM(' . CMP_HAS_DEATH . ' AND p1.kill_type = ' . KILL_TYPE_SURVIVED . '), 0),' .
			' IFNULL(SUM(' . CMP_HAS_DEATH . ' AND p2.kill_type = ' . KILL_TYPE_SURVIVED . '), 0)' .
			$from, $condition);
		list ($games, $a->wins, $b->wins, $only1, $only2, $both) = $row;
		$i = cmp_read_sums($a, $row, 6);
		$i = cmp_read_sums($b, $row, $i);
		list ($death_games, $a->survived, $b->survived) = array_slice($row, $i, 3);
		if ($games == 0)
		{
			echo '<p class="empty">' . get_label('They have not played together.') . '</p>';
			return;
		}
		$a->games = $b->games = $games;
		$neither = $games - $only1 - $only2 - $both;

		// The votes of each of them against the other, from the votings of the games - the ones the stats count
		// (include/votings.php), not in round 0 and not where the votes were split.
		foreach (array($a, $b) as $st)
		{
			$st->each_other = $st->each_all = $st->crit_other = $st->crit_all = $st->out_other = 0;
		}
		$query = new DbQuery('SELECT g.json, p1.number, p2.number' . $from, $condition);
		$query->add(' AND ' . CMP_HAS_VOTING);
		while ($row = $query->next())
		{
			list ($json, $num1, $num2) = $row;
			$game = json_decode($json);
			if (!isset($game->players))
			{
				continue;
			}
			$this->count_votes($game, $num1, $num2, $a, $b);
		}

		echo '<div class="cmp-hero together">';
		echo '<div class="cmp-total"><b>' . $games . '</b><span>' . get_label('games together') . '</span></div>';
		echo '<div class="cmp-stack">';
		$parts = array(
			array($only1, 's1', get_label('Only [0] won', $this->p1->name)),
			array($both, 'sb', get_label('Both won')),
			array($neither, 'sn', get_label('Both lost')),
			array($only2, 's2', get_label('Only [0] won', $this->p2->name)));
		foreach ($parts as $part)
		{
			if ($part[0] > 0)
			{
				echo '<i class="' . $part[1] . '" style="flex-grow: ' . $part[0] . '" title="' . htmlspecialchars($part[2], ENT_QUOTES) . ': ' . $part[0] . '">' . $part[0] . '</i>';
			}
		}
		echo '</div><div class="cmp-legend">';
		foreach ($parts as $part)
		{
			if ($part[0] > 0)
			{
				echo '<span><i class="' . $part[1] . '"></i>' . $part[2] . ' <b>' . $part[0] . '</b></span>';
			}
		}
		echo '</div></div>';

		echo '<div class="sheet cmp-rows">';
		$win_rate1 = cmp_percent($a->wins, $games);
		$win_rate2 = cmp_percent($b->wins, $games);
		cmp_row(get_label('Wins'), $a->wins, $b->wins, cmp_format_percent($win_rate1), cmp_format_percent($win_rate2), $win_rate1 / 100, $win_rate2 / 100, 1, $a->wins, $b->wins);
		$this->votes_row(get_label('Votes against each other'), $a->each_other, $a->each_all, $b->each_other, $b->each_all);
		// of their votes against the other, how many voted the other out
		$this->votes_row(get_label('Deciding votes against each other'), $a->out_other, $a->each_other, $b->out_other, $b->each_other);
		$this->votes_row(get_label('Votes against each other in critical rounds'), $a->crit_other, $a->crit_all, $b->crit_other, $b->crit_all);
		$this->black_votes_rows($a, $b);
		$this->warnings_row($a, $b);
		$this->tech_fouls_row($a, $b);
		$survived1 = cmp_percent($a->survived, $death_games);
		$survived2 = cmp_percent($b->survived, $death_games);
		cmp_row(get_label('Survived to the end'), $a->survived, $b->survived, cmp_format_percent($survived1), cmp_format_percent($survived2), $survived1 / 100, $survived2 / 100, 1, $a->survived, $b->survived);
		echo '</div>';
	}

	// Counts the votes of the players at $num1 and $num2 against each other into $stats1 and $stats2, only in
	// the votings both of them voted in - in the others one of them could not vote against the other:
	//   each_all, each_other - all their votes, and the ones against the other;
	//   crit_all, crit_other - the same in the critical rounds;
	//   out_other            - the ones of each_other that were deciding: the other was voted out.
	private function count_votes($game, $num1, $num2, $stats1, $stats2)
	{
		foreach (stats_votings($game->players) as $voting)
		{
			if (!isset($voting->votes[$num1]) || !isset($voting->votes[$num2]))
			{
				continue;
			}
			foreach (array(array($num1, $num2, $stats1), array($num2, $num1, $stats2)) as $side)
			{
				list ($num, $other, $st) = $side;
				$vote = $voting->votes[$num];
				++$st->each_all;
				if ($voting->critical)
				{
					++$st->crit_all;
				}
				if ($vote == $other)
				{
					++$st->each_other;
					if ($voting->critical)
					{
						++$st->crit_other;
					}
					if ($vote == $voting->out)
					{
						++$st->out_other;
					}
				}
			}
		}
	}

	protected function js()
	{
?>
		function cmpPick1(u) { goTo({ id1: u.id, page: undefined }); }
		function cmpPick2(u) { goTo({ id2: u.id, page: undefined }); }
<?php
	}
}

$page = new Page();
$page->run(get_label('Players comparison'));

?>
