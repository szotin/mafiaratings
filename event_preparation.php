<?php

require_once 'include/event.php';
require_once 'include/pages.php';
require_once 'include/seating.php';
require_once 'include/preparation.php';
require_once 'include/event_mailing.php';
require_once 'include/scoring.php';
require_once 'include/rules.php';
require_once 'include/cards.php';

// An event has one round, so it has one seating, where a tournament has one per round and its
// pairs in between - the two pages do not line up and each numbers its own tabs.
define('EPREP_TAB_RULES', 0);
define('EPREP_TAB_MAILING', 1);
define('EPREP_TAB_SCHEME', 2);
define('EPREP_TAB_REGISTRATIONS', 3);
define('EPREP_TAB_STREAMS', 4);
define('EPREP_TAB_SEATING', 5);

// What a mailing was sent about, for the list of them.
function event_mailing_type_name($type)
{
	switch ($type)
	{
		case EVENT_EMAIL_INVITE:
			return get_label('invitation');
		case EVENT_EMAIL_CANCEL:
			return get_label('cancelling');
		case EVENT_EMAIL_CHANGE_ADDRESS:
			return get_label('change address');
		case EVENT_EMAIL_CHANGE_TIME:
			return get_label('change time');
		case EVENT_EMAIL_RESTORE:
			return get_label('restore');
	}
	return '';
}

// Getting one event ready to be played: how many sit down, who is coming, where it is being
// streamed from and who sits where.
//
// A round of a tournament is an event like any other, and this page is the same page for it.
// What it shows then is not a copy of what the tournament's own preparation shows for that
// round - it is the same rows, written through the same operations - so the two cannot drift
// apart. The one thing that is each level's own is the registrations: a tournament is entered
// once for all of its rounds, while an event, round or not, records who turned up to it.
class Page extends EventPageBase
{
	use PreparationTabs;

	private $tab;
	private $tab_count;
	private $rounds;
	private $prep_tournament_id;
	private $scheme_valid;
	private $regs_complete;
	private $team_size;
	private $can_edit;
	private $can_mail;

	protected function prepare()
	{
		parent::prepare();

		$this->prep_tournament_id = is_null($this->tournament_id) ? 0 : (int)$this->tournament_id;
		$this->tab_count = EPREP_TAB_SEATING + 1;

		// The shared tabs walk a list of rounds; this page has the one.
		$row = Db::record(get_label('event'),
			'SELECT id, round, misc, players, tables, games FROM events WHERE id = ?', $this->id);
		$this->rounds = array($row);

		list ($players, $tables, $games) = array($row[3], $row[4], $row[5]);
		$this->scheme_valid = !is_null($players) && !is_null($tables) && !is_null($games) &&
			(int)$players >= 10 && (int)$tables >= 1 && (int)$games >= 1 &&
			(int)$tables <= (int)floor((int)$players / 10);

		// Teams belong to a tournament: an event standing on its own is seated as individuals
		// whatever anybody says, so there is nothing here to set. See api/ops/event.php, where
		// the seating reads the size off the tournament or takes it as one.
		$this->team_size = 1;
		if ($this->prep_tournament_id > 0)
		{
			list ($this->team_size) = Db::record(get_label('tournament'),
				'SELECT team_size FROM tournaments WHERE id = ?', $this->prep_tournament_id);
			$this->team_size = max(1, (int)$this->team_size);
		}

		// Nothing here is held back waiting for registrations the way a tournament holds back
		// its pairs - an event is one round, and its scheme, its streams and its seating are
		// set up in whatever order suits.
		$this->regs_complete = true;

		// The mailing is the manager's alone: a referee does not have that tab, and Back and Next
		// step over it (see hasTab()).
		$this->can_mail = $this->is_manager;
		$first = EPREP_TAB_RULES;

		$this->tab = isset($_REQUEST['tab']) ? (int)$_REQUEST['tab'] : $first;
		if ($this->tab == PREP_TAB_DETAILS && $this->canEditDetails())
		{
			// The fields of the event itself - see include/details_tab.php.
		}
		else if ($this->tab < $first || $this->tab >= $this->tab_count || !$this->hasTab($this->tab))
		{
			$this->tab = $first;
		}
	}

	protected function hasTab($tab)
	{
		return $tab != EPREP_TAB_MAILING || $this->can_mail;
	}

	// The fields of the event are its managers' - the ones who could edit it in the dialog.
	protected function canEditDetails()
	{
		return $this->is_manager;
	}

	protected function firstTab()
	{
		return EPREP_TAB_RULES;
	}

	// How many sit down at this event, at how many tables, and how many games each of them
	// plays. For a round of a tournament these are the very numbers its tournament's own
	// preparation shows against that round, and they are saved the same way.
	private function showSchemeTab()
	{
		list ($event_id, $round_num, $misc, $players, $tables, $games) = $this->rounds[0];

		$this->navBar();

		$players_val = is_null($players) ? '' : $players;
		$tables_val = is_null($tables) ? '' : $tables;
		$games_val = is_null($games) ? '' : $games;
		$players_int = ($players_val !== '') ? (int)$players_val : 0;
		$max_tables = ($players_int >= 10) ? (int)floor($players_int / 10) : 0;
		$inp = ' type="number" style="width:60px;" oninput="schemeInputChanged()"';

		echo '<p><table class="bordered light" width="100%">';
		echo '<tr class="th darker">';
		echo '<td><label for="scheme-players">' . get_label('Players') . '</label></td>';
		echo '<td><label for="scheme-tables">' . get_label('Tables') . '</label></td>';
		echo '<td><label for="scheme-games">' . get_label('Games per player') . '</label></td>';
		if ($this->prep_tournament_id > 0)
		{
			echo '<td><label for="scheme-team-size">' . get_label('Team size') . '</label></td>';
		}
		echo '</tr><tr>';
		echo '<td><input' . $inp . ' min="10" id="scheme-players" value="' . $players_val . '"></td>';
		echo '<td><input' . $inp . ' min="1"' . ($max_tables > 0 ? ' max="' . $max_tables . '"' : '') .
			' id="scheme-tables" value="' . $tables_val . '"></td>';
		echo '<td><input' . $inp . ' min="1" id="scheme-games" value="' . $games_val . '"></td>';
		if ($this->prep_tournament_id > 0)
		{
			// Shared with every other round of the tournament, and changing it here changes it
			// for all of them - which is what it means for the two pages to agree.
			echo '<td><input type="number" style="width:60px;" min="1" id="scheme-team-size" value="' . $this->team_size . '"></td>';
		}
		echo '</tr></table></p>';

		// Saved by Next, which goes on without saving anything when the fields are left empty.
		echo '<p style="color:gray">' . get_label('Press Next if the game day has no fixed scheme.') . '</p>';
	}

	// The rules the games are played by, the scoring, and the special awards. Each is saved the
	// moment it is changed, the same way the tournament's own Rules tab saves them.
	//
	// A round of a tournament plays by the tournament's rules and is scored by its scoring - that
	// is what makes it a round of it rather than an event of its own - so those two are shown as
	// they are and cannot be changed here. They are changed on the tournament's preparation page,
	// which hands them down to every round. The awards are the round's own, the way they are its
	// own in the form.
	private function showRulesTab()
	{
		global $_lang;

		list ($flags, $rules_code, $scoring_id, $scoring_version, $scoring_options, $club_name, $club_rules) = Db::record(get_label('event'),
			'SELECT e.flags, e.rules, e.scoring_id, e.scoring_version, e.scoring_options, nc.name, c.rules' .
			' FROM events e JOIN clubs c ON c.id = e.club_id JOIN names nc ON nc.id = c.name_id AND (nc.langs & '.$_lang.') <> 0 WHERE e.id = ?', $this->id);
		$flags = (int)$flags;
		// Changing any of this is a manager's, so a referee reading the page sees it and cannot
		// touch it - the change operation would refuse them anyway.
		$of_tournament = ($this->prep_tournament_id > 0);
		$disabled = ($of_tournament || !$this->can_edit) ? ' disabled' : '';
		$awards_disabled = $this->can_edit ? '' : ' disabled';

		$this->navBar();

		echo '<p><table class="bordered light" width="100%">';
		$rules_code = upgrade_rules_code($rules_code);
		echo '<tr><td width="160"><label for="prep-rules">' . get_label('Rules') . ':</label></td><td><select id="prep-rules"' . $disabled . ' onchange="rulesChanged()">';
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
		show_scoring_select($this->club_id, $scoring_id, $scoring_version, 0, 0, json_decode($scoring_options), '<div style="height:12px"></div>', 'scoringChanged', SCORING_SELECT_FLAG_NO_PREFIX | SCORING_SELECT_FLAG_NO_NORMALIZER, 'prep-scoring');
		echo '</td></tr>';

		// One award a line, all of them alike. Leaving the sheriff out of the best red, and the
		// don out of the best black, is a part of that award, so it stands on its line and is
		// there only while the award is on.
		$awards = array(
			array(EVENT_FLAG_AWARD_MVP, get_label('MVP'), 0, ''),
			array(EVENT_FLAG_AWARD_RED, get_label('best red player'), EVENT_FLAG_AWARD_NO_SHERIFF_IN_RED, get_label('exclude the sheriff games')),
			array(EVENT_FLAG_AWARD_BLACK, get_label('best black player'), EVENT_FLAG_AWARD_NO_DON_IN_BLACK, get_label('exclude the don games')),
			array(EVENT_FLAG_AWARD_SHERIFF, get_label('best sheriff'), 0, ''),
			array(EVENT_FLAG_AWARD_DON, get_label('best don'), 0, ''));
		echo '<tr><td valign="top">' . get_label('Special awards') . ':</td><td>';
		echo '<table class="transp">';
		foreach ($awards as $award)
		{
			list ($flag, $text, $sub_flag, $sub_text) = $award;
			echo '<tr><td style="padding: 6px 24px 6px 0;" nowrap><label><input type="checkbox" class="toggle"' . (($flags & $flag) ? ' checked' : '') . $awards_disabled .
				' onchange="awardChanged(this, ' . $flag . ', ' . $sub_flag . ')"> ' . $text . '</label></td>';
			echo '<td style="padding: 6px 0;">';
			if ($sub_flag != 0)
			{
				echo '<span id="award-sub-' . $sub_flag . '"' . (($flags & $flag) ? '' : ' style="display:none"') . '>' .
					'<label><input type="checkbox" class="toggle"' . (($flags & $sub_flag) ? ' checked' : '') . $awards_disabled .
					' onchange="setEventFlag(' . $sub_flag . ', this.checked)"> ' . $sub_text . '</label></span>';
			}
			echo '</td></tr>';
		}
		echo '</table>';
		echo '</td></tr>';
		echo '</table></p>';
	}

	// Who is coming to this event. A round of a tournament keeps its own list too: the
	// tournament says who may play in it at all, this says who turned up to this round.
	// Putting somebody down here tells the tournament about them - see
	// register_event_user_in_tournament().
	private function showRegistrationsTab()
	{
		global $_profile, $_lang;

		$this->navBar();

		$event_reg_pic =
			new Picture(USER_EVENT_PICTURE,
			new Picture(USER_TOURNAMENT_PICTURE,
			new Picture(USER_CLUB_PICTURE,
			$this->user_pic)));

		// The registrations as a list of the v3 design, after ratings.php: the button that adds one
		// in a toolbar, the table in a sheet.
		if ($this->can_edit)
		{
			echo '<div class="toolbar"><a class="btn tb-create" href="#" onclick="addEventReg(' . $this->id . '); return false;" title="' . get_label('Add registration to [0].', $this->name) . '">' . PageBase::icon('plus') . '<span>' . get_label('Add registration') . '</span></a></div>';
		}
		echo '<div class="sheet"><table class="tbl th-wrap">';
		echo '<thead><tr>';
		if ($this->can_edit)
		{
			echo '<th scope="col"></th>';
		}
		echo '<th class="rk" scope="col">#</th>';
		echo '<th scope="col">' . get_label('User') . '</th>';
		echo '<th class="p2" scope="col">' . get_label('Email') . '</th>';
		echo '<th class="p3" scope="col">' . get_label('Club') . '</th>';
		echo '<th class="num" scope="col">' . get_label('Permissions') . '</th></tr></thead><tbody>';
		$club_pic = new Picture(CLUB_PICTURE);

		$query = new DbQuery(
			'SELECT u.id, nu.name, u.email, u.icon, eu.nickname, eu.flags, eu.icon, tu.tournament_id, tu.icon, c.id, nc.name, c.flags, c.icon, cu.club_id, cu.icon, ni.name' .
			' FROM event_regs eu' .
			' JOIN users u ON eu.user_id = u.id' .
			' JOIN names nu ON nu.id = u.name_id AND (nu.langs & '.$_lang.') <> 0'.
			' JOIN cities i ON i.id = u.city_id'.
			' JOIN names ni ON ni.id = i.name_id AND (ni.langs & '.$_lang.') <> 0'.
			' JOIN events e ON e.id = eu.event_id' .
			' LEFT OUTER JOIN clubs c ON u.club_id = c.id' .
			' LEFT OUTER JOIN names nc ON nc.id = c.name_id AND (nc.langs & '.$_lang.') <> 0'.
			' LEFT OUTER JOIN tournament_regs tu ON tu.tournament_id = e.tournament_id AND tu.user_id = eu.user_id' .
			' LEFT OUTER JOIN club_regs cu ON cu.club_id = e.club_id AND cu.user_id = eu.user_id' .
			' WHERE eu.event_id = ?' .
			' ORDER BY nu.name',
			$this->id);
		$count = 0;
		while ($row = $query->next())
		{
			list($id, $name, $email, $user_icon, $user_nickname, $event_reg_flags, $event_reg_icon, $tournament_id, $tournament_reg_icon, $club_id, $club_name, $club_flags, $club_icon, $user_club_id, $club_reg_icon, $city) = $row;
			++$count;

			echo '<tr>';
			if ($this->can_edit)
			{
				// The actions of the row under "≡" - see card_row_menu().
				echo '<td class="tb-btns">' . card_row_menu(array(
					array('editEventAccess(' . $id . ', ' . $this->id . ')', 'edit.png', get_label('Change registration')),
					array('removeEventReg(' . $id . ', ' . $this->id . ', ' . json_encode(get_label('Are you sure you want to unregister [0]?', $name)) . ')', 'delete.png', get_label('Unregister'))),
					$name) . '</td>';
			}

			echo '<td class="rk"><span class="medal">' . ($count) . '</span></td>';
			$event_reg_pic->
				set($id, $user_nickname, 0, $event_reg_icon, 'e' . $this->id)->
				set($id, $name, 0, $tournament_reg_icon, 't' . $tournament_id)->
				set($id, $name, 0, $club_reg_icon, 'c' . $user_club_id)->
				set($id, $name, 0, $user_icon);
			echo '<td><a class="who" href="user_info.php?id=' . $id . '&bck=1">' . card_avatar_of($event_reg_pic, $id, $name, '') .
				'<span class="who-txt"><span class="who-name">' . $name . '</span><span class="who-sub">' . $city;
			if ($event_reg_flags & USER_FLAG_EXHIBITION_PLAYER)
			{
				echo ' <span title="' . get_label('Excluded from event standings.') . '" style="margin-left:6px;background:#a06060;color:#fff;padding:1px 6px;border-radius:3px;font-size:11px;">' . get_label('exhibition player') . '</span>';
			}
			echo '</span></span></a></td>';
			echo '<td class="p2 dim">';
			if ($_profile->is_club_manager($club_id))
			{
				// It breaks before its "@" when the column is narrow: it has no spaces, and unbroken it held
				// the table wider than its sheet, which cut off the column of the permissions.
				echo str_replace('@', '<wbr>@', (string)$email);
			}
			echo '</td>';
			echo '<td class="p3">' . card_club($club_pic, $club_id, $club_name, $club_icon) . '</td>';

			echo '<td class="num perms">';
			foreach (array(USER_PERM_PLAYER, USER_PERM_REFEREE, USER_PERM_MANAGER) as $perm)
			{
				echo PageBase::perm_icon(($event_reg_flags & $perm) ? $perm : 0);
			}
			echo '</td></tr>';
		}
		if ($count == 0)
		{
			echo '<tr><td colspan="' . ($this->can_edit ? 6 : 5) . '" class="dim">' . get_label('Nobody is registered yet.') . '</td></tr>';
		}
		echo '</tbody></table></div>';
	}

	// What has been written to the people coming to this event, and what is still to go out.
	// A mailing is scheduled against the start of the event rather than against the calendar,
	// so what is shown is when it goes relative to that.
	private function showMailingTab()
	{
		$this->navBar();

		// Over the table on the right, in words - the way the seating has its buttons over it.
		echo '<div class="seat-bar"><div></div><button onclick="createEventMailing(' . $this->id . ')">' . get_label('Create mailing') . '</button></div>';
		echo '<table class="bordered light" width="100%">';
		if (isset($_REQUEST['msg']) && $_REQUEST['msg'] == 0)
		{
			echo '<tr><td colspan="6" class="light">' . get_label('You have canceled the event. Please check the existing mailings, probably you want to cancel some of them or send new emails about your action.') . '</td></tr>';
		}

		echo '<tr height="36" class="th darker">';
		echo '<td width="60"></td>';
		echo '<td width="150">' . get_label('Date') . '</td><td>' . get_label('Recipients') . '</td><td width="80">' . get_label('Type') . '</td><td width="80">' . get_label('Status') . '</td><td width="80">' . get_label('Emails sent') . '</td></tr>';

		$query = new DbQuery('SELECT id, send_time, send_count, status, langs, flags, type FROM event_mailings WHERE event_id = ? ORDER BY send_time', $this->id);
		$count = 0;
		while ($row = $query->next())
		{
			list($mail_id, $send_time, $send_count, $status, $langs, $flags, $type) = $row;
			++$count;

			$when = format_date($this->start_time - $send_time, get_timezone(), true);
			$seen = '<a href="view_event_mailing.php?id=' . $this->id . '&mailing_id=' . $mail_id . '&bck=1" title="' . get_label('View') . '">' . $when . '</a>';

			echo '<tr height="36">';
			switch ($status)
			{
				case MAILING_WAITING:
					echo '<td class="dark">';
					echo '<button class="icon" onclick="editEventMailing(' . $mail_id . ')" title="' . get_label('Edit mailing') . '">' . PageBase::icon('edit') . '</button>';
					echo '<button class="icon" onclick="deleteMailing(' . $mail_id . ')" title="' . get_label('Delete mailing') . '">' . PageBase::icon('trash') . '</button>';
					echo '</td>';
					echo '<td>' . $when . '</td>';
					echo '<td>' . get_email_recipients($flags, $langs) . '</td>';
					echo '<td>' . event_mailing_type_name($type) . '</td>';
					echo '<td>' . get_label('waiting') . '</td><td></td>';
					break;

				case MAILING_SENDING:
					echo '<td class="dark"></td><td>' . $seen . '</td>';
					echo '<td>' . get_email_recipients($flags, $langs) . '</td>';
					echo '<td>' . event_mailing_type_name($type) . '</td>';
					echo '<td>' . get_label('sending') . '</td><td>' . $send_count . '</td>';
					break;

				case MAILING_COMPLETE:
					echo '<td class="dark"></td><td>' . $seen . '</td>';
					echo '<td>' . get_email_recipients($flags, $langs) . '</td>';
					echo '<td>' . event_mailing_type_name($type) . '</td>';
					echo '<td>' . get_label('complete') . '</td><td>' . $send_count . '</td>';
					break;
			}
			echo '</tr>';
		}
		if ($count == 0)
		{
			echo '<tr><td colspan="6">' . get_label('Nothing has been sent yet.') . '</td></tr>';
		}
		echo '</table>';
	}

	// The last step leads to the seating, and that tab is barred until the scheme is in. See
	// show_body().
	// The seating needs a scheme: without one the broadcasts are as far as the game day goes.
	protected function nextUnavailable()
	{
		return !$this->scheme_valid && $this->tab == EPREP_TAB_STREAMS;
	}

	protected function finishUrl()
	{
		return 'event.php?id=' . $this->id;
	}

	protected function show_body()
	{
		check_permissions(PERMISSION_CLUB_MANAGER | PERMISSION_EVENT_MANAGER | PERMISSION_TOURNAMENT_MANAGER |
			PERMISSION_CLUB_REFEREE | PERMISSION_EVENT_REFEREE | PERMISSION_TOURNAMENT_REFEREE,
			$this->club_id, $this->id, $this->tournament_id);
		$this->can_edit = is_permitted(PERMISSION_CLUB_MANAGER | PERMISSION_EVENT_MANAGER | PERMISSION_TOURNAMENT_MANAGER,
			$this->club_id, $this->id, $this->tournament_id);

		// This page runs the optimizer too, from the offer made after a seating is generated
		// and from the hash shown next to it, so it needs the texts the dialogs are written in.
		show_seating_optimizer_labels();

		// Nothing can be seated until the scheme says how many play, at how many tables and how many
		// games each - the generator has nothing to work from. The tab is barred rather than left to
		// fail, and comes back the moment the scheme is applied.
		$tabs = array();
		if ($this->canEditDetails())
		{
			$tabs[PREP_TAB_DETAILS] = array(details_tab_name(), true);
		}
		$tabs[EPREP_TAB_RULES] = array(get_label('Rules'), true);
		if ($this->can_mail)
		{
			$tabs[EPREP_TAB_MAILING] = array(get_label('Mailing'), true);
		}
		$tabs[EPREP_TAB_SCHEME] = array(get_label('Scheme'), true);
		$tabs[EPREP_TAB_REGISTRATIONS] = array(get_label('Registrations'), true);
		$tabs[EPREP_TAB_STREAMS] = array(get_label('Streams'), true);
		$tabs[EPREP_TAB_SEATING] = array(get_label('Seating'), $this->scheme_valid);
		$this->wizardBegin($tabs);

		switch ($this->tab)
		{
			case PREP_TAB_DETAILS:
				$this->showDetailsTab('form/event_edit.php?event_id=' . $this->id);
				break;
			case EPREP_TAB_MAILING:
				$this->showMailingTab();
				break;
			case EPREP_TAB_RULES:
				$this->showRulesTab();
				break;
			case EPREP_TAB_REGISTRATIONS:
				$this->showRegistrationsTab();
				break;
			case EPREP_TAB_STREAMS:
				$this->showStreamsTab();
				break;
			case EPREP_TAB_SEATING:
				if ($this->scheme_valid)
				{
					$this->showSeatingTab(0);
				}
				else
				{
					echo '<p>' . get_label('Fill in the scheme first: how many play, at how many tables, and how many games each of them plays.') . '</p>';
				}
				break;
			default:
				$this->showSchemeTab();
				break;
		}
		$this->wizardEnd($this->tab == PREP_TAB_DETAILS ? wizard_summary_live(get_label('Event'), $this->summaryLogo()) : $this->summary());
	}

	// The picture of the event at the top of the summary - the one of its header, where an event
	// with no logo of its own shows the map of its address.
	private function summaryLogo()
	{
		$pic = new Picture(EVENT_PICTURE, new Picture(ADDRESS_PICTURE));
		$pic->set($this->id, $this->name, $this->flags, $this->icon)->set($this->address_id, $this->address, $this->address_flags, $this->address_icon);
		return card_picture($pic, $this->name, TNAILS_DIR);
	}

	// Beside the card: where the event stands - when and where, how many play, how many are coming.
	private function summary()
	{
		list ($event_id, $round_num, $misc, $players, $tables, $games) = $this->rounds[0];
		list ($regs) = Db::record(get_label('registration'), 'SELECT COUNT(*) FROM event_regs WHERE event_id = ?', $this->id);
		$scheme = NULL;
		if ($this->scheme_valid)
		{
			$scheme = get_label('[0] players, [1] tables, [2] games each', $players, $tables, $games);
		}
		return wizard_summary(get_label('Event'), array(
			details_tab_name() => array(
				array(get_label('Date'), wizard_period($this->start_time, 1, $this->timezone)),
				array(get_label('Club'), $this->club_name),
				array(get_label('Tournament'), $this->tournament_name),
				array(get_label('Address'), $this->address)),
			get_label('Scheme') => array(
				array(get_label('Scheme'), $scheme)),
			get_label('Registrations') => array(
				array(get_label('Players'), $regs > 0 ? $regs : NULL))), $this->summaryLogo());
	}

	protected function js()
	{
		$this->prepScripts();
?>
		function createEventMailing(events, mailingType)
		{
			var url = "form/event_mailing_create.php?events=" + events;
			if (isNumber(mailingType))
			{
				url += '&type=' + mailingType;
			}
			dlg.form(url, refr, 640, refr, true);
		}

		function editEventMailing(mailingId)
		{
			dlg.form('form/event_mailing_edit.php?mailing_id=' + mailingId, refr, 640);
		}

		function deleteEventMailing(mailingId)
		{
			json.post("api/ops/event.php", { op: "delete_mailing", mailing_id: mailingId }, refr);
		}

		function addEventReg(id, onSuccess)
		{
			if (!isSet(onSuccess))
				onSuccess = refr;
			dlg.form("form/registration_create.php?event_id=" + id, onSuccess, 400);
		}

		function removeEventReg(userId, eventId, confirmMessage)
		{
			function _remove()
			{
				json.post("api/ops/event.php", { op: "remove_registration", event_id: eventId, user_id: userId }, refr);
			}
			
			if (isString(confirmMessage))
			{
				dlg.yesNo(confirmMessage, null, null, _remove);
			}
			else
			{
				_remove();
			}
		}

		function editEventAccess(userId, eventId)
		{
			dlg.form("form/user_access.php?user_id=" + userId + "&event_id=" + eventId, refr, 400);
		}

		function goToTab(tabIdx)
		{
			goTo({tab: tabIdx});
		}

		function deleteMailing(mailingId)
		{
			dlg.yesNo("<?php echo get_label('Are you sure you want to delete event mailing?'); ?>", null, null,
				function() { deleteEventMailing(mailingId) });
		}

		function nextStep()
		{
<?php if ($this->tab == PREP_TAB_DETAILS): ?>
			// Saved the way the dialog saved it. Telling the players what has changed is not offered
			// by itself: a mailing is made on the tab of the mailings, when it is wanted.
			detailsCommit(function(obj)
			{
				goToTab(<?php echo $this->firstTab(); ?>);
			});
<?php elseif ($this->tab == EPREP_TAB_SCHEME): ?>
			// Nothing filled in, or nothing changed: there is nothing to save.
			var next = function() { goToTab(<?php echo $this->nextTab(); ?>); };
			var vals = ['#scheme-players', '#scheme-tables', '#scheme-games'].map(function(id) { return $.trim($(id).val()); });
			// A round of a tournament has the size of its teams as well.
			var teamSize = $('#scheme-team-size').length > 0 ? $.trim($('#scheme-team-size').val()) : '<?php echo $this->team_size; ?>';
			if ((vals[0] == '' && vals[1] == '' && vals[2] == '') ||
				(vals.join(',') == <?php echo json_encode(implode(',', array($this->rounds[0][3], $this->rounds[0][4], $this->rounds[0][5]))); ?> && teamSize == '<?php echo $this->team_size; ?>'))
			{
				next();
			}
			else if (schemeValid())
			{
				applyScheme(next);
			}
			else
			{
				dlg.error(<?php echo json_encode(get_label('Players, tables and games per player do not fit together. Correct them, or clear all three if the game day has no fixed scheme.')); ?>);
			}
<?php else: ?>
			goToTab(<?php echo $this->nextTab(); ?>);
<?php endif; ?>
		}

		// One flag of the event on or off, the others left as they are.
		function setEventFlag(flag, on)
		{
			json.post("api/ops/event.php",
			{
				op: "change",
				event_id: <?php echo $this->id; ?>,
				flags: on ? flag : 0,
				flags_mask: flag,
			});
		}

		// An award, and the part of it that is shown only while it is on.
		function awardChanged(box, flag, subFlag)
		{
			setEventFlag(flag, box.checked);
			if (subFlag)
			{
				$('#award-sub-' + subFlag).toggle(box.checked);
			}
		}

		function rulesChanged()
		{
			json.post("api/ops/event.php",
			{
				op: "change",
				event_id: <?php echo $this->id; ?>,
				rules_code: $('#prep-rules').val(),
			});
		}

		// Called by the scoring select whenever anything in it is changed - the scoring, its
		// version or its options - with all of them.
		function scoringChanged(s)
		{
			json.post("api/ops/event.php",
			{
				op: "change",
				event_id: <?php echo $this->id; ?>,
				scoring_id: s.sId,
				scoring_version: s.sVer,
				scoring_options: JSON.stringify(s.ops),
			});
		}
<?php if ($this->tab == EPREP_TAB_RULES && ($this->prep_tournament_id > 0 || !$this->can_edit)): ?>

		// A round is scored by the scoring of its tournament, so the select is shut the way the
		// event form used to shut it, while the options under it stay open - those are the
		// round's own. A referee changes nothing here at all.
		$(function()
		{
<?php if (!$this->can_edit): ?>
			$('[id^="prep-scoring"]').prop('disabled', true);
<?php else: ?>
			$('#prep-scoring-sel').prop('disabled', true);
			$('#prep-scoring-ver').prop('disabled', true);
<?php endif; ?>
		});
<?php endif; ?>

		// A tournament keeps a scheme for every round at once and has an operation of its own
		// for it; a round of one is saved through that very operation, with the round named,
		// so that what this page writes and what the tournament's page writes are one thing.
		// An event standing on its own has nobody to share with and saves itself.
		function applyScheme(onSuccess)
		{
			var players = parseInt($('#scheme-players').val()) || 0;
			var tables = parseInt($('#scheme-tables').val()) || 0;
			var games = parseInt($('#scheme-games').val()) || 0;
<?php if ($this->prep_tournament_id > 0): ?>
			json.post('api/ops/tournament.php',
			{
				op: 'set_scheme',
				tournament_id: <?php echo $this->prep_tournament_id; ?>,
				rounds: JSON.stringify([{ event_id: <?php echo $this->id; ?>, is_main: true,
					players: players, tables: tables, games: games }]),
				team_size: Math.max(1, parseInt($('#scheme-team-size').val()) || 1),
			}, onSuccess);
<?php else: ?>
			json.post('api/ops/event.php',
			{
				op: 'set_scheme',
				event_id: <?php echo $this->id; ?>,
				players: players,
				tables: tables,
				games: games,
			}, onSuccess);
<?php endif; ?>
		}

		// The same rule the tournament applies: a table seats ten, so there cannot be more
		// tables than that allows, and nothing is saved until the three numbers make sense.
		function schemeInputChanged()
		{
			var players = parseInt($('#scheme-players').val()) || 0;
			var tables = parseInt($('#scheme-tables').val()) || 0;
			var games = parseInt($('#scheme-games').val()) || 0;
			var maxTables = Math.floor(players / 10);
			if (maxTables > 0)
			{
				$('#scheme-tables').attr('max', maxTables);
				if (tables > maxTables)
				{
					$('#scheme-tables').val(maxTables);
					tables = maxTables;
				}
			}
		}

		function schemeValid()
		{
			var players = parseInt($('#scheme-players').val()) || 0;
			var tables = parseInt($('#scheme-tables').val()) || 0;
			var games = parseInt($('#scheme-games').val()) || 0;
			return players >= 10 && tables >= 1 && games >= 1 && tables <= Math.floor(players / 10);
		}
<?php
	}
}

$page = new Page();
$page->run(get_label('Preparation'));

?>
