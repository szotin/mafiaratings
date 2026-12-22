<?php

require_once 'include/general_page_base.php';
require_once 'include/game.php';
require_once 'include/event.php';
require_once 'include/seating.php';

// The editor of a game that is written down: who sat where, the roles, the bonuses, what was entered into the
// game and, round by round, what happened in it. It is drawn by js/src/game-editor.js, which knows nothing of
// the rules of the game: after every change it asks the check op of api/ops/game.php what is wrong with the game
// now and what follows from it (Game::editor_info()), and the game is saved by the change op only when nothing
// is wrong. The json of the game can still be edited (form/game_raw_edit.php), as the last resort.
class Page extends GeneralPageBase
{
	private $id;
	private $game;
	private $event_id;
	private $regs;
	private $events;
	private $can_cancel;

	protected function prepare()
	{
		global $_lang;

		parent::prepare();
		check_permissions(PERMISSION_USER);

		if (!isset($_REQUEST['id']))
		{
			throw new FatalExc(get_label('Unknown [0]', get_label('game')));
		}
		$this->id = (int)$_REQUEST['id'];

		list ($json, $feature_flags, $club_id, $user_id, $this->event_id, $tournament_id, $start_time, $end_time, $table_num, $game_num) = Db::record(get_label('game'),
			'SELECT json, feature_flags, club_id, user_id, event_id, tournament_id, start_time, end_time, table_num, game_num FROM games WHERE id = ?', $this->id);
		check_permissions(PERMISSION_OWNER | PERMISSION_CLUB_REFEREE | PERMISSION_EVENT_REFEREE | PERMISSION_TOURNAMENT_REFEREE, $user_id, $club_id, $this->event_id, $tournament_id);
		// Canceling a game is accepting an objection to it, and the same ones can do it - see change_op() in api/ops/game.php.
		$this->can_cancel = is_permitted(PERMISSION_OWNER | PERMISSION_CLUB_MANAGER | PERMISSION_EVENT_MANAGER | PERMISSION_TOURNAMENT_MANAGER, $user_id, $club_id, $this->event_id, $tournament_id);

		$this->game = new Game($json, (int)$feature_flags);
		$data = $this->game->data;
		$data->id = $this->id;
		// What was entered into the game is said by its letters - see Game::feature_flags_help(). The editor
		// shows only what they say, and changes them.
		$data->features = Game::feature_flags_to_leters($this->game->flags);
		// The game day is the one the game is in on the site; the json of an old game may not say it.
		$data->eventId = (int)$this->event_id;
		// So are the table and the number of the game: they are the ones on the site.
		$this->set_num($data, 'tableNum', $table_num);
		$this->set_num($data, 'gameNum', $game_num);
		$this->events = $this->movable_to((int)$club_id, (int)$tournament_id, (int)$start_time, (int)$end_time);

		// Whom the seats can be given to without searching: who is registered for the game day, and who played
		// the game - they may have played it without being registered (see the test game in api/ops/game.php).
		$this->regs = get_event_reg_array($this->event_id);
		$known = array();
		foreach ($this->regs as $reg)
		{
			$known[$reg->id] = true;
		}
		$seated = $data->players;
		if (isset($data->moderator))
		{
			$seated[] = $data->moderator;
		}
		foreach ($seated as $p)
		{
			if (!isset($p->id) || $p->id <= 0 || isset($known[$p->id]))
			{
				continue;
			}
			$name = isset($p->name) ? $p->name : '';
			if ($name == '')
			{
				$row = Db::record(get_label('user'), 'SELECT nu.name FROM users u JOIN names nu ON nu.id = u.name_id AND (nu.langs & ' . $_lang . ') <> 0 WHERE u.id = ?', $p->id);
				$name = $row ? $row[0] : '';
			}
			$reg = new stdClass();
			$reg->id = (int)$p->id;
			$reg->name = $name;
			$this->regs[] = $reg;
			$known[$p->id] = true;
		}

		// The moderator is written down by id only in the games of the old client.
		if (isset($data->moderator->id) && $data->moderator->id > 0 && !isset($data->moderator->name))
		{
			foreach ($this->regs as $reg)
			{
				if ($reg->id == $data->moderator->id)
				{
					$data->moderator->name = $reg->name;
				}
			}
		}
	}

	// The game days the game can be moved to - from a round of a tournament to another, as a rule: the ones it
	// was played in the time of (as far around them as Game::setup_event() looks for the game day of a game),
	// not canceled, where the one who edits referees. The one it is in now is there whatever it is. The same
	// tournament comes first, then the same club. The change op asks the same of the game day it is moved to.
	private function movable_to($club_id, $tournament_id, $start_time, $end_time)
	{
		global $_lang;

		$query = new DbQuery(
			'SELECT e.id, ne.name, e.start_time, e.club_id, nc.name, e.tournament_id, nt.name, ct.timezone, e.misc' .
			' FROM events e' .
			' JOIN names ne ON ne.id = e.name_id AND (ne.langs & ' . $_lang . ') <> 0' .
			' JOIN clubs c ON c.id = e.club_id' .
			' JOIN names nc ON nc.id = c.name_id AND (nc.langs & ' . $_lang . ') <> 0' .
			' JOIN addresses a ON a.id = e.address_id' .
			' JOIN cities ct ON ct.id = a.city_id' .
			' LEFT OUTER JOIN tournaments t ON t.id = e.tournament_id' .
			' LEFT OUTER JOIN names nt ON nt.id = t.name_id AND (nt.langs & ' . $_lang . ') <> 0' .
			' WHERE e.id = ? OR ((e.flags & ' . EVENT_FLAG_CANCELED . ') = 0' .
			' AND e.start_time - ' . GAME_TO_EVENT_MAX_DISTANCE . ' <= ? AND e.start_time + e.duration + ' . GAME_TO_EVENT_MAX_DISTANCE . ' >= ?)' .
			' ORDER BY e.start_time, e.id',
			$this->event_id, $end_time, $start_time);
		$events = array();
		$seatings = array();
		while ($row = $query->next())
		{
			list ($id, $name, $start, $e_club_id, $club_name, $e_tournament_id, $tournament_name, $timezone, $misc) = $row;
			$e_tournament_id = is_null($e_tournament_id) ? 0 : (int)$e_tournament_id;
			if ($id != $this->event_id && !is_permitted(PERMISSION_CLUB_REFEREE | PERMISSION_EVENT_REFEREE | PERMISSION_TOURNAMENT_REFEREE, $e_club_id, $id, $e_tournament_id))
			{
				continue;
			}
			$event = new stdClass();
			$event->id = (int)$id;
			$event->name = $name;
			$event->clubId = (int)$e_club_id;
			$event->clubName = $club_name;
			$event->tournamentId = $e_tournament_id;
			$event->tournamentName = is_null($tournament_name) ? '' : $tournament_name;
			$event->date = format_date($start, $timezone, true);
			$event->rank = ($tournament_id > 0 && $e_tournament_id == $tournament_id) ? 0 : ($e_club_id == $club_id ? 1 : 2);
			$event->order = count($events);
			$event->used = array();
			// Whether it has a seating, and where the seating puts the players of the game - see below.
			$seating = event_seating_by_users($misc);
			$event->seated = !is_null($seating);
			$event->place = NULL;
			if ($event->seated)
			{
				$seatings[$event->id] = $seating;
			}
			$events[] = $event;
		}

		// The tables and the numbers of the other games of these game days: the game moved there takes the next
		// number at its table, and the editor does not let it take one that is there already.
		if (count($events) > 0)
		{
			$by_id = array();
			foreach ($events as $event)
			{
				$by_id[$event->id] = $event;
			}
			$query = new DbQuery(
				'SELECT event_id, table_num, game_num FROM games' .
				' WHERE event_id IN (' . implode(',', array_keys($by_id)) . ') AND id <> ? AND game_num IS NOT NULL AND game_num <> ' . GAME_NUM_TEST,
				$this->id);
			while ($row = $query->next())
			{
				list ($e_id, $table_num, $game_num) = $row;
				$by_id[$e_id]->used[] = array(is_null($table_num) ? NULL : (int)$table_num, (int)$game_num);
			}
		}

		// The game moved to a game day with a seating takes the table and the number the seating gives its players.
		// Only where the games there are numbered by it: some were played in another order, or came from another
		// site that seated the players its own way, and the seating says nothing of their numbers there.
		if (count($seatings) > 0)
		{
			$seats = array();
			foreach ($this->game->data->players as $player)
			{
				$seats[] = isset($player->id) ? (int)$player->id : 0;
			}
			$games = array();
			$query = new DbQuery(
				'SELECT g.id, g.event_id, g.table_num, g.game_num, p.number, p.user_id FROM games g JOIN players p ON p.game_id = g.id' .
				' WHERE g.event_id IN (' . implode(',', array_keys($seatings)) . ') AND g.id <> ? AND g.table_num IS NOT NULL AND g.game_num IS NOT NULL AND g.game_num <> ' . GAME_NUM_TEST,
				$this->id);
			while ($row = $query->next())
			{
				list ($g_id, $e_id, $table_num, $game_num, $number, $user_id) = $row;
				if (!isset($games[$e_id][$g_id]))
				{
					$games[$e_id][$g_id] = array((int)$table_num, (int)$game_num, array_fill(0, 10, 0));
				}
				if ($number >= 1 && $number <= 10)
				{
					$games[$e_id][$g_id][2][$number - 1] = (int)$user_id;
				}
			}
			foreach ($seatings as $e_id => $seating)
			{
				if (seating_numbers_games($seating, isset($games[$e_id]) ? $games[$e_id] : array()))
				{
					$by_id[$e_id]->place = seating_place($seating, $seats);
				}
			}
		}

		usort($events, function($a, $b)
		{
			return $a->rank != $b->rank ? $a->rank - $b->rank : $a->order - $b->order;
		});
		return $events;
	}

	private function set_num($data, $name, $value)
	{
		if (is_null($value))
		{
			unset($data->$name);
		}
		else
		{
			$data->$name = (int)$value;
		}
	}

	protected function add_headers()
	{
		parent::add_headers();
		echo '<script src="' . versioned_asset('js/game-editor.js') . '"></script>';
	}

	protected function title_actions()
	{
		return '<a class="btn ghost" href="view_game.php?id=' . $this->id . '">' . get_label('View the game') . '</a>';
	}

	protected function show_body()
	{
		echo '<div id="ge-issues" class="ge-issues"></div>';

		echo '<section class="ge-section"><h3>' . get_label('What was entered into the game') . '</h3>';
		echo '<p class="ge-hint">' . get_label('The editor shows only what was entered into the game. Mark what else was, and it can be entered; unmark what was not, and it is taken away.') . '</p>';
		echo '<div id="ge-features" class="ge-feats"></div></section>';

		echo '<section class="ge-section"><h3>' . get_label('Game') . '</h3><div id="ge-game"></div></section>';

		echo '<section class="ge-section"><h3>' . get_label('Players') . '</h3>';
		echo '<p class="ge-hint">' . get_label('A role is changed by exchanging it with another player, and the shots go with it. If the game makes no sense with the new roles, it says why and can not be saved.') . '</p>';
		echo '<div class="sheet"><div id="ge-players"></div></div></section>';

		// Round by round: the nights (the arrangement, the shots, the checks) and the days (the nominations, the
		// votes). Who speaks first, who is nominated in what order, who wins a count and whom the shots kill is said
		// by the site after every change.
		echo '<section class="ge-section" id="ge-rounds-section"><h3>' . get_label('Rounds') . '</h3>';
		echo '<div id="ge-rounds"></div></section>';

		// Who left the table, when and how; the warnings and the technical fouls; what the players left on record.
		echo '<section class="ge-section" id="ge-deaths-section"><h3>' . get_label('Deaths and fouls') . '</h3>';
		echo '<div id="ge-deaths"></div></section>';

		echo '<div class="ge-actions">';
		echo '<button type="button" class="btn" id="ge-save" onclick="gameEditor.save()" disabled>' . get_label('Save') . '</button>';
		echo '<a class="btn ghost" href="view_game.php?id=' . $this->id . '">' . get_label('Cancel') . '</a>';
		echo '<span class="ge-status" id="ge-status"></span>';
		echo '</div>';

		echo '<p class="ge-json">' . get_label('When the editor can not do what is needed, the game can be edited as json. It is the last resort: the game saved there is the one saved last, not the one on this page.') . ' ';
		echo '<a href="#" onclick="gameEditor.editJson(); return false;">' . get_label('Edit game json') . '</a></p>';
	}

	protected function js()
	{
		parent::js();
		$strings = array(
			'civ' => get_label('civilian'),
			'sheriff' => get_label('sheriff'),
			'maf' => get_label('mafia'),
			'don' => get_label('don'),
			'num' => '#',
			'player' => get_label('Player'),
			'role' => get_label('Role'),
			'bonus' => get_label('Bonus points'),
			'comment' => get_label('Comment'),
			'legacy' => get_label('Best move'),
			'exchange' => get_label('Exchange with'),
			'bestPlayer' => get_label('Best player'),
			'bestMove' => get_label('Best move'),
			'worstMove' => get_label('Worst move'),
			'noTitle' => get_label('no title'),
			'unknownPlayer' => get_label('unknown player'),
			'selectPlayer' => get_label('Select player'),
			'winner' => get_label('Winner'),
			'townWon' => get_label('Town won'),
			'mafiaWon' => get_label('Mafia won'),
			'tie' => get_label('Tie'),
			'moderator' => get_label('Referee'),
			'event' => get_label('Game day'),
			'eventMoved' => get_label('The game is moved from [0]. The game day and the tournament it is moved from are worked out again.'),
			'closeUp' => get_label('The games after it at its table there move a number down.'),
			'keepNums' => get_label('The games there keep their numbers: they are the games of its seating.'),
			'bySeating' => get_label('The table and the number are the ones the seating of this game day gives these players.'),
			'tableNum' => get_label('Table'),
			'gameNum' => get_label('Game'),
			'numTaken' => get_label('Game [0] at table [1] is in this game day already.'),
			'numTakenNoTable' => get_label('Game [0] is in this game day already.'),
			'rating' => get_label('The game counts in its game day and tournament'),
			'gameCanceled' => get_label('The game is canceled'),
			'gameCanceledHint' => get_label('As if it was not played: it is in no stats and no ratings, and does not count in its game day and tournament.'),
			'gameComment' => get_label('Comment on the game'),
			'byWhoIsLeft' => get_label('By who is left at the table: [0].'),
			'notOver' => get_label('By who is left at the table the game was not over.'),
			'checking' => get_label('Checking...'),
			'noIssues' => get_label('No issues: the game can be saved.'),
			'issues' => get_label('The game can not be saved, because it contains the next issues:'),
			'saved' => get_label('Game saved'),
			'ratingsRebuilt' => get_label('Ratings will be rebuilt as a result of this change.'),
			'andMore' => get_label('(and [0] more)'),
			'bonusNoComment' => get_label('Player [0] has bonus points or a title, but no comment on why.'),
			'removeFeature' => get_label('This takes away from the game: [0]. Are you sure?'),
			'unsaved' => get_label('The changes are not saved. Leave the page?'),
			'jsonWarning' => get_label('The json editor edits the game as it was saved last. The changes on this page will be lost. Go on?'),

			// rounds
			'night' => get_label('Night [0]'),
			'day' => get_label('Day [0]'),
			'arrangement' => get_label('Mafia arranging'),
			'shooting' => get_label('Shooting'),
			'miss' => get_label('miss'),
			'nightKill' => get_label('Killed in the night: [0].'),
			'nobodyKilled' => get_label('Nobody was killed in the night.'),
			'donCheck' => get_label('Don\'s check'),
			'sheriffCheck' => get_label('Sheriff\'s check'),
			'firstSpeaker' => get_label('Speaks first: [0].'),
			'nominating' => get_label('Nominating'),
			'nominees' => get_label('Nominated: [0].'),
			'nobodyNominated' => get_label('Nobody was nominated.'),
			'voting' => get_label('Voting'),
			'count' => get_label('Count [0]'),
			'killAll' => get_label('Kill all'),
			'votedOut' => get_label('Voted out: [0].'),
			'nobodyVotedOut' => get_label('Nobody was voted out.'),
			'canceled' => get_label('The voting was canceled.'),
			'addRound' => get_label('Add a round'),
			'roundUnknown' => get_label('This round can not be worked out: [0]'),

			// deaths and fouls
			'died' => get_label('Left the table'),
			'round' => get_label('Round'),
			'deathType' => get_label('Death type'),
			'deathTime' => get_label('When~death'),
			'alive' => get_label('in the game'),
			'deathTypes' => array(
				'day' => get_label('voted out'),
				'night' => get_label('shot~killed'),
				'warnings' => get_label('4 warnings'),
				'techFouls' => get_label('2 technical fouls'),
				'kickOut' => get_label('kicked out'),
				'teamKickOut' => get_label('kicked out, the team lost'),
				'giveUp' => get_label('gave up')),
			'deathsByVotes' => get_label('Deaths by the votes and the shots'),
			'deathsByVotesHint' => get_label('Sets who was voted out and who was shot as the site works it out from the votes and the shots.'),
			'warnings' => get_label('Warnings'),
			'techFouls' => get_label('Technical fouls'),
			'onRecord' => get_label('On record'),
			'onRecordHint' => get_label('The players named in the speech: a number for town, a number with a minus for mafia, for example "3 -7".'),
			'add' => get_label('Add'),
			'remove' => get_label('Remove'),
			'speaker' => get_label('speaker'),
			'nominee' => get_label('nominee'),
			'votingRound' => get_label('count'),
			'phases' => array(
				'start' => get_label('start of the game'),
				'arrangement' => get_label('arrangement~phase'),
				'relaxed sitting' => get_label('relaxed sitting'),
				'day start' => get_label('start of the day'),
				'night kill speaking' => get_label('last speech of the shot'),
				'speaking' => get_label('speech~phase'),
				'voting start' => get_label('start of the voting'),
				'voting' => get_label('voting~phase'),
				'voting kill all' => get_label('voting to kill all'),
				'day kill speaking' => get_label('last speech of the voted out'),
				'night start' => get_label('start of the night'),
				'shooting' => get_label('shooting~phase'),
				'don' => get_label('don\'s check~phase'),
				'sheriff' => get_label('sheriff\'s check~phase'),
				'night end' => get_label('end of the night'),
				'end' => get_label('end of the game')),
		);

		// What each letter of the features says - see Game::feature_flags_help() - in the order they are shown.
		$features = array(
			array('a', get_label('Mafia arranging'), get_label('who the mafia arranged to shoot')),
			array('d', get_label('Deaths'), get_label('who left the table')),
			array('u', get_label('Death rounds'), get_label('in which round each left')),
			array('t', get_label('Death types'), get_label('voted out, shot, kicked out...')),
			array('c', get_label('Death times'), get_label('when exactly a player was kicked out or gave up')),
			array('f', get_label('Only the first night'), get_label('of the deaths only who was shot the first night is known')),
			array('l', get_label('Best move'), get_label('the legacy of the first shot')),
			array('h', get_label('Shooting'), get_label('whom each of the mafia shot')),
			array('g', get_label('Don\'s checks'), ''),
			array('s', get_label('Sheriff\'s checks'), ''),
			array('n', get_label('Nominating'), get_label('who nominated whom')),
			array('v', get_label('Voting'), get_label('who voted for whom')),
			array('k', get_label('Voting for killing all'), get_label('who voted to kill all in a split')),
			array('o', get_label('On record'), get_label('whom the players put on record')),
			array('w', get_label('Warnings'), ''),
			array('x', get_label('Technical fouls'), ''),
			array('r', get_label('Warning times'), get_label('when each warning and technical foul was given')),
			array('e', get_label('Estimated time'), get_label('the start and the end of the game are not real')),
		);
?>
		var geData =
		{
			gameId: <?php echo $this->id; ?>,
			game: <?php echo json_encode($this->game->data); ?>,
			regs: <?php echo json_encode($this->regs); ?>,
			events: <?php echo json_encode($this->events); ?>,
			canCancel: <?php echo $this->can_cancel ? 'true' : 'false'; ?>,
			features: <?php echo json_encode($features); ?>,
			strings: <?php echo json_encode($strings); ?>
		};
<?php
	}

	protected function js_on_load()
	{
		parent::js_on_load();
		echo 'gameEditor.init(geData);';
	}
}

$page = new Page();
$page->run(get_label('Edit game [0]', isset($_REQUEST['id']) ? (int)$_REQUEST['id'] : ''));

?>
