<?php

require_once __DIR__ . '/constants.php';
require_once __DIR__ . '/branding.php';
require_once __DIR__ . '/mwt.php';
require_once __DIR__ . '/cards.php';
require_once __DIR__ . '/scoring.php';
require_once __DIR__ . '/rounds.php';   // get_round_name()

// How a tournament is entered, and the tabs of the preparation that go with it.
//
// A tournament is one of five things, and which one is chosen on the first tab of its preparation
// (see tournament_preparation.php): its games are written down here; its games are written down
// here but it is seated by Mafia World Tour; nothing is known about its games and only its final
// table is typed in; or its games are imported from iMafia or from Emotion.games. The choice is
// kept in the lowest three bits of its flags - see TOURNAMENT_SOURCE_* in include/constants.php -
// and it decides what the rest of the tabs are: there is no seating to make for a tournament whose
// games come from somewhere else, and no scheme or registrations for one that is only a table.
//
// The tabs of the three integrations and of the typed-in table are here. Each of them used to be a
// page of its own under "Management" - tournament_mwt.php, tournament_imafia.php,
// tournament_emo.php and tournament_standings_edit.php - and a manager had to know to go there;
// now the preparation leads through them in their order.
//
// What the page using this trait has to provide: $this->id, $this->club_id, $this->flags,
// $this->source, $this->mwt_id, $this->imafia_id, $this->emo_id, $this->tab, kind() - which of the
// tabs below is being shown - and navBar() of PreparationTabs.

// The kinds of tab a source brings with it. They stand where the seating of a tournament played
// here would be, or right after the rules; the numbers are not tab numbers and are never
// stored - see tabKinds() in tournament_preparation.php, and PREP_TAB_SOURCE for the ones a
// tournament played here has.
define('PREP_TAB_STANDINGS', 100);
define('PREP_TAB_MWT_ID', 101);
define('PREP_TAB_MWT_SEATING', 102);
define('PREP_TAB_MWT_MAPPING', 103);
define('PREP_TAB_IMPORT', 104);

// Which of TOURNAMENT_SOURCE_* the flags say. Zero is a tournament played here, which is what every
// tournament was before the choice existed; anything else the flags do not name is read as nobody
// having said yet.
function tournament_source($flags)
{
	$source = $flags & TOURNAMENT_SOURCE_MASK;
	switch ($source)
	{
		case TOURNAMENT_SOURCE_MR:
		case TOURNAMENT_SOURCE_MWT:
		case TOURNAMENT_SOURCE_MANUAL:
		case TOURNAMENT_SOURCE_IMAFIA:
		case TOURNAMENT_SOURCE_EMO:
			return $source;
	}
	return TOURNAMENT_SOURCE_UNKNOWN;
}

// What each of them is called, in the order they are offered in.
function tournament_source_names()
{
	return array
	(
		TOURNAMENT_SOURCE_MR => get_label('[0] games', PRODUCT_NAME),
		TOURNAMENT_SOURCE_MWT => get_label('[0] games with the seating of [1]', PRODUCT_NAME, 'MWT'),
		TOURNAMENT_SOURCE_MANUAL => get_label('The table typed in by hand'),
		TOURNAMENT_SOURCE_IMAFIA => get_label('Games imported from [0]', 'iMafia'),
		TOURNAMENT_SOURCE_EMO => get_label('Games imported from [0]', 'Emotion.games'),
	);
}

// What each of them means, said under its name.
function tournament_source_hints()
{
	return array
	(
		TOURNAMENT_SOURCE_MR => get_label('The games are written down here as they are played, and the seating is made here too.'),
		TOURNAMENT_SOURCE_MWT => get_label('The games are written down here, and the seating is taken from [0].', 'MWT'),
		TOURNAMENT_SOURCE_MANUAL => get_label('Nothing is known about the games - only the final table, and it is typed in.'),
		TOURNAMENT_SOURCE_IMAFIA => get_label('The games are taken from [0] once the tournament is over.', 'iMafia'),
		TOURNAMENT_SOURCE_EMO => get_label('The games are taken from [0] once the tournament is over.', 'Emotion.games'),
	);
}

// The players of an MWT tournament, those already mapped onto accounts here first.
function compare_mwt_players($player1, $player2)
{
	if ($player1->id > 0)
	{
		if ($player2->id > 0)
		{
			return strcmp($player1->name, $player2->name);
		}
		return 1;
	}

	if ($player2->id > 0)
	{
		return -1;
	}
	return strcmp($player1->name, $player2->name);
}

trait TournamentSourceTabs
{
	private $src_mwt_players;   // the players of the MWT tournament, as the import left them
	private $src_players;       // the players of the iMafia or Emotion.games tournament
	private $src_games_count;
	private $src_round_id;      // the round whose imported seating is shown
	private $src_round_num;
	private $src_misc;          // the misc of that round, which is where its seating is
	private $src_token;         // whether this session is signed in to the MWT site

	// What the tabs of the source need, read once from prepare(). Only what the source this
	// tournament has actually asks for: a tournament played here reads none of it.
	protected function prepareSource()
	{
		$this->src_mwt_players = NULL;
		$this->src_players = NULL;
		$this->src_games_count = 0;
		$this->src_round_id = isset($_REQUEST['round_id']) ? (int)$_REQUEST['round_id'] : 0;
		$this->src_round_num = 0;
		$this->src_misc = NULL;
		$this->src_token = '';

		if ($this->source == TOURNAMENT_SOURCE_MWT)
		{
			list ($misc) = Db::record(get_label('tournament'), 'SELECT misc FROM tournaments WHERE id = ?', $this->id);
			if (!is_null($misc))
			{
				$misc = json_decode($misc);
				if (isset($misc->mwt_players))
				{
					$this->src_mwt_players = $misc->mwt_players;
				}
			}
			if (isset($_SESSION['mwt_token']))
			{
				$this->src_token = $_SESSION['mwt_token'];
			}
		}
		else if ($this->source == TOURNAMENT_SOURCE_IMAFIA || $this->source == TOURNAMENT_SOURCE_EMO)
		{
			$key = ($this->source == TOURNAMENT_SOURCE_EMO) ? 'emo' : 'imafia';
			list ($misc) = Db::record(get_label('tournament'), 'SELECT misc FROM tournaments WHERE id = ?', $this->id);
			if (!is_null($misc))
			{
				$misc = json_decode($misc);
				if (isset($misc->$key) && isset($misc->$key->players))
				{
					$this->src_players = $misc->$key->players;
				}
			}
			list ($this->src_games_count) = Db::record(get_label('game'), 'SELECT COUNT(*) FROM games WHERE tournament_id = ?', $this->id);
		}
	}

	// The choice itself, at the top of the first tab. Changing it reloads the page from that tab:
	// what comes after it is not the same set of tabs any more.
	protected function showSourceSelect()
	{
		$names = tournament_source_names();
		$hints = tournament_source_hints();
		// The tab is called by what it asks, so the question is not repeated above the answers. Each
		// answer is a box of its own, and all of it answers - the name and the line that explains
		// it as much as the dot. See .wz-pick in site.css.
		echo '<div class="wz-pick">';
		foreach ($names as $value => $name)
		{
			$chosen = ($value == $this->source);
			echo '<label' . ($chosen ? ' class="on"' : '') . '><input type="radio" name="prep-source" value="' . $value . '"' .
				($chosen ? ' checked' : '') . ' onchange="sourceChanged(' . $value . ')">';
			echo '<span class="t">' . $name . '</span><span class="dim">' . $hints[$value] . '</span></label>';
		}
		echo '</div>';
	}

	protected function sourceScripts()
	{
?>
		// The answer is kept at once, so that it is not lost by leaving the tab another way, but the
		// page is not drawn again for it: the steps after this one would jump about under the hand
		// while the answer is still being picked. They are redrawn on the way out, by Next.
		//
		// A tournament whose table is typed in carries the manual-scoring flag as well: that is
		// what the standings and complete_competitions.php read - see TOURNAMENT_SOURCE_MANUAL.
		function sourceChanged(source)
		{
			$('.wz-pick label').removeClass('on');
			$('.wz-pick input[value="' + source + '"]').closest('label').addClass('on');
			// There is somewhere to go now, whether or not there was before.
			$('#prep-next-btn').prop('disabled', false);
			json.post("api/ops/tournament.php",
			{
				op: "change",
				tournament_id: <?php echo $this->id; ?>,
				source: source,
				flags: source == <?php echo TOURNAMENT_SOURCE_MANUAL; ?> ? <?php echo TOURNAMENT_FLAG_MANUAL_SCORE; ?> : 0,
				flags_mask: <?php echo TOURNAMENT_FLAG_MANUAL_SCORE; ?>,
			});
		}
<?php
	}

	//---------------------------------------------------------------------------------------------
	// The table typed in by hand - what the page "Edit standings" used to be.
	//---------------------------------------------------------------------------------------------

	private function showStandingsTab()
	{
		global $_lang;

		$this->navBar();

		$tournament_reg_pic =
			new Picture(USER_TOURNAMENT_PICTURE,
			new Picture(USER_CLUB_PICTURE,
			new Picture(USER_PICTURE)));

		// The list of the v3 design, after tournament_standings.php: the button that adds a score in
		// a toolbar, the table in a sheet. The size of a team is asked here because a tournament typed
		// in by hand has no scheme, which is where the others set it.
		echo '<div class="toolbar"><label class="tb-inline" style="gap: 8px;">' . get_label('Team size') .
			'<input type="number" id="prep-team-size" style="width:60px;" min="1" value="' . (int)$this->team_size . '" onchange="teamSizeChanged()"></label>';
		echo '<a class="btn tb-create" href="#" onclick="setScore(); return false;">' . PageBase::icon('plus') . '<span>' . get_label('Create [0]', get_label('score')) . '</span></a></div>';

		$club_pic = new Picture(CLUB_PICTURE);
		echo '<div class="sheet"><table class="tbl mid">';
		echo '<thead><tr><th scope="col"></th>';
		echo '<th class="rk" scope="col">#</th>';
		echo '<th scope="col">' . get_label('Player') . '</th>';
		if ($this->team_size > 1)
		{
			echo '<th scope="col">' . get_label('Team') . '</th>';
		}
		echo '<th class="p2" scope="col">' . get_label('Club') . '</th>';
		echo '<th class="num" scope="col">' . get_label('Sum') . '</th>';
		echo '<th class="num p3" scope="col">' . get_label('Main') . '</th>';
		echo '<th class="num p4" scope="col">' . get_label('Bonus') . '</th>';
		echo '<th class="num p4" scope="col">' . get_label('FK') . '</th>';
		echo '<th class="num p3" scope="col">' . get_label('Games played') . '</th>';
		echo '</tr></thead><tbody>';

		$query = new DbQuery(
			'SELECT u.id, nu.name, u.icon, c.id, nc.name, c.flags, c.icon, p.place, p.main_points, p.bonus_points, p.shot_points, p.games_count, tu.icon, cu.icon, tm.name FROM tournament_places p' .
			' JOIN users u ON u.id = p.user_id' .
			' JOIN names nu ON nu.id = u.name_id AND (nu.langs & '.$_lang.') <> 0'.
			' LEFT OUTER JOIN clubs c ON c.id = u.club_id' .
			' LEFT OUTER JOIN names nc ON nc.id = c.name_id AND (nc.langs & '.$_lang.') <> 0' .
			' LEFT OUTER JOIN tournament_regs tu ON tu.tournament_id = p.tournament_id AND tu.user_id = p.user_id' .
			' LEFT OUTER JOIN tournament_teams tm ON tm.id = tu.team_id' .
			' LEFT OUTER JOIN club_regs cu ON cu.club_id = ? AND cu.user_id = p.user_id' .
			' WHERE p.tournament_id = ? ORDER BY p.place', $this->club_id, $this->id);
		while ($row = $query->next())
		{
			list($user_id, $user_name, $user_icon, $club_id, $club_name, $club_flags, $club_icon, $place, $main_points, $bonus_points, $shot_points, $games_count, $tournament_reg_icon, $club_reg_icon, $team_name) = $row;
			$sum = $main_points;
			if (!is_null($bonus_points))
			{
				$sum += $bonus_points;
			}
			if (!is_null($shot_points))
			{
				$sum += $shot_points;
			}

			echo '<tr>';
			echo '<td class="tb-btns">';
			echo '<button class="icon" onclick="removeScore(' . $user_id . ')" title="' . get_label('Remove [0]', get_label('score')) . '">' . PageBase::icon('trash') . '</button>';
			echo '<button class="icon" onclick="setScore(' . $user_id . ')" title="' . get_label('Edit [0]', get_label('score')) . '">' . PageBase::icon('edit') . '</button>';
			echo '</td>';

			echo '<td class="rk"><span class="medal' . ($place <= 3 ? ' m' . $place : '') . '">' . ($place) . '</span></td>';

			$tournament_reg_pic->
				set($user_id, $user_name, 0, $tournament_reg_icon, 't' . $this->id)->
				set($user_id, $user_name, 0, $club_reg_icon, 'c' . $this->club_id)->
				set($user_id, $user_name, 0, $user_icon);
			echo '<td><a class="who" href="tournament_player.php?user_id=' . $user_id . '&id=' . $this->id . '&bck=1">' . card_avatar_of($tournament_reg_pic, $user_id, $user_name, '') .
				'<span class="who-txt"><span class="who-name">' . $user_name . '</span></span></a></td>';
			if ($this->team_size > 1)
			{
				echo '<td>' . (is_null($team_name) ? '' : htmlspecialchars($team_name)) . '</td>';
			}
			echo '<td class="p2">' . card_club($club_pic, $club_id > 0 ? $club_id : NULL, $club_name, $club_icon) . '</td>';
			echo '<td class="num strong">' . format_score($sum) . '</td>';
			echo '<td class="num p3">' . format_score($main_points) . '</td>';
			echo '<td class="num p4 dim">' . (is_null($bonus_points) ? '' : format_score($bonus_points)) . '</td>';
			echo '<td class="num p4 dim">' . (is_null($shot_points) ? '' : format_score($shot_points)) . '</td>';
			echo '<td class="num p3">' . (is_null($games_count) ? '' : $games_count) . '</td>';
			echo '</tr>';
		}
		echo '</tbody></table></div>';
	}

	// Nothing asks whether the table may be edited by hand any more: a tournament is on this tab
	// only because that is how it was said to be entered, and the manual-scoring flag is already on.
	private function standingsScripts()
	{
?>
		function setScore(userId)
		{
			var url = "form/tournament_score_set.php?tournament_id=" + <?php echo $this->id; ?>;
			if (userId)
			{
				url += "&user_id=" + userId;
			}
			dlg.form(url, refr, 400, refr);
		}

		// Whether the scores have a team at all depends on it, so the page is drawn again.
		function teamSizeChanged()
		{
			json.post("api/ops/tournament.php",
			{
				op: "change",
				tournament_id: <?php echo $this->id; ?>,
				team_size: Math.max(1, parseInt($('#prep-team-size').val()) || 1)
			}, refr);
		}

		function removeScore(userId)
		{
			dlg.yesNo('<?php echo get_label('Are you sure you want to remove the score?'); ?>', null, null, function()
			{
				json.post("api/ops/tournament.php",
				{
					op: "remove_score",
					tournament_id: <?php echo $this->id; ?>,
					user_id: userId
				}, refr);
			});
		}
<?php
	}

	//---------------------------------------------------------------------------------------------
	// Mafia World Tour - what the page "MWT integration" used to be, its three views now three tabs.
	//---------------------------------------------------------------------------------------------

	// Whether the tournament knows its number on the MWT site. Without it there is nothing to
	// import and nobody to map.
	private function hasMwt()
	{
		return !is_null($this->mwt_id) && $this->mwt_id > 0;
	}

	// The accounts here that the players of the MWT tournament are mapped onto.
	private function mwtUsers()
	{
		global $_lang;

		$players_list = '';
		$delim = '';
		if (!is_null($this->src_mwt_players))
		{
			foreach ($this->src_mwt_players as $player)
			{
				if ($player->id > 0)
				{
					$players_list .= $delim . $player->id;
					$delim = ',';
				}
			}
		}

		$users = array();
		if (!empty($players_list))
		{
			$query = new DbQuery(
				'SELECT u.id, nu.name, u.icon, ni.name'.
				' FROM users u'.
				' JOIN names nu ON nu.id = u.name_id AND (nu.langs & '.$_lang.') <> 0'.
				' JOIN cities i ON i.id = u.city_id'.
				' JOIN names ni ON ni.id = i.name_id AND (ni.langs & '.$_lang.') <> 0'.
				' WHERE u.id IN ('.$players_list.')');
			while ($row = $query->next())
			{
				$users[$row[0]] = $row;
			}
		}
		return $users;
	}

	// Whether a seating was imported only half way: a table or a game of it came back empty.
	private function hasUnfinishedMwtImport()
	{
		$query = new DbQuery('SELECT id, misc, languages FROM events WHERE tournament_id = ?', $this->id);
		while ($row = $query->next())
		{
			list($event_id, $event_misc, $event_langs) = $row;
			if (is_null($event_misc))
			{
				continue;
			}

			$event_misc = json_decode($event_misc);
			if (!isset($event_misc->mwt_schema) || !isset($event_misc->seating))
			{
				continue;
			}

			foreach ($event_misc->seating->rounds as $table)
			{
				if (is_null($table))
				{
					return true;
				}
				foreach ($table as $game)
				{
					if (is_null($game))
					{
						return true;
					}
				}
			}
		}
		return false;
	}

	// The number of the tournament on the MWT site. Next saves it before it moves on - see
	// nextStep() of the preparation page.
	private function showMwtIdTab()
	{
		$this->navBar();
		echo '<p><label for="mwt_id">' . get_label('Please ented [0] ID of this tournament', 'MWT') . ':</label> <input id="mwt_id"';
		if ($this->hasMwt())
		{
			echo ' value="' . $this->mwt_id . '"';
		}
		echo '></p>';
	}

	private function showMwtSeatingTab()
	{
		$this->navBar();

		echo '<p><button onclick="mwt(importSchema)"' . ($this->hasMwt() ? '' : ' disabled') . '>' . get_label('Import seating') . '</button>';
		if ($this->hasUnfinishedMwtImport())
		{
			echo ' <button onclick="mwt(importSeating)">' . get_label('Continue importing') . '</button>';
		}
		echo '</p>';
		echo '<div id="progress"></div>';

		// Which round to look at. The rounds whose schema has not come over yet cannot be opened.
		echo '<div class="tab">';
		$query = new DbQuery('SELECT id, round, misc FROM events WHERE tournament_id = ? ORDER BY round', $this->id);
		$tmp_rounds = array();
		$rounds = array();
		while ($row = $query->next())
		{
			if ($row[1] == 0)
			{
				$rounds[] = $row;
			}
			else
			{
				$tmp_rounds[] = $row;
			}
		}
		for ($i = count($tmp_rounds) - 1; $i >= 0; --$i)
		{
			$rounds[] = $tmp_rounds[$i];
		}

		foreach ($rounds as $row)
		{
			list($event_id, $round_num, $misc) = $row;
			if ($this->src_round_id <= 0)
			{
				$this->src_round_id = $event_id;
			}

			$disabled = ' disabled';
			if (!is_null($misc))
			{
				$misc = json_decode($misc);
				if (isset($misc->mwt_schema))
				{
					$disabled = '';
				}
			}

			$active = '';
			if ($event_id == $this->src_round_id)
			{
				$this->src_misc = $misc;
				$this->src_round_num = $round_num;
				$active = ' class="active"';
			}

			echo '<button' . $active . ' onclick="goTo({round_id:' . $event_id . ',tab:' . $this->tab . ',page:undefined})"' . $disabled . '>';
			echo get_round_name($round_num);
			echo '</button>';
		}
		echo '</div>';

		if (is_null($this->src_misc) || !isset($this->src_misc->seating))
		{
			return;
		}

		$users = $this->mwtUsers();
		$user_pic = new Picture(USER_PICTURE);
		for ($i = 0; $i < count($this->src_misc->seating->rounds); ++$i)
		{
			$table = $this->src_misc->seating->rounds[$i];
			echo '<p><center><h2>' . get_label('Table [0]', $i + 1) . '</h2></center></p>';
			// The seating grid of tournament_seating.php: every seat a framed cell, a round picture in it.
			echo '<table class="bordered light seat-grid" width="100%">';
			echo '<tr class="dark"><td width="8%"></td>';
			for ($k = 0; $k < 10; ++$k)
			{
				echo '<td width="9.2%" align="center"><b>'.($k+1).'</b></td>';
			}
			echo '</tr>';
			for ($j = 0; $j < count($table); ++$j)
			{
				$game = $table[$j];
				if (count($game) < 10)
				{
					continue;
				}
				echo '<tr><td align="center" class="darker"><b>' . get_label('Round [0]', $j+1) . '</b></td>';
				for ($k = 0; $k < count($game) && $k < 10; ++$k)
				{
					if ($game[$k] > 0)
					{
						list($user_id, $user_name, $user_icon, $user_city) = $users[$game[$k]];
						echo '<td align="center">' . card_avatar($user_pic, $user_id, $user_name, $user_icon, 'lg') . '<br>' . $user_name . '</td>';
					}
					else
					{
						// Somebody the import has not been able to find an account for: their
						// name on the MWT site is all there is of them.
						$name = '';
						foreach ($this->src_mwt_players as $p)
						{
							if ($p->id == $game[$k])
							{
								$name = $p->name;
								break;
							}
						}
						echo '<td class="dark" align="center">' . $name . '</td>';
					}
				}
				echo '</tr>';
			}
			echo '</table>';
		}
	}

	private function showMwtMappingTab()
	{
		global $_mwt_site;

		$this->navBar();

		if (is_null($this->src_mwt_players))
		{
			echo '<p>' . get_label('Nobody has come over from [0] yet. Import the seating first.', 'MWT') . '</p>';
			return;
		}

		$users = $this->mwtUsers();
		$user_pic = new Picture(USER_PICTURE);

		usort($this->src_mwt_players, 'compare_mwt_players');
		// The table of the v3 design (see ratings.php): the player of MWT, the button that maps them,
		// the user of this site they are mapped to.
		echo '<div class="sheet"><table class="tbl"><tbody>';
		foreach ($this->src_mwt_players as $player)
		{
			echo '<tr><td class="tb-btns"><button class="icon" onclick="createUser(\'' . $player->name . '\', ' . $player->id . ')" title="' . get_label('Create new user') . '">' . PageBase::icon('plus') . '</button></td><td>';
			if (is_null($player->mwt_id))
			{
				echo $player->name;
			}
			else
			{
				echo '<a href="'.$_mwt_site.'/user/'.$player->mwt_id.'/show" target="_blank">'.$player->name.'</a>';
			}
			echo '</td>';

			echo '<td class="tb-btns"><button class="big_icon" onclick="mapMwtPlayer('.$player->id.')">' . PageBase::icon('chev-r') . '</button></td>';
			if ($player->id > 0)
			{
				list($user_id, $user_name, $user_icon, $user_city) = $users[$player->id];
				echo '<td><a class="who" href="user_info.php?id='.$player->id.'&bck=1">' . card_avatar($user_pic, $user_id, $user_name, $user_icon, '') .
					'<span class="who-txt"><span class="who-name">' . $user_name . '</span><span class="who-sub">' . $user_city . '</span></span></a></td>';
			}
			else
			{
				echo '<td></td>';
			}
			echo '</tr>';
		}
		echo '</tbody></table></div>';
	}

	// Signing in to the MWT site, which every one of its three tabs may need, and then whatever
	// the tab being shown does.
	private function mwtScripts()
	{
		global $_profile;
?>
		function mwtLogin(action)
		{
			var email = '<?php echo isset($_profile->user_email) ? $_profile->user_email : ''; ?>';
			var html = '<p><?php echo get_label('Please login to the MWT site'); ?></p>' +
				'<table class="dialog_form" width="100%">' +
				'<tr><td width="140"><label for="lf-name"><?php echo get_label('Email'); ?>:</label></td><td><input id="lf-name" value="' + email + '"></td></tr>' +
				'<tr><td><label for="lf-pwd"><?php echo get_label('Password'); ?>:</label></td><td><input type="password" id="lf-pwd"></td></tr>' +
				'</table>';

			var d = dlg.okCancel(html, "<?php echo get_label('Login'); ?>", null, function()
			{
				var params =
				{
					op: 'sign_on',
					email: $('#lf-name').val(),
					password: $('#lf-pwd').val()
				};

				json.post("api/ops/mwt.php", params, function(data)
				{
					token = true;
					action();
				});
			});
		}

		var token = <?php echo empty($this->src_token) ? 'false' : 'true'; ?>;
		function mwt(action)
		{
			if (token)
			{
				action();
			}
			else
			{
				mwtLogin(action);
			}
		}
<?php
		switch ($this->kind())
		{
			case PREP_TAB_MWT_ID:
?>
		// The number is saved before the step moves on - see nextStep().
		function saveMwtId(onSuccess)
		{
			json.post("api/ops/tournament.php",
			{
				op: "change",
				tournament_id: <?php echo $this->id; ?>,
				mwt_id: $("#mwt_id").val(),
			}, onSuccess);
		}
<?php
				break;

			case PREP_TAB_MWT_SEATING:
?>
		function importSchema()
		{
			var params =
			{
				op: 'import_schema',
				tournament_id: <?php echo $this->id; ?>
			};

			json.post("api/ops/mwt.php", params, function(data)
			{
				if (data.login_needed)
				{
					mwtLogin(importSchema);
				}
				else
				{
					importSeating();
				}
			});
		}

		function importSeating()
		{
			var params =
			{
				op: 'import_seating',
				tournament_id: <?php echo $this->id; ?>
			};

			json.post("api/ops/mwt.php", params, function(data)
			{
				if (data.login_needed)
					mwtLogin(importSeating);
				else if (data.progress < data.total)
				{
					var phtml = data.progress + ' / ' + data.total;
					if (data.total > 0)
					{
						var redWidth = Math.round(data.progress * <?php echo CONTENT_WIDTH; ?> / data.total);
						phtml += '<br><img src="images/red_dot.png" width="' + redWidth + '" height="20">' +
							'<img src="images/black_dot.png" width="' + (<?php echo CONTENT_WIDTH; ?>-redWidth) + '" height="20">';
					}
					$('#progress').html(phtml);
					importSeating();
				}
				else
					refr();
			});
		}
<?php
				break;

			case PREP_TAB_MWT_MAPPING:
?>
		function createUser(name, mwtId)
		{
			dlg.form("form/create_user.php?name=" + encodeURIComponent(name) + "&tournament_id=<?php echo $this->id; ?>",
				function(data)
				{
					json.post("api/ops/mwt.php",
					{
						op: "map_player"
						, user_id: data.id
						, player_id: mwtId
						, tournament_id: <?php echo $this->id; ?>
						, mwt_name: name
					}, refr);

				}, 480);
		}

		function mapMwtPlayer(playerId)
		{
			dlg.form("form/map_player_mwt.php?player_id=" + playerId + "&tournament_id=<?php echo $this->id; ?>", refr, 480);
		}
<?php
				break;
		}
	}

	//---------------------------------------------------------------------------------------------
	// iMafia and Emotion.games - what the two "integration" pages used to be. The two are the same
	// screen: the number of the tournament on that site, the button that fetches its games, and the
	// players of it beside the accounts here they belong to.
	//---------------------------------------------------------------------------------------------

	// Which of the two this tournament is imported from, as the parts of it that differ: the name
	// of the site, the id of the tournament there, the op file, the names of the fields of a player
	// and where a player of that site is shown.
	private function importSite()
	{
		$s = new stdClass();
		if ($this->source == TOURNAMENT_SOURCE_EMO)
		{
			$s->name = 'Emotion.games';
			$s->id = $this->emo_id;
			$s->param = 'emo_id';
			$s->ops = 'api/ops/emo.php';
			$s->form = 'form/map_player_emo.php';
			$s->name_field = 'emo_name';
			$s->id_field = 'emo_id';
			$s->player_url = 'https://tournament.emotion.games/players/';
		}
		else
		{
			$s->name = 'iMafia';
			$s->id = $this->imafia_id;
			$s->param = 'imafia_id';
			$s->ops = 'api/ops/imafia.php';
			$s->form = 'form/map_player_imafia.php';
			$s->name_field = 'imafia_name';
			$s->id_field = 'imafia_id';
			$s->player_url = 'https://imafia.org/u/';
		}
		return $s;
	}

	// The picture of each account the players are mapped onto, by account id. The list of players an
	// import leaves behind is older than the pictures are and says nothing about them, so they are
	// read where they are kept.
	private function importIcons()
	{
		$ids = array();
		foreach ($this->src_players as $player)
		{
			if (isset($player->id) && $player->id > 0)
			{
				$ids[] = (int)$player->id;
			}
		}
		$icons = array();
		if (!empty($ids))
		{
			$query = new DbQuery('SELECT id, icon FROM users WHERE id IN (' . implode(',', $ids) . ')');
			while ($row = $query->next())
			{
				$icons[$row[0]] = $row[1];
			}
		}
		return $icons;
	}

	private function showImportTab()
	{
		$site = $this->importSite();

		$this->navBar();

		echo '<p><label for="import-id">' . get_label('Please ented [0] ID of this tournament', $site->name) . ':</label> <input id="import-id"';
		if (!is_null($site->id) && $site->id > 0)
		{
			echo ' value="' . $site->id . '"';
		}
		echo '></p>';

		echo '<p><button onclick="importGames()">' . get_label('Import games') . '</button>';
		if ($this->src_games_count > 0)
		{
			echo '&emsp;&emsp;&emsp;&emsp;<label><input id="overwrite" type="checkbox"> ' . get_label('overwrite existing games') . '</label>';
		}
		echo '</p>';

		if ($this->src_games_count > 0)
		{
			echo '<h2>' . get_label('Successfuly imported [0] games', $this->src_games_count) . '</h2>';
		}

		if (is_null($this->src_players))
		{
			return;
		}

		$name_field = $site->name_field;
		$id_field = $site->id_field;
		$user_pic = new Picture(USER_PICTURE);
		$icons = $this->importIcons();
		echo '<p><h3>' . get_label('Players') . '</h3>';
		// The table of the v3 design (see ratings.php): the player of that site, the button that
		// maps them, the user of this site they are mapped to.
		echo '<div class="sheet"><table class="tbl"><tbody>';
		foreach ($this->src_players as $player)
		{
			// The referees the import works out for itself are left alone - the system always
			// uses what it found.
			if (isset($player->candidate_id))
			{
				continue;
			}

			$foreign_id = isset($player->$id_field) ? $player->$id_field : NULL;
			$foreign_name = isset($player->$name_field) ? $player->$name_field : (isset($player->name) ? $player->name : '');
			echo '<tr><td class="tb-btns"><button class="icon" onclick="createUser(\'' . $foreign_name . '\', ' . (int)$foreign_id . ')" title="' . get_label('Create new user') . '">' . PageBase::icon('plus') . '</button></td><td>';
			if (!is_null($foreign_id) && $foreign_id > 0)
			{
				echo '<a href="' . $site->player_url . $foreign_id . '" target="_blank">' . $foreign_name . '</a>';
			}
			else
			{
				echo $foreign_name;
			}
			echo '</td>';

			echo '<td class="tb-btns"><button class="big_icon" onclick="mapPlayer(' . (int)$foreign_id . ')">' . PageBase::icon('chev-r') . '</button></td>';
			if (isset($player->id))
			{
				$icon = isset($icons[$player->id]) ? $icons[$player->id] : NULL;
				echo '<td><a class="who" href="user_info.php?id='.$player->id.'&bck=1">' . card_avatar($user_pic, $player->id, $player->name, $icon, '') .
					'<span class="who-txt"><span class="who-name">' . $player->name . '</span></span></a></td>';
			}
			else
			{
				echo '<td></td>';
			}
			echo '</tr>';
		}
		echo '</tbody></table></div></p>';
	}

	private function importScripts()
	{
		$site = $this->importSite();
?>
		function createUser(name, foreignId)
		{
			dlg.form("form/create_user.php?name=" + encodeURIComponent(name) + "&tournament_id=<?php echo $this->id; ?>",
				function(data)
				{
					var params = { op: "map_player", user_id: data.id, tournament_id: <?php echo $this->id; ?> };
					params["<?php echo $site->param; ?>"] = foreignId;
					json.post("<?php echo $site->ops; ?>", params, refr);
				}, 480);
		}

		function mapPlayer(foreignId)
		{
			dlg.form("<?php echo $site->form; ?>?<?php echo $site->param; ?>=" + foreignId + "&tournament_id=<?php echo $this->id; ?>", refr, 480);
		}

		function _doImport(overwrite)
		{
			var params =
			{
				op: "import_games",
				tournament_id: <?php echo $this->id; ?>,
				overwrite: overwrite
			};
			params["<?php echo $site->param; ?>"] = $("#import-id").val();
			json.post("<?php echo $site->ops; ?>", params, refr);
		}

		function importGames()
		{
<?php
		if ($this->src_games_count > 0)
		{
?>
			var overwrite = ($('#overwrite').length > 0 && $('#overwrite').is(':checked')) ? 1 : 0;
			if (overwrite)
			{
				dlg.yesNo("<?php echo get_label('The tournament already contains games. They all will be deleted and replaced with the imported ones.<p>Are you sure you want to continue?</p>'); ?>", null, null, function() { _doImport(overwrite); });
			}
			else
			{
				_doImport(false);
			}
<?php
		}
		else
		{
?>
			_doImport(false);
<?php
		}
?>
		}
<?php
	}
}

?>
