<?php

require_once 'include/tournament.php';
require_once 'include/pages.php';
require_once 'include/seating.php';
require_once 'include/preparation.php';
require_once 'include/table_hiding.php';
require_once 'include/scoring.php';
require_once 'include/rules.php';
require_once 'include/tournament_schema.php';
require_once 'include/cards.php';
require_once 'include/tournament_source.php';

// The tabs of a tournament whose games are written down on this site. What a tournament actually
// has depends on how it is entered - see tabKinds() and include/tournament_source.php - but these
// numbers are the tabs of such a tournament, and they are also what every tab is called by.
//
// The numbers are stored - tournaments.preparation_stage remembers the tab a tournament was left
// on - so renumbering the tabs means moving the stored numbers too, the way db/alter210.sql,
// db/alter211.sql and db/alter238.sql did.
//
// How the tournament is entered is asked first, and it is all that tab asks: every tab after it
// is there because of the answer - see tabKinds() and include/tournament_source.php.
define('PREP_TAB_SOURCE', 0);
// The scheme comes before the rules and the hiding of the table because taking a schema of a
// league here replaces both, along with the rounds, the scoring and the awards.
define('PREP_TAB_SCHEME', 1);
// The rules the games are played by, the scoring and the special awards.
define('PREP_TAB_RULES', 2);
// What the scoring table hides until the tournament ends. It is decided once the rounds are
// known, and long before any of them is played: the table hides itself when the moment comes.
define('PREP_TAB_TABLE', 3);
// The notification of the new registrations links straight here, by this number as the kind of the
// tab (kind=4, not tab=4) - see sendTournamentRegNotification() in send_emails.php. Renumbering the
// kinds means fixing that link.
define('PREP_TAB_REGISTRATIONS', 4);
// The broadcasts are set up before anybody is paired or seated: the addresses have to be in
// before the games are played, or there is nothing for a game to be tied to as it is written
// down - see include/broadcast.php.
define('PREP_TAB_STREAMS', 5);
define('PREP_TAB_PAIRS', 6);
define('PREP_TAB_SEATING', 7);

class Page extends TournamentPageBase
{
	use PreparationTabs;
	use TournamentSourceTabs;

	private $tab;
	private $tab_count;
	private $tab_kinds;            // which tab is which, in their order - see tabKinds()
	private $source;               // how the tournament is entered, one of TOURNAMENT_SOURCE_*
	private $rounds;
	private $long_term;            // a long-term tournament has no rounds of its own, see showSchemeTab()
	private $scheme_players;
	private $scheme_tables;
	private $reg_players;
	private $reg_referees;
	private $regs_complete;
	private $prep_tournament_id;   // see the trait: these rounds all belong to this tournament
	private $scheme_valid;

	// Which tab is being shown, as one of the PREP_TAB_* kinds. The tabs of the fields of the
	// tournament itself are numbered below zero and are not in the list: they are their own kind,
	// PREP_TAB_DETAILS or PREP_TAB_SERIES. Not NULL - NULL == PREP_TAB_SOURCE, which is 0, so
	// "Basics" and "Series" took themselves for the first tab and held Next back until it was answered.
	private function kind($tab = NULL)
	{
		if (is_null($tab))
		{
			$tab = $this->tab;
		}
		return isset($this->tab_kinds[$tab]) ? $this->tab_kinds[$tab] : $tab;
	}

	// Which tabs the tournament has, in their order - see include/tournament_source.php. How it is
	// entered is the first tab of every tournament, whatever it is: nothing after it can be shown
	// before the answer is known. The rules are on every tournament too - even one that is nothing
	// but a table says what it was played by.
	private function tabKinds()
	{
		$kinds = array(PREP_TAB_SOURCE);
		switch ($this->source)
		{
			case TOURNAMENT_SOURCE_UNKNOWN:
				// Nobody has said yet, so there is nothing to show: what the tabs would be is
				// exactly the question being asked. They appear on the way out of this tab.
				break;

			case TOURNAMENT_SOURCE_MANUAL:
				// Nothing is known about the games, so there is nothing to set up for them: the
				// table is all there is of the tournament.
				$kinds[] = PREP_TAB_RULES;
				$kinds[] = PREP_TAB_STANDINGS;
				break;

			case TOURNAMENT_SOURCE_IMAFIA:
			case TOURNAMENT_SOURCE_EMO:
				// The import brings the rounds and the games with it, and the players of it are
				// mapped rather than registered. The scoring is still the tournament's own: it is
				// what the games are scored by as they come in.
				$kinds[] = PREP_TAB_RULES;
				$kinds[] = PREP_TAB_IMPORT;
				break;

			default:
				$kinds[] = PREP_TAB_SCHEME;
				$kinds[] = PREP_TAB_RULES;
				$kinds[] = PREP_TAB_TABLE;
				$kinds[] = PREP_TAB_REGISTRATIONS;
				$kinds[] = PREP_TAB_STREAMS;
				// A long-term tournament is not seated at all, however it is seated.
				if (!$this->long_term)
				{
					if ($this->source == TOURNAMENT_SOURCE_MWT)
					{
						// Seated by Mafia World Tour: the seating is imported from there instead
						// of being made here, so the pairs and the seatings give way to it.
						$kinds[] = PREP_TAB_MWT_ID;
						$kinds[] = PREP_TAB_MWT_SEATING;
						$kinds[] = PREP_TAB_MWT_MAPPING;
					}
					else
					{
						$kinds[] = PREP_TAB_PAIRS;
						foreach ($this->rounds as $round_row)
						{
							$kinds[] = PREP_TAB_SEATING;
						}
					}
				}
				break;
		}
		return $kinds;
	}

	// Which round the seating tab being shown is of: they are the last tabs there are, one per round.
	private function seatingRound()
	{
		return $this->tab - ($this->tab_count - count($this->rounds));
	}

	// Everything after the registrations waits for them to be complete. The streams tab is the
	// one exception - what is set up there does not depend on who is coming - but the step off
	// it does, because it leads to the pairs. See show_body(). The registrations themselves do not
	// wait for the scheme: people can sign up while it is being worked out.
	protected function nextDisabled()
	{
		if (!$this->regs_complete && $this->kind() == PREP_TAB_REGISTRATIONS)
		{
			return true;
		}
		// There is nowhere to go from the first tab until it is answered: what comes next is what
		// the answer decides. Answering it frees the button without redrawing the page - see
		// sourceChanged() in include/tournament_source.php.
		if ($this->kind() == PREP_TAB_SOURCE && $this->source == TOURNAMENT_SOURCE_UNKNOWN)
		{
			return true;
		}
		return false;
	}

	// The tabs after the first one are not listed until it is answered, but there are always some,
	// so the button says Next rather than Finish even when the list has nothing after it.
	protected function nextHidden()
	{
		return $this->kind() == PREP_TAB_SOURCE;
	}

	// The seating needs a scheme and the registrations: without them the broadcasts are as far as the
	// tournament goes for now. A seating imported from Mafia World Tour needs the rounds to put it
	// in, but not the registrations: the players come over with it.
	protected function nextUnavailable()
	{
		if ($this->kind() != PREP_TAB_STREAMS)
		{
			return false;
		}
		if ($this->source == TOURNAMENT_SOURCE_MWT)
		{
			return !$this->scheme_valid;
		}
		return !$this->scheme_valid || !$this->regs_complete;
	}

	protected function finishUrl()
	{
		return 'tournament.php?id=' . $this->id;
	}

	protected function prepare()
	{
		parent::prepare();

		if (isset($_REQUEST['tab']))
		{
			$this->tab = (int)$_REQUEST['tab'];
		}

		$this->prep_tournament_id = $this->id;
		// The scoring options are past what the trait reads: the weight of the points of the round.
		$query = new DbQuery('SELECT id, round, misc, players, tables, games, scoring_options FROM events WHERE tournament_id = ? ORDER BY round', $this->id);
		$main_rounds = array();
		$tmp_finals = array();
		while ($row = $query->next())
		{
			if ($row[1] == 0)
			{
				$main_rounds[] = $row;
			}
			else
			{
				$tmp_finals[] = $row;
			}
		}
		$this->rounds = $main_rounds;
		for ($i = count($tmp_finals) - 1; $i >= 0; --$i)
		{
			$this->rounds[] = $tmp_finals[$i];
		}

		list($preparation_stage) = Db::record(get_label('tournament'), 'SELECT preparation_stage FROM tournaments WHERE id = ?', $this->id);

		// How the tournament is entered. It is the first thing said about it, and it decides what
		// the tabs after the first one are - see tabKinds() and include/tournament_source.php.
		$this->source = tournament_source($this->flags);

		// A long-term tournament is played on the ordinary days of its club. It is not seated, and
		// its events are not rounds anybody lays out here, so it goes no further than the streams.
		$this->long_term = ($this->flags & TOURNAMENT_FLAG_LONG_TERM) != 0;
		if ($this->long_term)
		{
			$this->rounds = array();
		}
		$this->tab_kinds = $this->tabKinds();
		$this->tab_count = count($this->tab_kinds);
		// kind - which tab, not where it is (PREP_TAB_*): a link from outside, a notification, cannot
		// know the place - it depends on how the tournament is entered. It goes on as the place, tab,
		// and kind is not kept in the address: the tabs switch by goTo({tab: ...}), which keeps the
		// rest of it, and kind would bring every one of them back here. A tournament without that tab
		// opens where it would anyway.
		//
		// Not bck either: initiate_session() has done what it is for already - the page it came from is on
		// the list of the way back - and its own redirect, without it, is replaced by this one. Kept, it
		// would be done again on the page this goes to, and put this address on the list: "Back" would come
		// here, be sent on to the tab, and never get back to where the link was (notifications.php).
		if (isset($_GET['kind']))
		{
			$params = $_GET;
			unset($params['kind'], $params['bck']);
			$kind_tab = array_search((int)$_GET['kind'], $this->tab_kinds, true);
			if ($kind_tab !== false)
			{
				$params['tab'] = $kind_tab;
			}
			throw new RedirectExc('tournament_preparation.php?' . http_build_query($params));
		}
		$this->prepareSource();

		$this->scheme_players = 0;
		$this->scheme_tables = 0;
		foreach ($this->rounds as $row)
		{
			list($event_id, $round_num, $misc, $players, $tables, $games) = $row;
			if ($round_num == 0)
			{
				$this->scheme_players += (int)$players;
				$this->scheme_tables += (int)$tables;
			}
		}

		list($this->reg_players) = Db::record(get_label('registration'),
			'SELECT COUNT(*) FROM tournament_regs WHERE tournament_id = ? AND (flags & ?) <> 0 AND (flags & ?) = 0',
			$this->id, USER_PERM_PLAYER, USER_TOURNAMENT_FLAG_NOT_ACCEPTED);
		list($this->reg_referees) = Db::record(get_label('registration'),
			'SELECT COUNT(*) FROM tournament_regs WHERE tournament_id = ? AND (flags & ?) <> 0 AND (flags & ?) = 0',
			$this->id, USER_PERM_REFEREE, USER_TOURNAMENT_FLAG_NOT_ACCEPTED);
		$this->regs_complete = ($this->reg_players >= $this->scheme_players && $this->reg_referees >= $this->scheme_tables);

		$this->scheme_valid = $this->long_term || !empty($this->rounds);
		foreach ($this->rounds as $round_row)
		{
			$p = (int)$round_row[3];
			$t = (int)$round_row[4];
			$g = (int)$round_row[5];
			if ($p < 10 || $t < 1 || $g < 1 || $t > (int)floor($p / 10))
			{
				$this->scheme_valid = false;
				break;
			}
		}

		if (!isset($_REQUEST['tab']))
		{
			$this->tab = (int)$preparation_stage;
		}
		if (($this->tab == PREP_TAB_DETAILS || $this->tab == PREP_TAB_SERIES) && $this->canEditDetails())
		{
			// The fields of the tournament itself, and its series - see include/details_tab.php.
			// Never stored as the tab it was left on: coming back, a manager goes on with the
			// preparation.
		}
		else if ($this->tab < 0 || $this->tab >= $this->tab_count)
		{
			// The first tab there is, whichever one that is - see tabKinds().
			$this->tab = 0;
		}
	}

	// The fields of the tournament are its managers', not its referees' - the ones who could edit
	// it in the dialog.
	protected function canEditDetails()
	{
		return is_permitted(PERMISSION_CLUB_MANAGER | PERMISSION_TOURNAMENT_MANAGER, $this->club_id, $this->id);
	}

	// The series the tournament plays in are a tab of their own after "Basics": the same form, the
	// other part of it.
	protected function lastDetailsTab()
	{
		return PREP_TAB_SERIES;
	}

	private function showRegistrationsTab()
	{
		global $_lang;

		list ($tournament_flags) = Db::record(get_label('tournament'), 'SELECT flags FROM tournaments WHERE id = ?', $this->id);
		$this->navBar();
		// Without it only a manager can register anybody, and what players ask for themselves
		// is not taken.
		echo '<p><label><input type="checkbox" class="toggle" id="prep-self-reg"' . (($tournament_flags & TOURNAMENT_FLAG_REGISTRATION_CLOSED) ? '' : ' checked') .
			' onchange="setTournamentFlag(' . TOURNAMENT_FLAG_REGISTRATION_CLOSED . ', !this.checked)"> ' . get_label('participants can register themselves') . '</label></p>';

		$total_tables = 0;
		$total_players = 0;
		foreach ($this->rounds as $row)
		{
			list($event_id, $round_num, $misc, $players, $tables, $games) = $row;
			if ($round_num == 0)
			{
				$total_tables += (int)$tables;
				$total_players += (int)$players;
			}
		}

		$sel =
			// The two last are the places in the tables of players and of referees - see
			// tournament_reg_places().
			'SELECT tr.user_id, nu.name, u.email, u.icon, tr.flags, tr.icon, cr.icon, ni.name, u.club_id, nc.name, c.flags, c.icon, tr.player_slot, tr.referee_slot FROM tournament_regs tr' .
			' JOIN users u ON u.id = tr.user_id' .
			' JOIN names nu ON nu.id = u.name_id AND (nu.langs & ' . $_lang . ') <> 0' .
			' JOIN cities i ON i.id = u.city_id' .
			' JOIN names ni ON ni.id = i.name_id AND (ni.langs & ' . $_lang . ') <> 0' .
			' LEFT JOIN clubs c ON c.id = u.club_id' .
			' LEFT OUTER JOIN names nc ON nc.id = c.name_id AND (nc.langs & ' . $_lang . ') <> 0' .
			// The club holding the tournament can keep a photo of a player of its own, and that
			// is the row it is marked in. Without it the list falls back to the account picture
			// and so says something different from the photo dialog, which reads all three.
			' LEFT JOIN club_regs cr ON cr.user_id = u.id AND cr.club_id = ' . (int)$this->club_id .
			' WHERE tr.tournament_id = ?';
		$accepted = ' AND (tr.flags & ' . USER_TOURNAMENT_FLAG_NOT_ACCEPTED . ') = 0';

		$managers = array();
		$query = new DbQuery($sel . ' AND (tr.flags & ' . USER_PERM_MANAGER . ') <> 0' . $accepted . ' ORDER BY nu.name', $this->id);
		while ($row = $query->next()) { $managers[] = $row; }

		$referees = array();
		$query = new DbQuery($sel . ' AND (tr.flags & ' . USER_PERM_REFEREE . ') <> 0' . $accepted . ' ORDER BY tr.reg_order ASC, nu.name', $this->id);
		while ($row = $query->next()) { $referees[] = $row; }

		$players = array();
		if ($this->team_size > 1)
		{
			$sel_team =
				'SELECT tr.user_id, nu.name, u.email, u.icon, tr.flags, tr.icon, cr.icon, ni.name, u.club_id, nc.name, c.flags, c.icon, tr.team_id, t.name FROM tournament_regs tr' .
				' JOIN users u ON u.id = tr.user_id' .
				' JOIN names nu ON nu.id = u.name_id AND (nu.langs & ' . $_lang . ') <> 0' .
				' JOIN cities i ON i.id = u.city_id' .
				' JOIN names ni ON ni.id = i.name_id AND (ni.langs & ' . $_lang . ') <> 0' .
				' LEFT JOIN clubs c ON c.id = u.club_id' .
				' LEFT OUTER JOIN names nc ON nc.id = c.name_id AND (nc.langs & ' . $_lang . ') <> 0' .
				' LEFT JOIN club_regs cr ON cr.user_id = u.id AND cr.club_id = ' . (int)$this->club_id .
				' LEFT JOIN tournament_teams t ON t.id = tr.team_id' .
				' WHERE tr.tournament_id = ?';
			$query = new DbQuery($sel_team . ' AND (tr.flags & ' . USER_PERM_PLAYER . ') <> 0' . $accepted . ' ORDER BY tr.reg_order ASC, nu.name', $this->id);
		}
		else
		{
			$query = new DbQuery($sel . ' AND (tr.flags & ' . USER_PERM_PLAYER . ') <> 0' . $accepted . ' ORDER BY tr.reg_order ASC, nu.name', $this->id);
		}
		while ($row = $query->next()) { $players[] = $row; }

		$unconfirmed = array();
		$query = new DbQuery($sel . ' AND (tr.flags & ' . USER_TOURNAMENT_FLAG_NOT_ACCEPTED . ') <> 0 ORDER BY nu.name', $this->id);
		while ($row = $query->next()) { $unconfirmed[] = $row; }

		// The managers have no places in the scheme, so with none of them there is no table - only its
		// heading, for the button that adds one.
		if (empty($managers))
		{
			$this->regHeading(get_label('Managers'), USER_PERM_MANAGER);
		}
		else
		{
			$this->showRegTable(get_label('Managers'), $managers, 0, USER_PERM_MANAGER, get_label('Manager'));
		}
		$this->showRegTable(get_label('Referees'), $referees, $total_tables, USER_PERM_REFEREE, get_label('Referee'));
		if ($this->team_size > 1)
		{
			$this->showTeamPlayerTable($players, $total_players);
		}
		else
		{
			$this->showRegTable(get_label('Players'), $players, $total_players, USER_PERM_PLAYER, get_label('Player'), true);
		}

		if (!empty($unconfirmed))
		{
			$pic = new Picture(USER_TOURNAMENT_PICTURE,
				new Picture(USER_CLUB_PICTURE,
				new Picture(USER_PICTURE)));
			echo '<div class="toolbar reg-hd"><b>' . get_label('Not confirmed') . '</b></div>';
			echo '<div class="sheet"><table class="tbl th-wrap">';
			echo '<thead><tr>';
			echo '<th scope="col"></th>';
			echo '<th class="rk" scope="col">#</th>';
			echo '<th scope="col">' . get_label('Player') . '</th>';
			echo '<th class="p3" scope="col">' . get_label('Club') . '</th>';
			echo '<th class="p2" scope="col">' . get_label('Email') . '</th>';
			echo '</tr></thead><tbody>';
			foreach ($unconfirmed as $i => $row)
			{
				list($user_id, $name, $email, $user_icon, $tr_flags, $tr_icon, $club_reg_icon, $city, $club_id, $club_name, $club_flags, $club_icon) = $row;
				echo '<tr>';
				echo '<td class="tb-btns">';
				echo '<button onclick="acceptTournamentReg(' . $this->id . ',' . $user_id . ')">' . get_label('Accept application') . '</button>';
				echo '</td>';
				echo $this->numberCell($i + 1);
				echo '<td>' . $this->personCell($pic, $user_id, $name, $user_icon, $tr_flags, $tr_icon, $club_reg_icon, $city) . '</td>';
				echo '<td class="p3">' . $this->clubCell((int)$club_id, (string)$club_name, $club_icon) . '</td>';
				echo '<td class="p2 dim">' . $this->emailCell($email) . '</td>';
				echo '</tr>';
			}
			echo '</tbody></table></div>';
		}
	}

	// A player in a row of the v3 tables (see ratings.php): the round picture, the name, the city
	// under it, and the mark of an exhibition player after the city.
	private function personCell($pic, $user_id, $name, $user_icon, $tr_flags, $tr_icon, $club_reg_icon, $city)
	{
		// The tournament's own photo of the player first, then the club's, then the account one
		// - the same order as everywhere else the player is drawn, and as the photo dialog.
		$pic->set($user_id, $name, 0, $tr_icon, 't' . $this->id)->
			set($user_id, $name, 0, $club_reg_icon, 'c' . $this->club_id)->
			set($user_id, $name, 0, $user_icon);
		return '<a class="who" href="user_info.php?id=' . $user_id . '&bck=1">' . card_avatar_of($pic, $user_id, $name, '') .
			'<span class="who-txt"><span class="who-name">' . $name . '</span><span class="who-sub">' . $city . '</span></span>' . $this->badges($tr_flags) . '</a>';
	}

	// The badges of a registration stand at the right edge of the cell, one under another down the
	// table, wherever the name and the city end.
	private function badges($tr_flags)
	{
		$html = $this->refereeRoleBadge($tr_flags) . $this->exhibitionBadge($tr_flags);
		return empty($html) ? '' : '<span class="reg-badges">' . $html . '</span>';
	}

	// The chief referee and the video referees: the appeals against the declines of objections go to them.
	private function refereeRoleBadge($tr_flags)
	{
		if ($tr_flags & USER_TOURNAMENT_FLAG_CHIEF_REFEREE)
		{
			$text = get_label('chief referee');
		}
		else if ($tr_flags & USER_TOURNAMENT_FLAG_VIDEO_REFEREE)
		{
			$text = get_label('video referee');
		}
		else
		{
			return '';
		}
		return '<span class="reg-role" title="' . get_label('Appeals against the declines of objections go to the chief referee and the video referees.') . '">' . $text . '</span>';
	}

	private function exhibitionBadge($tr_flags)
	{
		if (($tr_flags & USER_FLAG_EXHIBITION_PLAYER) == 0)
		{
			return '';
		}
		return '<span title="' . get_label('Excluded from tournament standings and series scoring.') . '" style="background:#a06060;color:#fff;padding:1px 6px;border-radius:3px;font-size:11px;">' . get_label('exhibition player') . '</span>';
	}

	private function clubCell($club_id, $club_name, $club_icon)
	{
		if ($club_id <= 0)
		{
			return '';
		}
		return card_club($this->club_pic, $club_id, $club_name, $club_icon);
	}

	// A place nobody has taken yet. It is the button that fills it: a circle with a plus where the
	// picture would be and whom it adds where the name would be - the same dialog as the button over
	// the table, with whom it adds already ticked, and the person it adds is put on this row. Without
	// a place - the players of a team tournament - the person goes on the first free row.
	private function emptyPersonCell($flags, $place = 0)
	{
		return '<a class="who who-add" href="#" onclick="' . $this->addRegClick($flags, $place) . '"><span class="av" aria-hidden="true">' . PageBase::icon('plus') . '</span><span class="who-txt"><span class="who-name">' . $this->addRegLabel($flags) . '</span></span></a>';
	}

	// An address breaks before its "@" when the column is narrow, rather than anywhere or nowhere: it
	// has no spaces, and unbroken it held the table wider than its sheet, which cut off the column of
	// the buttons after it.
	private function emailCell($email)
	{
		return str_replace('@', '<wbr>@', (string)$email);
	}

	// The number of a row: its place in the order of registration.
	private function numberCell($number)
	{
		return '<td class="rk"><span class="medal">' . ($number) . '</span></td>';
	}

	// The heading over a table of registrations, with the button that adds one at its end.
	private function regHeading($title, $default_flags)
	{
		echo '<div class="toolbar reg-hd"><b>' . $title . '</b>';
		echo '<a class="btn tb-create" href="#" onclick="' . $this->addRegClick($default_flags) . '">' . PageBase::icon('plus') . '<span>' . $this->addRegLabel($default_flags) . '</span></a>';
		echo '</div>';
	}

	// What a button that adds a registration says: whom it adds - each table has its own. The dialog
	// it opens has that ticked and can tick more: a referee who plays as well.
	private function addRegLabel($flags)
	{
		if ($flags & USER_PERM_MANAGER)
		{
			return get_label('Add manager');
		}
		if ($flags & USER_PERM_REFEREE)
		{
			return get_label('Add referee');
		}
		return get_label('Add player');
	}

	private function addRegClick($flags, $place = 0)
	{
		$url = 'form/registration_create.php?tournament_id=' . $this->id . '&flags=' . $flags;
		if ($place > 0)
		{
			$url .= '&' . tournament_reg_slot_column($flags) . '=' . $place;
		}
		return 'dlg.form(\'' . $url . '\', refr, 400); return false;';
	}

	private function showRegTable($title, $regs, $scheme_count, $default_flags, $person_label, $with_rollback = false)
	{
		$pic = new Picture(USER_TOURNAMENT_PICTURE,
			new Picture(USER_CLUB_PICTURE,
			new Picture(USER_PICTURE)));
		// The row each registration is on - see tournament_reg_places(). The players and the
		// referees hold places, with empty rows between them where nobody is yet; the managers are
		// not in the scheme and stand one after another.
		$slot_index = -1;
		if ($default_flags == USER_PERM_PLAYER)
		{
			$slot_index = 12;
		}
		else if ($default_flags == USER_PERM_REFEREE)
		{
			$slot_index = 13;
		}
		if ($slot_index >= 0)
		{
			$slots = array();
			foreach ($regs as $reg)
			{
				$slots[] = is_null($reg[$slot_index]) ? NULL : (int)$reg[$slot_index];
			}
			$places = tournament_reg_places($slots);
		}
		else
		{
			$places = array_keys($regs);
		}
		$row_count = $scheme_count;
		if (!empty($places))
		{
			$row_count = max($row_count, max(array_keys($places)) + 1);
		}
		$this->regHeading($title, $default_flags);
		echo '<div class="sheet"><table class="tbl th-wrap">';
		echo '<thead><tr>';
		echo '<th scope="col"></th>';
		echo '<th class="rk" scope="col">#</th>';
		echo '<th scope="col">' . $person_label . '</th>';
		echo '<th class="p3" scope="col">' . get_label('Club') . '</th>';
		echo '<th class="p2" scope="col">' . get_label('Email') . '</th>';
		echo '<th scope="col"></th>';
		echo '</tr></thead><tbody>';

		for ($i = 0; $i < $row_count; ++$i)
		{
			// The places beyond what the scheme of the tournament holds are shaded.
			$overflow = ($scheme_count > 0 && $i >= $scheme_count);
			echo '<tr' . ($overflow ? ' class="darker"' : '') . '>';
			if (isset($places[$i]))
			{
				list($user_id, $name, $email, $user_icon, $tr_flags, $tr_icon, $club_reg_icon, $city, $club_id, $club_name, $club_flags, $club_icon) = $regs[$places[$i]];
				// The actions of the row under "≡" - see card_row_menu().
				$new_flags = ($tr_flags & USER_PERM_MASK) & ~$default_flags;
				$items = array(
					array('editTournamentReg(' . $this->id . ', ' . $user_id . ')', 'edit.png', get_label('Change registration')));
				if ($with_rollback)
				{
					$items[] = array('rollbackTournamentReg(' . $user_id . ')', 'undo.png', get_label('Back to not confirmed'));
				}
				$items[] = array('removeTournamentRegFlag(' . $user_id . ', ' . $new_flags . ', ' . json_encode(get_label('Are you sure you want to unregister [0]?', $name)) . ')', 'delete.png', get_label('Unregister'));
				echo '<td class="tb-btns">' . card_row_menu($items, $name) . '</td>';
				echo $this->numberCell($i + 1);
				echo '<td>' . $this->personCell($pic, $user_id, $name, $user_icon, $tr_flags, $tr_icon, $club_reg_icon, $city) . '</td>';
				echo '<td class="p3">' . $this->clubCell((int)$club_id, (string)$club_name, $club_icon) . '</td>';
				echo '<td class="p2 dim">' . $this->emailCell($email) . '</td>';
				$up_style = ($i == 0) ? ' style="visibility:hidden"' : '';
				echo '<td class="tb-btns"><button type="button" class="row-up"' . $up_style . ' onclick="moveRegistration(' . $user_id . ', ' . $default_flags . ')" title="' . get_label('Move up') . '">' . PageBase::icon('up') . '</button></td>';
			}
			else
			{
				echo '<td></td>';
				echo $this->numberCell($i + 1);
				echo '<td>' . $this->emptyPersonCell($default_flags, $slot_index >= 0 ? $i + 1 : 0) . '</td>';
				echo '<td class="p3"></td>';
				echo '<td class="p2"></td>';
				echo '<td></td>';
			}
			echo '</tr>';
		}

		echo '</tbody></table></div>';
	}

	private function showTeamPlayerTable($regs, $scheme_count)
	{
		$pic = new Picture(USER_TOURNAMENT_PICTURE,
			new Picture(USER_CLUB_PICTURE,
			new Picture(USER_PICTURE)));
		$default_flags = USER_PERM_PLAYER;

		// Group players by team, preserving reg_order-based sequence
		$groups = array();
		$group_keys = array();
		foreach ($regs as $row)
		{
			$team_id = $row[12];
			$key = ($team_id !== null && (int)$team_id > 0) ? 'team_' . (int)$team_id : 'solo_' . $row[0];
			if (!array_key_exists($key, $groups))
			{
				$groups[$key] = array('team_id' => ($team_id !== null ? (int)$team_id : null), 'team_name' => $row[13], 'players' => array());
				$group_keys[] = $key;
			}
			$groups[$key]['players'][] = $row;
		}

		$this->regHeading(get_label('Players'), $default_flags);
		echo '<div class="sheet"><table class="tbl th-wrap">';
		echo '<thead><tr>';
		echo '<th scope="col"></th>';
		echo '<th class="rk" scope="col">#</th>';
		echo '<th scope="col">' . get_label('Team') . '</th>';
		echo '<th scope="col">' . get_label('Player') . '</th>';
		echo '<th class="p3" scope="col">' . get_label('Club') . '</th>';
		echo '<th class="p2" scope="col">' . get_label('Email') . '</th>';
		echo '<th scope="col"></th>';
		echo '</tr></thead><tbody>';

		$row_num = 0;
		$is_first_group = true;
		foreach ($group_keys as $key)
		{
			$group = $groups[$key];
			$team_id = $group['team_id'];
			$team_name = $group['team_name'];
			$group_size = count($group['players']);
			$rowspan = $group_size > 1 ? ' rowspan="' . $group_size . '"' : '';
			$up_style = $is_first_group ? ' style="visibility:hidden"' : '';

			for ($j = 0; $j < $group_size; ++$j)
			{
				$row = $group['players'][$j];
				list($user_id, $name, $email, $user_icon, $tr_flags, $tr_icon, $club_reg_icon, $city, $club_id, $club_name, $club_flags, $club_icon) = $row;

				$overflow = ($scheme_count > 0 && $row_num >= $scheme_count);
				echo '<tr' . ($overflow ? ' class="darker"' : '') . '>';

				// The actions of the row under "≡" - see card_row_menu().
				$new_flags = ($tr_flags & USER_PERM_MASK) & ~$default_flags;
				echo '<td class="tb-btns">' . card_row_menu(array(
					array('editTournamentReg(' . $this->id . ', ' . $user_id . ')', 'edit.png', get_label('Change registration')),
					array('rollbackTournamentReg(' . $user_id . ')', 'undo.png', get_label('Back to not confirmed')),
					array('removeTournamentRegFlag(' . $user_id . ', ' . $new_flags . ', ' . json_encode(get_label('Are you sure you want to unregister [0]?', $name)) . ')', 'delete.png', get_label('Unregister'))),
					$name) . '</td>';

				echo $this->numberCell(++$row_num);

				if ($j == 0)
				{
					if ($team_id !== null)
					{
						echo '<td' . $rowspan . ' class="strong">' . htmlspecialchars((string)$team_name) . '</td>';
					}
					else
					{
						echo '<td' . $rowspan . ' class="dim">' . get_label('No team') . '</td>';
					}
				}

				echo '<td>' . $this->personCell($pic, $user_id, $name, $user_icon, $tr_flags, $tr_icon, $club_reg_icon, $city) . '</td>';
				echo '<td class="p3">' . $this->clubCell((int)$club_id, (string)$club_name, $club_icon) . '</td>';
				echo '<td class="p2 dim">' . $this->emailCell($email) . '</td>';

				if ($j == 0)
				{
					echo '<td' . $rowspan . ' class="tb-btns">';
					if ($team_id !== null)
					{
						echo '<button type="button" class="row-up"' . $up_style . ' onclick="moveTeamUp(' . $team_id . ', ' . $default_flags . ')" title="' . get_label('Move up') . '">' . PageBase::icon('up') . '</button>';
					}
					else
					{
						echo '<button type="button" class="row-up"' . $up_style . ' onclick="moveRegistration(' . $user_id . ', ' . $default_flags . ')" title="' . get_label('Move up') . '">' . PageBase::icon('up') . '</button>';
					}
					echo '</td>';
				}

				echo '</tr>';
			}

			$is_first_group = false;
		}

		for (; $row_num < $scheme_count; ++$row_num)
		{
			echo '<tr>';
			echo '<td></td>';
			echo $this->numberCell($row_num + 1);
			echo '<td></td>';
			echo '<td>' . $this->emptyPersonCell($default_flags) . '</td>';
			echo '<td class="p3"></td>';
			echo '<td class="p2"></td>';
			echo '<td></td>';
			echo '</tr>';
		}

		echo '</tbody></table></div>';
	}

	// The leagues a tournament of this club takes a schema from, the one it is in first - the
	// system of the club, see clubs.system_league_id - and their schemas.
	// The leagues the tournament can take a schema from: only those that have schemas.
	private function schemaLeagues()
	{
		$leagues = array();
		foreach (get_tournament_schema_leagues($this->club_id) as $id => $l)
		{
			if (count($l->schemas) > 0)
			{
				$leagues[$id] = $l;
			}
		}
		return $leagues;
	}

	// How the tournament is entered, and nothing else: everything the tabs after it are depends on
	// the answer, so it is asked on its own and before any of them - see
	// include/tournament_source.php.
	private function showSourceTab()
	{
		$this->navBar();
		$this->showSourceSelect();
	}

	// The scheme: a schema of a league to set the whole tournament up by, whether it is a
	// long-term one, and the rounds. Taking a schema replaces the rounds, the rules, the scoring,
	// the awards and the hiding of the table; it is not remembered, so the list always starts
	// empty. The rounds are added, deleted and changed by hand as well. A long-term tournament
	// has none: its games are played on the ordinary days of its club.
	//
	// Only a tournament played round by round here has a scheme at all: an import brings the rounds
	// with it, and a tournament that is nothing but a table has none - so those sources have no
	// such tab, and nothing here has to ask which source it is.
	private function showSchemeTab()
	{
		$this->navBar();

		$leagues = $this->schemaLeagues();

		// No league is picked to start with; the list of schemas is there once one is.
		if (count($leagues) > 0)
		{
			echo '<p>' . get_label('Tournament schema') . ': <select id="schema-league" onchange="schemaLeagueChanged()">';
			show_option(0, 0, '');
			foreach ($leagues as $l)
			{
				show_option($l->id, 0, $l->name);
			}
			echo '</select> <select id="schema-sel" onchange="schemaChanged()" style="display:none"></select></p>';
		}

		echo '<p><table class="bordered light" width="100%"><tr><td>';
		echo '<label><input type="checkbox" class="toggle" id="prep-long-term"' . ($this->long_term ? ' checked' : '') . ' onchange="longTermChanged(this.checked)"> ' . get_label('long term tournament. Like a seasonal club championship.') . '</label>';
		if ($this->long_term)
		{
			echo '<div style="margin: 6px 0 0 42px;"><label><input type="checkbox" class="toggle" id="prep-single-game"' . (($this->flags & TOURNAMENT_FLAG_SINGLE_GAME) ? ' checked' : '') .
				' onchange="setTournamentFlag(' . TOURNAMENT_FLAG_SINGLE_GAME . ', this.checked)"> ' . get_label('single games from non-tournament events can be assigned to the tournament.') . '</label></div>';
		}
		echo '</td></tr></table></p>';

		if ($this->long_term)
		{
			return;
		}

		if (empty($this->rounds))
		{
			echo '<p>' . get_label('This tournament has no rounds yet. Add them, or take a tournament schema of a league.') . '</p>';
		}

		$num_rounds = count($this->rounds);
		echo '<p><table class="bordered light" width="100%">';
		echo '<tr class="th darker">';
		echo '<td width="32" align="center"><button class="icon" onclick="addRound()" title="' . get_label('Add round') . '">' . PageBase::icon('plus') . '</button></td>';
		echo '<td>' . get_label('Round') . '</td>';
		echo '<td>' . get_label('Players') . '</td>';
		echo '<td>' . get_label('Tables') . '</td>';
		echo '<td>' . get_label('Games per player') . '</td>';
		echo '<td>' . get_label('Points weight') . '</td>';
		echo '<td title="' . get_label('Tournament group') . '">' . get_label('Group') . '</td>';
		echo '<td><label for="scheme-team-size">' . get_label('Team size') . '</label></td>';
		echo '</tr>';

		$first_row = true;
		foreach ($this->rounds as $row)
		{
			list($event_id, $round_num, $misc, $players, $tables, $games, $round_options) = $row;
			$round_options = json_decode($round_options);
			$weight = isset($round_options->weight) ? (float)$round_options->weight : 1;
			$group = isset($round_options->group) ? normalize_tournament_group($round_options->group, $round_num) : '';
			$round_name = get_round_name($round_num);

			$players_val = is_null($players) ? '' : $players;
			$tables_val  = is_null($tables)  ? '' : $tables;
			$games_val   = is_null($games)   ? '' : $games;

			$inp_base = ' type="number" style="width:60px;" oninput="schemeInputChanged(this)" onchange="saveScheme()"';
			$players_int = ($players_val !== '') ? (int)$players_val : 0;
			$max_tables = ($players_int >= 10) ? (int)floor($players_int / 10) : 0;
			$inp_tables_max = ($max_tables > 0) ? ' max="' . $max_tables . '"' : '';
			$is_main = ($round_num == 0) ? '1' : '0';
			echo '<tr data-event-id="' . $event_id . '" data-is-main="' . $is_main . '">';
			echo '<td align="center"><button class="icon" onclick="deleteRound(' . $event_id . ', \'' . addslashes(get_label('Are you sure you want to delete [0]?', $round_name)) . '\')" title="' . get_label('Delete [0]', $round_name) . '">' . PageBase::icon('trash') . '</button></td>';
			echo '<td><b>' . $round_name . '</b></td>';
			echo '<td><input' . $inp_base . ' min="10" data-field="players" value="' . $players_val . '"></td>';
			echo '<td><input' . $inp_base . ' min="1"' . $inp_tables_max . ' data-field="tables"  value="' . $tables_val  . '"></td>';
			echo '<td><input' . $inp_base . ' min="1" data-field="games"   value="' . $games_val   . '"></td>';
			echo '<td><input type="number" style="width:60px;" step="0.1" min="0.1" data-field="weight" value="' . $weight . '" onchange="saveScheme()"></td>';
			echo '<td><select data-field="group" onchange="saveScheme()">';
			foreach (tournament_group_names() as $value => $text)
			{
				show_option($value, $group, $text);
			}
			echo '</select></td>';
			if ($first_row)
			{
				$rowspan = $num_rounds > 1 ? ' rowspan="' . $num_rounds . '"' : '';
				echo '<td' . $rowspan . ' align="center"><input id="scheme-team-size" type="number" style="width:60px;" min="1" value="' . (int)$this->team_size . '" onchange="saveScheme()"></td>';
				$first_row = false;
			}
			echo '</tr>';
		}

		echo '</table></p>';

		// The number of players the tournament counts for is the players of its main round, which
		// the scheme sets. Once it is over it can be corrected by those who actually played.
		list ($tournament_flags) = Db::record(get_label('tournament'), 'SELECT flags FROM tournaments WHERE id = ?', $this->id);
		echo '<p><label><input type="checkbox" class="toggle" id="prep-correct-players"' . (($tournament_flags & TOURNAMENT_FLAG_FORCE_NUM_PLAYERS) ? '' : ' checked') .
			' onchange="setTournamentFlag(' . TOURNAMENT_FLAG_FORCE_NUM_PLAYERS . ', !this.checked)"> ' . get_label('correct number of players after the tournament is complete') . '</label></p>';
	}

	// The rules the games are played by, the scoring and its normalizer, and the special awards.
	// Each is saved the moment it is changed. Changing the rules or the scoring changes them in
	// every round as well - see the change op in api/ops/tournament.php. Every tournament has this
	// tab: an import scores the games it brings by this scoring, and a tournament whose table is
	// typed in still says what it was played by.
	private function showRulesTab()
	{
		global $_lang;

		list ($flags, $rules_code, $scoring_id, $scoring_version, $normalizer_id, $normalizer_version, $scoring_options, $club_name, $club_rules) = Db::record(get_label('tournament'),
			'SELECT t.flags, t.rules, t.scoring_id, t.scoring_version, t.normalizer_id, t.normalizer_version, t.scoring_options, nc.name, c.rules FROM tournaments t JOIN clubs c ON c.id = t.club_id JOIN names nc ON nc.id = c.name_id AND (nc.langs & ' . $_lang . ') <> 0 WHERE t.id = ?', $this->id);
		$flags = (int)$flags;
		if (is_null($normalizer_id))
		{
			$normalizer_id = 0;
			$normalizer_version = 0;
		}

		$this->navBar();

		echo '<p><table class="bordered light" width="100%">';
		$rules_code = upgrade_rules_code($rules_code);
		echo '<tr><td width="160"><label for="prep-rules">' . get_label('Rules') . ':</label></td><td><select id="prep-rules" onchange="rulesChanged()">';
		foreach (merge_same_rules(get_available_rules($this->club_id, $club_name, $club_rules, $rules_code)) as $r)
		{
			if (show_option($r->rules, $rules_code, $r->name))
			{
				$rules_code = '';
			}
		}
		if (!empty($rules_code))
		{
			show_option($rules_code, $rules_code, get_label('Custom...'));
		}
		echo '</select></td></tr>';

		// The options under the scoring system each stand on a line of their own, with room
		// between them, like the awards below.
		echo '<tr><td valign="top"><label for="prep-scoring-sel">' . get_label('Scoring system') . ':</label></td><td>';
		show_scoring_select($this->club_id, $scoring_id, $scoring_version, $normalizer_id, $normalizer_version, json_decode($scoring_options), '<div style="height:12px"></div>', 'scoringChanged', SCORING_SELECT_FLAG_NO_PREFIX | SCORING_SELECT_FLAG_NO_GROUP_OPTION | SCORING_SELECT_FLAG_NO_WEIGHT_OPTION, 'prep-scoring');
		echo '</td></tr>';

		// One award a line, all of them alike. Leaving the sheriff out of the best red, and the
		// don out of the best black, is a part of that award, so it stands on its line and is
		// there only while the award is on.
		$awards = array(
			array(TOURNAMENT_FLAG_AWARD_MVP, get_label('MVP'), 0, ''),
			array(TOURNAMENT_FLAG_AWARD_RED, get_label('best red player'), TOURNAMENT_FLAG_AWARD_NO_SHERIFF_IN_RED, get_label('exclude the sheriff games')),
			array(TOURNAMENT_FLAG_AWARD_BLACK, get_label('best black player'), TOURNAMENT_FLAG_AWARD_NO_DON_IN_BLACK, get_label('exclude the don games')),
			array(TOURNAMENT_FLAG_AWARD_SHERIFF, get_label('best sheriff'), 0, ''),
			array(TOURNAMENT_FLAG_AWARD_DON, get_label('best don'), 0, ''));
		echo '<tr><td valign="top">' . get_label('Special awards') . ':</td><td>';
		echo '<table class="transp">';
		foreach ($awards as $award)
		{
			list ($flag, $text, $sub_flag, $sub_text) = $award;
			echo '<tr><td style="padding: 6px 24px 6px 0;" nowrap><label><input type="checkbox" class="toggle"' . (($flags & $flag) ? ' checked' : '') .
				' onchange="awardChanged(this, ' . $flag . ', ' . $sub_flag . ')"> ' . $text . '</label></td>';
			echo '<td style="padding: 6px 0;">';
			if ($sub_flag != 0)
			{
				echo '<span id="award-sub-' . $sub_flag . '"' . (($flags & $flag) ? '' : ' style="display:none"') . '>' .
					'<label><input type="checkbox" class="toggle"' . (($flags & $sub_flag) ? ' checked' : '') .
					' onchange="setTournamentFlag(' . $sub_flag . ', this.checked)"> ' . $sub_text . '</label></span>';
			}
			echo '</td></tr>';
		}
		echo '</table>';
		echo '</td></tr>';
		echo '</table></p>';
	}

	// The table and the bonus points: where each is hidden from, and from which tour of that
	// round. See include/table_hiding.php. The rounds offered are the rounds the tournament has.
	private function showTableTab()
	{
		list ($flags, $table_tour, $bonus_tour) = Db::record(get_label('tournament'),
			'SELECT flags, hide_table_tour, hide_bonus_tour FROM tournaments WHERE id = ?', $this->id);
		$flags = (int)$flags;
		$table_mode = table_hiding_mode($flags);
		$bonus_mode = bonus_hiding_mode($flags);

		$has_round = array(0 => true);
		foreach ($this->rounds as $round_row)
		{
			$has_round[(int)$round_row[1]] = true;
		}
		foreach (array($table_mode, $bonus_mode) as $mode)
		{
			$r = hiding_mode_round($mode);
			if (!is_null($r))
			{
				$has_round[$r] = true; // even if the round has gone since
			}
		}

		// In the order the rounds are played.
		$table_options = array(
			TOURNAMENT_HIDE_NONE => get_label('Show the scoring table'),
			TOURNAMENT_HIDE_ALL => get_label('Hide the scoring table'),
			TOURNAMENT_HIDE_FROM_MAIN_ROUND => get_label('Hide the scoring table starting from the main round'),
			TOURNAMENT_HIDE_FROM_QUARTER_FINALS => get_label('Hide the scoring table starting from the quarter-finals'),
			TOURNAMENT_HIDE_FROM_SEMI_FINALS => get_label('Hide the scoring table starting from the semi-finals'),
			TOURNAMENT_HIDE_FROM_FINALS => get_label('Hide the scoring table in the finals'));
		$bonus_options = array(
			TOURNAMENT_HIDE_NONE => get_label('Show bonus points'),
			TOURNAMENT_HIDE_ALL => get_label('Hide bonus points'),
			TOURNAMENT_HIDE_FROM_MAIN_ROUND => get_label('Hide bonus points starting from the main round'),
			TOURNAMENT_HIDE_FROM_QUARTER_FINALS => get_label('Hide bonus points starting from the quarter-finals'),
			TOURNAMENT_HIDE_FROM_SEMI_FINALS => get_label('Hide bonus points starting from the semi-finals'),
			TOURNAMENT_HIDE_FROM_FINALS => get_label('Hide bonus points in the finals'));

		$this->navBar();

		echo '<p><table class="bordered light" width="100%">';
		echo '<tr><td width="160"><label for="hide-table">' . get_label('Scoring table') . ':</label></td><td>';
		$this->hidingSelect('hide-table', $table_options, $table_mode, $has_round);
		echo ' <span id="hide-table-tour-span"></span></td></tr>';
		echo '<tr id="hide-bonus-row"><td><label for="hide-bonus">' . get_label('Bonus points') . ':</label></td><td>';
		$this->hidingSelect('hide-bonus', $bonus_options, $bonus_mode, $has_round);
		echo ' <span id="hide-bonus-tour-span"></span></td></tr>';
		echo '</table></p>';
	}

	private function hidingSelect($id, $options, $selected, $has_round)
	{
		echo '<select id="' . $id . '" onchange="hidingChanged()">';
		foreach ($options as $mode => $text)
		{
			$r = hiding_mode_round($mode);
			if (is_null($r) || isset($has_round[$r]))
			{
				show_option($mode, $selected, $text);
			}
		}
		echo '</select>';
	}

	private function showPairs()
	{
		global $_lang;

		$this->navBar();

		$pairs = get_tournament_pairs($this->id, $this->club_id, $_lang, true);
		$user_pic = new Picture(USER_TOURNAMENT_PICTURE,
			new Picture(USER_CLUB_PICTURE,
			new Picture(USER_PICTURE)));

		// The pairs as a list of the v3 design (see ratings.php): the button that makes one in a
		// toolbar, the table in a sheet.
		echo '<div class="toolbar"><a class="btn tb-create" href="#" onclick="createPair(); return false;">' . PageBase::icon('plus') . '<span>' . get_label('Create new pair') . '</span></a></div>';
		echo '<div class="sheet"><table class="tbl"><thead><tr><th scope="col"></th>';
		echo '<th scope="col">' . get_label('Player [0]', 1) . '</th>';
		echo '<th scope="col">' . get_label('Player [0]', 2) . '</th>';
		echo '<th scope="col">' . get_label('Policy') . '</th>';
		echo '<th class="p2" scope="col">' . get_label('Where the policy is set') . '</th></tr></thead><tbody>';
		foreach ($pairs as $pair)
		{
			echo '<tr>';
			echo '<td class="tb-btns"><button class="icon" onclick="deletePair(' . $pair->user1_id . ',' . $pair->user2_id . ')" title="' . get_label('Delete pair') . '">' . PageBase::icon('trash') . '</button></td>';

			$user_pic->
				set($pair->user1_id, $pair->user1_name, 0, $pair->user1_tournament_icon, 't' . $this->id)->
				set($pair->user1_id, $pair->user1_name, 0, $pair->user1_club_icon, 'c' . $this->club_id)->
				set($pair->user1_id, $pair->user1_name, 0, $pair->user1_icon);
			echo '<td><a class="who" href="user_info.php?id=' . $pair->user1_id . '&bck=1">' . card_avatar_of($user_pic, $pair->user1_id, $pair->user1_name, '') .
				'<span class="who-txt"><span class="who-name">' . $pair->user1_name . '</span></span></a></td>';

			$user_pic->
				set($pair->user2_id, $pair->user2_name, 0, $pair->user2_tournament_icon, 't' . $this->id)->
				set($pair->user2_id, $pair->user2_name, 0, $pair->user2_club_icon, 'c' . $this->club_id)->
				set($pair->user2_id, $pair->user2_name, 0, $pair->user2_icon);
			echo '<td><a class="who" href="user_info.php?id=' . $pair->user2_id . '&bck=1">' . card_avatar_of($user_pic, $pair->user2_id, $pair->user2_name, '') .
				'<span class="who-txt"><span class="who-name">' . $pair->user2_name . '</span></span></a></td>';

			echo '<td>' . get_pair_policy_name($pair->policy) . '</td>';
			echo '<td class="p2 dim">' . $pair->source . '</td>';
			echo '</tr>';
		}
		echo '</tbody></table></div>';
	}

	protected function show_body()
	{
		check_permissions(PERMISSION_CLUB_MANAGER | PERMISSION_CLUB_REFEREE | PERMISSION_TOURNAMENT_MANAGER | PERMISSION_TOURNAMENT_REFEREE, $this->club_id, $this->id);

		// This page runs the optimizer too - from the offer made after a seating is generated,
		// and from the hash shown next to a round - so it needs the texts as much as the seating
		// pages do. Without them the dialogs fall back to the English built into mr.js.
		show_seating_optimizer_labels();

		$tabs = array();
		if ($this->canEditDetails())
		{
			$tabs[PREP_TAB_DETAILS] = array(details_tab_name(), true);
			$tabs[PREP_TAB_SERIES] = array(get_label('Series'), true);
		}
		// The tabs the tournament has, in their order - see tabKinds(). Everything up to the
		// seating is open from the start: where the streams are has nothing to do with who has
		// registered, and that is the one tab a tournament played years ago still has a use for,
		// since its games can be tied to its recordings from there. The seating waits for the
		// scheme and for everybody it needs to have registered; one imported from Mafia World Tour
		// waits only for the rounds to put it in, and for the number of the tournament there.
		$seating_open = $this->scheme_valid && ($this->regs_complete || $this->source == TOURNAMENT_SOURCE_MWT);
		$round_index = 0;
		foreach ($this->tab_kinds as $idx => $kind)
		{
			switch ($kind)
			{
				case PREP_TAB_SOURCE:
					$tabs[$idx] = array(get_label('How the tournament is entered'), true);
					break;
				case PREP_TAB_SCHEME:
					$tabs[$idx] = array(get_label('Scheme'), true);
					break;
				case PREP_TAB_RULES:
					$tabs[$idx] = array(get_label('Rules'), true);
					break;
				case PREP_TAB_TABLE:
					$tabs[$idx] = array(get_label('Hiding the table'), true);
					break;
				case PREP_TAB_REGISTRATIONS:
					$tabs[$idx] = array(get_label('Registrations'), true);
					break;
				case PREP_TAB_STREAMS:
					$tabs[$idx] = array(get_label('Streams'), true);
					break;
				case PREP_TAB_PAIRS:
					$tabs[$idx] = array(get_label('Pairs'), $seating_open);
					break;
				case PREP_TAB_SEATING:
					$tabs[$idx] = array(get_label('Seating for [0]', get_round_name($this->rounds[$round_index][1])), $seating_open);
					++$round_index;
					break;
				case PREP_TAB_MWT_ID:
					$tabs[$idx] = array(get_label('MWT ID'), true);
					break;
				case PREP_TAB_MWT_SEATING:
					$tabs[$idx] = array(get_label('Import seating'), $seating_open && $this->hasMwt());
					break;
				case PREP_TAB_MWT_MAPPING:
					$tabs[$idx] = array(get_label('Players mapping'), $seating_open && $this->hasMwt());
					break;
				case PREP_TAB_STANDINGS:
					$tabs[$idx] = array(get_label('Edit standings'), true);
					break;
				case PREP_TAB_IMPORT:
					$tabs[$idx] = array(get_label('Import from [0]', $this->importSite()->name), true);
					break;
			}
		}
		$this->wizardBegin($tabs);

		switch ($this->tab)
		{
			case PREP_TAB_DETAILS:
				$this->showDetailsTab('form/tournament_edit.php?id=' . $this->id, NULL, '#form-series');
				break;
			case PREP_TAB_SERIES:
				$this->showDetailsTab('form/tournament_edit.php?id=' . $this->id, '#form-series');
				break;
			default:
				switch ($this->kind())
				{
					case PREP_TAB_SOURCE:
						$this->showSourceTab();
						break;
					case PREP_TAB_SCHEME:
						$this->showSchemeTab();
						break;
					case PREP_TAB_RULES:
						$this->showRulesTab();
						break;
					case PREP_TAB_TABLE:
						$this->showTableTab();
						break;
					case PREP_TAB_REGISTRATIONS:
						$this->showRegistrationsTab();
						break;
					case PREP_TAB_STREAMS:
						$this->showStreamsTab();
						break;
					case PREP_TAB_PAIRS:
						$this->showPairs();
						break;
					case PREP_TAB_SEATING:
						$this->showSeatingTab($this->seatingRound());
						break;
					case PREP_TAB_STANDINGS:
						$this->showStandingsTab();
						break;
					case PREP_TAB_MWT_ID:
						$this->showMwtIdTab();
						break;
					case PREP_TAB_MWT_SEATING:
						$this->showMwtSeatingTab();
						break;
					case PREP_TAB_MWT_MAPPING:
						$this->showMwtMappingTab();
						break;
					case PREP_TAB_IMPORT:
						$this->showImportTab();
						break;
				}
				break;
		}
		$this->wizardEnd($this->tab < 0 ? wizard_summary_live(get_label('Tournament'), $this->summaryLogo()) : $this->summary());
	}

	// The logo of the tournament at the top of the summary. A logo uploaded on the first tab is
	// changed here too: it is found by its code, like the one in the form.
	private function summaryLogo()
	{
		$pic = new Picture(TOURNAMENT_PICTURE);
		$pic->set($this->id, $this->name, $this->flags, $this->icon);
		return card_picture($pic, $this->name, TNAILS_DIR, true);
	}

	// Beside the card: what the tournament is - its name, when and where, its series, its rounds and
	// the rules it is played by. Who has registered is on the tab of the registrations.
	private function summary()
	{
		global $_lang;

		$series = array();
		$series_pic = new SeriesPicture();
		foreach ($this->series as $s)
		{
			$series[] = array('', wizard_entity($series_pic->set($s->series_id, $s->series_name, $s->series_flags, $s->series_icon, $s->owner), $s->series_name,
				$s->stars > 0 ? tournament_stars_str($s->stars, false) : ''));
		}

		// The rules are named by the scoring system, which is what tells tournaments apart; the
		// rules of the game and the special awards are left to their tabs.
		list($scoring_name) = Db::record(get_label('tournament'),
			'SELECT ns.name FROM tournaments t' .
			' LEFT OUTER JOIN scorings s ON s.id = t.scoring_id LEFT OUTER JOIN names ns ON ns.id = s.name_id AND (ns.langs & ' . $_lang . ') <> 0' .
			' WHERE t.id = ?', $this->id);

		// Of the scheme, just how many play: the most any round has, which is the main round.
		$players_count = NULL;
		foreach ($this->rounds as $row)
		{
			$players = $row[3];
			if (!is_null($players) && $players > 0 && (is_null($players_count) || $players > $players_count))
			{
				$players_count = (int)$players;
			}
		}
		return wizard_summary(get_label('Tournament'), array(
			details_tab_name() => array(
				array(get_label('Tournament name'), $this->name),
				array(wizard_period_label($this->start_time, $this->duration, $this->timezone), wizard_period($this->start_time, $this->duration, $this->timezone)),
				array(get_label('Club'), $this->club_name),
				array(get_label('Address'), $this->address_name),
				array(get_label('Admission rate'), (!is_null($this->currency_pattern) && !is_null($this->fee)) ? format_currency($this->fee, $this->currency_pattern) : NULL),
				array(get_label('Players'), $players_count),
				array(get_label('Rules'), $scoring_name)),
			get_label('Series') => $series), $this->summaryLogo());
	}

	protected function js()
	{
		$this->prepScripts();
?>
		function editTournamentReg(tournamentId, userId)
		{
			dlg.form("form/registration_edit.php?tournament_id=" + tournamentId + "&user_id=" + userId, refr, 400);
		}

		function acceptTournamentReg(tournamentId, userId)
		{
			json.post("api/ops/tournament.php", { op: "accept_registration", tournament_id: tournamentId, user_id: userId }, refr);
		}

		function moveRegistration(userId, flagsFilter)
		{
			json.post('api/ops/tournament.php',
			{
				op: 'move_registration_up',
				tournament_id: <?php echo $this->id; ?>,
				user_id: userId,
				flags_filter: flagsFilter,
			}, refr);
		}

		function moveTeamUp(teamId, flagsFilter)
		{
			json.post('api/ops/tournament.php',
			{
				op: 'move_registration_up',
				tournament_id: <?php echo $this->id; ?>,
				team_id: teamId,
				flags_filter: flagsFilter,
			}, refr);
		}

		function rollbackTournamentReg(userId)
		{
			json.post('api/ops/tournament.php',
			{
				op: 'rollback_registration',
				tournament_id: <?php echo $this->id; ?>,
				user_id: userId,
			}, refr);
		}

		function removeTournamentRegFlag(userId, newFlags, confirmMessage)
		{
			function _remove()
			{
				json.post('api/ops/tournament.php',
				{
					op: 'edit_registration',
					tournament_id: <?php echo $this->id; ?>,
					user_id: userId,
					access_flags: newFlags,
				}, refr);
			}
			dlg.yesNo(confirmMessage, null, null, _remove);
		}

		// One flag of the tournament on or off, the others left as they are.
		function setTournamentFlag(flag, on)
		{
			json.post("api/ops/tournament.php",
			{
				op: "change",
				tournament_id: <?php echo $this->id; ?>,
				flags: on ? flag : 0,
				flags_mask: flag,
			});
		}

		// An award, and the part of it that is shown only while it is on.
		function awardChanged(box, flag, subFlag)
		{
			setTournamentFlag(flag, box.checked);
			if (subFlag)
			{
				$('#award-sub-' + subFlag).toggle(box.checked);
			}
		}

		function rulesChanged()
		{
			json.post("api/ops/tournament.php",
			{
				op: "change",
				tournament_id: <?php echo $this->id; ?>,
				rules_code: $('#prep-rules').val(),
			});
		}

		// Called by the scoring select whenever anything in it is changed - the scoring, its
		// version, its options or the normalizer - with all of them.
		function scoringChanged(s)
		{
			json.post("api/ops/tournament.php",
			{
				op: "change",
				tournament_id: <?php echo $this->id; ?>,
				scoring_id: s.sId,
				scoring_version: s.sVer,
				scoring_options: JSON.stringify(s.ops),
				normalizer_id: s.nId,
				normalizer_version: s.nId > 0 ? s.nVer : -1,
			});
		}

		// Long-term or not. A tournament stops being long-term with no single games assigned to it.
		function longTermChanged(on)
		{
			json.post("api/ops/tournament.php",
			{
				op: "change",
				tournament_id: <?php echo $this->id; ?>,
				flags: on ? <?php echo TOURNAMENT_FLAG_LONG_TERM; ?> : 0,
				flags_mask: <?php echo TOURNAMENT_FLAG_LONG_TERM | TOURNAMENT_FLAG_SINGLE_GAME; ?>,
			}, refr);
		}

		// The rounds are added and deleted on the server, which reloads the page; what was typed
		// into the scheme is saved first, so that it is not lost with the reload.
		function addRound()
		{
			applyScheme(function()
			{
				json.post('api/ops/tournament.php', { op: 'add_round', tournament_id: <?php echo $this->id; ?> }, refr);
			});
		}

		function deleteRound(eventId, message)
		{
			dlg.yesNo(message, null, null, function()
			{
				applyScheme(function()
				{
					json.post('api/ops/tournament.php', { op: 'delete_round', event_id: eventId }, refr);
				});
			});
		}

		function createPair()
		{
			dlg.form("form/pair_create.php?tournament_id=<?php echo $this->id; ?>", refr, 600);
		}

		function deletePair(user1Id, user2Id)
		{
			var html = '<p><?php echo get_label('Are you sure you want to delete this pair?'); ?></p>';
			html += '<p><label><input type="checkbox" id="delete-pair-tournament-only"> <?php echo get_label('for this tournament only'); ?></label></p>';
			dlg.custom(html, "<?php echo get_label('Confirmation'); ?>", null,
			{
				yes: { id: "dlg-yes", text: "<?php echo get_label('Yes'); ?>", click: function()
				{
					var global = $('#delete-pair-tournament-only').is(':checked') ? 0 : 1;
					$(this).dialog('close');
					json.post("api/ops/seating.php",
					{
						op: "delete_pair"
						, tournament_id: <?php echo $this->id; ?>
						, user1_id: user1Id
						, user2_id: user2Id
						, global: global
					}, refr);
				}},
				no: { id: "dlg-no", text: "<?php echo get_label('No'); ?>", click: function() { $(this).dialog('close'); } }
			});
		}

		function applyScheme(onSuccess)
		{
			if ($('tr[data-event-id]').length == 0)
			{
				// Nothing to save, and no team size to save it with either.
				if (onSuccess)
				{
					onSuccess();
				}
				return;
			}
			var rounds = [];
			$('tr[data-event-id]').each(function()
			{
				var row = $(this);
				var round = { event_id: row.data('event-id'), is_main: row.data('is-main') == 1 };
				round.group = row.find('select[data-field="group"]').val();
				row.find('input[data-field]').each(function()
				{
					var val = $(this).val();
					var field = $(this).data('field');
					if (field == 'weight')
					{
						round.weight = val === '' ? 1 : parseFloat(val);
					}
					else
					{
						round[field] = val === '' ? 0 : parseInt(val);
					}
				});
				rounds.push(round);
			});
			json.post('api/ops/tournament.php',
			{
				op: 'set_scheme',
				tournament_id: <?php echo $this->id; ?>,
				rounds: JSON.stringify(rounds),
				team_size: Math.max(1, parseInt($('#scheme-team-size').val()) || 1),
			}, onSuccess || refr);
		}

		function goToTab(tabIdx)
		{
			if (tabIdx < 0)
			{
				goTo({tab: tabIdx});
				return;
			}
			json.post('api/ops/tournament.php',
			{
				op: 'change',
				tournament_id: <?php echo $this->id; ?>,
				preparation_stage: tabIdx,
			}, function() { goTo({tab: tabIdx}); });
		}

		function advancePreparationStage()
		{
			goToTab(<?php echo $this->tab + 1; ?>);
		}

		function schemeInputChanged(input)
		{
			var row = $(input).closest('tr');
			var players = parseInt(row.find('input[data-field="players"]').val()) || 0;
			var maxTables = Math.floor(players / 10);
			var tablesInput = row.find('input[data-field="tables"]');
			if (maxTables > 0)
			{
				tablesInput.attr('max', maxTables);
				if ((parseInt(tablesInput.val()) || 0) > maxTables)
				{
					tablesInput.val(maxTables);
				}
			}
			else
			{
				tablesInput.removeAttr('max');
			}
			validateSchemeNext();
		}

		var regsComplete = <?php echo $this->regs_complete ? 'true' : 'false'; ?>;

		function validateSchemeNext()
		{
			var valid = <?php echo $this->long_term ? 'true' : '$(\'tr[data-event-id]\').length > 0'; ?>;
			$('tr[data-event-id]').each(function()
			{
				var row = $(this);
				var players = parseInt(row.find('input[data-field="players"]').val()) || 0;
				var tables  = parseInt(row.find('input[data-field="tables"]').val())  || 0;
				var games   = parseInt(row.find('input[data-field="games"]').val())   || 0;
				if (players < 10 || tables < 1 || games < 1 || tables > Math.floor(players / 10))
				{
					valid = false;
				}
			});
			$('#prep-next-btn').prop('disabled', !valid);

			return valid;
		}

		// The scheme is saved as soon as a field of it is changed - there is no button to apply it -
		// but only while it holds: half typed in, it would only be refused.
		function saveScheme()
		{
			if (validateSchemeNext())
			{
				applyScheme(function() {});
			}
		}

		function nextStep()
		{
<?php if ($this->tab < 0): ?>
			detailsCommit(function() { goToTab(<?php echo $this->tab + 1; ?>); });
<?php elseif ($this->kind() == PREP_TAB_SCHEME): ?>
			applyScheme(advancePreparationStage);
<?php elseif ($this->kind() == PREP_TAB_MWT_ID): ?>
			saveMwtId(advancePreparationStage);
<?php else: ?>
			advancePreparationStage();
<?php endif; ?>
		}

<?php
		// What the tab being shown needs of its own: the choice of how the tournament is entered,
		// which is on the first tab, and the tabs the choice brings with it - see
		// include/tournament_source.php.
		switch ($this->kind())
		{
			case PREP_TAB_SOURCE:
				$this->sourceScripts();
				break;
			case PREP_TAB_STANDINGS:
				$this->standingsScripts();
				break;
			case PREP_TAB_MWT_ID:
			case PREP_TAB_MWT_SEATING:
			case PREP_TAB_MWT_MAPPING:
				$this->mwtScripts();
				break;
			case PREP_TAB_IMPORT:
				$this->importScripts();
				break;
		}
?>

<?php if ($this->kind() == PREP_TAB_SCHEME): ?>
		validateSchemeNext();
<?php
			$leagues = $this->schemaLeagues();
			$schemas = array();
			foreach ($leagues as $l)
			{
				$schemas[$l->id] = $l->schemas;
			}
?>
		// The schemas of each league offered, by league id.
		var schemaLists = <?php echo json_encode((object)$schemas); ?>;

		function schemaLeagueChanged()
		{
			var sel = $('#schema-sel');
			sel.find('option').remove();
			sel.append($('<option>').val(0).text(''));
			var list = schemaLists[$('#schema-league').val()] || [];
			for (var s of list)
			{
				sel.append($('<option>').val(s.id).text(s.name));
			}
			sel.val(0);
			sel.toggle(list.length > 0);
		}
		schemaLeagueChanged();

		// The schema is taken the moment it is picked, once that is confirmed. The list goes
		// back to empty either way: nothing remembers which schema a tournament took.
		function schemaChanged()
		{
			var sel = $('#schema-sel');
			var schemaId = sel.val();
			var name = sel.find('option:selected').text();
			sel.val(0);
			if (schemaId <= 0)
			{
				return;
			}
			var apply = function()
			{
				json.post('api/ops/tournament.php', { op: 'apply_schema', tournament_id: <?php echo $this->id; ?>, schema_id: schemaId }, refr);
			};
<?php
		// Nothing is asked when there is nothing to lose: no rounds but the empty main round every
		// new tournament has.
		$has_rounds = count($this->rounds) > 1;
		foreach ($this->rounds as $round_row)
		{
			if ((int)$round_row[3] > 0 || (int)$round_row[4] > 0 || (int)$round_row[5] > 0)
			{
				$has_rounds = true;
			}
		}
		if (!$has_rounds)
		{
?>
			apply();
			return;
<?php
		}
?>
			dlg.yesNo('<?php echo addslashes(get_label('Are you sure you want to set the tournament up by [0]? Its rounds, rules, scoring, special awards and the hiding of the table will be replaced.', '#')); ?>'.replace('#', $('<div>').text(name).html()), null, null, apply);
		}
<?php endif; ?>
<?php
		if ($this->kind() == PREP_TAB_TABLE)
		{
			list ($table_tour, $bonus_tour) = Db::record(get_label('tournament'), 'SELECT hide_table_tour, hide_bonus_tour FROM tournaments WHERE id = ?', $this->id);
			$mode_rounds = array();
			$tours = array();
			foreach (array(TOURNAMENT_HIDE_FROM_MAIN_ROUND, TOURNAMENT_HIDE_FROM_QUARTER_FINALS, TOURNAMENT_HIDE_FROM_SEMI_FINALS, TOURNAMENT_HIDE_FROM_FINALS) as $mode)
			{
				$r = hiding_mode_round($mode);
				$mode_rounds[$mode] = $r;
				$tours[$r] = hiding_round_tours($this->id, $r);
			}
?>
		// The tour a hiding starts from, for a hiding that starts with a round. The main round
		// cannot be hidden from its start: that is hiding the table altogether, which is the
		// entry above it.
		var hidingModeRounds = <?php echo json_encode((object)$mode_rounds); ?>;
		var hidingTours = <?php echo json_encode((object)$tours); ?>;
		var hidingTour = { 'hide-table': <?php echo (int)$table_tour; ?>, 'hide-bonus': <?php echo (int)$bonus_tour; ?> };

		function hidingTourSelect(id)
		{
			var mode = $('#' + id).val();
			if (!(mode in hidingModeRounds))
			{
				return '';
			}
			var round = hidingModeRounds[mode];
			var count = hidingTours[round] > 0 ? hidingTours[round] : 20;
			var tour = hidingTour[id];
			count = Math.max(count, tour);
			var html = '<select id="' + id + '-tour" onchange="hidingChanged()">';
			if (round != 0)
			{
				html += '<option value="0"' + (tour <= 1 ? ' selected' : '') + '><?php echo get_label('from the start of the round'); ?></option>';
			}
			for (var i = 2; i <= count; ++i)
			{
				html += '<option value="' + i + '"' + (tour == i || (round == 0 && i == 2 && tour <= 1) ? ' selected' : '') + '>' + '<?php echo get_label('starting from tour [0]', '#'); ?>'.replace('#', i) + '</option>';
			}
			return html + '</select>';
		}

		function showHidingTours()
		{
			$('#hide-table-tour-span').html(hidingTourSelect('hide-table'));
			$('#hide-bonus-tour-span').html(hidingTourSelect('hide-bonus'));
			$('#hide-bonus-row').toggle($('#hide-table').val() != <?php echo TOURNAMENT_HIDE_ALL; ?>);
		}
		showHidingTours();

		// A tour belongs to its round: another round starts from the start of it.
		var hidingMode = { 'hide-table': $('#hide-table').val(), 'hide-bonus': $('#hide-bonus').val() };
		function readHidingTour(id)
		{
			var t = $('#' + id + '-tour');
			if ($('#' + id).val() != hidingMode[id])
			{
				hidingMode[id] = $('#' + id).val();
				hidingTour[id] = 0;
			}
			else
			{
				hidingTour[id] = t.length > 0 ? parseInt(t.val()) : 0;
			}
		}

		function hidingChanged()
		{
			readHidingTour('hide-table');
			readHidingTour('hide-bonus');
			showHidingTours();
			hidingTour['hide-table'] = Math.max(hidingTour['hide-table'], $('#hide-table-tour').length > 0 ? parseInt($('#hide-table-tour').val()) : 0);
			hidingTour['hide-bonus'] = Math.max(hidingTour['hide-bonus'], $('#hide-bonus-tour').length > 0 ? parseInt($('#hide-bonus-tour').val()) : 0);
			json.post('api/ops/tournament.php',
			{
				op: 'set_hiding',
				tournament_id: <?php echo $this->id; ?>,
				table: $('#hide-table').val(),
				table_tour: hidingTour['hide-table'],
				bonus: $('#hide-bonus').val(),
				bonus_tour: hidingTour['hide-bonus'],
			});
		}
<?php
		}
?>
<?php
	}
}

$page = new Page();
$page->run(get_label('Preparation'));

?>
