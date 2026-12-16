<?php

require_once 'include/general_page_base.php';
require_once 'include/tournament.php';
require_once 'include/event.php';
require_once 'include/stream.php';
require_once 'include/broadcast_table.php';
require_once 'include/table_hiding.php';

// How the sources for a stream are set up, a tab per table: the addresses to point OBS at, and
// everything the between-games screens do. The source is pointed at a table and nothing else,
// so what is set here reaches the screens by itself - they ask the site what to do every few
// seconds. Nobody has to retype an address in OBS, or even be at the machine it runs on.
//
// The first tab is the pult: every table at once, what each of them is doing and the buttons to
// change the scene it is showing. It is what the page is opened for while the tournament is
// being played, so it is the tab the page opens on - see show_pult().
//
// The page hangs under a tournament or under an event, and should wear whatever it hangs
// under. The body is the same either way, so the class it extends is the only thing that
// differs. The bases want the thing's id in "id", so it is handed over here and the links
// go on saying which of the two they mean.
if (isset($_REQUEST['event_id']) && (int)$_REQUEST['event_id'] > 0)
{
	define('STREAMS_UNDER_EVENT', true);
	$_REQUEST['id'] = (int)$_REQUEST['event_id'];
	class StreamsPageBase extends EventPageBase {}
}
else
{
	define('STREAMS_UNDER_EVENT', false);
	if (isset($_REQUEST['tournament_id']))
	{
		$_REQUEST['id'] = (int)$_REQUEST['tournament_id'];
	}
	class StreamsPageBase extends TournamentPageBase {}
}

define('VIEW_ALL_TABLES', 0);

class Page extends StreamsPageBase
{
	private $owner;  // the tournament or the event the tables belong to
	private $view;   // which tab is open: a table, or the pult
	private $tables; // how many tables are played at, as far as anything says so
	private $spare;  // whether a tab is kept past them for a table nobody has counted yet
	private $rounds; // the rounds whose broadcasts are set up at the bottom of a tab

	// The site's look, and a name of this page's own beside it. Everything here is a setting
	// read one line at a time rather than a sheet of figures read across, so the page is kept
	// to a column narrow enough for the name of a setting and what it stands at to be taken in
	// together - see .streams-page in site.css.
	protected function content_class()
	{
		return 'site-look streams-page';
	}

	protected function prepare()
	{
		global $_lang;

		parent::prepare();

		// A round of a tournament is set up through its tournament: the table keeps its look
		// from round to round, so there is one set of settings rather than one per round.
		$this->owner = STREAMS_UNDER_EVENT ? stream_owner(0, $this->id) : stream_tournament($this->id);
		$this->tables = stream_table_count($this->owner);

		// A seating says how many tables there are, so where there is one the tabs are the
		// tables and that is the end of it. Where there is none - nothing seated yet, or an
		// event that never seats anything - there is no telling, and a spare tab is kept at
		// the end so that a table can be set up before anybody has played at it.
		$this->spare = (stream_seated_tables($this->owner) <= 0);
		$last = $this->tables + ($this->spare ? 1 : 0);

		// The rounds whose recordings are listed under everything else. A tournament has its
		// rounds, in the order they are played - the main ones first and the finals after them,
		// nearest last, which is the order the preparation page walks them in. An event standing
		// on its own is the one round there is. Each carries how many tables it is played at, so
		// that a round played at one table is not offered on the tab of the second.
		$this->rounds = array();
		$query = STREAMS_UNDER_EVENT
			? new DbQuery('SELECT e.id, n.name, e.round FROM events e JOIN names n ON n.id = e.name_id AND (n.langs & '.$_lang.') <> 0 WHERE e.id = ?', $this->id)
			: new DbQuery('SELECT e.id, n.name, e.round FROM events e JOIN names n ON n.id = e.name_id AND (n.langs & '.$_lang.') <> 0 WHERE e.tournament_id = ? ORDER BY e.round, e.start_time, e.id', $this->id);
		$finals = array();
		while ($row = $query->next())
		{
			list ($event_id, $name, $round_num) = $row;
			$event = new stdClass();
			$event->id = (int)$event_id;
			$event->name = ($name == '') ? get_round_name((int)$round_num) : $name;
			$event->tables = stream_event_tables((int)$event_id);
			if ((int)$round_num == 0)
			{
				$this->rounds[] = $event;
			}
			else
			{
				$finals[] = $event;
			}
		}
		for ($i = count($finals) - 1; $i >= 0; --$i)
		{
			$this->rounds[] = $finals[$i];
		}

		$this->view = VIEW_ALL_TABLES;
		if (isset($_REQUEST['view']))
		{
			$this->view = (int)$_REQUEST['view'];
			if ($this->view < VIEW_ALL_TABLES || $this->view > $last)
			{
				$this->view = VIEW_ALL_TABLES;
			}
		}
	}

	// What the form shows for one table: one value per control rather than the flags word the
	// settings are stored in, since each control is drawn and sent on its own.
	//
	// The language is the one the screens actually come up in, not whether it was named at the
	// table or taken from the tournament.
	private function form_settings($settings)
	{
		$form = new stdClass();
		$form->lang = $settings->lang_resolved;
		$form->delay = $settings->delay;
		$form->screens = $settings->screens;
		$form->dark = ($settings->flags & STREAM_FLAG_DARK) ? 1 : 0;
		// Asked as a thing to show and kept as a thing to hide, like the rest of them, so that a
		// table nobody has set up names the roles - which is what every table did before a table
		// could be asked. Where the round or the tournament says otherwise, that is already in
		// the flags by the time they get here - see stream_settings().
		$form->roles = ($settings->flags & STREAM_FLAG_HIDE_ROLES) ? 0 : 1;
		$form->transparent = ($settings->flags & STREAM_FLAG_TRANSPARENT) ? 1 : 0;
		// Asked the way every other switch on the page is asked - as a thing to show - though
		// they are kept the other way round, so that a table nobody has set up shows its
		// sources rather than hiding them.
		$form->show_glyphs = ($settings->flags & STREAM_FLAG_HIDE_GLYPHS) ? 0 : 1;
		$form->show_between = ($settings->flags & STREAM_FLAG_HIDE_BETWEEN) ? 0 : 1;

		// The parts of the cards source, asked about the way round the page asks and stored the
		// other - see STREAM_FLAG_HIDE_PHASE. A switch standing at yes is a part that is drawn.
		foreach (stream_glyph_parts() as $name => $part)
		{
			$key = 'show_' . $name;
			$form->$key = ($settings->flags & $part['flag']) ? 0 : 1;
		}
		return $form;
	}

	// A section of settings. The columns are nailed down rather than worked out from what is
	// in them, because rows are put away and brought back while the page stands there - see
	// toggle() - and a column that measured itself against the rows would shift the whole
	// section every time one of them went. It also lines the sections up with each other.
	private function open_settings_table()
	{
		echo '<table class="bordered light stream-settings" width="100%">';
		echo '<colgroup><col class="stream-label"><col></colgroup>';
	}

	// $group names a set of rows that stand or fall together - see toggle(), which can put
	// one away when there is no longer anything for it to say. $level is how deep this row
	// stands under the switches above it, which is said by setting the name in - see
	// table.stream-settings in site.css.
	private function show_setting($name, $content, $group = NULL, $level = 0)
	{
		$this->show_row($name, $content, $group, $level, false);
	}

	// A switch that stands over the rows under it and puts them away when it is off. It is
	// written as an ordinary row so that the two columns go on lining up, and its name is set
	// in bold, which is the second thing - after how far the rows under it are set in - saying
	// that they belong to it.
	private function show_group($name, $content, $group = NULL, $level = 0)
	{
		$this->show_row($name, $content, $group, $level, true);
	}

	// A sentence rather than something to set: what a part of the page would say if it could
	// be set up and cannot be yet. It stands in the settings table all the same, so that the
	// section reads as it does when there is something to set, but it is text and is laid out
	// as text - against the left, where a line of it is read from, and not against the right
	// edge where the switches stand.
	private function show_note($name, $text, $group = NULL, $level = 0)
	{
		$this->show_row($name, $text, $group, $level, false, true);
	}

	// One row of a section: what it is at the left edge of the row, what it stands at against
	// the right. Everything saying how the row is read goes on the row rather than on one of
	// its cells - both cells answer to it, the name being set in by the level and the line over
	// a group drawn across the whole width - and the script that puts a group away looks for
	// rows, so it finds them there as it always did.
	private function show_row($name, $content, $group, $level, $is_group, $is_note = false)
	{
		$classes = 'stream-row';
		if (!is_null($group))
		{
			$classes .= ' ' . $group;
		}
		if ($level > 0)
		{
			$classes .= ' stream-lvl' . $level;
		}
		if ($is_group)
		{
			$classes .= ' stream-group';
		}
		echo '<tr class="' . $classes . '">';
		$value = '<td class="stream-value' . ($is_note ? ' stream-note' : '') . '"';
		if ($name === '')
		{
			// Nothing to name it: it is said about the rows around it rather than being one of
			// them, so it is given the width of both columns instead of standing in the column
			// the switches stand in.
			echo $value . ' colspan="2">' . $content . '</td>';
		}
		else
		{
			echo '<td class="stream-name">' . ($is_group ? '<b>' . $name . '</b>' : $name) . '</td>' .
				$value . '>' . $content . '</td>';
		}
		echo '</tr>';
	}

	// A yes or no that takes effect the moment it is touched.
	//
	// $hides names a group of rows that this switch puts away when it is on, and $shows a group
	// it puts away when it is off - which of the two depends on which way round the switch is
	// asked. Either way the point is the same: what is left of a part that is turned off is how
	// that part would look, and there is nothing to be gained by setting it while there is
	// nothing to look at. What was set stays set and comes back with the rows.
	private function toggle($name, $value, $hides = NULL, $shows = NULL)
	{
		return '<input type="checkbox" class="toggle" id="' . $name . '"' .
			($value === 1 ? ' checked' : '') .
			(is_null($hides) ? '' : ' data-hides="' . $hides . '"') .
			(is_null($shows) ? '' : ' data-shows="' . $shows . '"') .
			' onchange="streamToggled(\'' . $name . '\')">';
	}

	// One of two answers.
	private function choice($name, $value, $off, $on)
	{
		$html = '<select id="' . $name . '" onchange="streamChanged(\'' . $name . '\')">';
		$html .= '<option value="0"' . ($value === 0 ? ' selected' : '') . '>' . $off . '</option>';
		$html .= '<option value="1"' . ($value === 1 ? ' selected' : '') . '>' . $on . '</option>';
		return $html . '</select>';
	}

	// The address of a browser source, ready to be taken to OBS: in a box that can be read and
	// selected, with the copy button stuck to the end of it.
	//
	// The size the source wants goes beside the name rather than after the address. It says
	// what the source is, not what to do with it, and left at the end of the line it was the
	// one thing in the row that neither began at the left edge nor ended at the right.
	private function show_url($name, $id, $url, $size)
	{
		$this->show_setting($name . ' <span class="stream-size">' . $size . '</span>',
			'<span class="stream-url"><input id="' . $id . '" type="text" readonly value="' . htmlspecialchars($url) . '">' .
			'<button title="' . get_label('Copy') . '" onclick="copyUrl(\'' . $id . '\')"><img src="images/copy.png"></button></span>');
	}

	// Whether a round has anything to do with the table whose tab is open. A seating says how
	// many tables a round is played at, so a final played at one has nothing to say on the tab
	// of the second; where nothing says - no seating, no games, no scheme - every table is
	// offered, because there is no telling. And a table that already has a broadcast of this
	// round against it is always offered, whatever the count says: what is written down has to
	// be there to be corrected.
	private function round_on_table($round, $table)
	{
		if ($round->tables <= 0 || $table <= $round->tables)
		{
			return true;
		}
		list ($written) = Db::record(get_label('broadcast'),
			'SELECT count(*) FROM event_broadcasts WHERE event_id = ? AND table_num = ?', $round->id, $table - 1);
		return (int)$written > 0;
	}

	protected function show_body()
	{
		// The referees as well as the managers: at most tournaments it is the referees who run
		// the stream, and the scene somebody has to switch when the moderator forgets is
		// theirs to switch.
		check_permissions(STREAMS_UNDER_EVENT
			? (PERMISSION_CLUB_MANAGER | PERMISSION_EVENT_MANAGER | PERMISSION_CLUB_REFEREE | PERMISSION_EVENT_REFEREE)
			: (PERMISSION_CLUB_MANAGER | PERMISSION_TOURNAMENT_MANAGER | PERMISSION_CLUB_REFEREE | PERMISSION_TOURNAMENT_REFEREE), $this->club_id, $this->id);

		echo '<div class="tab">';
		echo '<button ' . ($this->view == VIEW_ALL_TABLES ? 'class="active" ' : '') . 'onclick="goTo({view:' . VIEW_ALL_TABLES . '})">' . get_label('Stream control') . '</button>';
		for ($table = 1; $table <= $this->tables + ($this->spare ? 1 : 0); ++$table)
		{
			echo '<button ' . ($this->view == $table ? 'class="active" ' : '') . 'onclick="goTo({view:' . $table . '})">' . get_label('Table [0]', $table) . '</button>';
		}
		echo '</div>';

		// The first tab is the pult, and the rest of this page is settings. The tab used to
		// show the settings every table agreed about, with nothing where they disagreed, so
		// that one touch could set the same thing everywhere; in practice a stream is set up
		// table by table, because that is how the cameras and the scenes differ, and the tab
		// was the one nobody opened. What is wanted at every table at once is not a setting
		// but a scene, and that is what stands there now.
		if ($this->view == VIEW_ALL_TABLES)
		{
			$this->show_pult();
			return;
		}

		$table = $this->view;
		$settings = $this->form_settings(stream_settings($this->owner, $table));
		$langs = array(LANG_ENGLISH => 'English', LANG_RUSSIAN => 'Русский', LANG_UKRAINIAN => 'Українська');
		$site = get_server_url();
		$scope = (STREAMS_UNDER_EVENT ? 'event_id=' : 'tournament_id=') . $this->id . '&table_num=' . $table;

		echo '<div class="tabcontent">';

		// What belongs to the broadcast of this table as a whole rather than to one of the
		// sources standing on it, in the order a stream reaches for it: the roles, which are
		// turned on the moment a game is over and the cards may be shown; the scene, switched
		// by hand when nobody is switching it by itself; and the language, set once and then
		// left alone.
		echo '<h3 class="stream-section">' . get_label('Broadcast') . '</h3>';
		$this->open_settings_table();

		// Whether what this table sends out names the roles. This table and no other: a club
		// running a show table beside its ordinary ones wants the roles on one of them and off
		// the rest, and a stream that gives the roles away cannot be taken back.
		//
		// It used to be decided for the whole of what the page hangs under, so that it read the
		// same on every tab and a change on one tab reached every table. The round and the
		// tournament still hold an answer, and it is still what a table that has never been
		// asked follows and what the pult sets every table to at once; what goes out is read
		// off the table - see STREAM_FLAG_HIDE_ROLES.
		$this->show_setting(get_label('Show roles'), $this->toggle('roles', $settings->roles));

		// Whether the games are streamed, which belongs to the whole of what the page hangs
		// under in the same way. All it changes is the game screen, which takes one more step at
		// the end of the night so that the stream can show the night before the moderator says
		// what came of it. See EVENT_FLAG_STREAMING.
		$streaming_flag = STREAMS_UNDER_EVENT ? EVENT_FLAG_STREAMING : TOURNAMENT_FLAG_STREAMING;
		$this->show_setting(get_label('Video streaming games'),
			'<input type="checkbox" class="toggle" id="streaming"' . (($this->flags & $streaming_flag) ? ' checked' : '') .
			' onchange="streamingChanged()">');

		// Hiding the scoring table from now on - from the tour after the last one played, or
		// altogether before anything is played. It is on whenever the table is hidden by now,
		// including a hiding set up in advance on the preparation page once the tournament has
		// got to it. See is_table_hidden_now() in include/table_hiding.php. A tournament thing,
		// so it is not there for an event of its own, which has no tournament table.
		if (!STREAMS_UNDER_EVENT && ($this->flags & TOURNAMENT_FLAG_FINISHED) == 0)
		{
			$this->show_setting(get_label('Hide the table'),
				'<input type="checkbox" class="toggle" id="hide-table"' . (is_table_hidden_now($this->id, $this->flags) ? ' checked' : '') .
				' onchange="hideTableChanged()">');
		}

		// Switching the scene by hand. The moderator's own screen does it by the phase of the
		// game, so this is for when nobody is - the moderator is not using that, or forgot -
		// and somebody at the commentary desk or watching the tournament switches instead. It
		// stands until the game asks for a different scene by itself.
		//
		// Only once that OBS has said what scenes it has - until then there is nothing to choose from, so
		// the row is not there at all. What to do about that is said at the bottom of the
		// tab, under the automatic switching, which is where somebody looking for the scenes
		// goes.
		$stored = stream_settings($this->owner, $table);

		// Whether the table is on the air, as the source standing in its OBS last said. Only
		// for a table that has ever reported: a table nobody streams has no OBS to be silent,
		// and a row saying so on every tab of every tournament would say nothing at all.
		//
		// A table that has stopped reporting is not a table that has gone off the air - it is
		// a table we have no word from, and the difference matters: the first is something to
		// go and fix at the machine, the second may be the network between us.
		if (!is_null($stored) && $stored->seen_time > 0)
		{
			if (!stream_obs_is_fresh($stored))
			{
				// Said about the table rather than as the answer to anything, so it is given
				// both columns: "On the air: nothing is heard from this table" would be an
				// answer to a question nobody can answer just now.
				//
				// To the second while that is worth knowing, and past a day only that it has
				// been more than one - see STREAM_SEEN_LONG.
				$silent = time() - $stored->seen_time;
				$this->show_note('', $silent >= STREAM_SEEN_LONG
					? get_label('Nothing heard from this table for more than a day.')
					: get_label('Nothing heard from this table for [0].', format_lost_time($silent)));
			}
			else if ($stored->obs_live >= 0)
			{
				$this->show_setting(get_label('On the air~now'),
					$stored->obs_live > 0 ? get_label('Yes') : get_label('No'));
			}
		}

		if (!is_null($stored) && !empty($stored->scenes))
		{
			// What is selected is the scene OBS says it is on, not the one somebody asked for.
			// They are usually the same, and where they are not it is the asking that was
			// wrong - a scene since renamed, a source not allowed to switch, somebody switching
			// at the machine - so showing the order would be showing something that is not on
			// any screen. Where the table has gone quiet, or is running an OBS too old to say,
			// the standing order is all we have and it stands.
			$showing = stream_obs_scene_shown($stored);

			$html = '<select id="scene" onchange="sceneChanged()">';
			// A list always shows something, and with nothing chosen it shows whichever scene
			// happens to be first - which reads as the table being on it. So where we do not
			// know, a dash is what stands there, and it cannot be chosen: an empty scene is
			// not an order anybody can give.
			if ($showing === '')
			{
				$html .= '<option value="" selected disabled>&mdash;</option>';
			}
			foreach ($stored->scenes as $name)
			{
				$html .= '<option value="' . htmlspecialchars($name) . '"' .
					($showing === $name ? ' selected' : '') . '>' . htmlspecialchars($name) . '</option>';
			}
			$html .= '</select>';
			$this->show_setting(get_label('Current scene in OBS Studio'), $html);

			if ($stored->control_level >= 0 && $stored->control_level < STREAM_CONTROL_ADVANCED)
			{
				$this->show_note('', '<b>' . get_label('The browser source is not allowed to change scenes. Set Page permissions to Advanced in its properties in OBS Studio.') . '</b>');
			}
		}

		// The language everything standing at this table is shown in: the cards, the screens
		// between games and the text broadcast alike, since none of them carries a language in
		// its address any more - see stream_request_lang().
		//
		// A table that has never been given a language of its own is shown with the one the
		// tournament is played in, which is what its screens come up in anyway. There is no
		// entry for "whichever the tournament is" - it is already the one standing there.
		$html = '<select id="lang" onchange="streamChanged(\'lang\')">';
		foreach ($langs as $lang => $lang_name)
		{
			$html .= '<option value="' . $lang . '"' . ($settings->lang === $lang ? ' selected' : '') . '>' . $lang_name . '</option>';
		}
		$html .= '</select>';
		$this->show_setting(get_label('Language'), $html);
		echo '</table>';

		// The cards over the game itself: one source, the whole screen, transparent where
		// nothing is drawn. The halves of it - plugins/obs/players.php and gamestats.php, the
		// same drawing with one half left out - are not offered here. They were, so that a
		// stream could place the cards and the info bar apart, but nothing has been set up
		// that way and they have not kept up with the overlay itself. The files stay where
		// they are; an address somebody already has in OBS goes on working.
		echo '<h3 class="stream-section">' . get_label('Glyphs') . '</h3>';
		$this->open_settings_table();
			$this->show_url(get_label('URL'), 'url-overlay', $site . '/plugins/obs/overlay.php?' . $scope, '1920 x 1080');

		// The switches of this source, as a tree: whether it shows anything at all, then the two
		// halves of the drawing, then what each half is made of. Where a switch stands says what
		// it belongs to, and a switch that is off puts the rows under it away - there is nothing
		// to set about a part that is not drawn, and what was set stays set until it comes back.
		//
		// A switch also goes off by itself when the last thing under it does; the script says
		// which - see follow(). The cards are the exception: with all three of their extras off
		// they still show who is sitting where, so they never go off on their own.
		$this->show_group(get_label('Show'),
			$this->toggle('show_glyphs', $settings->show_glyphs, NULL, 'glyphs-detail'));

		$this->show_group(get_label('Top bar'),
			$this->toggle('show_top', $settings->show_top, NULL, 'top-detail'), 'glyphs-detail', 1);
		$this->show_setting(get_label('Game stage'),
			$this->toggle('show_phase', $settings->show_phase), 'glyphs-detail top-detail', 2);
		$this->show_setting(get_label('Tournament, table and game'),
			$this->toggle('show_game', $settings->show_game), 'glyphs-detail top-detail', 2);
		$this->show_setting(get_label('Referee'),
			$this->toggle('show_judge', $settings->show_judge), 'glyphs-detail top-detail', 2);
		$this->show_setting(get_label('Don\'s checks'),
			$this->toggle('show_don_checks', $settings->show_don_checks), 'glyphs-detail top-detail', 2);
		$this->show_setting(get_label('Sheriff\'s checks'),
			$this->toggle('show_sheriff_checks', $settings->show_sheriff_checks), 'glyphs-detail top-detail', 2);
		$this->show_setting(get_label('Nominees'),
			$this->toggle('show_nominees', $settings->show_nominees), 'glyphs-detail top-detail', 2);

		$this->show_group(get_label('Player glyphs'),
			$this->toggle('show_cards', $settings->show_cards, NULL, 'cards-detail'), 'glyphs-detail', 1);
		$this->show_setting(get_label('Voting'),
			$this->toggle('show_votes', $settings->show_votes), 'glyphs-detail cards-detail', 2);
		$this->show_setting(get_label('Warnings'),
			$this->toggle('show_warnings', $settings->show_warnings), 'glyphs-detail cards-detail', 2);
		$this->show_setting(get_label('Best move'),
			$this->toggle('show_best_move', $settings->show_best_move), 'glyphs-detail cards-detail', 2);
		$this->show_setting(get_label('Highlight the speaker'),
			$this->toggle('show_speaker', $settings->show_speaker), 'glyphs-detail cards-detail', 2);
		echo '</table>';

		// One source for everything shown between games: the game just played, who sits down
		// next, the tournament table and how it has been going.
		echo '<h3 class="stream-section">' . get_label('Between games') . '</h3>';
		$this->open_settings_table();
			$this->show_url(get_label('URL'), 'url-between', $site . '/plugins/obs/between.php?' . $scope, '1920 x 1080');

		// Asked the same way round as the switches of the cards above, so that the page reads
		// one way throughout: a switch standing at yes is a thing that is shown.
		$this->show_group(get_label('Show'),
			$this->toggle('show_between', $settings->show_between, NULL, 'between-detail'));

		$html = '<input id="delay" type="number" min="' . STREAM_MIN_DELAY . '" max="' . STREAM_MAX_DELAY . '"' .
			' value="' . $settings->delay . '"' .
			' style="width: 70px" onchange="streamChanged(\'delay\')"> ' . get_label('sec');
		$this->show_setting(get_label('Delay'), $html, 'between-detail', 1);

		// In the order they are shown, since that is what the arrows are for. The ones switched
		// off keep a place in the list too - they have to stand somewhere, and where they stand
		// is where they come back when they are switched on again.
		$html = '<div class="stream-screens" id="screens">';
		$shown = $settings->screens;
		foreach (stream_screen_order($shown) as $name)
		{
			$checked = in_array($name, $shown) ? ' checked' : '';
			$html .= '<span class="stream-screen" data-screen="' . $name . '">';
			$html .= '<button class="icon" title="' . get_label('Move left') . '" onclick="moveScreen(this, -1)">&#9664;</button>';
			$html .= '<label><input type="checkbox" class="toggle"' . $checked . ' onchange="streamChanged(\'screens\')"> ' . stream_screen_label($name) . '</label>';
			$html .= '<button class="icon" title="' . get_label('Move right') . '" onclick="moveScreen(this, 1)">&#9654;</button>';
			$html .= '</span>';
		}
		$html .= '</div>';
		$this->show_setting(get_label('Screens'), $html, 'between-detail', 1);

		$this->show_setting(get_label('Theme'),
			$this->choice('dark', $settings->dark, get_label('Light'), get_label('Dark')), 'between-detail', 1);
		$this->show_setting(get_label('Transparent background'),
			$this->toggle('transparent', $settings->transparent), 'between-detail', 1);

		echo '</table>';

		// Switching by itself, which is what happens the rest of the time: the site reads the
		// phase the game at this table is in and answers with the scene set against it, and
		// the browser sources follow. The rows are drawn by the script, since they are added
		// and taken away as they are set up.
		//
		// Last on the tab, and the longest thing on it: it is set up once for a tournament and
		// then left alone, while everything above it is looked at again every time somebody
		// opens this page.
		//
		// On the tab of one table, as the scene showing now is: a scene belongs to the OBS
		// standing beside one table, and the collection beside one table is not the collection
		// beside the next, so there is nothing here to set for all of them at once.
		//
		// But on that tab it is there whatever the OBS has reported. It used to appear only
		// where there was something to choose from, and the one line that could have explained
		// why there was nothing - the one about Page permissions - stood inside it, so it was
		// never shown when it was needed. An empty place where the scenes were set up last time
		// says nothing at all; this says what is missing.
		if (!is_null($stored))
		{
			// Whether this table switches the scenes of the OBS it is shown in at all, and,
			// where it does, whether the game does the switching or a person does. One is under
			// the other: turn the first off and everything that is only about switching goes off
			// the page with it, because there is nothing left for any of it to mean.
			//
			// The first is the switch to reach for when the scenes are misbehaving in the middle
			// of a stream and there is nobody to work out why: off, the sources go on drawing the
			// overlays and the between-games screens and leave the program they are running in
			// alone. Nothing is forgotten by it - what is set up under it, and any order given by
			// hand, are both still there when it goes back on.
			$obs_on = ($stored->flags & STREAM_FLAG_NO_OBS) == 0;
			echo '<h3 class="stream-section">' . get_label('Scene switching in OBS') . '</h3>';
			$this->open_settings_table();
			$this->show_setting(get_label('Turn on'),
				'<input type="checkbox" class="toggle" id="obs-on" onchange="obsChanged()"' . ($obs_on ? ' checked' : '') . '>');
			echo '</table>';

			// What is under it stands in a table of its own rather than in more rows of the one
			// above, because it is put away as a whole and a row cannot be hidden by hiding
			// something around it. The two line up all the same: the column the names stand in is
			// given its width rather than measured - see table.stream-settings in site.css.
			echo '<div id="scene-switching"' . ($obs_on ? '' : ' style="display: none"') . '>';
			if (empty($stored->scenes))
			{
				// In the settings table all the same, under the name the switch stands under
				// and with the sentence where the switch would have been, so that the section
				// reads as it does when there is something to switch rather than as a loose
				// paragraph under a heading.
				//
				// Two silences, and they are not the same. A source that has told us about
				// itself and not about the scenes was not allowed to; one that has told us
				// nothing at all either is not running there or is a page from before this was
				// built, which is the one case a refresh puts right.
				$this->open_settings_table();
				if ($stored->control_level >= 0 && $stored->control_level < STREAM_CONTROL_ADVANCED)
				{
					$this->show_note(get_label('Automatic switching'), '<b>' . get_label('The browser source is not allowed to change scenes. Set Page permissions to Advanced in its properties in OBS Studio.') . '</b>');
				}
				else
				{
					$this->show_note(get_label('Automatic switching'), get_label('The OBS Studio at this table has not said what scenes it has. A browser source of ours says it by itself, once its Page permissions are set to Advanced in its properties in OBS Studio - and a source that was already open when that was set has to be refreshed once. Until then there is nothing here to point a phase of the game at.'));
				}
				echo '</table>';
			}
			else
			{
				// Turned off at a table that is switched by hand. The rows stay where they are
				// - they are just not acted on - so turning it back on brings back what was set
				// up. It is stored the other way round, as "do not switch", so that a table
				// nobody has said anything about goes on switching as it always did.
				$auto = ($stored->flags & STREAM_FLAG_NO_AUTO_SCENE) == 0;
				$this->open_settings_table();
				$this->show_setting(get_label('Automatic switching'),
					'<input type="checkbox" class="toggle" id="auto-scenes" onchange="autoScenesChanged()"' . ($auto ? ' checked' : '') . '>');
				echo '</table>';
				echo '<div id="scene-events"' . ($auto ? '' : ' style="display: none"') . '></div>';
			}
			echo '</div>';
		}

		// The other end of a broadcast: not what OBS puts on the screen but where what it put
		// there can be watched afterwards, and what the games of this table are linked into. It
		// stands last because it is the one thing on the page that is not about how the stream
		// looks, and because it is filled in after the tournament rather than before it.
		//
		// The same rows the preparation page shows, written by the same operations - see
		// include/broadcast_table.php. On the tab of one table only that table is listed, and
		// only the rounds that are played at it.
		echo '<h3 class="stream-section">' . get_label('YouTube streams') . '</h3>';
		$listed = 0;
		foreach ($this->rounds as $round)
		{
			if (!$this->round_on_table($round, $table))
			{
				continue;
			}
			++$listed;
			if (count($this->rounds) > 1)
			{
				echo '<h4 class="stream-round">' . htmlspecialchars($round->name) . '</h4>';
			}
			show_broadcast_table($this->owner, $round->id, $round->name, $table);
		}
		if ($listed == 0)
		{
			echo '<p>' . get_label('No broadcasts yet.') . '</p>';
		}

		echo '<p id="stream-saved" style="visibility: hidden"><b>' . get_label('Saved.') . '</b></p>';
		echo '</div>';
	}

	// The pult: every table at once, what each of them is doing and the buttons to change it.
	// For whoever is running the hall rather than for whoever set it up.
	//
	// The tabs beside it have had a way of changing a scene by hand for a long time, but it is
	// a list on the tab of one table, in the middle of two dozen settings. Watching three
	// tables with it means walking the tabs, and the list said what had been asked for rather
	// than what was showing. This is the other half: all the tables at once, buttons rather
	// than a list, and what each table is actually doing beside them. It is meant to be opened
	// on a phone and kept open.
	//
	// The moderator's own screen has the same buttons for the one table it is sitting at - see
	// sceneButtonsShow() in game.php. This is that, for a hall.
	//
	// Drawn by the script and not here, even for the first time. Everything on it changes while
	// it stands open, so there would be two drawings of the same thing to keep in step - and
	// the one that is wrong is always the one nobody is looking at. What the tables are doing
	// right now is handed to the script instead, so the tab is never blank while the first
	// answer is on its way - see pult_js().
	private function show_pult()
	{
		echo '<div class="tabcontent"><div class="pult" id="pult"></div></div>';
	}

	protected function js()
	{
		parent::js();

		// The pult and the settings have nothing in common but the tabs above them, so each
		// gets the script it needs and neither has to ask which tab it is standing on.
		if ($this->view == VIEW_ALL_TABLES)
		{
			$this->pult_js();
			return;
		}
?>
		// Which of the two the tables belong to, named the way the api asks for it.
		var owner = { <?php echo STREAMS_UNDER_EVENT ? 'event_id' : 'tournament_id'; ?>: <?php echo $this->id; ?> };
		var tableNum = <?php echo $this->view; ?>;

		// Taking the table off OBS hides everything that is about OBS, for the same reason the
		// rows under it are hidden rather than forgotten: it is one flag, and what it governs is
		// still there when it comes back.
		//
		// Up here with the two things the page always knows, and not down among the rest of the
		// script, because the switch it belongs to is drawn on the tab of every table while all
		// of that is printed only for a table whose OBS has said what scenes it has. It was down
		// there at first, so on a table whose OBS had said nothing the switch called a function
		// that was not on the page - and a table whose OBS is not answering is exactly the table
		// somebody reaches for that switch on.
		function obsChanged()
		{
			let on = document.getElementById('obs-on').checked;
			document.getElementById('scene-switching').style.display = on ? '' : 'none';
			json.post("api/ops/stream.php",
			Object.assign({ op: "set", table_num: tableNum, obs: on ? 1 : 0 }, owner),
			saved);
		}
<?php
		// Everything below belongs to a tab that has the scene sections on it, which is the
		// tab of one table whose OBS has said what scenes it has. Where they are not shown
		// there is nothing here for them to work on either.
		$stored = stream_settings($this->owner, $this->view);
		if (!is_null($stored) && !empty($stored->scenes))
		{
			$events = array();
			foreach (stream_game_events() as $key => $label)
			{
				$events[] = array($key, $label);
			}
?>
		// Asked for by hand. The browser sources at that table pick it up within a couple of
		// seconds and change the scene themselves.
		function sceneChanged()
		{
			json.post("api/ops/stream.php",
			Object.assign({ op: "scene", table_num: tableNum, scene: $('#scene').val() }, owner),
			saved);
		}

		// The scenes this table's OBS reported, and which of them the game asks for in each of
		// its phases. The phases are read as the sources ask, so a change here reaches a game
		// already under way within a second or two.
		var sceneNames = <?php echo json_encode($stored->scenes); ?>;
		var sceneEvents = <?php echo json_encode($stored->scene_events); ?>;
		var gameEvents = <?php echo json_encode($events); ?>;

		function renderSceneEvents()
		{
			let html = '<table class="bordered light" width="100%"><tr class="th">' +
				'<td width="32"><button class="icon" onclick="addSceneEvent()"><img src="images/create.png"></button></td>' +
				// The phase is as wide as it has to be and no wider; the scene takes the rest of
				// the table, since a scene can be called anything at all.
				'<td width="280"><?php echo get_label('When'); ?></td>' +
				// The name of the column and the button that fills it in, at the two ends of the
				// same cell. Side by side rather than one floated past the other: the button is
				// taller than the word, and floated it left the word riding at the top of the bar
				// while everything else in the bar stood in the middle of it.
				'<td><span style="display: flex; align-items: center; justify-content: space-between; gap: 8px"><?php echo get_label('Scene'); ?>' +
				'<button onclick="autoSceneEvents()"><?php echo get_label('Assign scenes automatically'); ?></button></span></td></tr>';

			for (let i = 0; i < sceneEvents.length; ++i)
			{
				html += '<tr><td><button class="icon" onclick="deleteSceneEvent(' + i + ')"><img src="images/delete.png"></button></td>' +
					'<td>' + picker('se-event-' + i, gameEvents, sceneEvents[i].event, takenEvents(i)) + '</td>' +
					'<td>' + picker('se-scene-' + i, sceneNames, sceneEvents[i].scene, []) + '</td></tr>';
			}
			$('#scene-events').html(html + '</table>');
		}

		// The phases the other rows have taken. A phase belongs to one row and no more: two
		// rows naming the same one would be two answers to the same question, and nothing
		// could say which of them is meant. Rows that have not been given a phase yet are not
		// in anybody's way.
		function takenEvents(row)
		{
			let taken = [];
			for (let i = 0; i < sceneEvents.length; ++i)
			{
				if (i != row && sceneEvents[i].event != '')
					taken.push(sceneEvents[i].event);
			}
			return taken;
		}

		// One dropdown of the rows above. The list is either plain names - the scenes - or
		// pairs of what is stored and what it is called, which is what the phases are. What
		// another row has taken is left out, except for this row's own answer.
		function picker(id, list, chosen, taken)
		{
			let html = '<select id="' + id + '" onchange="sceneEventsChanged()">';
			let found = false;
			for (const item of list)
			{
				let value = Array.isArray(item) ? item[0] : item;
				let text = Array.isArray(item) ? item[1] : item;
				let selected = (value == chosen);
				if (!selected && taken.indexOf(value) >= 0)
					continue;
				found = found || selected;
				html += '<option value="' + escapeHtml(value) + '"' + (selected ? ' selected' : '') + '>' + escapeHtml(text) + '</option>';
			}

			// A scene that has been renamed or taken out of OBS since this was set up is still
			// shown, so that it is plain what the row says rather than the row quietly
			// standing for something else.
			if (!found && chosen != '')
				html = '<select id="' + id + '" onchange="sceneEventsChanged()"><option value="' + escapeHtml(chosen) + '" selected>' + escapeHtml(chosen) + '</option>' + html.substring(html.indexOf('>') + 1);

			return html + '</select>';
		}

		function escapeHtml(text)
		{
			return String(text).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
		}

		// Turning the switching off hides the rows rather than forgetting them: nothing is sent
		// but the one flag, and what is set up against the phases stays as it is.
		function autoScenesChanged()
		{
			let on = document.getElementById('auto-scenes').checked;
			document.getElementById('scene-events').style.display = on ? '' : 'none';
			json.post("api/ops/stream.php",
			Object.assign({ op: "set", table_num: tableNum, auto_scenes: on ? 1 : 0 }, owner),
			saved);
		}

		function addSceneEvent()
		{
			sceneEvents.push({ scene: sceneNames.length > 0 ? sceneNames[0] : '', event: '' });
			renderSceneEvents();
			sceneEventsChanged();
		}

		// The three scenes nearly every table has, and what people call them. These are names
		// to match against what the OBS reported, not anything shown on the page, so they are
		// in the languages a scene collection is likely to be built in rather than in the
		// language of whoever is reading this page.
		var sceneGuesses = [
			{ what: <?php echo json_encode(get_label('Day')); ?>, events: ['day'],
				names: ['day', 'день', 'дневная', 'денна', 'game', 'игра', 'гра', 'table', 'стол', 'стіл'] },
			// The night scene also covers a pause: it is the scene that shows nothing of the table,
			// and the overlay draws its curtain over the picture for a pause as it does for a night.
			{ what: <?php echo json_encode(get_label('Night')); ?>, events: ['night', 'start', 'paused'],
				names: ['night', 'ночь', 'ночная', 'ніч', 'нічна'] },
			{ what: <?php echo json_encode(get_label('Break')); ?>, events: ['end'],
				names: ['break', 'перерыв', 'перерва', 'pause', 'пауза', 'brb', 'intermission', 'заставка'] }];

		// Fills in what can be guessed and leaves alone what cannot. A whole name counts
		// before a name that is only part of a longer one, and the night and the break are
		// looked for before the day, so that a scene called "Game night" goes to the night
		// rather than to the day for the sake of the word "game" in it.
		//
		// A phase that is already set is left as it is - this adds, it does not overwrite.
		// Except where the scene it names is not among the ones the OBS reported: that row
		// does nothing at all, so it is treated as empty and filled in rather than left to
		// point at a scene that has been renamed or taken away.
		function autoSceneEvents()
		{
			let known = {};
			for (const name of sceneNames)
				known[name] = true;

			let row = {}, busy = {};
			for (let i = 0; i < sceneEvents.length; ++i)
			{
				let pair = sceneEvents[i];
				if (pair.event == '')
					continue;
				row[pair.event] = i;
				if (known[pair.scene])
					busy[pair.event] = true;
			}

			let taken = {}, found = {};
			for (let whole = 1; whole >= 0; --whole)
			{
				for (const g of [1, 2, 0])
				{
					if (found[g])
						continue;
					for (const scene of sceneNames)
					{
						if (taken[scene])
							continue;
						let name = scene.toLowerCase().trim();
						let hit = sceneGuesses[g].names.some(function(n)
							{ return whole ? (name == n) : (name.indexOf(n) >= 0); });
						if (hit)
						{
							found[g] = scene;
							taken[scene] = true;
							break;
						}
					}
				}
			}

			let added = 0;
			for (let g = 0; g < sceneGuesses.length; ++g)
			{
				if (!found[g])
					continue;
				for (const event of sceneGuesses[g].events)
				{
					if (busy[event])
						continue;
					if (event in row)
						sceneEvents[row[event]].scene = found[g]; // the row was pointing at nothing
					else
						sceneEvents.push({ scene: found[g], event: event });
					busy[event] = true;
					++added;
				}
			}

			// What could not be found is worth saying outright, whether or not anything else
			// was filled in: it is the one thing the person has to finish by hand, and naming
			// it saves them going through the list to work out which.
			let missing = [];
			for (let g = 0; g < sceneGuesses.length; ++g)
			{
				if (!found[g])
					missing.push(sceneGuesses[g].what);
			}

			if (added > 0)
			{
				// The rows first, because what is sent is read back out of them.
				renderSceneEvents();
				sceneEventsChanged();
			}

			if (missing.length > 0)
			{
				dlg.info(<?php echo json_encode(get_label('There is nothing among the scenes of this table that looks like [0]. Set it by hand, or rename the scenes in OBS Studio and try again.', '%WHAT%')); ?>
					.replace('%WHAT%', missing.join(', ')));
			}
			else if (added == 0)
			{
				dlg.info(<?php echo json_encode(get_label('Every scene that could be recognised is set up already.')); ?>);
			}
		}

		function deleteSceneEvent(i)
		{
			sceneEvents.splice(i, 1);
			renderSceneEvents();
			sceneEventsChanged();
		}

		// Read back out of the rows rather than kept in step one control at a time, so that
		// what is sent is what the page shows.
		function sceneEventsChanged()
		{
			sceneEvents = [];
			for (let i = 0; ; ++i)
			{
				let scene = document.getElementById('se-scene-' + i);
				if (scene == null)
					break;
				sceneEvents.push({ scene: scene.value, event: document.getElementById('se-event-' + i).value });
			}

			renderSceneEvents();
			json.post("api/ops/stream.php",
			Object.assign({
				op: "scene_events"
				, table_num: tableNum
				, scene_events: JSON.stringify(sceneEvents)
			}, owner),
			saved);
		}

		renderSceneEvents();
<?php
		}
?>

		function copyUrl(id)
		{
			let box = document.getElementById(id);
			box.select();
			navigator.clipboard.writeText(box.value);
		}

		// Whether the roles are shown belongs to what the page hangs under rather than to one
		// table, so it goes there: to this event, or to the tournament with every round after it.
		function streamingChanged()
		{
			json.post("api/ops/stream.php",
			Object.assign({
				op: "set"
				, table_num: tableNum
				, streaming: document.getElementById('streaming').checked ? 1 : 0
			}, owner),
			saved);
		}

		function hideTableChanged()
		{
			let box = document.getElementById('hide-table');
			json.post("api/ops/tournament.php",
			{
				op: "hide_table"
				, tournament_id: <?php echo $this->id; ?>
				, hide: box.checked ? 1 : 0
			},
			function(data)
			{
				box.checked = data.hidden;
				saved();
			});
		}

		// The order the screens are shown in is the order they stand in on the page, so moving
		// one is moving the thing itself rather than setting a number somewhere.
		function moveScreen(button, step)
		{
			let screen = button.parentNode;
			let next = (step < 0) ? screen.previousElementSibling : screen.nextElementSibling;
			if (next == null)
				return;

			if (step < 0)
				screen.parentNode.insertBefore(screen, next);
			else
				screen.parentNode.insertBefore(next, screen);
			streamChanged('screens');
		}

		// Saved as it is changed rather than on a button: there is nothing here that is only
		// half said, and a manager watching the screens wants to see what a change does.
		//
		// Only the setting that was touched is sent, so that a table keeps everything it was
		// set up with apart from the one thing being changed.
		function streamChanged(setting)
		{
			let params = Object.assign({ op: "set", table_num: tableNum }, owner);

			if (setting == 'screens')
			{
				let screens = [];
				let shown = document.getElementById('screens').children;
				for (let i = 0; i < shown.length; ++i)
				{
					if (shown[i].querySelector('input').checked)
						screens.push(shown[i].dataset.screen);
				}
				params.screens = screens.join(',');
			}
			else
			{
				let value = $('#' + setting).val();
				if (value === '' || value === null)
					return; // the box has been emptied; there is nothing to send
				params[setting] = value;
			}

			json.post("api/ops/stream.php", params, saved);
		}

		// A switch says yes or no and nothing else, so what it sends is what it stands at.

		// What hangs under what, among the switches of the cards source. Only the ones that
		// answer for others are in here, and only where the answer really follows: a half with
		// nothing left in it draws nothing, and a source with both halves off is a source
		// showing nothing. The cards are a parent of nothing - with all three of their extras
		// off they still show who is sitting where - which is why they are not in this list.
		const settingTree = [
			{ parent: 'show_glyphs', children: ['show_top', 'show_cards'] },
			{ parent: 'show_top', children: ['show_phase', 'show_game', 'show_judge',
				'show_don_checks', 'show_sheriff_checks', 'show_nominees'] }];

		function streamToggled(setting)
		{
			let box = document.getElementById(setting);
			let changed = {};
			changed[setting] = box.checked ? 1 : 0;
			follow(setting, changed);
			showDetails();
			json.post("api/ops/stream.php",
				Object.assign({ op: "set", table_num: tableNum }, changed, owner),
				saved);
		}

		// Everything else that the switch just touched settles, gathered into the one request
		// with it so that the page and the table never stand at different things.
		//
		// Upwards: the last thing inside a part going off takes the part with it. Downwards: a
		// part switched back on with nothing inside it brings all of it back - it would draw
		// nothing otherwise, and there would be no way to fill it again, since the rows inside
		// a part only stand while that part is on.
		function follow(setting, changed)
		{
			for (const group of settingTree)
			{
				if (group.parent == setting)
				{
					if (document.getElementById(setting).checked && allOff(group))
					{
						for (const child of group.children)
						{
							setSwitch(child, true, changed);
							follow(child, changed);
						}
					}
				}
				else if (group.children.indexOf(setting) >= 0 && allOff(group) && isOn(group.parent))
				{
					setSwitch(group.parent, false, changed);
					follow(group.parent, changed);
				}
			}
		}

		function isOn(name)
		{
			return document.getElementById(name).checked;
		}

		function allOff(group)
		{
			for (const child of group.children)
			{
				if (isOn(child))
					return false;
			}
			return true;
		}

		function setSwitch(name, on, changed)
		{
			let box = document.getElementById(name);
			box.checked = on;
			changed[name] = on ? 1 : 0;
		}

		// A part that is turned off has no look to set, so the rows belonging to it are put away
		// rather than left standing there to no purpose. Nothing is forgotten by it: the rows
		// come back with whatever was in them.
		//
		// Every such switch is applied together, and the rows of a group are shown before any
		// group is put away. Taken one switch at a time, a group inside a group would bring back
		// rows that the group around it had just put away - the parts of the top bar would stand
		// there after the whole source had been switched off.
		function showDetails()
		{
			let off = [];
			$('input[data-hides], input[data-shows]').each(function()
			{
				let group = this.dataset.hides ? this.dataset.hides : this.dataset.shows;
				let on = this.dataset.hides ? !this.checked : this.checked;
				$('tr.' + group).show();
				if (!on)
					off.push(group);
			});
			for (const group of off)
				$('tr.' + group).hide();
		}

		$(function()
		{
			showDetails();
		});

		function saved()
		{
			let note = document.getElementById('stream-saved');
			note.style.visibility = 'visible';
			setTimeout(function() { note.style.visibility = 'hidden'; }, 1500);
		}
<?php
	}
	// The script of the pult. What the tables are doing is handed over as it stands at the
	// moment the page is built, and from then on the page asks for it again every few seconds.
	private function pult_js()
	{
		// The names of the phases, short enough to stand on a button: the tabs beside this one
		// say them in full ("During roles distribution"), which is the right length for a list
		// of every phase there is and the wrong one for a row of five.
		$phases = array();
		foreach (stream_common_phases() as $phase)
		{
			switch ($phase)
			{
				case 'start': $phases[$phase] = get_label('Roles~phase'); break;
				case 'day': $phases[$phase] = get_label('Day~phase'); break;
				case 'night': $phases[$phase] = get_label('Night~phase'); break;
				case 'paused': $phases[$phase] = get_label('Pause~phase'); break;
				case 'end': $phases[$phase] = get_label('End~phase'); break;
			}
		}
?>
		var owner = { <?php echo STREAMS_UNDER_EVENT ? 'event_id' : 'tournament_id'; ?>: <?php echo $this->id; ?> };
		var pultTables = <?php echo json_encode(stream_tables_state($this->owner, $this->tables)); ?>;
		var pultPhases = <?php echo json_encode($phases); ?>;
		var pultFresh = <?php echo STREAM_SEEN_FRESH; ?>;
		// The tab of a table, so that a card can lead to the settings behind it - the addresses,
		// the scenes against the phases, everything the pult does not touch.
		var pultTab = 'streams.php?<?php echo STREAMS_UNDER_EVENT ? 'event_id' : 'tournament_id'; ?>=<?php echo $this->id; ?>&view=';
		var pultLong = <?php echo STREAM_SEEN_LONG; ?>;
		var pultSay = <?php echo json_encode(array(
			'allTables' => get_label('All tables'),
			'table' => get_label('Table [0]', '{0}'),
			'live' => get_label('On the air~now'),
			'notLive' => get_label('Not on the air'),
			'quiet' => get_label('Silent for [0]', '{0}'),
			'quietLong' => get_label('Silent for more than a day'),
			'never' => get_label('Never been in touch'),
			'noScenes' => get_label('This table has not said what scenes it has.'),
			'noObs' => get_label('This table has been taken off OBS Studio.'),
			'auto' => get_label('The game is switching the scenes by itself.'),
			'sceneName' => get_label('Scene'),
			'rolesName' => get_label('Roles'),
			'withRoles' => get_label('With roles'),
			'noRoles' => get_label('Without roles'),
			'asked' => get_label('asked for'))); ?>;

		// A scene somebody has just pressed, per table, and when. Until the table reports that
		// scene the button is marked as asked for rather than as current: asking is one thing
		// and OBS doing it is another, and this tab exists to keep the two apart. An ask that
		// nothing comes of is dropped after a while - the scene may have been renamed, or the
		// source may not be allowed to switch.
		var pultAsked = {};
		var PULT_ASK_LIMIT = 20000;

		// When the roles were last set here. An answer already on its way when the button was
		// pressed carries what was true before it, and letting that answer back in would put the
		// button back where it was for a moment - as though the press had not taken.
		var pultRolesAt = 0;
		var PULT_ROLES_SETTLE = 3000;

		function pultEsc(s)
		{
			return String(s).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
		}

		// The same reading of a silence the tab of a table gives - see format_lost_time() and
		// STREAM_SEEN_LONG. To the second while that is worth knowing, and past a day only
		// that it has been more than one.
		function pultSilence(seconds)
		{
			if (seconds >= pultLong)
			{
				return pultSay.quietLong;
			}
			var s = seconds % 60, m = Math.floor(seconds / 60) % 60, h = Math.floor(seconds / 3600);
			var text = h > 0
				? h + ':' + ('0' + m).slice(-2) + ':' + ('0' + s).slice(-2)
				: m + ':' + ('0' + s).slice(-2);
			return pultSay.quiet.replace('{0}', text);
		}

		// What to say about a table, and which colour to say it in. A table that has never
		// reported is not a table in trouble - nobody has ever pointed a source at it - so it
		// is said quietly and without alarm.
		function pultState(t)
		{
			if (t.silent < 0)
			{
				return { text: pultSay.never, kind: 'none' };
			}
			if (t.silent >= pultFresh)
			{
				return { text: pultSilence(t.silent), kind: 'quiet' };
			}
			if (t.live > 0)
			{
				return { text: pultSay.live, kind: 'live' };
			}
			if (t.live == 0)
			{
				return { text: pultSay.notLive, kind: 'off' };
			}
			return { text: '', kind: 'none' };
		}

		function pultDraw()
		{
			var html = '';

			// What is pressed for the hall rather than for a table, gathered into one panel
			// above the tables: a line to a thing, each named at its left. Two panels, one
			// under the other, would be two sheets of the same shape saying two things that
			// are not that different.
			var bars = '';

			// The line that asks every table for the same thing. Only the phases at least one
			// table has a scene set against, and only where there is more than one table: with
			// one table it would be the same buttons twice, named worse.
			if (pultTables.length > 1)
			{
				var row = '';
				for (var phase in pultPhases)
				{
					var any = false;
					for (var i = 0; i < pultTables.length; ++i)
					{
						if (pultTables[i].obs && pultTables[i].phases[phase])
						{
							any = true;
						}
					}
					if (any)
					{
						row += '<button class="scene-btn" onclick="pultPressAll(\'' + phase + '\')">' +
							pultEsc(pultPhases[phase]) + '</button>';
					}
				}
				if (row != '')
				{
					bars += '<span class="pult-all-name">' + pultEsc(pultSay.sceneName) +
						'</span><span class="pult-btns">' + row + '</span>';
				}
			}

			// Whether the cards name the roles. Not a scene and not a table's own, but the thing
			// most often changed while a tournament is running after the scenes themselves - the
			// roles go on the moment a game is over and the cards may be shown - so it belongs
			// where the scenes are rather than three tabs away. Two buttons and not a switch: the
			// pult is read from across a room, and the one standing in says which it is without
			// anything beside it having to be read.
			bars += '<span class="pult-all-name">' + pultEsc(pultSay.rolesName) +
				'</span><span class="pult-btns">' +
				'<button class="scene-btn" onclick="pultRolesAll(1)">' + pultEsc(pultSay.withRoles) + '</button>' +
				'<button class="scene-btn" onclick="pultRolesAll(0)">' + pultEsc(pultSay.noRoles) + '</button></span>';

			// Nothing in the panel is marked as standing anywhere: every line of it is an
			// order to the whole hall, and the hall does not have to agree about any of it.
			// Where each table stands is on the table's own card.
			html += '<div class="pult-all"><span class="pult-all-head">' +
				pultEsc(pultSay.allTables) + '</span>' + bars + '</div>';

			html += '<div class="pult-tables">';
			for (var i = 0; i < pultTables.length; ++i)
			{
				html += pultCard(pultTables[i]);
			}
			$('#pult').html(html + '</div>');
		}

		function pultCard(t)
		{
			var st = pultState(t);
			var html = '<div class="pult-table"><div class="pult-head"><a class="pult-num" href="' +
				pultTab + t.num + '">' + pultEsc(pultSay.table.replace('{0}', t.num)) + '</a>';
			if (st.text != '')
			{
				html += '<span class="pult-state is-' + st.kind + '">' + pultEsc(st.text) + '</span>';
			}
			html += '</div>';

			// What the scenes are for is OBS, and a table may have nothing to do with OBS and
			// still be going out - the roles are about what the site sends, not about what is
			// drawn over it - so the card says its piece about the scenes and goes on to them.
			if (!t.obs)
			{
				return html + '<p class="pult-note">' + pultEsc(pultSay.noObs) + '</p>' + pultRolesRow(t) + '</div>';
			}
			if (!t.scenes.length)
			{
				return html + '<p class="pult-note">' + pultEsc(pultSay.noScenes) + '</p>' + pultRolesRow(t) + '</div>';
			}

			var want = pultAsked[t.num] ? pultAsked[t.num].scene : '';
			html += '<div class="pult-btns">';
			for (var i = 0; i < t.scenes.length; ++i)
			{
				var name = t.scenes[i];

				// Filled in only where OBS has said so. The scene a quiet table was last asked
				// for is drawn the same way a press waiting to be confirmed is, because that is
				// what it is: something asked for that nothing has reported doing.
				var mark = '';
				if (name == t.current)
				{
					mark = t.sure ? ' current' : ' asked';
				}
				else if (name == want)
				{
					mark = ' asked';
				}
				html += '<button class="scene-btn' + mark + '" onclick="pultPress(' + t.num + ', ' +
					JSON.stringify(name).replace(/"/g, '&quot;') + ')"' +
					(mark == ' asked' ? ' title="' + pultEsc(pultSay.asked) + '"' : '') + '>' +
					pultEsc(name) + '</button>';
			}
			html += '</div>';

			// Worth saying, because a press made while the game is running the scenes stands
			// only until the game moves on by itself - which is what it is for.
			if (t.switching)
			{
				html += '<p class="pult-note">' + pultEsc(pultSay.auto) + '</p>';
			}
			return html + pultRolesRow(t) + '</div>';
		}

		// Whether this table sends the roles out, set here and nowhere else that matters -
		// see STREAM_FLAG_HIDE_ROLES. Held apart from the scenes above it by a line, because
		// the two are not the same kind of thing: a scene is what OBS puts on the screen,
		// and this is what the site will tell anybody about the game being played.
		function pultRolesRow(t)
		{
			return '<div class="pult-row"><span class="pult-row-name">' + pultEsc(pultSay.rolesName) +
				'</span><span class="pult-btns">' +
				'<button class="scene-btn' + (t.roles ? ' current' : '') + '" onclick="pultRolesSet(' + t.num + ', 1)">' +
				pultEsc(pultSay.withRoles) + '</button>' +
				'<button class="scene-btn' + (t.roles ? '' : ' current') + '" onclick="pultRolesSet(' + t.num + ', 0)">' +
				pultEsc(pultSay.noRoles) + '</button></span></div>';
		}

		// Marked as asked at once rather than when the next answer comes back: the ask is on
		// its way, and seconds of the button looking unpressed are seconds of wondering whether
		// it worked.
		function pultPress(num, scene)
		{
			pultAsked[num] = { scene: scene, at: Date.now() };
			pultDraw();
			json.post('api/ops/stream.php', Object.assign({ op: 'scene', table_num: num, scene: scene }, owner));
		}

		// Both buttons are there to be pressed, including the one already standing in: it is the
		// one thing here that is set somewhere else as well - on the tab of any table, and on the
		// preparation page - so pressing what the page already shows is somebody making sure, and
		// saying it again costs nothing.
		//
		// table_num is wanted by the operation and ignored by the part of it that does this: what
		// is being set belongs to the tournament and not to a table - see set_roles().
		function pultRolesSet(num, on)
		{
			for (var i = 0; i < pultTables.length; ++i)
			{
				if (pultTables[i].num == num)
				{
					pultTables[i].roles = on;
				}
			}
			pultRolesAt = Date.now();
			pultDraw();
			json.post('api/ops/stream.php', Object.assign({ op: 'set', table_num: num, roles: on }, owner));
		}

		// Every table at once, which is what the round and the tournament hold an answer for:
		// hide_roles sets that answer and writes it down against every table - see set_roles()
		// in api/ops/stream.php. table_num is wanted by the operation and ignored by the part
		// of it that does this.
		function pultRolesAll(on)
		{
			for (var i = 0; i < pultTables.length; ++i)
			{
				pultTables[i].roles = on;
			}
			pultRolesAt = Date.now();
			pultDraw();
			json.post('api/ops/stream.php', Object.assign({ op: 'set', table_num: 1, hide_roles: on ? 0 : 1 }, owner));
		}

		// One phase, every table, each in its own scene names. A table with nothing set against
		// that phase is left alone rather than being asked for a scene it does not have.
		function pultPressAll(phase)
		{
			for (var i = 0; i < pultTables.length; ++i)
			{
				var t = pultTables[i];
				if (t.obs && t.phases[phase])
				{
					pultPress(t.num, t.phases[phase]);
				}
			}
		}

		function pultPoll()
		{
			fetch('api/get/stream_tables.php?' + new URLSearchParams(owner)).
				then(function(response) { return response.ok ? response.json() : Promise.reject(response.status); }).
				then(function(answer)
				{
					if (!answer || !answer.tables)
					{
						return;
					}
					var settling = (Date.now() - pultRolesAt < PULT_ROLES_SETTLE);
					var was = {};
					for (var i = 0; i < pultTables.length; ++i)
					{
						was[pultTables[i].num] = pultTables[i].roles;
					}
					pultTables = answer.tables;
					for (var i = 0; settling && i < pultTables.length; ++i)
					{
						if (typeof was[pultTables[i].num] != 'undefined')
						{
							pultTables[i].roles = was[pultTables[i].num];
						}
					}

					// An ask is over once the table reports that scene - it happened - and it
					// is given up on after a while if it never does.
					var now = Date.now();
					for (var i = 0; i < pultTables.length; ++i)
					{
						var a = pultAsked[pultTables[i].num];
						if (a && (a.scene == pultTables[i].current || now - a.at > PULT_ASK_LIMIT))
						{
							delete pultAsked[pultTables[i].num];
						}
					}
					pultDraw();
				}).
				// Left as it was: a page that cannot reach the site knows nothing new, and
				// blanking what it last knew would be saying something it has not been told.
				catch(function(error) {});
		}

		$(function()
		{
			pultDraw();
			setInterval(pultPoll, 5000);
		});
<?php
	}
}

$page = new Page();
$page->run(get_label('Broadcasts'));

?>
