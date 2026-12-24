<?php

require_once __DIR__ . '/page_base.php';
require_once __DIR__ . '/league.php';
require_once __DIR__ . '/rules.php';

define('ALL_CLUBS', -1);
define('MY_CLUBS', 0);

function has_club_buttons($id, $flags, $memb_flags)
{
	global $_profile;
	return $_profile != NULL;
}

function show_club_buttons($id, $name, $flags, $memb_flags)
{
	global $_profile;

	$no_buttons = true;
	if ($_profile != NULL && $id > 0)
	{
		$can_manage = false;
		if (($flags & CLUB_FLAG_CLOSED) != 0)
		{
			if ($_profile->is_admin() || ($memb_flags != NULL && ($memb_flags & USER_PERM_MANAGER) != 0))
			{
				echo '<button class="icon" onclick="mr.restoreClub(' . $id . ')" title="' . get_label('Restore [0]', $name) . '">' . PageBase::icon('restore') . '</button>';
				$no_buttons = false;
			}
		}
		else 
		{
			// Joining a club and leaving it are done on the tab Clubs of the player (user_clubs.php), not
			// with a button on every club: the button looked like one more control of a manager and
			// said nothing about what it was for.
			$can_manage = is_permitted(PERMISSION_ADMIN);
			if ($memb_flags != NULL && ($memb_flags & USER_PERM_MANAGER))
			{
				$can_manage = true;
			}
			
			if ($can_manage)
			{
				echo '<button class="icon" onclick="mr.editClub(' . $id . ')" title="' . get_label('Edit [0]', $name) . '">' . PageBase::icon('edit') . '</button>';
				echo '<button class="icon" onclick="mr.closeClub(' . $id . ')" title="' . get_label('Close [0]', $name) . '">' . PageBase::icon('trash') . '</button>';
				$no_buttons = false;
			}
			// Playing the game is not here: the red button of the header starts it, and the menu of a
			// club is not where anyone looks for it.
		}
	}
	
	if ($no_buttons)
	{
		echo '<img src="images/transp.png" height="26">';
	}
}

// What is under "Management" in the menu "≡" of a club: on its own page and on its card in the lists
// (see card_menu() in include/cards.php). For whoever manages it.
// For a manager or a referee of it; $is_manager tells the two apart.
function club_manage_items($id, $name, $is_manager)
{
	// From what is looked after most often to what is looked after least: what the club plays, who
	// plays it, how it is played, where, and what was done.
	$items = array();
	$items[] = new MenuItem('club_upcoming_events.php?id=' . $id, get_label('Events'), get_label('[0] upcoming events', $name), NULL, false, 'cal');
	if ($is_manager)
	{
		$items[] = new MenuItem('club_upcoming_tournaments.php?id=' . $id, get_label('Tournaments'), get_label('[0] upcoming tournaments', $name), NULL, false, 'trophy');
		$items[] = new MenuItem('club_upcoming_series.php?id=' . $id, get_label('Series'), get_label('[0] series', $name), NULL, false, 'layers');
	}
	$items[] = new MenuItem(null, null, null);
	$items[] = new MenuItem('club_regs.php?id=' . $id, get_label('Members'), get_label('[0] members', $name), NULL, false, 'users');
	$items[] = new MenuItem('club_pairs.php?id=' . $id, get_label('Pairs'), get_label('[0] pairs', $name), NULL, false, 'pair');
	if ($is_manager)
	{
		$items[] = new MenuItem(null, null, null);
		$items[] = new MenuItem('club_scorings.php?id=' . $id, get_label('Rules'), get_label('Game rules and scoring systems of [0]', $name), NULL, false, 'book');
		$items[] = new MenuItem('club_sounds.php?id=' . $id, get_label('Game sounds'), get_label('Sounds in the game for prompting players on speech end.'), NULL, false, 'sound');
	}
	$items[] = new MenuItem(null, null, null);
	$items[] = new MenuItem('club_addresses.php?id=' . $id, get_label('Addresses'), get_label('[0] addresses', $name), NULL, false, 'pin');
	if ($is_manager)
	{
		$items[] = new MenuItem('club_adverts.php?id=' . $id, get_label('Adverts'), get_label('[0] adverts', $name), NULL, false, 'megaphone');
		$items[] = new MenuItem(null, null, null);
		$items[] = new MenuItem('club_log.php?id=' . $id, get_label('Log'), get_label('[0] log', $name), NULL, false, 'log');
	}
	return $items;
}

class ClubPageBase extends PageBase
{
	protected $id;
	protected $name;
	protected $flags;
	protected $icon;
	protected $langs;
	protected $rules_code;
	protected $url;
	protected $email;
	protected $phone;
	protected $fee;
	protected $currency_id;
	protected $currency_pattern;
	protected $country;
	protected $city;
	protected $scoring_id;
	protected $memb_flags;
	protected $is_manager;
	protected $is_referee;
	protected $timezone;
	protected $city_id;
	protected $country_id;
	protected $parent_id;
	protected $parent_name;
	protected $parent_flags;
	protected $parent_icon;

	protected $event_pic;
	protected $league_pic;
	
	protected function prepare()
	{
		global $_lang, $_profile;
	
		if (!isset($_REQUEST['id']))
		{
			throw new FatalExc(get_label('Unknown [0]', get_label('club')));
		}
		$this->id = $_REQUEST['id'];

		$this->is_manager = false;
		$this->is_referee = false;
		$user_id = -1;
		if ($_profile != NULL)
		{
			$user_id = $_profile->user_id;
			$this->is_manager = $_profile->is_club_manager($this->id);
			$this->is_referee = $_profile->is_club_referee($this->id);
		}
		
		list ($this->name, $this->flags, $this->icon, $this->url, $this->langs, $this->rules_code, $this->email, $this->phone, $this->fee, $this->currency_id, $this->currency_pattern, $this->country, $this->city, $this->memb_flags, $this->scoring_id, $this->timezone, $this->parent_id, $this->parent_name, $this->parent_flags, $this->parent_icon, $this->city_id, $this->country_id) =
			Db::record(
				get_label('club'),
				'SELECT nc.name, c.flags, c.icon, c.web_site, c.langs, c.rules, c.email, c.phone, c.fee, c.currency_id, cu.pattern, ncr.name, nct.name, u.flags, c.scoring_id, ct.timezone, p.id, np.name, p.flags, p.icon, ct.id, cr.id FROM clubs c ' .
					'JOIN names nc ON nc.id = c.name_id AND (nc.langs & '.$_lang.') <> 0 ' .
					'JOIN cities ct ON ct.id = c.city_id ' .
					'JOIN countries cr ON cr.id = ct.country_id ' .
					'JOIN names nct ON nct.id = ct.name_id AND (nct.langs & '.$_lang.') <> 0 ' .
					'JOIN names ncr ON ncr.id = cr.name_id AND (ncr.langs & '.$_lang.') <> 0 ' .
					'LEFT OUTER JOIN club_regs u ON u.club_id = c.id AND u.user_id = ? ' .
					'LEFT OUTER JOIN clubs p ON c.parent_id = p.id ' .
					'LEFT OUTER JOIN names np ON np.id = p.name_id AND (np.langs & '.$_lang.') <> 0 ' .
					'LEFT OUTER JOIN currencies cu ON c.currency_id = cu.id ' .
					'WHERE c.id = ?',
				$user_id, $this->id);
				
		$this->rules_code = upgrade_rules_code($this->rules_code);
		$this->event_pic = new Picture(EVENT_PICTURE, new Picture(TOURNAMENT_PICTURE, new Picture(ADDRESS_PICTURE)));
		$this->league_pic = new Picture(LEAGUE_PICTURE);
	}

	protected function show_title()
	{
		global $_profile, $_lang;
		
		$menu = array
		(
			new MenuItem('club_main.php?id=' . $this->id, get_label('Club'), get_label('[0] main page', $this->name))
			, new MenuItem('club_ratings.php?id=' . $this->id, get_label('Ratings'), get_label('[0] ratings', $this->name))
			, new MenuItem('club_series.php?id=' . $this->id, get_label('Series'), get_label('[0] series history', $this->name))
			, new MenuItem('club_tournaments.php?id=' . $this->id, get_label('Tournaments'), get_label('[0] tournaments history', $this->name))
			, new MenuItem('club_events.php?id=' . $this->id, get_label('Events'), get_label('[0] events history', $this->name))
			, new MenuItem('club_broadcasts.php?id=' . $this->id, get_label('Broadcasts'), get_label('[0] broadcasts', $this->name))
			, new MenuItem('club_games.php?id=' . $this->id, get_label('Games'), get_label('Games list of [0]', $this->name))
			, new MenuItem('#stats', get_label('Stats'), NULL, array
			(
				new MenuItem('club_stats.php?id=' . $this->id, get_label('General~stats'), get_label('General statistics. How many games played, mafia winning percentage, how many players, etc.', PRODUCT_NAME))
				, new MenuItem('club_town_wins.php?id=' . $this->id, get_label('Town wins'), get_label('How often the town wins after a broken round 0, a miss, a self-shot, a sheriff shot the first night and more, against how often it wins at all.'))
				, new MenuItem('club_by_numbers.php?id=' . $this->id, get_label('By numbers'), get_label('Statistics by table numbers. What is the most winning number, or what number is shot more often.'))
				, new MenuItem('player_compare.php?club_id=' . $this->id, get_label('Compare players'), get_label('Compare two players in these games: how each of them plays, and how they play together.'))
				, new MenuItem('club_nominations.php?id=' . $this->id, get_label('Nomination winners'), get_label('Custom nomination winners. For example who had most warnings, or who was checked by sheriff most often.'))
				, new MenuItem('club_referees.php?id=' . $this->id, get_label('Referees'), get_label('Referees statistics of [0]', $this->name))
				, new MenuItem('club_competition.php?id=' . $this->id, get_label('Competition chart'), get_label('How players were competing in the club.'))
			))
			, new MenuItem('#resources', get_label('Resources'), NULL, array
			(
				new MenuItem('club_rules.php?id=' . $this->id, get_label('Rulebook'), get_label('Rules of the game in [0]', $this->name))
				, new MenuItem('club_albums.php?id=' . $this->id, get_label('Photos'), get_label('Photo albums'))
				, new MenuItem('club_videos.php?id=' . $this->id, get_label('Videos'), get_label('Videos from various events.'))
				// , new MenuItem('club_tasks.php?id=' . $this->id, get_label('Tasks'), get_label('Learning tasks and puzzles.'))
				// , new MenuItem('club_articles.php?id=' . $this->id, get_label('Articles'), get_label('Books and articles.'))
				// , new MenuItem('club_links.php?id=' . $this->id, get_label('Links'), get_label('Links to custom mafia web sites.'))
			))
		);
			
		if ($this->is_manager || $this->is_referee)
		{
			$menu[] = new MenuItem('#other', get_label('Management'), NULL, club_manage_items($this->id, $this->name, $this->is_manager));
		}

		$h = new EntityHeader($this->name, get_label('Clubs'), 'clubs.php');
		$h->off = ($this->flags & CLUB_FLAG_CLOSED) != 0;
		if ($this->is_manager && !$h->off)
		{
			$h->prep = new MenuItem('club_management.php?id=' . $this->id, get_label('Management'), get_label('Manage [0].', $this->name));
		}

		$this->club_pic->set($this->id, $this->name, $this->flags, $this->icon);
		$h->art = card_art($this->club_pic, $this->name);
		$h->actions = PageBase::capture(function() { show_club_buttons($this->id, $this->name, $this->flags, $this->memb_flags); });
		if ($h->off)
		{
			$h->sub = '<span class="chip off">' . get_label('closed') . '</span>';
		}

		$h->fact('pin', place_links($this->city_id, $this->city, $this->country_id, $this->country));
		if ($this->url != '')
		{
			$h->fact('link', '<a href="' . $this->url . '" target="_blank">' . PageBase::url_host($this->url) . '</a>');
		}
		if ($this->parent_id != NULL)
		{
			$parent_pic = new Picture(CLUB_PICTURE);
			$parent_pic->set($this->parent_id, $this->parent_name, $this->parent_flags, $this->parent_icon);
			$h->fact('users', PageBase::entity_link($parent_pic, $this->parent_name));
		}
		$leagues = '';
		$query = new DbQuery('SELECT l.id, nl.name, l.flags, l.icon FROM league_clubs c JOIN leagues l ON l.id = c.league_id JOIN names nl ON nl.id = l.name_id AND (nl.langs & '.$_lang.') <> 0 WHERE c.club_id = ? ORDER BY nl.name', $this->id);
		while ($row = $query->next())
		{
			list($league_id, $league_name, $league_flags, $league_icon) = $row;
			$this->league_pic->set($league_id, $league_name, $league_flags, $league_icon);
			$leagues .= PageBase::entity_link($this->league_pic, $league_name);
		}
		$h->fact('trophy', $leagues);

		$this->show_entity_header($h, $menu);
	}
}

function get_club_request_action($name, $club_id, $club_name, $parent_id, $parent_name)
{
	if ($club_id != NULL)
	{
		if ($parent_id > 0)
		{
			return get_label('Move [0] to [1] club system', $club_name, $parent_name);
		}
		return get_label('Make [0] a top level club', $club_name);
	}
	else if ($parent_id > 0)
	{
		return get_label('Create a club [0] in [1] club system', $name, $parent_name);
	}
	return get_label('Create a top level club [0]', $name);
}

// The system of a club (clubs.system_league_id): a global league whose defaults - rules and
// systems - the club takes, see op create and op change in api/ops/club.php. The first, empty
// option is none. The league already picked stays on the list even if it is no longer global.
function show_system_league_select($id, $selected_id = 0)
{
	global $_lang;

	$selected_id = (int)$selected_id;
	echo '<select id="' . $id . '">';
	show_option(0, $selected_id, '');
	$query = new DbQuery('SELECT l.id, n.name FROM leagues l JOIN names n ON n.id = l.name_id AND (n.langs & '.$_lang.') <> 0 WHERE ((l.flags & ' . LEAGUE_FLAG_GLOBAL . ') <> 0 AND (l.flags & ' . LEAGUE_FLAG_CLOSED . ') = 0) OR l.id = ? ORDER BY n.name', $selected_id);
	while ($row = $query->next())
	{
		list($league_id, $league_name) = $row;
		show_option((int)$league_id, $selected_id, $league_name);
	}
	echo '</select>';
}

?>