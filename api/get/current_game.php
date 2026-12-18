<?php

require_once '../../include/api.php';
require_once '../../include/game.php';
require_once '../../include/game_log.php';
require_once '../../include/datetime.php';
require_once '../../include/rounds.php';
require_once '../../include/stream.php'; // STREAM_PLAYED_SINCE - how long ago is still tonight

define('CURRENT_VERSION', 0);

class ApiPage extends GetApiPageBase
{
	private function new_game()
	{
		global $_lang;
		
		$g = $this->game->data;
		$game = new stdClass();
		
		// A game played with the roles hidden sends none of them, nor the checks. Saying so out
		// loud as well lets an overlay leave out the places they would have gone, instead of
		// showing empty ones for the whole game.
		//
		// The answer belongs to the table rather than to the game: it is turned over from the
		// stream settings while the games are being played, and one table of a hall may be shown
		// with the roles while the next is not. Read off the table the game is at, not off the
		// table the request asked about - a request that named no table was answered with
		// whichever game was under way, and that game is the one being answered for.
		//
		// The round and the tournament are the default a table starts from and are written down
		// against every table the moment either is changed, so they are not consulted here - see
		// STREAM_FLAG_HIDE_ROLES and stream_set_table_roles().
		$show_roles = true;
		if (isset($g->tableNum))
		{
			$owner = stream_owner($this->tournament_id, $this->event_id);
			if (!is_null($owner))
			{
				$show_roles = !stream_table_hides_roles($owner, (int)$g->tableNum);
			}
		}
		$game->hideRoles = !$show_roles;

		// The roles are handed out in the "start" time of round 0, and the game cannot leave it
		// until every one of them is given out. Only a mafia, a don or a sheriff is written down -
		// a civilian is simply a player with no role. So until the deal is over, a player with no
		// role has not been given one yet, which is not the same as being a civilian, and saying
		// "town" for them would both be a lie and give the remaining black cards away.
		$roles_distributed = isset($g->time) && $g->time->time != GAMETIME_START;

		$this->club_pic->set($this->club_id, $this->club_name, $this->club_flags, $this->club_icon);
		$game->club = new stdClass();
		$game->club->name = $this->club_name;
		$game->club->photoUrl = $this->club_pic->url(SOURCE_DIR);
		$game->club->tnailUrl = $this->club_pic->url(TNAILS_DIR);
		$game->club->iconUrl = $this->club_pic->url(ICONS_DIR);
		$game->club->hasPhoto = $this->club_pic->has_image();
		
		$game->city = $this->city;
		$game->country = $this->country;
		
		if (!is_null($this->tournament_id))
		{
			$this->tournament_pic->set($this->tournament_id, $this->tournament_name, $this->tournament_flags, $this->tournament_icon);
			$game->tournament = new stdClass();
			$game->tournament->name = $this->tournament_name;
			$game->tournament->photoUrl = $this->tournament_pic->url(SOURCE_DIR);
			$game->tournament->tnailUrl = $this->tournament_pic->url(TNAILS_DIR);
			$game->tournament->iconUrl = $this->tournament_pic->url(ICONS_DIR);
			$game->tournament->hasPhoto = $this->tournament_pic->has_image();
			
			$game->stage = (int)$this->stage;
		}
		
		if (isset($g->id))
		{
			$game->id = $g->id;
		}
		if (isset($g->gameNum))
		{
			$game->tour = $g->gameNum;
		}
		if (isset($g->tableNum))
		{
			$game->table = $g->tableNum;
		}
		// How many tables this round lays out, according to its seating, and 0 where it has
		// none. Which table a game is at is worth saying only where there is another table to
		// tell it from - see topRight() in plugins/obs/obs.js.
		$game->tableCount = seating_tables($this->misc);
		// And how many games the round lays out for this table, which is the other half of
		// "game 3 of 7" - see the night cover in plugins/obs/obs.js.
		$game->tourCount = isset($g->tableNum) ? seating_games($this->misc, (int)$g->tableNum) : 0;
		
		if (isset($g->test) && $g->test)
		{
			// The test game of the table (GAME_NUM_TEST): it is not a game of the round, so it
			// has no number to show - only its name.
			$game->test = true;
			unset($game->tour);
			$game->tourCount = 0;
			$game->name = get_label('Test game');
		}
		else if (isset($game->tour))
		{
			if (isset($game->table))
			{
				$game->name = get_label('Table [0], Game [1]', $game->table, $game->tour);
			}
			else
			{
				$game->name = get_label('Game [0]', $game->tour);
			}
		}
		else if (isset($game->id))
		{
			$game->name = get_label('Game #[0]', $game->id);
		}
		
		$speaker = -1;
		if (isset($g->time) && isset($g->time->speaker))
		{
			$speaker = $g->time->speaker - 1;
		}
		
		// The numbers that voted a player out, which stay over their card for the rest of the
		// game rather than coming down with the day - see game_log_voted_out_by().
		$voted_out_by = game_log_voted_out_by($this->game);

		$game->players = array();
		for ($i = 0; $i < count($g->players); ++$i)
		{
			$p = $g->players[$i];
			$player = new stdClass();
			if (isset($p->id))
			{
				$player->id = (int)$p->id;
			}
			if (isset($p->name))
			{
				$player->name = $p->name;
			}
			$player->number = $i + 1;
			$player->isSpeaking = ($i == $speaker);
			
			if (isset($player->id) && $player->id > 0)
			{
				list($event_reg_icon, $tournament_reg_icon, $club_reg_icon, $user_icon, $user_club_id, $user_club_name, $user_club_flags, $user_club_icon, $player->city, $player->country) = Db::record(get_label('user'), 
					'SELECT eu.icon, tu.icon, cu.icon, u.icon, c.id, nc.name, c.flags, c.icon, ni.name, no.name FROM users u' .
					' LEFT OUTER JOIN clubs c ON c.id = u.club_id' .
					' LEFT OUTER JOIN names nc ON nc.id = c.name_id AND (nc.langs & '.$_lang.') <> 0' .
					' JOIN cities i ON i.id = u.city_id' .
					' JOIN countries o ON o.id = i.country_id' .
					' JOIN names ni ON ni.id = i.name_id AND (ni.langs & '.$_lang.') <> 0' .
					' JOIN names no ON no.id = o.name_id AND (no.langs & '.$_lang.') <> 0' .
					' LEFT OUTER JOIN event_regs eu ON eu.user_id = u.id AND eu.event_id = ?' .
					' LEFT OUTER JOIN tournament_regs tu ON tu.user_id = u.id AND tu.tournament_id = ?' .
					' LEFT OUTER JOIN club_regs cu ON cu.user_id = u.id AND cu.club_id = ?' .
					' WHERE u.id = ?', 
					$this->event_id, $this->tournament_id, $this->club_id, $player->id);
				if (!is_null($user_club_id))
				{
					$this->club_pic->set($user_club_id, $user_club_name, $user_club_flags, $user_club_icon);
					$player->club = new stdClass();
					$player->club->name = $user_club_name;
					$player->club->photoUrl = $this->club_pic->url(SOURCE_DIR);
					$player->club->tnailUrl = $this->club_pic->url(TNAILS_DIR);
					$player->club->iconUrl = $this->club_pic->url(ICONS_DIR);
					$player->club->hasPhoto = $this->club_pic->has_image();
				}
			}
			else
			{
				$event_reg_icon = $tournament_reg_icon = $club_reg_icon = $user_icon = NULL;
			}
			$this->user_pic->
				set($player->id, $player->name, 0, $event_reg_icon, 'e' . $this->event_id)->
				set($player->id, $player->name, 0, $tournament_reg_icon, 't' . $this->tournament_id)->
				set($player->id, $player->name, 0, $club_reg_icon, 'c' . $this->club_id)->
				set($player->id, $player->name, 0, $user_icon);
			$player->photoUrl = $this->user_pic->url(SOURCE_DIR);
			$player->tnailUrl = $this->user_pic->url(TNAILS_DIR);
			$player->iconUrl = $this->user_pic->url(ICONS_DIR);
			$player->hasPhoto = $this->user_pic->has_image();
			
			if ($show_roles)
			{
				if (!isset($p->role) || $p->role == 'civ')
				{
					if ($roles_distributed)
					{
						$player->role = 'town';
					}
					// Else the player has no role yet. Leaving it out is what lets a client show
					// the deal card by card instead of all at once when it is over.
				}
				else
				{
					$player->role = $p->role;
				}
			}

			if (isset($p->warnings))
			{
				if (is_array($p->warnings))
				{
					$player->warnings = count($p->warnings);
				}
				else
				{
					$player->warnings = $p->warnings;
				}
			}
			else
			{
				$player->warnings = 0;
			}
			
			if (isset($p->techFouls))
			{
				if (is_array($p->techFouls))
				{
					$player->techFouls = count($p->techFouls);
				}
				else
				{
					$player->techFouls = $p->techFouls;
				}
			}
			else
			{
				$player->techFouls = 0;
			}
			
			if ($show_roles)
			{
				if (isset($p->don))
				{
					$player->checkedByDon = $p->don;
				}
				if (isset($p->sheriff))
				{
					$player->checkedBySheriff = $p->sheriff;
				}
			}
			
			if (!isset($p->death))
			{
				$player->state = 'alive';
			}
			else
			{
				$player->state = 'dead';
				// The night and the day a player left the game on, which is the round the game
				// writes it down in. A game opens with night 0, where the mafia meet and nobody is
				// shot, and then day 0, the one circle of speeches with all ten still at the table;
				// night 1 is the first shot and day 1 the day after it, with nine. So a day and the
				// night before it wear the same number, and the order is night 0, day 0, night 1,
				// day 1, and so on - the count the site puts over the log of a game that has been
				// played, see view_game.php, and the one the results screen between games uses, see
				// obs_results_elim() in plugins/obs/screen_results.php. So the round is the whole
				// of it, and whether it was the night or the day of that round is deathType's to
				// say, not this number's.
				//
				// A day used to be handed out one higher than the round, which made the first
				// circle of speeches day 1 and left the tag on a card a day ahead of the phase the
				// overlay was showing at the time, and a night used to be floored at 1, which
				// called night 0 night 1 for a player the referee took out of the arrangement.
				// Nothing is shot in night 0, so a shooting is never written down there and obs.js
				// can still find the player whose night is 1 to hang the best guess above.
				$player->deathRound = (int)$p->death->round;
				switch ($p->death->type)
				{
				case DEATH_TYPE_GIVE_UP:
					$player->deathType = 'giveUp';
					break;
				case DEATH_TYPE_WARNINGS:
					$player->deathType = 'warnings';
					break;
				case DEATH_TYPE_TECH_FOULS:
					$player->deathType = 'techFouls';
					break;
				case DEATH_TYPE_KICK_OUT:
					$player->deathType = 'kickOut';
					break;
				case DEATH_TYPE_TEAM_KICK_OUT:
					$player->deathType = 'oppositeTeamWins';
					break;
				case DEATH_TYPE_NIGHT:
					$player->deathType = 'shooting';
					break;
				case DEATH_TYPE_DAY:
					$player->deathType = 'voting';
					if (isset($voted_out_by[$player->number]))
					{
						$player->votedOutBy = $voted_out_by[$player->number];
					}
					break;
				}

				// A player the judge took out of the game keeps only the judge's word in their
				// death. If the mafia had already taken them that night, nothing of it is left
				// there - and the table saw both happen, so a card showing only the last of the
				// two is telling half the story. The mafia's own record still holds the shot, so
				// it is read back out of there and sent on its own.
				if ($player->deathType != 'shooting' && $player->deathType != 'voting')
				{
					for ($round = 1; $round <= $player->deathRound; ++$round)
					{
						if ($this->game->night_kill($round) == $player->number)
						{
							$player->shotRound = $round;
							break;
						}
					}
				}
			}
			
			if (isset($p->legacy))
			{
				$game->legacy = $p->legacy;
			}
			
			$game->players[] = $player;
		}
		
		if (isset($g->moderator))
		{
			$game->moderator = new stdClass();
			$game->moderator->id = (int)$g->moderator->id;
			if ($game->moderator->id > 0)
			{
				list($game->moderator->name, $event_reg_icon, $tournament_reg_icon, $club_reg_icon, $user_name, $user_icon, $user_club_id, $user_club_name, $user_club_flags, $user_club_icon, $game->moderator->city, $game->moderator->country) = Db::record(get_label('user'), 
					'SELECT eu.nickname, eu.icon, tu.icon, cu.icon, nu.name, u.icon, c.id, nc.name, c.flags, c.icon, ni.name, no.name' .
					' FROM users u' .
					' LEFT OUTER JOIN clubs c ON c.id = u.club_id' .
					' LEFT OUTER JOIN names nc ON nc.id = c.name_id AND (nc.langs & '.$_lang.') <> 0' .
					' JOIN cities i ON i.id = u.city_id' .
					' JOIN countries o ON o.id = i.country_id' .
					' JOIN names ni ON ni.id = i.name_id AND (ni.langs & '.$_lang.') <> 0' .
					' JOIN names no ON no.id = o.name_id AND (no.langs & '.$_lang.') <> 0' .
					' JOIN names nu ON nu.id = u.name_id AND (nu.langs & '.$_lang.') <> 0'.
					' LEFT OUTER JOIN event_regs eu ON eu.user_id = u.id AND eu.event_id = ?' .
					' LEFT OUTER JOIN tournament_regs tu ON tu.user_id = u.id AND tu.tournament_id = ?' .
					' LEFT OUTER JOIN club_regs cu ON cu.user_id = u.id AND cu.club_id = ?' .
					' WHERE u.id = ?', 
					$this->event_id, $this->tournament_id, $this->club_id, $game->moderator->id);
				if (is_null($game->moderator->name))
				{
					$game->moderator->name = $user_name;
				}
			}
			else
			{
				$game->moderator->name = '';
				$event_reg_icon = $tournament_reg_icon = $club_reg_icon = $user_icon = NULL;
				// The club is asked after this, and when there is no judge there is nobody to
				// have read one for. Left unset it was read anyway: a warning in the log for
				// every poll of this answer, and the overlay polls it every few seconds all
				// through a game. No club reads the same as a judge who belongs to none.
				$user_club_id = $user_club_name = $user_club_flags = $user_club_icon = NULL;
			}
			$this->user_pic->
				set($game->moderator->id, $game->moderator->name, 0, $event_reg_icon, 'e' . $this->event_id)->
				set($game->moderator->id, $game->moderator->name, 0, $tournament_reg_icon, 't' . $this->tournament_id)->
				set($game->moderator->id, $game->moderator->name, 0, $club_reg_icon, 'c' . $this->club_id)->
				set($game->moderator->id, $game->moderator->name, 0, $user_icon);
			$game->moderator->photoUrl = $this->user_pic->url(SOURCE_DIR);
			$game->moderator->tnailUrl = $this->user_pic->url(TNAILS_DIR);
			$game->moderator->iconUrl =  $this->user_pic->url(ICONS_DIR);
			$game->moderator->hasPhoto = $this->user_pic->has_image();
			
			if (!is_null($user_club_id))
			{
				$this->club_pic->set($user_club_id, $user_club_name, $user_club_flags, $user_club_icon);
				$game->moderator->club = new stdClass();
				$game->moderator->club->name = $user_club_name;
				$game->moderator->club->photoUrl = $this->club_pic->url(SOURCE_DIR);
				$game->moderator->club->tnailUrl = $this->club_pic->url(TNAILS_DIR);
				$game->moderator->club->iconUrl = $this->club_pic->url(ICONS_DIR);
				$game->moderator->club->hasPhoto = $this->club_pic->has_image();
			}
		}

		if (isset($g->time))
		{
			$game->round = $g->time->round;
			switch ($g->time->time)
			{
			case GAMETIME_START:
				$game->phase = 'night';
				$game->state = 'starting';
				break;
			case GAMETIME_ARRANGEMENT:
				$game->phase = 'night';
				$game->state = 'arranging';
				break;
			// The two used to come back as one. They are not one: the mafia arrange with their
			// eyes open and everybody else's shut, and the free seating afterwards is the whole
			// table awake and settling. A night cover that calls them both the arrangement says
			// the mafia are still at it while they are not - see nightSteps() in obs.js.
			case GAMETIME_RELAXED_SITTING:
				$game->phase = 'night';
				$game->state = 'sitting';
				break;
			case GAMETIME_DAY_START:
				$game->phase = 'day';
				$game->state = 'starting';
				break;
			case GAMETIME_NIGHT_KILL_SPEAKING:
				$game->phase = 'day';
				$game->state = 'nightKillSpeaking';
				break;
			case GAMETIME_SPEAKING:
				$game->phase = 'day';
				$game->state = 'speaking';
				break;
			case GAMETIME_VOTING_START:
			case GAMETIME_VOTING_KILL_ALL:
				$game->phase = 'day';
				$game->state = 'voting';
				break;
			case GAMETIME_VOTING:
				$game->phase = 'day';
				if (isset($g->time->speaker))
				{
					$game->state = 'nomineeSpeaking';
				}
				else
				{
					$game->state = 'voting';
				}
				break;
			case GAMETIME_DAY_KILL_SPEAKING:
				$game->phase = 'day';
				$game->state = 'dayKillSpeaking';
				break;
			case GAMETIME_NIGHT_START:
				$game->phase = 'night';
				$game->state = 'starting';
				break;
			case GAMETIME_SHOOTING:
				$game->phase = 'night';
				$game->state = 'shooting';
				break;
			case GAMETIME_DON:
				$game->phase = 'night';
				$game->state = 'donChecking';
				break;
			case GAMETIME_SHERIFF:
				$game->phase = 'night';
				$game->state = 'sheriffChecking';
				break;
			case GAMETIME_NIGHT_END:
				$game->phase = 'night';
				$game->state = 'ending';
				break;
			case GAMETIME_END:
				$game->phase = 'day';
				$game->state = 'end';
				if (isset($g->winner))
				{
					switch ($g->winner)
					{
					case 'maf':
						$game->state = 'mafiaWon';
						break;
					case 'civ':
						$game->state = 'townWon';
						break;
					case 'tie':
						$game->state = 'tie';
						break;
					}
				}
				break;
			default:
				$game->phase = 'day';
				$game->state = 'unknown';
				break;
			}
		}
		else
		{
			$game->round = 0;
			$game->phase = 'night';
			$game->state = 'notStarted';
		}

		// The referee has stopped the game. The phase and the state above are still what the game
		// was doing, and it goes on from there - the pause is said beside them rather than instead.
		if (isset($g->pause))
		{
			$game->paused = true;
			if (isset($g->pause->reason) && ($g->pause->reason == 'video' || $g->pause->reason == 'tech'))
			{
				$game->pauseReason = $g->pause->reason;
			}
		}


		if ($game->phase != 'night' && isset($g->time))
		{
			$game->nominees = array();

			// The names called in the count that is being taken, in the order the moderator
			// calls them: round the table from whoever speaks first, and on a re-vote only the
			// players who tied - see game_log_voting_round().
			//
			// When there is nobody to speak first - which is what an empty table would come to
			// - there is nothing to go round either: starting from a seat that is not a seat,
			// get_nominees() would never arrive back at it.
			$first = $this->game->who_speaks_first($g->time->round);
			if ($first >= 1 && $first <= 10)
			{
				$game->nominees = $this->game->get_nominees($g->time->round,
					game_log_voting_round($this->game, (int)$g->time->round));
			}
			
			$game->votingCanceled = $this->game->is_voting_canceled($g->time->round);

			// The hands counted so far in this round, for an overlay to show them going up as
			// they are counted. Only what the moderator has moved on from - halfway through a
			// count the last name holds everybody nobody has been counted for yet, so the
			// table would read as voting against one person - and only the count in play, so
			// that a table that has split puts its hands down. See game_log_votes().
			$game->votes = game_log_votes($this->game);

			// And the count the table split on, where it has split: those hands are down and
			// the day is not standing on them any more, but they are the reason the tied
			// players are speaking again, and without them a broadcast shows two seats with
			// nothing against them and no way of telling how either got there. It goes out
			// only while the new count has nothing in it yet - once the moderator starts
			// counting again, what is being counted now is the only thing worth showing.
			$voting_round = game_log_voting_round($this->game, (int)$g->time->round);
			if ($voting_round > 0 && empty($game->votes))
			{
				$split = game_log_votes($this->game, $voting_round - 1);
				if (!empty($split))
				{
					$game->splitVotes = $split;
				}
			}
		}

		// How far the game has got, as one number. It grows while a game is played and gets
		// smaller only when the moderator goes back - which is the one thing an overlay cannot
		// otherwise read, and it has to: a count of hands that has been taken down because the
		// day moved on and one that is being unmade look the same from outside, and the two want
		// saying differently. See clearVotes() in plugins/obs/obs.js.
		//
		// The game's own clock is the round and the time within it, which Game::gametime_to_int
		// puts in the order they are played. While the hands are being counted neither of those
		// moves: what moves is the name being counted, so the count of the day and the place of
		// that name in the order the moderator calls them are the two finest digits. Sixteen to
		// a digit, which is more than a game has of any of them; the number itself means nothing
		// but its order.
		$game->step = 0;
		if (isset($g->time))
		{
			$voting_round = 0;
			$place = 0;
			if ($g->time->time == GAMETIME_VOTING)
			{
				$voting_round = game_log_voting_round($this->game, (int)$g->time->round);
				if (isset($g->time->nominee) && isset($game->nominees))
				{
					foreach ($game->nominees as $at => $nominee)
					{
						if ((int)$nominee == (int)$g->time->nominee)
						{
							$place = $at + 1;
							break;
						}
					}
				}
			}
			$game->step = (((int)$g->time->round * 16 + Game::gametime_to_int($g->time->time)) * 16 +
				min($voting_round, 15)) * 16 + min($place, 15);
		}

		// The game told in words, for a text broadcast - the same words view_game.php shows
		// under a game that has been played, so that the two cannot tell it differently. Asked
		// for rather than always sent: the overlays read this answer every second and have no
		// use for it, and it is the longest thing here by far.
		//
		// A table played with the roles hidden has them hidden here too. The lines then leave
		// out what gives the roles away - who arranged with whom, the checks, which of the
		// mafia fired - while what the table itself sees stays. See include/game_log.php.
		if ((int)get_optional_param('log', 0) != 0)
		{
			// Whether there is a game to tell at all. A screen that has been opened and
			// nothing done on it is not one yet - it carries no time of its own - and a game on
			// its last screen, where the referee is entering the bonuses, is one no longer.
			// Between those two a text broadcast shows the table, the roles being handed out
			// included: that is where the game begins, and it is the moment the links into a
			// recording are counted from as well - see include/game.php.
			$game->live = (isset($g->time) && $g->time->time != GAMETIME_END);

			$options = new stdClass();
			$options->hide_roles = !$show_roles;
			$game->log = array();
			foreach (game_log_sections($this->game, $options) as $section)
			{
				// A night that was all the mafia's business comes out empty when the roles are
				// hidden, and an empty heading says nothing worth the room it takes.
				if (empty($section->lines))
				{
					continue;
				}
				$part = new stdClass();
				$part->night = $section->is_night;
				$part->round = $section->round;
				$part->lines = $section->lines;
				$game->log[] = $part;
			}
		}
		return $game;
	}
	
	protected function prepare_response()
	{
		global $_lang;
		
		$this->user_pic =
			new Picture(USER_EVENT_PICTURE, 
			new Picture(USER_TOURNAMENT_PICTURE,
			new Picture(USER_CLUB_PICTURE,
			new Picture(USER_PICTURE))));
		$this->club_pic = new Picture(CLUB_PICTURE);
		$this->tournament_pic = new Picture(TOURNAMENT_PICTURE);
		
		// A table is named by the event or the tournament it stands in and by its number. Who is
		// moderating it and who is logged in do not come into it - what is played at a table ends
		// up on the broadcast anyway, so there is nothing here to keep behind a secret.
		$user_id = (int)get_optional_param('user_id', 0);
		$event_id = (int)get_optional_param('event_id', 0);
		$tournament_id = (int)get_optional_param('tournament_id', 0);
		$table_num = (int)get_optional_param('table_num', 0);
		$game_num = (int)get_optional_param('game_num', 0);

		// Without one of these there is no telling whose table is being asked about, and the
		// answer would be whatever game happens to be the newest on the whole site.
		if ($event_id <= 0 && $tournament_id <= 0 && $user_id <= 0)
		{
			throw new Exc('One of event_id, tournament_id or user_id must be set.');
		}

		$query = new DbQuery(
			'SELECT g.game, e.id, ne.name, e.flags, e.icon, t.id, nt.name, t.flags, t.icon, e.round, c.id, nc.name, c.flags, c.icon, ni.name, no.name, e.misc, g.start_time, e.start_time'.
			' FROM current_games g'.
			' JOIN events e ON e.id = g.event_id'.
			' JOIN names ne ON ne.id = e.name_id AND (ne.langs & '.$_lang.') <> 0'.
			' LEFT OUTER JOIN tournaments t ON t.id = e.tournament_id'.
			' LEFT OUTER JOIN names nt ON nt.id = t.name_id AND (nt.langs & '.$_lang.') <> 0'.
			' JOIN clubs c ON c.id = e.club_id'.
			' JOIN names nc ON nc.id = c.name_id AND (nc.langs & '.$_lang.') <> 0' .
			' JOIN addresses a ON a.id = e.address_id'.
			' JOIN cities i ON i.id = a.city_id' .
			' JOIN countries o ON o.id = i.country_id' .
			' JOIN names ni ON ni.id = i.name_id AND (ni.langs & '.$_lang.') <> 0' .
			' JOIN names no ON no.id = o.name_id AND (no.langs & '.$_lang.') <> 0' .
			' WHERE ' . current_game_alive_sql()); // a test game that is over is nothing to show
		if ($user_id > 0)
		{
			$query->add(' AND g.user_id = ?', $user_id);
		}
		if ($event_id > 0)
		{
			$query->add(' AND g.event_id = ?', $event_id);
		}
		if ($tournament_id > 0)
		{
			$query->add(' AND e.tournament_id = ?', $tournament_id);
		}
		if ($table_num > 0)
		{
			$query->add(' AND g.table_num = ?', $table_num);
		}
		if ($game_num > 0)
		{
			$query->add(' AND g.game_num = ?', $game_num);
		}
		$query->add(' ORDER BY g.event_id DESC, g.table_num DESC, g.game_num DESC');
		
		// A moderator can have more than one unfinished game on their hands: opening a game screen
		// leaves a row here even when nothing was ever played on it. So the highest game number is
		// not the game being played - take the one that is actually under way, and between games of
		// the same standing the one started later. The order above settles only what the two clocks
		// cannot tell apart.
		//
		// And nothing that has not been started within the last half day is taken at all - see
		// stream_game_time(), which is also what the lights on a page of broadcasts go by, so that
		// a table shown as playing and the game handed out for it cannot disagree. Where nothing at
		// the table is fresh, the honest answer is that there is nothing to show.
		$best_row = NULL;
		$best_rank = -1;
		$best_time = 0;
		$oldest = time() - STREAM_PLAYED_SINCE;
		while ($row = $query->next())
		{
			$g = json_decode($row[0]);
			$time = stream_game_time($g, $row[17], $row[18]);
			if ($time <= $oldest)
			{
				continue;
			}
			$rank = $this->game_rank($g);
			if ($rank > $best_rank || ($rank == $best_rank && $time > $best_time))
			{
				$best_rank = $rank;
				$best_time = $time;
				$best_row = $row;
			}
		}

		if (!is_null($best_row))
		{
			list($game, $this->event_id, $this->event_name, $this->event_flags, $this->event_icon, $this->tournament_id, $this->tournament_name, $this->tournament_flags, $this->tournament_icon, $this->stage, $this->club_id, $this->club_name, $this->club_flags, $this->club_icon, $this->city, $this->country, $this->misc) = $best_row;
			$this->game = new Game($game);
			$this->response['game'] = $this->new_game();
		}
	}

	// How much this unfinished game looks like the one being played right now.
	private function game_rank($g)
	{
		if (!isset($g->time))
		{
			return 0; // the screen was opened, nothing has happened on it yet
		}
		if ($g->time->time == GAMETIME_END)
		{
			return 1; // played out, waiting for the moderator to write it down
		}
		return 2; // under way
	}
	
	protected function get_help()
	{
		$help = new ApiHelp(PERMISSION_EVERYONE);
		$help->request_param('event_id', 'Return the game being played in this event. Together with table_num it names one table.', 'tournament_id or user_id must be set');
		$help->request_param('tournament_id', 'Return the game being played in this tournament, in whichever of its rounds is under way. Together with table_num it names one table and follows it from round to round.', 'event_id or user_id must be set');
		$help->request_param('table_num', 'Table number in the event, starting from 1.', 'any table of the event or tournament, whichever game is under way.');
		$help->request_param('log', 'Set to 1 to receive the game told in words as well - what a text broadcast shows. Left out otherwise: it is long, and the overlays have no use for it.', 'the game is not told in words.');
		$help->request_param('game_num', 'Game number at the table, starting from 1.', 'whichever game of the table is under way.');
		$help->request_param('user_id', 'Return the game being moderated by this user account.', 'event_id or tournament_id must be set');
		$param = $help->response_param('game', 'Game state. It is left out when the table has nothing current on it - either nothing unfinished at all, or nothing that has been started within the last twelve hours. An unfinished game is kept for months, and one left open and never written down stops being the current game of its table long before it is cleared away.');
			$param->sub_param('id', 'Game id.');
			$tournament = $param->sub_param('tournament', 'Tournament information.', 'this is not a tournament game.');
				$tournament->sub_param('name', 'Tournament name.');
				$tournament->sub_param('name', 'Tournament name.');
				$tournament->sub_param('photoUrl', 'URL of the tournament logo as it was uploaded.');
				$tournament->sub_param('tnailUrl', 'URL of the tournament logo thumbnail (280x160 px).');
				$tournament->sub_param('iconUrl', 'URL of the tournament logo icon (70x70 px).');
				$tournament->sub_param('hasPhoto', 'True - if the tournament has custom photo.');
			$club = $param->sub_param('club', 'club information.');
				$club->sub_param('name', 'Club name.');
				$club->sub_param('name', 'Club name.');
				$club->sub_param('photoUrl', 'URL of the club logo as it was uploaded.');
				$club->sub_param('tnailUrl', 'URL of the club logo thumbnail (280x160 px).');
				$club->sub_param('iconUrl', 'URL of the club logo icon (70x70 px).');
				$club->sub_param('hasPhoto', 'True - if the club has custom photo.');
			$param->sub_param('city', 'City name where the game is played.');
			$param->sub_param('country', 'Country name where the game is played.');
			$param->sub_param('name', 'Game name.');
			$param->sub_param('table', 'Table number staring from 1.', 'the table number is unknown.');
			$param->sub_param('tableCount', 'How many tables the round is played at, according to its seating. 0 when the round has no seating yet, which means "no telling" rather than "none".');
			$param->sub_param('tour', 'Game number (we call it a tour number) in the tournament staring from 1.', 'the tour is unknown, or this is the test game.');
			$param->sub_param('test', 'True for the test game of the table: played to set the broadcast up, before the event as well, and never written down. It has no tour, and its name says what it is.', 'this is a game of the event.');
			$param->sub_param('tourCount', 'How many games the round lays out for this table, according to its seating. A game that needs fewer tables than the round does seats none at this one, so this counts the games this table is in rather than the games of the round. 0 when the round has no seating yet.');
			$param->sub_param('stage', 'Tournament stage. 0 for the main stage; 1 - for the finals; 2 - for the semi-finals; 3 - quater-finals; etc');
			$players = $param->sub_param('players', 'Players.');
				$players->sub_param('id', 'User id. If 0 or lower - the player is unknown.');
				$players->sub_param('name', 'Player nickname.');
				$club = $players->sub_param('club', 'Player\'s club.', 'player has no club.');				
					$club->sub_param('name', 'Club name.');
					$club->sub_param('name', 'Club name.');
					$club->sub_param('photoUrl', 'URL of the club logo as it was uploaded.');
					$club->sub_param('tnailUrl', 'URL of the club logo thumbnail (280x160 px).');
					$club->sub_param('iconUrl', 'URL of the club logo icon (70x70 px).');
					$club->sub_param('hasPhoto', 'True - if the club has custom photo.');
				$players->sub_param('city', 'Player\'s city.');
				$players->sub_param('country', 'Player\'s country.');
				$players->sub_param('number', 'Number in the game.');
				$players->sub_param('photoUrl', 'A link to the user photo as it was uploaded. If user is missing - a link to a transparent image.');
				$players->sub_param('tnailUrl', 'URL of the user logo thumbnail. If user is missing - a link to a transparent image. (280x160 px).');
				$players->sub_param('iconUrl', 'URL of the user logo icon. If user is missing - a link to a transparent image. (70x70 px).');
				$players->sub_param('hasPhoto', 'True - if a player has custom photo. False - when player did not upload photo, or when id<=0, which means there is no player.');
				$players->sub_param('role', 'One of: "town", "sheriff", "maf", or "don". It is set only when hideRoles is not set. It is also not set while the roles are still being handed out - a player gets their role here as soon as the moderator gives it to them, and the ones left without a role are not known to be civilians yet.');
				$players->sub_param('warnings', 'Number of warnings.');
				$players->sub_param('techFouls', 'Number of technical fouls.');
				$players->sub_param('isSpeaking', 'A boolean which is true when the player is speaking.');
				$players->sub_param('state', 'Player state - "dead" or "alive".');
				$players->sub_param('deathRound', 'If player state is "dead" it is set to the night or the day they left the game on, which is the round it is written down in: the game opens with night 0, where nobody is shot, and then day 0, the circle of speeches with all ten still at the table, so the first shot is night 1 and the day after it is day 1. The number does not say which of the two it was - deathType does.');
				$players->sub_param('deathType', 'If player state is "dead" it is set to the type of their death. One of: "voting", "shooting", "warnings", "techFouls", "giveUp", or "kickOut".');
				$players->sub_param('shotRound', 'The night the mafia took this player, where that is not what deathType says. A player who was shot and then taken out of the game by the judge keeps only the judge\'s word in their death, so the night is read back out of the mafia\'s own record and sent here. It is left out for everybody else.');
				$players->sub_param('votedOutBy', 'When deathType is "voting", the numbers of the players counted for them in the vote that put them out, in the order they sit - the whole table where the day ended in killing all the tied players. It stays for the rest of the game, and is left out while the moderator is still taking the count that is putting the player out.');
				$players->sub_param('checkedByDon', 'If a player was checked by the don it contains the round number when it happened. It is set only when hideRoles is not set.');
				$players->sub_param('checkedBySheriff', 'If a player was checked by the sheriff it contains the round number when it happened. It is set only when hideRoles is not set.');
			$moderator = $param->sub_param('moderator', 'Moderator.');
				$moderator->sub_param('id', 'User id. If 0 or lower - the player is unknown.');
				$moderator->sub_param('name', 'Moderator nickname.');
				$club = $players->sub_param('club', 'Moderator\'s club.', 'player has no club.');				
					$club->sub_param('name', 'Club name.');
					$club->sub_param('name', 'Club name.');
					$club->sub_param('photoUrl', 'URL of the club logo as it was uploaded.');
					$club->sub_param('tnailUrl', 'URL of the club logo thumbnail (280x160 px).');
					$club->sub_param('iconUrl', 'URL of the club logo icon (70x70 px).');
					$club->sub_param('hasPhoto', 'True - if the club has custom photo.');
				$players->sub_param('city', 'Moderator\'s city.');
				$players->sub_param('country', 'Moderator\'s country.');
				$moderator->sub_param('photoUrl', 'A link to the moderator photo as it was uploaded. If user is missing - a link to a transparent image.');
				$moderator->sub_param('tnailUrl', 'URL of the moderator logo thumbnail. If user is missing - a link to a transparent image. (280x160 px).');
				$moderator->sub_param('iconUrl', 'URL of the moderator logo icon. If user is missing - a link to a transparent image. (70x70 px).');
				$moderator->sub_param('hasPhoto', 'True - if a moderator has custom photo. False - when moderator did not upload photo, or when id<=0, which means there is no moderator yet.');
			$param->sub_param('hideRoles', 'True when the roles are kept off the overlays. The players then have no role, and nobody has a checkedByDon or a checkedBySheriff. It is the table\'s own answer: a club manager turns it over from the stream settings, and one table of a hall may be shown with the roles while the next is not.');
 			$param->sub_param('phase', 'Current game phase - "day" or "night".');
 			$param->sub_param('state', 'Contains more detailed information about the game phase - which part of the day or night. One of:<ul><li>"notStarted" - when the game is not started yet.</li><li>"starting" - night before shooting, or day before any speaches.</li><li>"arranging" - mafia is arranging in night 0.</li><li>"sitting" - the free seating of night 0, after the mafia have arranged.</li><li>"speaking" - normal day speaches.</li><li>"nightKillSpeaking" - a player gives their last speach after being night-shooted.</li><li>"voting" - voting phase.</li><li>"nomineeSpeaking" - 30-sec speach after splitting the table.</li><li>"shooting" - mafia is shooting.</li><li>"donChecking" - don is checking.</li><li>"sheriffChecking" - sheriff is checking.</li><li>"mafiaWon" - game over mafia won.</li><li>"townWon" - game over town won.</li><li>"unknown" - something strange happening.</li></ul>');
 			$param->sub_param('paused', 'True while the referee has the game paused. The phase and the state are still the ones the game was in when it was paused, and it goes on from them. Not set when the game is not paused.');
 			$param->sub_param('pauseReason', 'Why the game is paused, when the referee said: "video" - a video review, "tech" - technical problems. Not set when the referee gave no reason, or when the game is not paused.');
 			$param->sub_param('round', 'Current round number, which is also the number a table calls the night or the day by. A game starts with night-0, where nobody is shot; then day-0, with all ten at the table; then night-1, the first shot; then day-1; and so on.');
 			$param->sub_param('step', 'How far the game has got, as a single number. It grows as the game is played and gets smaller only when the moderator goes back, which is the only way of telling a step back from a step forward: an overlay reading this answer sees the state the game is in and not the way it got there. The number itself means nothing but its order - do not read a round or a phase out of it.');
 			$param->sub_param('nominees', 'Array of players currently nominated, in the order the moderator calls them. When the table has split, only the players who tied are here. It is set only in the day phase.');
 			$param->sub_param('votingCanceled', 'Boolean which is true when votings were canceled (most likely because someone was mod-killed). It is set only in the day phase.');
 			$param->sub_param('votes', 'Array of the hands counted in the current round, each {nominee, voters}, where voters is an array of player numbers in the order they sit. Only the count being taken: when a table splits every hand comes down, so this is empty again until the new count begins. A count the moderator is still taking is not here at all - it shows up when they move on from it. The last name of a count is the exception: it holds everybody who was not counted for anybody else, so it is here as soon as the counting reaches it. It is set only in the day phase.');
 			$param->sub_param('splitVotes', 'The count a table split on, each {nominee, voters} as in votes. It is set while the tied players are speaking again and the new count has nothing in it yet: those hands are down, but they are the reason the speeches are happening. It is set only in the day phase.');
 			$param->sub_param('live', 'True while there is a game to follow at the table: from the moment the roles start being handed out to the moment the game is played out. It is set only when log is asked for.');
 			$param->sub_param('log', 'The game told in words, as an array of {night, round, lines} - the same words the site shows under a game that has been played, in the order they happened and grouped by the day or the night each belongs to. A step the moderator is still standing in is held back until they move on from it. It is set only when log is asked for.');
				
		return $help;
	}
}

$page = new ApiPage();
$page->run('Get Currently Played Game', CURRENT_VERSION);

?>