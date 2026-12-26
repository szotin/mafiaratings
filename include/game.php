<?php

require_once __DIR__ . '/rules.php';
require_once __DIR__ . '/datetime.php';
require_once __DIR__ . '/event.php';
require_once __DIR__ . '/game_ratings.php';
require_once __DIR__ . '/game_players_stats.php';
require_once __DIR__ . '/names.php';
require_once __DIR__ . '/notification.php';
require_once __DIR__ . '/town_wins.php';

// GAME_CURRENT_VERSION must exactly match to the value of version var in js/game.js
define('GAME_CURRENT_VERSION', '1.3'); // Major version means that the format of the game has been changed. Minor version means that the game client has been changed and need to be updated.

define('GAME_YES', 1);
define('GAME_NO', 0);
define('GAME_UNKNOWN', -1);

define('GAME_FEATURE_FLAG_ARRANGEMENT',                 0x00000001); // 'a' - 1 
define('GAME_FEATURE_FLAG_DON_CHECKS',                  0x00000002); // 'g' - 2
define('GAME_FEATURE_FLAG_SHERIFF_CHECKS',              0x00000004); // 's' - 4
define('GAME_FEATURE_FLAG_DEATH',                       0x00000008); // 'd' - 8
define('GAME_FEATURE_FLAG_DEATH_ROUND',                 0x00000010); // 'u' - 16
define('GAME_FEATURE_FLAG_DEATH_TYPE',                  0x00000020); // 't' - 32
define('GAME_FEATURE_FLAG_DEATH_TIME',                  0x00000040); // 'c' - 64
define('GAME_FEATURE_FLAG_LEGACY',                      0x00000080); // 'l' - 128
define('GAME_FEATURE_FLAG_SHOOTING',                    0x00000100); // 'h' - 256
define('GAME_FEATURE_FLAG_VOTING',                      0x00000200); // 'v' - 512
define('GAME_FEATURE_FLAG_VOTING_KILL_ALL',             0x00000400); // 'k' - 1024
define('GAME_FEATURE_FLAG_NOMINATING',                  0x00000800); // 'n' - 2048
define('GAME_FEATURE_FLAG_WARNINGS',                    0x00001000); // 'w' - 4096
define('GAME_FEATURE_FLAG_WARNINGS_DETAILS',            0x00002000); // 'r' - 8192 // When in the game each warning and each technical foul was given - both of them.
// define('GAME_FEATURE_FLAG_SPLITTING',                   0x00004000); // 'p' - 16384
define('GAME_FEATURE_FLAG_ON_RECORD',                   0x00008000); // 'o' - 32768
define('GAME_FEATURE_FLAG_SIMPLIFIED_LEGACY',           0x00010000); // 'i' - 65536
// The two below say what a game does not have, unlike the ones above. The games imported from iMafia and EMO
// have them: only the one killed the first night is known there, and the time of each game is made up - the
// next round an hour later, every game 35 minutes long. Not in GAME_FEATURE_MASK_ALL, so nothing is removed for them.
define('GAME_FEATURE_FLAG_DEATH_FIRST_NIGHT_ONLY',     0x00020000); // 'f' - 131072: of the deaths only the first night is entered, the others are unknown
define('GAME_FEATURE_FLAG_TIME_ESTIMATED',             0x00040000); // 'e' - 262144: the start and the end of the game are estimated, not real
// Until December 2026 'w' said the technical fouls were entered too; see fix_tech_fouls_flag(). A game whose rules
// have no technical fouls does not have it: there was nothing to enter.
define('GAME_FEATURE_FLAG_TECH_FOULS',                  0x00080000); // 'x' - 524288

define('GAME_CONFIGURABLE_FEATURES',                    0x00008e87); // ARRANGEMENT | DON_CHECKS | SHERIFF_CHECKS | LEGACY | VOTING | VOTING_KILL_ALL | NOMINATING | ON_RECORD
define('GAME_NON_CONFIGURABLE_FEATURES',                0x00083178); // DEATH | DEATH_ROUND | DEATH_TYPE | DEATH_TIME | SHOOTING | WARNINGS | WARNINGS_DETAILS | TECH_FOULS

define('GAME_FEATURE_MASK_ALL',                         0x0008bfff); // 573439 = 65535 - GAME_FEATURE_FLAG_SPLITTING + GAME_FEATURE_FLAG_TECH_FOULS
define('GAME_FEATURE_MASK_MAFIARATINGS',                0x00083bff); // 539647 = ARRANGEMENT | DON_CHECKS | SHERIFF_CHECKS | DEATH | DEATH_ROUND | DEATH_TYPE | DEATH_TIME | LEGACY | SHOOTING | VOTING | NOMINATING | WARNINGS | WARNINGS_DETAILS | TECH_FOULS

define('GAMETIME_START', 'start'); // night
define('GAMETIME_ARRANGEMENT', 'arrangement'); // night
define('GAMETIME_RELAXED_SITTING', 'relaxed sitting'); // night
define('GAMETIME_DAY_START', 'day start'); // day : not used in the current client - investigate removal
define('GAMETIME_NIGHT_KILL_SPEAKING', 'night kill speaking'); // day
define('GAMETIME_SPEAKING', 'speaking'); // day
define('GAMETIME_VOTING_START', 'voting start'); // day
define('GAMETIME_VOTING', 'voting'); // day
define('GAMETIME_VOTING_KILL_ALL', 'voting kill all'); // day
define('GAMETIME_DAY_KILL_SPEAKING', 'day kill speaking'); // day
define('GAMETIME_NIGHT_START', 'night start'); // night
define('GAMETIME_SHOOTING', 'shooting'); // night
define('GAMETIME_DON', 'don'); // night
define('GAMETIME_SHERIFF', 'sheriff'); // night
define('GAMETIME_NIGHT_END', 'night end'); // night
define('GAMETIME_END', 'end'); // day

define('DEATH_TYPE_GIVE_UP', 'giveUp');
define('DEATH_TYPE_WARNINGS', 'warnings');
define('DEATH_TYPE_TECH_FOULS', 'techFouls');
define('DEATH_TYPE_KICK_OUT', 'kickOut');
define('DEATH_TYPE_TEAM_KICK_OUT', 'teamKickOut'); // Kicked out with team loose
define('DEATH_TYPE_NIGHT', 'night');
define('DEATH_TYPE_DAY', 'day');

define('GAME_ACTION_ARRANGEMENT', 'arrangement');
define('GAME_ACTION_LEAVING', 'leaving');
define('GAME_ACTION_WARNING', 'warning');
define('GAME_ACTION_TECH_FOUL', 'techFoul');
define('GAME_ACTION_DON', 'don');
define('GAME_ACTION_SHERIFF', 'sheriff');
define('GAME_ACTION_LEGACY', 'legacy');
define('GAME_ACTION_NOMINATING', 'nominating');
define('GAME_ACTION_VOTING', 'voting');
define('GAME_ACTION_SHOOTING', 'shooting');
define('GAME_ACTION_ON_RECORD', 'record');
define('GAME_ACTION_KILL_ALL', 'kill_all');

define('GAME_TO_EVENT_MAX_DISTANCE', 10800);
define('GAME_MAX_DURATION', 20000); // no game is this long: one that seems to be has the time of a later edit for its end

define('GAME_NO_SOUND', 1);
define('GAME_DEFAULT_PROMPT_SOUND', 2);
define('GAME_DEFAULT_END_SOUND', 3);

define('DAMPING_COEFF', 0.7);
define('SHOOTING_REDNESS_COEFF', 0.7);
define('POINTS_TO_BE_FOUND_LATER', 1000000);
define('DECIDING_VOTE_COEFF', 1.2);
// The rules say in which speeches colours can be left on record and how many, since the client follows them
// (753eea57, 2025-12-21). Before that it took them in any speech, and the rules had nothing to say about it.
define('ON_RECORD_RULES_SINCE', 1766448000); // 2025-12-23 00:00 UTC

// The condition a row of current_games under the alias $alias has to meet to be anything at all:
// a game of a table always does, the test game of a table (GAME_NUM_TEST) only for
// TEST_GAME_LIFETIME after it was opened - see include/constants.php. A test game left behind is
// thereby nothing to the broadcast long before the garbage collector gets to it, and the row is
// still there only for the collector, and for the moderator's list of unfinished games, to take.
function current_game_alive_sql($alias = 'g')
{
	$p = empty($alias) ? '' : $alias . '.';
	return '(' . $p . 'game_num <> ' . GAME_NUM_TEST . ' OR ' . $p . 'start_time > UNIX_TIMESTAMP() - ' . TEST_GAME_LIFETIME . ')';
}

class Game
{
	public $data;
	
	// false: update() keeps the issues of the game in game_issues, but does not tell the administrator about
	// them - for a script that saves many games at once and reports them itself.
	public $notify_admins = true;

	// true: the game is edited by hand (the game editor, game_edit.php, and the json editor), and what can not be
	// checked without knowing it is asked for - see check_tie(). The game screen and the scripts that save a game
	// again are not asked for what was not written down at the table.
	public $by_hand = false;

	function __construct($g, $feature_flags = GAME_FEATURE_MASK_MAFIARATINGS)
	{
		try
		{
			$this->data = NULL;
			if (is_numeric($g))
			{
				$row = Db::record(get_label('game'), 'SELECT json, feature_flags FROM games WHERE id = ?', (int)$g);
				$this->data = json_decode($row[0]);
				$feature_flags = (int)$row[1];
				if (isset($this->data->features))
				{
					$feature_flags = Game::leters_to_feature_flags($this->data->features);
				}
			}
			else if (is_string($g))
			{
				$this->data = json_decode($g);
				if (isset($this->data->features))
				{
					$feature_flags = Game::leters_to_feature_flags($this->data->features);
				}
			}
			else if ($g instanceof Game)
			{
				$this->data = clone $g->data;
			}
			else
			{
				$this->data = $g;
				if (isset($this->data->features))
				{
					$feature_flags = Game::leters_to_feature_flags($this->data->features);
				}
			}
			$this->flags = $feature_flags;
		}
		catch (Exception $e)
		{
			$this->data = NULL;
			if (isset($this->flags))
			{
				unset($this->flags);
			}
			throw $e;
		}
	}
	
	function get_rules()
	{
		if (isset($this->data->rules))
		{
			return $this->data->rules;
		}
		return DEFAULT_RULES;
	}
	
	private function set_issue($fix, $text, $fix_text)
	{
		if (empty($text))
		{
			return false;
		}
		
		$issue = $text;
		if ($fix)
		{
			$issue .= $fix_text;
		}
		
		if (isset($this->issues))
		{
			foreach ($this->issues as $p)
			{
				if ($p == $issue)
				{
					return $fix;
				}
			}
			$this->issues[] = $issue;
		}
		else
		{
			$this->issues = array($issue);
		}
		return $fix;
	}

	// An issue that can not be fixed without knowing what really happened at the table: it is reported, and the
	// game is left as it is. The check goes on - nothing is changed, so there is nothing to check again.
	private function report_issue($text)
	{
		$this->set_issue(false, $text . ' Nothing is changed: the game has to be corrected by hand.', '');
	}

	function check_game_result($fix = false)
	{
		$civ_count = 0;
		$sheriff_count = 0;
		$maf_count = 0;
		$don_count = 0;
		$alive_maf_count = 0;
		$alive_civ_count = 0;
		for ($i = 0; $i < 10; ++$i)
		{
			$player = $this->data->players[$i];
			if (isset($player->role))
			{
				switch ($player->role)
				{
					case 'sheriff':
						++$sheriff_count;
						if (!isset($player->death))
						{
							++$alive_civ_count;
						}
						break;
					case 'don':
						++$don_count;
						if (!isset($player->death))
						{
							++$alive_maf_count;
						}
						break;
					case 'maf':
						++$maf_count;
						if (!isset($player->death))
						{
							++$alive_maf_count;
						}
						break;
					case 'civ':
						++$civ_count;
						if (!isset($player->death))
						{
							++$alive_civ_count;
						}
						break;
					default:
						throw new Exc('Player ' . ($i + 1) . ' has invalid role "' . $player->role .  '". Role must be one of: "civ", "sheriff", "maf", or "don".');
				}
			}
			else
			{
				++$civ_count;
				if (!isset($player->death))
				{
					++$alive_civ_count;
				}
			}
			
			if (isset($player->death))
			{
				$death_round = -1;
				if (is_numeric($player->death))
				{
					$death_round = $player->death;
				}
				else if (is_object($player->death))
				{
					if (isset($player->death->round))
					{
						$death_round = $player->death->round;
					}
					else if ($this->set_issue($fix, 'Death round is not set for player ' . ($i + 1) . '.', ' Death rounds for all players are removed.'))
					{
						$this->remove_flags(GAME_FEATURE_FLAG_DEATH_ROUND);
						return false;
					}
				}
				
				if ($death_round >= 0)
				{
					++$death_round;
					if (isset($player->nominating) && count($player->nominating) > $death_round)
					{
						if ($this->set_issue($fix, 'Player ' . ($i + 1) . ' is nominating someone after they are dead.', ' Excess data is cut.'))
						{
							$player->nominating = array_slice($player->nominating, 0, $death_round);
							return false;
						}
					}
					if (isset($player->voting) && count($player->voting) > $death_round)
					{
						if ($this->set_issue($fix, 'Player ' . ($i + 1) . ' is voting for someone after they are dead.', ' Excess data is cut.'))
						{
							$player->voting = array_slice($player->voting, 0, $death_round);
							return false;
						}
					}
					// The shots go by nights, and the night of a round is the first thing in it: shooting[0] is night 1.
					// One who leaves the table in round r shoots in night r at the latest - it is $death_round - 1 here.
					// Where the death has its time, the round of the time is the one to go by: the old client wrote
					// the round of a kick out in a night as the one before it. Whether they left before or after the
					// shooting of that night is for check_shooting().
					$shooting_rounds = $death_round - 1;
					if (is_object($player->death) && isset($player->death->time) && is_object($player->death->time) && isset($player->death->time->round) && is_numeric($player->death->time->round))
					{
						$shooting_rounds = max((int)$player->death->time->round, 0);
					}
					if (isset($player->shooting) && count($player->shooting) > $shooting_rounds)
					{
						if ($this->set_issue($fix, 'Player ' . ($i + 1) . ' is shooting someone after they are dead.', ' Excess data is cut.'))
						{
							$player->shooting = array_slice($player->shooting, 0, $shooting_rounds);
							if (count($player->shooting) == 0)
							{
								unset($player->shooting);
							}
							return false;
						}
					}
				}
			}
			if (isset($player->legacy))
			{
				if (is_array($player->legacy))
				{
					$this->flags &= ~GAME_FEATURE_FLAG_SIMPLIFIED_LEGACY;
				}
				else
				{
					$this->flags &= ~GAME_FEATURE_FLAG_LEGACY;
				}
				
				if (($this->flags & (GAME_FEATURE_FLAG_DEATH | GAME_FEATURE_FLAG_DEATH_ROUND)) != 0)
				{
					if (isset($player->death))
					{
						$death_type = NULL;
						$death_round = -1;
						if (is_string($player->death))
						{
							$death_type = $player->death;
						}
						else if (is_numeric($player->death))
						{
							$death_round = $player->death;
						}
						else 
						{
							if (isset($player->death->type))
							{
								$death_type = $player->death->type;
							}
							if (isset($player->death->round))
							{
								$death_round = $player->death->round;
							}
						}
						
						if (
							$death_type != NULL && 
							$death_type != "night" && 
							$this->set_issue($fix, 'Player ' . ($i + 1) . ' was not killed in night. They can not leave legacy.', ' Player\'s legacy data is removed.'))
						{
							unset($player->legacy);
							return false;
						}
						
						if (
							$death_round > 1 && 
							$this->set_issue($fix, 'Player ' . ($i + 1) . ' was killed in round ' . $death_round . '. They can not leave legacy.', ' Player\'s legacy data is removed.'))
						{
							unset($player->legacy);
							return false;
							
						}
					}
				}
				else if ($this->set_issue($fix, 'Player ' . ($i + 1) . ' has to be dead to leave a legacy.', ' Player\'s legacy data is removed.'))
				{
					unset($player->legacy);
					return false;
				}
			}

			// A legacy names up to three players, each of them once (see gameSetLegacy() in js/src/game.js).
			// Naming oneself is allowed: it is the player's mistake, not the record's.
			if (isset($player->legacy) && is_array($player->legacy))
			{
				$legacy = array();
				foreach ($player->legacy as $num)
				{
					if (is_numeric($num) && !is_bool($num) && $num >= 1 && $num <= 10 && !in_array((int)$num, $legacy))
					{
						$legacy[] = (int)$num;
					}
				}
				if (count($legacy) != count($player->legacy))
				{
					if ($this->set_issue($fix, 'The legacy of player ' . ($i + 1) . ' ' . json_encode($player->legacy) . ' names a player twice or a number that is not a player.', ' Only the first of each player is kept.'))
					{
						if (count($legacy) > 0)
						{
							$player->legacy = $legacy;
						}
						else
						{
							unset($player->legacy);
						}
						return false;
					}
				}
				else if (count($legacy) > 3)
				{
					if ($this->set_issue($fix, 'The legacy of player ' . ($i + 1) . ' names ' . count($legacy) . ' players.', ' The last three are kept.'))
					{
						$player->legacy = array_slice($legacy, -3);
						return false;
					}
				}
			}

			if (
				isset($player->shooting) &&
				(!isset($player->role) || $player->role == 'civ' || $player->role == 'sheriff') &&
				$this->set_issue($fix, 'Player ' . ($i + 1) . ' can not shoot because they are red.', ' Player\'s shooting data is removed.'))
			{
				unset($player->shooting);
				return false;
			}
		}
		if ($civ_count != 6)
		{
			throw new Exc('This game has ' . $civ_count . ' civilians. Must be 6.');
		}
		if ($sheriff_count != 1)
		{
			throw new Exc('This game has ' . $sheriff_count . ' sheriffs. Must be 1.');
		}
		if ($maf_count != 2)
		{
			throw new Exc('This game has ' . $maf_count . ' mafs. Must be 2.');
		}
		if ($don_count != 1)
		{
			throw new Exc('This game has ' . $don_count . ' dons. Must be 1.');
		}
		
		if (!isset($this->data->winner))
		{
			if ($alive_maf_count == 0)
			{
				$this->data->winner = 'civ';
			}
			else if ($alive_maf_count >= $alive_civ_count)
			{
				$this->data->winner = 'maf';
			}
		}
		return true;
	}

	// Whether the winner agrees with who is left at the table, and the winner made to agree where it does not. It is
	// asked only where everybody who left the table was shot or voted out: a referee's decision - a kick out, four
	// warnings, giving up - may come after the game is over, and then it does not change the result (see
	// gamePlayerKickOut() in js/src/game.js). The town wins when no mafia is left; the mafia when they are as many as
	// the town, or one fewer when the night falls and the rules have the mafia win before it.
	private function check_winner($fix)
	{
		if (isset($this->data->endRound) && (!is_int($this->data->endRound) || $this->data->endRound < 0))
		{
			if ($this->set_issue($fix, 'The round the game ended in is not a round: ' . json_encode($this->data->endRound) . '.', ' It is removed.'))
			{
				unset($this->data->endRound);
				return false;
			}
			return true;
		}
		if (isset($this->data->winner) && $this->data->winner == 'tie')
		{
			$this->check_tie();
			return true;
		}
		if (!isset($this->data->winner) || ($this->data->winner != 'civ' && $this->data->winner != 'maf'))
		{
			return true;
		}
		$winner = $this->winner_by_who_is_left($alive_maf_count, $alive_civ_count);
		if ($winner === false)
		{
			return true;
		}

		$text = ($this->data->winner == 'civ' ? 'The town won' : 'The mafia won') . ', but ' . $alive_maf_count . ' of the mafia and ' . $alive_civ_count . ' of the town are left at the table.';
		if (is_null($winner))
		{
			$this->report_issue($text);
		}
		else if ($winner != $this->data->winner)
		{
			if ($this->set_issue($fix, $text, ' The winner is set to ' . ($winner == 'civ' ? 'the town.' : 'the mafia.')))
			{
				$this->data->winner = $winner;
				return false;
			}
		}
		return true;
	}

	// A tie is a game nobody won, and the game screen ends a game with it in two cases only (see _gameIsEnd() and
	// _gameCheckTie() in js/src/game.js): nobody is left of either team, or the mafia missed in a night after which
	// nobody has left the table for three rounds - in round 6, when the last to leave left in round 3 or before. The
	// round of that night is endRound: the game screen writes down the round the game ended in. A tie that is neither
	// is reported: whatever wrote it down, it was not the game played. The games written down before endRound was
	// are checked only for whether who left the table decided the game before; the game editor asks for it (see
	// $by_hand). Nothing is fixed: what the result really was is known only at the table.
	private function check_tie()
	{
		$deaths = $this->get_deaths_in_order();
		if ($deaths === NULL)
		{
			return;
		}

		$end_time = $this->get_game_end_time($winner);
		if ($end_time != NULL && $winner != 'tie')
		{
			$this->report_issue('The game is a tie, but it was over in round ' . $end_time->round . ': ' . ($winner == 'civ' ? 'the town won.' : 'the mafia won.'));
			return;
		}

		$tie_time = $this->get_tie_time();
		if ($tie_time == NULL)
		{
			if ($end_time == NULL && $this->by_hand)
			{
				$this->set_issue(false, 'The game is a tie, but the round it ended in is not set. A tie is when nobody has left the table for three rounds, and the mafia missed in the night of the round the game ended in.', '');
			}
			return;
		}
		if ($this->compare_gametimes($end_time, $tie_time) != 0)
		{
			return; // nobody is left of either team
		}

		$round = $tie_time->round;
		if ($round < 3)
		{
			$this->report_issue('The game is a tie in round ' . $round . ', but a tie can not come before round 3: it is when nobody has left the table for three rounds.');
			return;
		}
		$from = new stdClass();
		$from->round = $round - 2;
		$from->time = GAMETIME_SHOOTING;
		$to = new stdClass();
		$to->round = $round;
		$to->time = GAMETIME_NIGHT_END;
		foreach ($deaths as $death)
		{
			if ($this->compare_gametimes($from, $death->time) <= 0 && $this->compare_gametimes($death->time, $to) <= 0)
			{
				$this->report_issue('The game is a tie in round ' . $round . ', but player ' . $death->num . ' left the table in round ' . $death->time->round . ': a tie is when nobody has left the table for three rounds, and the mafia missed in the night of the round the game ended in.');
				return;
			}
		}
	}

	// Who won by who is left at the table - see check_winner(). 'civ', 'maf', NULL when who is left decides nothing
	// (the game was not over), or false when it can not be said: the deaths are not known well enough, or somebody
	// left by a referee's decision.
	function winner_by_who_is_left(&$alive_maf_count = 0, &$alive_civ_count = 0)
	{
		$alive_maf_count = 0;
		$alive_civ_count = 0;
		$needed = GAME_FEATURE_FLAG_DEATH | GAME_FEATURE_FLAG_DEATH_TYPE;
		if (($this->flags & $needed) != $needed || ($this->flags & GAME_FEATURE_FLAG_DEATH_FIRST_NIGHT_ONLY) != 0)
		{
			return false;
		}
		foreach ($this->data->players as $player)
		{
			if (!isset($player->death))
			{
				if (isset($player->role) && ($player->role == 'maf' || $player->role == 'don'))
				{
					++$alive_maf_count;
				}
				else
				{
					++$alive_civ_count;
				}
			}
			else if (!is_object($player->death) || !isset($player->death->type) || ($player->death->type != DEATH_TYPE_DAY && $player->death->type != DEATH_TYPE_NIGHT))
			{
				return false;
			}
		}

		if ($alive_maf_count == 0)
		{
			return 'civ';
		}
		if (
			$alive_maf_count >= $alive_civ_count ||
			($alive_civ_count == $alive_maf_count + 1 && get_rule($this->get_rules(), RULES_BLACK_WIN) == RULES_BLACK_WIN_BEFORE_NIGHT))
		{
			return 'maf';
		}
		return NULL;
	}

	// What the game editor (game_edit.php) shows beside what is entered: who speaks first, who was nominated and in
	// what order, who won each count of a voting, whom the shots killed, who was still at the table. It is worked
	// out here so that the rules of the game are known in one place only - the editor itself knows none of them.
	// The game may be broken - it is being edited - so a round that can not be worked out is left without it.
	function editor_info()
	{
		$info = new stdClass();
		$winner = $this->winner_by_who_is_left($alive_maf, $alive_civ);
		$info->winnerKnown = ($winner !== false);
		$info->winner = ($winner === false) ? NULL : $winner;
		$info->aliveMaf = $alive_maf;
		$info->aliveCiv = $alive_civ;

		$deaths = GAME_FEATURE_FLAG_DEATH | GAME_FEATURE_FLAG_DEATH_ROUND | GAME_FEATURE_FLAG_DEATH_TYPE;
		$deaths_known = ($this->flags & $deaths) == $deaths && ($this->flags & GAME_FEATURE_FLAG_DEATH_FIRST_NIGHT_ONLY) == 0;

		// The last round anything happened in. Unlike get_last_round() the deaths and the warnings count, and a
		// nomination or a vote in round r is round r and not r + 1.
		$last_round = 0;
		foreach ($this->data->players as $player)
		{
			foreach (array('nominating', 'voting') as $field)
			{
				if (isset($player->$field) && is_array($player->$field))
				{
					$last_round = max($last_round, count($player->$field) - 1);
				}
			}
			if (isset($player->shooting) && is_array($player->shooting))
			{
				$last_round = max($last_round, count($player->shooting));
			}
			foreach (array('don', 'sheriff', 'arranged') as $field)
			{
				if (isset($player->$field) && is_numeric($player->$field))
				{
					$last_round = max($last_round, (int)$player->$field);
				}
			}
			if (isset($player->death) && is_object($player->death))
			{
				if (isset($player->death->round) && is_numeric($player->death->round))
				{
					$last_round = max($last_round, (int)$player->death->round);
				}
				if (isset($player->death->time->round) && is_numeric($player->death->time->round))
				{
					$last_round = max($last_round, (int)$player->death->time->round);
				}
			}
			foreach (array('warnings', 'techFouls') as $field)
			{
				if (isset($player->$field) && is_array($player->$field))
				{
					foreach ($player->$field as $t)
					{
						if (is_object($t) && isset($t->round) && is_numeric($t->round))
						{
							$last_round = max($last_round, (int)$t->round);
						}
					}
				}
			}
		}
		$info->lastRound = $last_round;

		try
		{
			$this->init_votings(true);
		}
		catch (Throwable $e)
		{
			$this->votings = array();
		}

		$info->rounds = array();
		for ($round = 0; $round <= $last_round; ++$round)
		{
			$r = new stdClass();
			$r->round = $round;
			try
			{
				$r->firstSpeaker = $this->who_speaks_first($round);
				$r->nominees = $this->get_nominees($round, 0);

				// the winners of each count of the voting, and the vote to lift them all
				$counts = 0;
				$r->liftVotes = NULL;
				foreach ($this->data->players as $player)
				{
					if (isset($player->voting) && is_array($player->voting) && $round < count($player->voting) && !is_null($player->voting[$round]))
					{
						$v = $player->voting[$round];
						if (is_array($v))
						{
							$n = count($v);
							if ($n > 0 && is_bool($v[$n - 1]))
							{
								--$n;
								$r->liftVotes = (int)$r->liftVotes + ($v[$n] ? 1 : 0);
							}
							$counts = max($counts, $n);
						}
						else
						{
							$counts = max($counts, 1);
						}
					}
				}
				$r->counts = array();
				for ($k = 1; $k <= $counts; ++$k)
				{
					$r->counts[] = $this->get_nominees($round, $k);
				}

				// votedOut - who won the voting; out - who leaves the table by the votes, whatever the deaths say (the
				// same as the check of the votings: see single_winner_leaves())
				$r->killed = false;
				$r->votedOut = array();
				$r->out = array();
				if (isset($this->votings[$round]))
				{
					$voting = $this->votings[$round];
					$r->killed = isset($voting->killed) && $voting->killed;
					if (isset($voting->winner))
					{
						$r->votedOut = is_array($voting->winner) ? $voting->winner : array($voting->winner);
						if (!isset($voting->canceled) || !$voting->canceled)
						{
							if (is_numeric($voting->winner))
							{
								if ($r->killed || $this->single_winner_leaves($voting, $round))
								{
									$r->out = array((int)$voting->winner);
								}
							}
							else if ($r->killed)
							{
								$r->out = $voting->winner;
							}
						}
					}
				}
				$r->canceled = $this->is_voting_canceled($round);

				if ($round > 0 && ($this->flags & GAME_FEATURE_FLAG_SHOOTING) != 0)
				{
					$r->nightKill = $this->night_kill($round);
				}

				// who was at the table in the night (a shooter dying at the shooting still shoots) and in the day
				// (the one killed in the night is not)
				if ($deaths_known)
				{
					$night = new stdClass();
					$night->round = $round;
					$night->time = GAMETIME_SHOOTING;
					$day = new stdClass();
					$day->round = $round;
					$day->time = GAMETIME_NIGHT_KILL_SPEAKING;
					$r->aliveNight = array();
					$r->aliveDay = array();
					for ($i = 1; $i <= 10; ++$i)
					{
						// The one who did not die is at the table in every round - get_player_death_time() says they
						// left at the end of the last round anything is entered in, and a round is being entered.
						if (!isset($this->data->players[$i - 1]->death))
						{
							$r->aliveNight[] = $i;
							$r->aliveDay[] = $i;
							continue;
						}
						$death_time = $this->get_player_death_time($i);
						if (is_null($death_time) || !isset($death_time->round) || $this->compare_gametimes($death_time, $night) >= 0)
						{
							$r->aliveNight[] = $i;
						}
						if (is_null($death_time) || !isset($death_time->round) || $this->compare_gametimes($death_time, $day) >= 0)
						{
							$r->aliveDay[] = $i;
						}
					}
				}
			}
			catch (Throwable $e)
			{
				$r->error = $e->getMessage();
			}
			$info->rounds[] = $r;
		}
		return $info;
	}
	
	function check_deaths($fix = false)
	{
		if (($this->flags & GAME_FEATURE_FLAG_DEATH) == 0)
		{
			return true;
		}
		
		for ($i = 0; $i < 10; ++$i)
		{
			$player = $this->data->players[$i];
			if (isset($player->death))
			{
				$death_type = '';
				$death_round = -1;
				$death_time = NULL;
				
				if (is_string($player->death))
				{
					$death_type = $player->death;
				}
				else if (is_numeric($player->death))
				{
					$death_round = $player->death;
				}
				else if (is_object($player->death))
				{
					if (isset($player->death->type))
					{
						$death_type = $player->death->type;
					}
					if (isset($player->death->round))
					{
						$death_round = $player->death->round;
					}
					if (isset($player->death->time))
					{
						$death_time = $player->death->time;
					}
				}
				
				if (
					$death_type == NULL && 
					($this->flags & GAME_FEATURE_FLAG_DEATH_TYPE) != 0 &&
					$this->set_issue($fix, 'Death type is not set for player ' . ($i + 1) . '.', ' Death type info for all players is removed.'))
				{
					$this->remove_flags(GAME_FEATURE_FLAG_DEATH_TYPE);
					return false;
				}
				
				if (
					$death_round < 0 &&
					($this->flags & GAME_FEATURE_FLAG_DEATH_ROUND) != 0 &&
					$this->set_issue($fix, 'Death round is not set for player ' . ($i + 1) . '.', ' Death round info for all players is removed.'))
				{
					$this->remove_flags(GAME_FEATURE_FLAG_DEATH_ROUND);
					return false;
				}
				
				switch ($death_type)
				{
					case '':
					case DEATH_TYPE_WARNINGS:
					case DEATH_TYPE_TECH_FOULS:
						break;
					case DEATH_TYPE_GIVE_UP:
					case DEATH_TYPE_KICK_OUT:
					case DEATH_TYPE_TEAM_KICK_OUT:
						if ($death_time != NULL)
						{
							$issue = $this->check_gametime($death_time);
							if (
								$issue != NULL &&
								$this->set_issue($fix, 'Player ' . ($i + 1) . ' death time is incorect: ' . $issue, ' Kill time info for all players is removed.'))
							{
								$this->remove_flags(GAME_FEATURE_FLAG_DEATH_TIME);
								return false;
							}
						}
						else if ($this->flags & GAME_FEATURE_FLAG_DEATH_TIME)
						{
							if ($this->set_issue($fix, 'Death time is not set for player ' . ($i + 1) . '.', ' Kill time info for all players is removed.'))
							{
								$this->remove_flags(GAME_FEATURE_FLAG_DEATH_TIME);
								return false;
							}
						}
						break;
					case DEATH_TYPE_NIGHT:
						if ($death_round == 0)
						{
							if ($this->set_issue($fix, 'Player ' . ($i + 1) . ' was shot in night 0. This is not possible.', ' Death round info for all players is removed.'))
							{
								$this->remove_flags(GAME_FEATURE_FLAG_DEATH_ROUND);
								return false;
							}
						}
						else if ($death_round > 0 && ($this->flags & GAME_FEATURE_FLAG_SHOOTING) != 0)
						{
							$gametime = new stdClass();
							$gametime->time = GAMETIME_SHOOTING;
							$gametime->round = $death_round;
							for ($j = 0; $j < 10; ++$j)
							{
								$p = $this->data->players[$j];
								if (!isset($p->role))
								{
									continue;
								}
								
								if ($p->role != 'don' && $p->role != 'maf')
								{
									continue;
								}

								if ($this->compare_gametimes($gametime, $this->get_player_death_time($j + 1)) >= 0)
								{
									continue;
								}
								
								if (!isset($p->shooting))
								{
									if ($this->set_issue($fix, 'Shooting is not set for player ' . ($j + 1) . '.', ' Shooting is created.'))
									{
										$p->shooting = array();
										for ($k = 0; $k < $death_round; ++$k)
										{
											$p->shooting[] = NULL;
										}
										$p->shooting[$death_round - 1] = $i + 1;
										return false;
									}
								}
								else if (count($p->shooting) < $death_round)
								{
									if ($this->set_issue($fix, 'No shooting for player ' . ($j + 1) . ' in round ' . $death_round . '.', ' Shooting is created.'))
									{
										for ($k = count($p->shooting); $k < $death_round; ++$k)
										{
											$p->shooting[] = NULL;
										}
										$p->shooting[$death_round - 1] = $i + 1;
										return false;
									}
								}
								else if ($p->shooting[$death_round - 1] != $i + 1)
								{
									if ($this->set_issue($fix, 'Wrong shooting to player ' . ($i + 1) . ' in round ' . $death_round . ' for player ' . ($j + 1) . '. Because player ' . ($i + 1) . ' was shot in night ' . $death_round . '.', ' Shooting is set to the right value.'))
									{
										$p->shooting[$death_round - 1] = $i + 1;
										return false;
									}
								}
							}
						}
						break;
					case DEATH_TYPE_DAY:
						if ($death_round >= 0 && $death_round < count($this->votings))
						{
							$voting = $this->votings[$death_round];
							if ($voting != NULL)
							{
								if (isset($voting->killed) && $voting->killed)
								{
									if (isset($voting->winner))
									{
										if (is_array($voting->winner))
										{
											$killed = false;
											foreach ($voting->winner as $winner)
											{
												if ($i + 1 == $winner)
												{
													$killed = true;
													break;
												}
											}
										}
										else
										{
											$killed = ($i + 1 == $voting->winner);
										}
										
										if (!$killed)
										{
											if ($this->set_issue($fix, 'Player ' . ($i + 1) . ' is specified as voted out in round ' . $death_round . '. But accordiong to the voting info, another player was voted out.', ' All votings are removed.'))
											{
												$this->remove_flags(GAME_FEATURE_FLAG_VOTING);
												return false;
											}
										}
									}
								}
								else if (
									($this->flags & GAME_FEATURE_FLAG_VOTING) != 0 &&
									$this->set_issue($fix, 'Player ' . ($i + 1) . ' is specified as voted out in round ' . $death_round . '. But accordiong to the voting info, no one was voted out in this round.', ' All votings are removed.'))
								{
									$this->remove_flags(GAME_FEATURE_FLAG_VOTING);
									return false;
									
								}
							}
						}
						break;
					default:
						throw new Exc(
							'Player ' . ($i + 1) . ' has invalid death type "' . $death_type . '". Death type must be one of: "' . 
							DEATH_TYPE_DAY . '", "' . DEATH_TYPE_NIGHT . '", "' . DEATH_TYPE_WARNINGS . '", "' . DEATH_TYPE_TECH_FOULS . '", "' . 
							DEATH_TYPE_KICK_OUT . '", "' . DEATH_TYPE_TEAM_KICK_OUT . '", or "' . DEATH_TYPE_GIVE_UP . '".');
				}
			}
		}
		return true;
	}
	
	function check_nominations($fix = false)
	{
		if (($this->flags & GAME_FEATURE_FLAG_NOMINATING) == 0)
		{
			return true;
		}
		
		$speech_time = new stdClass();
		for ($i = 0; $i < 10; ++$i)
		{
			$player = $this->data->players[$i];
			if (!isset($player->nominating))
			{
				continue;
			}
			
			$death_time = $this->get_player_death_time($i + 1, true);
			$speech_time->round = count($player->nominating) - 1;
			$speech_time->time = GAMETIME_SPEAKING;
			$speech_time->speaker = $i + 1;
			if ($death_time != NULL && $speech_time->round >= 0 && $this->compare_gametimes($death_time, $speech_time) < 0)
			{
				// In 2010 and 2011 we allowed the player who was killed in night to nominate. This rule does not exist any more. 1420070400 is January 1 2015
				if ($this->data->startTime > 1420070400 || $death_time->time != GAMETIME_NIGHT_KILL_SPEAKING) 
				{
					if ($this->set_issue($fix, 'Player ' . ($i + 1) . ' was dead when they nominated player ' . $player->nominating[$speech_time->round] . ' in round ' . $speech_time->round . '.', ' Nomination is removed.'))
					{
						do
						{
							$player->nominating[$speech_time->round] = NULL;
							--$speech_time->round;
						}
						while ($speech_time->round >= 0 && $this->compare_gametimes($death_time, $speech_time) < 0);
						$player->nominating = Game::cut_ending_nulls($player->nominating);
						return false;
					}
				}
			}
			
			for ($speech_time->round = 0; $speech_time->round < count($player->nominating); ++$speech_time->round)
			{
				$nom = $player->nominating[$speech_time->round];
				if ($nom == NULL)
				{
					continue;
				}
				
				$nominated_player_death_time = $this->get_player_death_time($nom);
				if ($nominated_player_death_time != NULL && $this->compare_gametimes($nominated_player_death_time, $speech_time) < 0)
				{
					if ($this->set_issue($fix, 'Player ' . ($i + 1) . ' nominated dead player ' . $nom . ' in round ' . $speech_time->round . '.', ' Nomination is removed.'))
					{
						$player->nominating[$speech_time->round] = NULL;
						$player->nominating = Game::cut_ending_nulls($player->nominating);
						return false;
					}
				}
			}
		}
		return true;
	}

	// When a player who left the table was gone from it, as the end of the game is judged by: those who left in a day
	// left by its voting, at its end, all together - whoever was voted first; the one shot in a night leaves when the
	// night is over - the don and the sheriff check after the shot. The others - see get_player_death_time().
	private function get_leaving_time($player_num)
	{
		$player = $this->data->players[$player_num - 1];
		if (isset($player->death) && is_object($player->death) && isset($player->death->type) &&
			($player->death->type == DEATH_TYPE_DAY || $player->death->type == DEATH_TYPE_NIGHT))
		{
			if (!isset($player->death->round))
			{
				return NULL;
			}
			$time = new stdClass();
			$time->round = $player->death->round;
			$time->time = ($player->death->type == DEATH_TYPE_DAY ? GAMETIME_VOTING_KILL_ALL : GAMETIME_NIGHT_END);
			return $time;
		}
		return $this->get_player_death_time($player_num);
	}

	// Who left the table and when, in the order they left: the number of the player, the time (see get_leaving_time()),
	// whether of the mafia, whether the team lost by it. A referee's decision taken when the game was already over - at
	// the end of the game - is not among them. NULL when the deaths are not known well enough to say it.
	private function get_deaths_in_order()
	{
		$needed = GAME_FEATURE_FLAG_DEATH | GAME_FEATURE_FLAG_DEATH_ROUND | GAME_FEATURE_FLAG_DEATH_TYPE;
		if (($this->flags & $needed) != $needed || ($this->flags & GAME_FEATURE_FLAG_DEATH_FIRST_NIGHT_ONLY) != 0)
		{
			return NULL;
		}

		$deaths = array();
		for ($i = 0; $i < 10; ++$i)
		{
			$player = $this->data->players[$i];
			if (!isset($player->death))
			{
				continue;
			}
			if (!is_object($player->death) || !isset($player->death->type))
			{
				return NULL;
			}
			$time = $this->get_leaving_time($i + 1);
			if ($time == NULL || !isset($time->round) || !isset($time->time) ||
				($time->time == GAMETIME_SPEAKING && !isset($time->speaker)) ||
				($time->time == GAMETIME_VOTING && !isset($time->votingRound)))
			{
				return NULL;
			}
			if ($time->time == GAMETIME_END)
			{
				continue;
			}
			$death = new stdClass();
			$death->num = $i + 1;
			$death->time = $time;
			$death->maf = isset($player->role) && ($player->role == 'maf' || $player->role == 'don');
			$death->team = ($player->death->type == DEATH_TYPE_TEAM_KICK_OUT);
			$deaths[] = $death;
		}

		$game = $this;
		usort($deaths, function($d1, $d2) use ($game) { return $game->compare_gametimes($d1->time, $d2->time); });
		return $deaths;
	}

	// When a tie came, as the game screen says - see check_tie(): the don's turn of the night of round endRound, where
	// the mafia missed. NULL when the game is no tie, or does not say the round it ended in.
	private function get_tie_time()
	{
		if (!isset($this->data->winner) || $this->data->winner != 'tie' || !isset($this->data->endRound) || !is_int($this->data->endRound) || $this->data->endRound < 0)
		{
			return NULL;
		}
		$time = new stdClass();
		$time->round = $this->data->endRound;
		$time->time = GAMETIME_DON;
		return $time;
	}

	// When the game was over: the moment the one whose leaving decided it left the table - no mafia is left, the
	// mafia are as many as the town, a team is kicked out - or the next night, when the rules have the mafia win
	// before it being one fewer; or the tie, when it came before any of them (see get_tie_time()). A referee's
	// decision may come after that (see check_winner()), so it is the first such moment and not the last death.
	// $winner is who won by it: 'civ', 'maf' or 'tie' - nobody is left of either team, or the tie of the game screen.
	// NULL when it can not be said: the deaths are not known well enough, or the game was not decided at the table.
	private function get_game_end_time(&$winner = NULL)
	{
		$winner = NULL;
		$deaths = $this->get_deaths_in_order();
		if ($deaths === NULL)
		{
			return NULL;
		}

		$before_night = (get_rule($this->get_rules(), RULES_BLACK_WIN) == RULES_BLACK_WIN_BEFORE_NIGHT);
		$maf_count = 3;
		$civ_count = 7;
		$count = count($deaths);
		$end_time = NULL;
		for ($i = 0; $i < $count; ++$i)
		{
			$death = $deaths[$i];
			if ($death->maf)
			{
				--$maf_count;
			}
			else
			{
				--$civ_count;
			}
			if ($death->team)
			{
				$end_time = $death->time;
				$winner = $death->maf ? 'civ' : 'maf';
				break;
			}

			// Those who left at the same moment - all the nominees of a voting that raised them all - are counted together.
			if ($i + 1 < $count && $this->compare_gametimes($death->time, $deaths[$i + 1]->time) == 0)
			{
				continue;
			}
			if ($maf_count == 0)
			{
				$end_time = $death->time;
				$winner = ($civ_count == 0 ? 'tie' : 'civ');
				break;
			}
			if ($maf_count >= $civ_count)
			{
				$end_time = $death->time;
				$winner = 'maf';
				break;
			}
			if ($before_night && $civ_count == $maf_count + 1)
			{
				// it is over when the night falls - unless somebody else leaves before it
				$night_time = new stdClass();
				$night_time->round = $death->time->round + 1;
				$night_time->time = GAMETIME_NIGHT_START;
				if ($i + 1 >= $count || $this->compare_gametimes($deaths[$i + 1]->time, $night_time) >= 0)
				{
					$end_time = $night_time;
					$winner = 'maf';
					break;
				}
			}
		}

		$tie_time = $this->get_tie_time();
		if ($tie_time != NULL && ($end_time == NULL || $this->compare_gametimes($tie_time, $end_time) < 0))
		{
			$end_time = $tie_time;
			$winner = 'tie';
		}
		return $end_time;
	}

	// Nothing is played after the game is over: nobody is voted out or shot, nominates, votes or checks. What is
	// written down after it did not happen at the table, or should not have - it is cut off. Game 1252 had the votes
	// of a day whose mafioso had left on the fourth warning in a speech before the voting (the old game client wrote
	// a vote for the last nominee for everybody); in game 6638 the mafia were as many as the town after night 3, and
	// the game went on to vote a mafioso out in day 3 and to shoot in night 4. A referee's decision - warnings, a kick
	// out, giving up - may come after the end, and is left.
	function check_after_game_end($fix = false)
	{
		$end_time = $this->get_game_end_time();
		if ($end_time == NULL)
		{
			return true;
		}

		for ($i = 0; $i < 10; ++$i)
		{
			$player = $this->data->players[$i];
			if (!isset($player->death) || !is_object($player->death) || !isset($player->death->type) || !isset($player->death->round))
			{
				continue;
			}
			$type = $player->death->type;
			if ($type == DEATH_TYPE_DAY)
			{
				$text = ' was voted out';
			}
			else if ($type == DEATH_TYPE_NIGHT)
			{
				$text = ' was shot';
			}
			else
			{
				continue;
			}
			// The one shot is dead if the shot was made before the end, even if the game was over before the morning came.
			$death_time = ($type == DEATH_TYPE_NIGHT ? $this->get_player_death_time($i + 1) : $this->get_leaving_time($i + 1));
			if ($death_time != NULL && $this->compare_gametimes($end_time, $death_time) < 0 &&
				$this->set_issue($fix, 'Player ' . ($i + 1) . $text . ' in round ' . $player->death->round . ' after the game was over.', ' The player is alive.'))
			{
				unset($player->death);
				if (isset($player->legacy))
				{
					unset($player->legacy);
				}
				return false;
			}
		}

		if ($this->flags & GAME_FEATURE_FLAG_SHOOTING)
		{
			// shooting[0] is the shot of night 1, which is in round 1 - see check_shooting()
			$shooting_time = new stdClass();
			$shooting_time->time = GAMETIME_SHOOTING;
			for ($i = 0; $i < 10; ++$i)
			{
				$player = $this->data->players[$i];
				if (!isset($player->shooting) || !is_array($player->shooting))
				{
					continue;
				}
				for ($night = 0; $night < count($player->shooting); ++$night)
				{
					$shooting_time->round = $night + 1;
					if ($player->shooting[$night] === NULL || $this->compare_gametimes($end_time, $shooting_time) >= 0)
					{
						continue;
					}
					if ($this->set_issue($fix, 'Player ' . ($i + 1) . ' shot in night ' . ($night + 1) . ' after the game was over.', ' Shots are removed.'))
					{
						if ($night == 0)
						{
							unset($player->shooting);
						}
						else
						{
							$player->shooting = Game::cut_ending_nulls(array_slice($player->shooting, 0, $night));
						}
						return false;
					}
					break;
				}
			}
		}

		$checks = array();
		if ($this->flags & GAME_FEATURE_FLAG_DON_CHECKS)
		{
			$checks['don'] = GAMETIME_DON;
		}
		if ($this->flags & GAME_FEATURE_FLAG_SHERIFF_CHECKS)
		{
			$checks['sheriff'] = GAMETIME_SHERIFF;
		}
		foreach ($checks as $field => $time)
		{
			$check_time = new stdClass();
			$check_time->time = $time;
			for ($i = 0; $i < 10; ++$i)
			{
				$player = $this->data->players[$i];
				if (!isset($player->$field) || !is_numeric($player->$field))
				{
					continue;
				}
				$check_time->round = (int)$player->$field;
				if ($this->compare_gametimes($end_time, $check_time) < 0 &&
					$this->set_issue($fix, 'The ' . $field . ' checked player ' . ($i + 1) . ' in night ' . $check_time->round . ' after the game was over.', ' The check is removed.'))
				{
					unset($player->$field);
					return false;
				}
			}
		}

		if ($this->flags & GAME_FEATURE_FLAG_NOMINATING)
		{
			$speech_time = new stdClass();
			$speech_time->time = GAMETIME_SPEAKING;
			for ($i = 0; $i < 10; ++$i)
			{
				$player = $this->data->players[$i];
				if (!isset($player->nominating) || !is_array($player->nominating))
				{
					continue;
				}

				$speech_time->speaker = $i + 1;
				for ($speech_time->round = 0; $speech_time->round < count($player->nominating); ++$speech_time->round)
				{
					$nom = $player->nominating[$speech_time->round];
					if ($nom != NULL && $this->compare_gametimes($end_time, $speech_time, true) < 0 &&
						$this->set_issue($fix, 'Player ' . ($i + 1) . ' nominated player ' . $nom . ' in round ' . $speech_time->round . ' after the game was over.', ' Nomination is removed.'))
					{
						$player->nominating[$speech_time->round] = NULL;
						$player->nominating = Game::cut_ending_nulls($player->nominating);
						return false;
					}
				}
			}
		}

		if ($this->flags & GAME_FEATURE_FLAG_VOTING)
		{
			// The voting of a round is after the end when the game was over before the hands went up in it.
			$end_int = Game::gametime_to_int($end_time->time);
			$voting_int = Game::gametime_to_int(GAMETIME_VOTING);
			for ($i = 0; $i < 10; ++$i)
			{
				$player = $this->data->players[$i];
				if (!isset($player->voting) || !is_array($player->voting))
				{
					continue;
				}

				for ($round = 0; $round < count($player->voting); ++$round)
				{
					if ($player->voting[$round] === NULL || $end_time->round > $round || ($end_time->round == $round && $end_int >= $voting_int))
					{
						continue;
					}
					if ($this->set_issue($fix, 'Player ' . ($i + 1) . ' voted in round ' . $round . ' after the game was over.', ' Votes are removed.'))
					{
						if ($round == 0)
						{
							unset($player->voting);
						}
						else
						{
							$player->voting = Game::cut_ending_nulls(array_slice($player->voting, 0, $round));
						}
						return false;
					}
					break;
				}
			}
		}
		return true;
	}

	function check_shooting($fix = false)
	{
		if (($this->flags & GAME_FEATURE_FLAG_SHOOTING) == 0)
		{
			return true;
		}
		
		$shooting_time = new stdClass();
		$shooting_time->time = GAMETIME_SHOOTING;
		for ($i = 0; $i < 10; ++$i)
		{
			$player = $this->data->players[$i];
			if (!isset($player->shooting))
			{
				continue;
			}
			
			if (!isset($player->role) || ($player->role != 'maf' && $player->role != 'don'))
			{
				if ($this->set_issue($fix, 'Player ' . ($i + 1) . ' is not mafia but they were shooting.', ' Shots are removed.'))
				{
					unset($player->shooting);
					return false;
				}
			}
			
			// shooting[0] is the shot of night 1, which is in round 1 - see get_shots(). The one shot in a night still
			// shoots in it: their death is at the shooting, not before it.
			$death_time = $this->get_player_death_time($i + 1);
			if ($death_time != NULL)
			{
				$shooting_time->round = count($player->shooting);
				if ($shooting_time->round > 0 && $this->compare_gametimes($death_time, $shooting_time) < 0)
				{
					if ($this->set_issue($fix, 'Player ' . ($i + 1) . ' was dead when they shot' . (is_null($player->shooting[$shooting_time->round - 1]) ? '' : ' player ' . $player->shooting[$shooting_time->round - 1]) . ' in night ' . $shooting_time->round . '.', ' Shot is removed.'))
					{
						do
						{
							$player->shooting[$shooting_time->round - 1] = NULL;
							--$shooting_time->round;
						}
						while ($shooting_time->round > 0 && $this->compare_gametimes($death_time, $shooting_time) < 0);
						$player->shooting = Game::cut_ending_nulls($player->shooting);
						return false;
					}
				}
			}
		}
		return true;
	}
	
	private function check_vote($fix, $voter_num, $voter_death_time, $voted_num, $voting_time)
	{
		if ($this->is_voting_canceled($voting_time->round) == GAME_YES)
		{
			return true; // not a bare return: NULL is taken for "fixed, check again", and the checks after this one were never made
		}

		$voting_time->nominee = $voted_num;
		// Check that voter was alive during voting
		if ($voter_death_time != NULL && $this->compare_gametimes($voter_death_time, $voting_time) < 0)
		{
			if ($this->set_issue($fix, 'Player ' . $voter_num . ' was dead when they were voting for ' . $voting_time->nominee . ' in round ' . $voting_time->round . '.', ' Votes are removed.'))
			{
				$player = $this->data->players[$voter_num - 1];
				$v = $player->voting[$voting_time->round];
				if (is_array($v))
				{
					for ($i = 0; $i < count($v); ++$i)
					{
						if ($v[$i] == $voted_num)
						{
							break;
						}
					}
					if ($i == 0)
					{
						if ($voting_time->round == 0)
						{
							unset($player->voting);
						}
						else
						{
							$player->voting = array_slice($player->voting, 0, $voting_time->round);
						}
					}
					else if ($i < count($v))
					{
						$player->voting[$voting_time->round] = array_slice($v, 0, $i);
						if ($voting_time->round + 1 < count($v))
						{
							$player->voting = array_slice($player->voting, 0, $voting_time->round + 1);
						}
					}
				}
				else if ($voting_time->round == 0)
				{
					unset($player->voting);
				}
				else
				{
					$player->voting = array_slice($player->voting, 0, $voting_time->round);
				}
				return false;
			}
		}
		
		// Check that voted player was alive during voting
		$voted_player_death_time = $this->get_player_death_time($voting_time->nominee);
		if ($voted_player_death_time != NULL && $this->compare_gametimes($voted_player_death_time, $voting_time) < 0)
		{
			if ($this->set_issue($fix, 'Player ' . $voter_num . ' voted for dead player ' . $voting_time->nominee . ' in round ' . $voting_time->round . '.', ' All voting are removed.'))
			{
				$this->remove_flags(GAME_FEATURE_FLAG_VOTING);
				return false;
			}
		}
		
		// Check that voted player was nominated
		if ($this->flags & GAME_FEATURE_FLAG_NOMINATING)
		{
			$nominated = false;
			for ($i = 0; $i < 10; ++$i)
			{
				$player = $this->data->players[$i];
				if (isset($player->nominating) && $voting_time->round < count($player->nominating) && $player->nominating[$voting_time->round] == $voting_time->nominee)
				{
					$nominated = true;
					break;
				}
			}
			if (!$nominated && $this->set_issue($fix, 'Player ' . $voter_num . ' voted for player ' . $voting_time->nominee . ', who is not nominated in round ' . $voting_time->round . '.', ' All nominations are removed.'))
			{
				$this->remove_flags(GAME_FEATURE_FLAG_NOMINATING);
				return false;
			}
		}
		return true;
	}
	
	private function check_voted_out($fix, $player_num, $round)
	{
		$player = $this->data->players[$player_num - 1];
		if (!isset($player->death))
		{
			if ($this->set_issue($fix, 'Player was voted out in round ' . $round . ' but is not dead.', ' All votings are removed.'))
			{
				$this->remove_flags(GAME_FEATURE_FLAG_VOTING);
				return false;
			}
		}
		else if (is_numeric($player->death))
		{
			if (
				$player->death != $round &&
				$this->set_issue($fix, 'Player was voted out in round ' . $round . ' but was dead in round ' . $player->death . '.', ' All votings are removed.'))
			{
				$this->remove_flags(GAME_FEATURE_FLAG_VOTING);
				return false;
			}
		}
		else if (is_string($player->death))
		{
			if (
				$player->death == DEATH_TYPE_NIGHT &&
				$this->set_issue($fix, 'Player was voted out in round ' . $round . ' but was dead by ' . $player->death . '.', ' All votings are removed.'))
			{
				$this->remove_flags(GAME_FEATURE_FLAG_VOTING);
				return false;
			}
		}
		else
		{
			if (
				$player->death->round != $round &&
				$this->set_issue($fix, 'Player was voted out in round ' . $round . ' but was dead in round ' . $player->death->round . '.', ' All votings are removed.'))
			{
				$this->remove_flags(GAME_FEATURE_FLAG_VOTING);
				return false;
			}
			if (
				$player->death->type == DEATH_TYPE_NIGHT &&
				$this->set_issue($fix, 'Player was voted out in round ' . $round . ' but was dead by ' . $player->death->type . '.', ' All votings are removed.'))
			{
				$this->remove_flags(GAME_FEATURE_FLAG_VOTING);
				return false;
			}
		}
		return true;
	}
	
	// The last nominee of the count $voting_round in the round, and the moment the hand is put up for them.
	private function last_nominee_time($round, $voting_round)
	{
		$noms = $this->get_nominees($round, $voting_round);
		if (count($noms) == 0)
		{
			return NULL;
		}
		$t = new stdClass();
		$t->round = $round;
		$t->time = GAMETIME_VOTING;
		$t->votingRound = $voting_round;
		$t->nominee = $noms[count($noms) - 1];
		return $t;
	}

	// Who was voted out in the round: the players who died by the day in it. NULL when the deaths of
	// the game do not tell it.
	private function voted_out_players($round)
	{
		$need = GAME_FEATURE_FLAG_DEATH | GAME_FEATURE_FLAG_DEATH_ROUND | GAME_FEATURE_FLAG_DEATH_TYPE;
		if (($this->flags & $need) != $need || ($this->flags & GAME_FEATURE_FLAG_DEATH_FIRST_NIGHT_ONLY))
		{
			return NULL;
		}
		$result = array();
		for ($i = 0; $i < 10; ++$i)
		{
			$player = $this->data->players[$i];
			if (!isset($player->death))
			{
				continue;
			}
			if (!is_object($player->death))
			{
				return NULL; // an old record: the round and the type are not both there
			}
			if (isset($player->death->type) && $player->death->type == DEATH_TYPE_DAY)
			{
				if (!isset($player->death->round))
				{
					return NULL;
				}
				if ($player->death->round == $round)
				{
					$result[] = $i + 1;
				}
			}
			else if (
				// voted out, and gave up or was kicked out in their own last speech
				isset($player->death->time->time) && $player->death->time->time == GAMETIME_DAY_KILL_SPEAKING &&
				isset($player->death->time->round) && $player->death->time->round == $round &&
				isset($player->death->time->speaker) && $player->death->time->speaker == $i + 1)
			{
				$result[] = $i + 1;
			}
		}
		return $result;
	}

	// The vote of a player who did not put their hand up in the round, in every count the others voted
	// in while the player was still at the table. By the rules it goes to the last nominee, but only
	// when that does not change the result written down: a revote after the count means a split; with
	// no more counts the one voted out must win it, and when nobody was voted out it was a split again.
	// If the last nominee breaks it, the vote goes to the one who was voted out, or to whoever keeps the
	// split. Each count is worked out with this vote already in the counts before it, as at the table. A
	// vote to raise all of the split players (true/false at the end) is given as false, against.
	private function give_vote_to_last_nominee($player_index, $round, $death_time)
	{
		$text = ''; // who the votes went to, for the issue
		$counts = 1;
		$kill_all = false;
		$next_votes = array(); // what the others voted for in each count
		for ($i = 0; $i < 10; ++$i)
		{
			$p = $this->data->players[$i];
			if ($i == $player_index || !isset($p->voting) || $round >= count($p->voting) || is_null($p->voting[$round]))
			{
				continue;
			}
			$v = $p->voting[$round];
			if (!is_array($v))
			{
				$v = array($v);
			}
			$n = count($v);
			if ($n > 0 && is_bool($v[$n - 1]))
			{
				$kill_all = true;
				--$n;
			}
			$counts = max($counts, $n);
			for ($j = 0; $j < $n; ++$j)
			{
				if (is_numeric($v[$j]))
				{
					$next_votes[$j][] = (int)$v[$j];
				}
			}
		}
		$voted_out = $this->voted_out_players($round);

		$player = $this->data->players[$player_index];
		if (!isset($player->voting) || !is_array($player->voting))
		{
			$player->voting = array();
		}
		while (count($player->voting) <= $round)
		{
			$player->voting[] = NULL;
		}

		$votes = array();
		for ($j = 0; $j < $counts; ++$j)
		{
			$t = $this->last_nominee_time($round, $j);
			if (is_null($t) || ($death_time != NULL && $this->compare_gametimes($death_time, $t) < 0))
			{
				$kill_all = false; // they were not there to the end of the voting
				break;
			}

			// What the count has to end in. $winner: the only one with most votes; $split: a split
			// between these (all of them are among the split players). Neither: nothing is known.
			$winner = NULL;
			$split = NULL;
			if ($j + 1 < $counts)
			{
				$split = isset($next_votes[$j + 1]) ? array_unique($next_votes[$j + 1]) : array();
			}
			else if ($kill_all)
			{
				$split = array();
			}
			else if (!is_null($voted_out))
			{
				if (count($voted_out) == 1)
				{
					$winner = $voted_out[0];
				}
				else
				{
					$split = $voted_out; // nobody, or several raised together
				}
			}

			$noms = $this->get_nominees($round, $j);
			$candidates = array($t->nominee);
			if (!is_null($winner))
			{
				$candidates[] = $winner;
			}
			for ($k = count($noms) - 1; $k >= 0; --$k)
			{
				$candidates[] = $noms[$k];
			}

			$chosen = $t->nominee;
			foreach ($candidates as $c)
			{
				$player->voting[$round] = array_merge($votes, array($c));
				$result = $this->get_nominees($round, $j + 1);
				if (!is_null($winner))
				{
					$ok = (count($result) == 1 && $result[0] == $winner);
				}
				else if (!is_null($split))
				{
					$ok = (count($result) > 1 && count(array_diff($split, $result)) == 0);
				}
				else
				{
					$ok = true;
				}
				if ($ok)
				{
					$chosen = $c;
					break;
				}
			}
			$votes[] = $chosen;
			$player->voting[$round] = $votes;
			$text .= ($j == 0 ? '' : ', ') . $chosen;
			if ($chosen != $t->nominee)
			{
				$text .= ' (not the last nominee ' . $t->nominee . ': that would change the result written down)';
			}
		}
		if ($kill_all)
		{
			$votes[] = false;
			$text .= ', and against raising all';
		}
		$player->voting[$round] = (count($votes) == 1 && $counts == 1) ? $votes[0] : $votes;
		return $text;
	}

	function check_voting($fix = false)
	{
		if (($this->flags & GAME_FEATURE_FLAG_VOTING) == 0)
		{
			return true;
		}
		
		for ($i = 0; $i < 10; ++$i)
		{
			$player = $this->data->players[$i];
			$death_time = $this->get_player_death_time($i + 1, true);
			$voting_time = new stdClass();
			$voting_time->time = GAMETIME_VOTING;
			$voting_time->votingRound = 0;
			for ($voting_time->round = 0; $this->compare_gametimes($death_time, $voting_time) >= 0; ++$voting_time->round)
			{
				if (isset($player->voting) && $voting_time->round < count($player->voting) && $player->voting[$voting_time->round] != NULL)
				{
					// player was alive and voted in this round
					// check that all players they voted for were alive and nominated
					$v = $player->voting[$voting_time->round];
					$voting_time->votingRound = 0;
					if (is_array($v))
					{
						for (; $voting_time->votingRound < count($v); ++$voting_time->votingRound)
						{
							$vote = $v[$voting_time->votingRound];
							if (is_numeric($vote) && !$this->check_vote($fix, $i + 1, $death_time, $vote, $voting_time))
							{
								return false;
							}
						}
					}
					else if (!$this->check_vote($fix, $i + 1, $death_time, $v, $voting_time))
					{
						return false;
					}
				}
				else if (
					$voting_time->round < count($this->votings) && 
					!$this->is_voting_canceled($voting_time->round))
				{
					$noms = count($this->get_nominees($voting_time->round, 0));
					$last_time = $this->last_nominee_time($voting_time->round, 0);
					if (
						$noms > 0 && ($voting_time->round > 0 || $noms > 1) &&
						// left the table before the hands went up for the last nominee - there was no vote to give
						($death_time == NULL || $this->compare_gametimes($death_time, $last_time) >= 0))
					{
						// Player was alive, voting was not canceled, so they had to vote. A hand that is not put up goes to
						// the last nominee - in every count of the round, the revotes too - unless that changes the result.
						$given = $fix ? $this->give_vote_to_last_nominee($i, $voting_time->round, $death_time) : '';
						if ($this->set_issue($fix, 'Player ' . ($i + 1) . ' did not vote in round ' . $voting_time->round . '. Although they were alive and voting was not canceled.', ' By the rules the vote goes to the last nominee. The vote given: ' . $given . '.'))
						{
							$this->init_votings(true);
							return false;
						}
					}
				}
			}
		}
		
		// Check that all voted out players are dead
		if ($this->flags & GAME_FEATURE_FLAG_DEATH)
		{
			for ($round = 0; $round < count($this->votings); ++$round)
			{
				$voting = $this->votings[$round];
				if (isset($voting->canceled) && $voting->canceled)
				{
					continue;
				}
				else if (!isset($voting->winner))
				{
					continue;
				}
				else if (is_numeric($voting->winner))
				{
					if ($voting->killed)
					{
						if (!$this->check_voted_out($fix, $voting->winner, $round))
						{
							return false;
						}
					}
					else
					{
						if ($this->single_winner_leaves($voting, $round))
						{
							$player = $this->data->players[$voting->winner - 1];
							// A death of the old formats - true, a round, a type - says too little to judge by.
							if (!isset($player->death) || (is_object($player->death) && (!isset($player->death->round) || $player->death->round != $round || !isset($player->death->type) || $player->death->type == DEATH_TYPE_DAY || $player->death->type == DEATH_TYPE_NIGHT)))
							{
								if ($this->set_issue($fix, 'Player ' . $voting->winner . ' was voted out in round ' . $round . ' but did not die.', ' All votings are removed.'))
								{
									$this->remove_flags(GAME_FEATURE_FLAG_VOTING);
									return false;
								}
							}
						}
					}
				}
				else if ($voting->killed)
				{
					foreach ($voting->winner as $winner)
					{
						if (!$this->check_voted_out($fix, $winner, $round))
						{
							return false;
						}
					}
				}
			}
		}
		return true;
	}

	// Whether the one who won a voting alone leaves the table by it: always after day 0; in day 0 as the rules of
	// the first day say - by the standard rules they do, by "breaking to themself" only when they voted for themself.
	private function single_winner_leaves($voting, $round)
	{
		if ($round != 0)
		{
			return true;
		}
		$first_day_rule = get_rule($this->get_rules(), RULES_FIRST_DAY_VOTING);
		if ($first_day_rule == RULES_FIRST_DAY_VOTING_STANDARD)
		{
			return true;
		}
		if ($first_day_rule == RULES_FIRST_DAY_VOTING_BREAKING_TO_THEMSELF)
		{
			$winner_player = $this->data->players[$voting->winner - 1];
			$vote = (isset($winner_player->voting) && count($winner_player->voting) > $round)
				? $winner_player->voting[$round]
				: null;
			if (is_array($vote))
			{
				$vote = end($vote);
			}
			return ($vote == $voting->winner);
		}
		return false;
	}

	function check_warnings($fix = false)
	{
		if (($this->flags & GAME_FEATURE_FLAG_WARNINGS) == 0)
		{
			return true;
		}
		
		for ($i = 0; $i < 10; ++$i)
		{
			$player = $this->data->players[$i];
			$warnings_count = 0;
			if (isset($player->warnings))
			{
				if ($this->flags & GAME_FEATURE_FLAG_WARNINGS_DETAILS)
				{
					$issue = NULL;
					if (is_array($player->warnings))
					{
						if (
							count($player->warnings) > 4 &&
							$this->set_issue($fix, 'Player ' . ($i + 1) . ' has ' . count($player->warnings). ' warnings.', ' Warnings are cut to 4.'))
						{
							$player->warnings = array_slice($player->warnings, 0, 4);
							return false;
						}
						
						for ($j = 0; $j < count($player->warnings); ++$j)
						{
							$warning = $player->warnings[$j];
							$issue = $this->check_gametime($warning);
							if ($issue != NULL)
							{
								$issue = 'Player ' . ($i + 1) . ' warning ' . ($j + 1) . ' is incorect: ' . $issue;
								break;
							}
						}
					}
					else 
					{
						$issue = 'Player ' . ($i + 1) . ' warnings is not an array.';
					}
					
					if (
						$issue != NULL &&
						$this->set_issue($fix, $issue, ' Warning details are removed.'))
					{
						$this->remove_flags(GAME_FEATURE_FLAG_WARNINGS_DETAILS);
						return false;
					}
				}
				else
				{
					if (!is_numeric($player->warnings))
					{
						$warnings_count = min(max(is_array($player->warnings) ? count($player->warnings) : 0, 0), 4);
						if ($this->set_issue($fix, 'Player ' . ($i + 1) . ' warnings is not a number.', ' Warnings are set to ' . $warnings_count . '.'))
						{
							if ($warnings_count > 0)
							{
								$player->warnings = $warnings_count;
							}
							else
							{
								unset($player->warnings);
							}
							return false;
						}
					}
					else if ($player->warnings < 0 || $player->warnings > 4)
					{
						$warnings_count = min(max($player->warnings, 0), 4);
						if ($this->set_issue($fix, 'Player ' . ($i + 1) . ' warnings is set to incorect number ' . $player->warnings . '.', ' Warnings are set to ' . $warnings_count . '.'))
						{
							if ($warnings_count > 0)
							{
								$player->warnings = $warnings_count;
							}
							else
							{
								unset($player->warnings);
							}
							return false;
						}
					}
				}

				// What the player has, now that it is known to be well formed. It was only set above where the
				// count was wrong, so the rule below never looked at a player with four warnings written down
				// properly.
				$warnings_count = is_array($player->warnings) ? count($player->warnings) : (int)$player->warnings;
			}

			if ($warnings_count == 4 && ($this->flags & GAME_FEATURE_FLAG_DEATH) != 0)
			{
				// player must be dead of warnings
				if (!isset($player->death))
				{
					if ($this->set_issue($fix, 'Player ' . ($i + 1) . ' has 4 warnings but they are not dead.', ' Number of warnings is set to 3.'))
					{
						if ($this->flags & GAME_FEATURE_FLAG_WARNINGS_DETAILS)
						{
							$player->warnings = array_slice($player->warnings, 0, 3);
						}
						else
						{
							$player->warnings = 3;
						}
						return false;
					}
				}
				else 
				{
					$death_type = NULL;
					$death_round = -1;
					$death_time = NULL;
					if (is_string($player->death))
					{
						$death_type = $player->death;
					}
					else if (is_numeric($player->death))
					{
					}
					else if (is_object($player->death))
					{
						if (isset($player->death->type))
						{
							$death_type = $player->death->type;
						}
						if (isset($player->death->round))
						{
							$death_round = $player->death->round;
						}
						if (isset($player->death->time))
						{
							$death_time = $player->death->time;
						}
					}
					if ($death_type != NULL && $death_type != DEATH_TYPE_WARNINGS)
					{
						if ($this->set_issue($fix, 'Player ' . ($i + 1) . ' has 4 warnings but their death type is ' . $death_type . '.', ' Number of warnings is set to 3.'))
						{
							if ($this->flags & GAME_FEATURE_FLAG_WARNINGS_DETAILS)
							{
								$player->warnings = array_slice($player->warnings, 0, 3);
							}
							else
							{
								$player->warnings = 3;
							}
							return false;
						}
					}
					else if ($this->flags & GAME_FEATURE_FLAG_WARNINGS_DETAILS)
					{
						// The round of the death is what is off here, not the warnings: the game client before v1.3 put
						// the round before for a fourth warning given in the night, while the time of the death it wrote
						// was right.
						if ($death_round >= 0 && $death_round != $player->warnings[3]->round)
						{
							if ($this->set_issue($fix, 'Player ' . ($i + 1) . ' has 4 warnings in round ' . $player->warnings[3]->round . '. But according to death info thery were dead in round '. $death_round . '.', ' The round of the death is set to ' . $player->warnings[3]->round . '.'))
							{
								$player->death->round = $player->warnings[3]->round;
								return false;
							}
						}
						else if ($death_time != NULL && $this->compare_gametimes($death_time, $player->warnings[3], true) != 0)
						{
							if ($this->set_issue($fix, 'Player ' . ($i + 1) . ' has 4 warnings but fourth warning time does not match death time.', ' Number of warnings is set to 3.'))
							{
								$player->warnings = array_slice($player->warnings, 0, 3);
								return false;
							}
						}
					}
				}
			}
		}
		return true;
	}
	
	// The technical fouls had no letter of their own until December 2026: 'w' said both the warnings and
	// the technical fouls were entered. A game written down before that, or started before that and saved
	// after, has its technical fouls under 'w' only, and they would be thrown away with nothing saying so.
	// So a game with the warnings and technical fouls in it has them entered, whatever its letters say.
	// And a game whose rules have no technical fouls cannot have them entered: zero there says nothing.
	private function fix_tech_fouls_flag()
	{
		$has_tech_fouls = false;
		foreach ($this->data->players as $player)
		{
			if (isset($player->techFouls) && (is_array($player->techFouls) ? count($player->techFouls) : (int)$player->techFouls) > 0)
			{
				$has_tech_fouls = true;
				break;
			}
		}

		if ($has_tech_fouls)
		{
			if (($this->flags & GAME_FEATURE_FLAG_TECH_FOULS) == 0 && ($this->flags & GAME_FEATURE_FLAG_WARNINGS) != 0)
			{
				$this->flags |= GAME_FEATURE_FLAG_TECH_FOULS;
				$this->data->features = Game::feature_flags_to_leters($this->flags);
			}
		}
		else if (($this->flags & GAME_FEATURE_FLAG_TECH_FOULS) != 0 && get_rule($this->get_rules(), RULES_TECH_FAUL) == RULES_TECH_FAUL_NO)
		{
			$this->flags &= ~GAME_FEATURE_FLAG_TECH_FOULS;
			$this->data->features = Game::feature_flags_to_leters($this->flags);
		}
	}

	function check_tech_fouls($fix = false)
	{
		if (($this->flags & GAME_FEATURE_FLAG_TECH_FOULS) == 0)
		{
			return true;
		}
		
		for ($i = 0; $i < 10; ++$i)
		{
			$player = $this->data->players[$i];
			$tech_fouls_count = 0;
			if (isset($player->techFouls))
			{
				if ($this->flags & GAME_FEATURE_FLAG_WARNINGS_DETAILS)
				{
					$issue = NULL;
					if (is_array($player->techFouls))
					{
						if (
							count($player->techFouls) > 2 &&
							$this->set_issue($fix, 'Player ' . ($i + 1) . ' has ' . count($player->techFouls). ' tech fouls.', ' Tech fouls are cut to 2.'))
						{
							$player->techFouls = array_slice($player->techFouls, 0, 2);
							return false;
						}
						
						for ($j = 0; $j < count($player->techFouls); ++$j)
						{
							$techFoul = $player->techFouls[$j];
							$issue = $this->check_gametime($techFoul);
							if ($issue != NULL)
							{
								$issue = 'Player ' . ($i + 1) . ' tech foul ' . ($j + 1) . ' is incorect: ' . $issue;
								break;
							}
						}
					}
					else 
					{
						$issue = 'Player ' . ($i + 1) . ' techFouls is not an array.';
					}
					
					if (
						$issue != NULL &&
						$this->set_issue($fix, $issue, ' Tech foul details are removed.'))
					{
						$this->remove_flags(GAME_FEATURE_FLAG_WARNINGS_DETAILS);
						return false;
					}
				}
				else
				{
					if (!is_numeric($player->techFouls))
					{
						$tech_fouls_count = min(max(is_array($player->techFouls) ? count($player->techFouls) : 0, 0), 2);
						if ($this->set_issue($fix, 'Player ' . ($i + 1) . ' tech foul is not a number.', ' Tech fouls are set to ' . $tech_fouls_count . '.'))
						{
							if ($tech_fouls_count > 0)
							{
								$player->techFouls = $tech_fouls_count;
							}
							else
							{
								unset($player->techFouls);
							}
							return false;
						}
					}
					else if ($player->techFouls < 0 || $player->techFouls > 2)
					{
						$tech_fouls_count = min(max($player->techFouls, 0), 2);
						if ($this->set_issue($fix, 'Player ' . ($i + 1) . ' techFouls is set to incorect number ' . $player->techFouls . '.', ' Tech fouls are set to ' . $tech_fouls_count . '.'))
						{
							if ($tech_fouls_count > 0)
							{
								$player->techFouls = $tech_fouls_count;
							}
							else
							{
								unset($player->techFouls);
							}
							return false;
						}
					}
				}

				// See check_warnings(): the count was only set where it was wrong.
				$tech_fouls_count = is_array($player->techFouls) ? count($player->techFouls) : (int)$player->techFouls;
			}

			if ($tech_fouls_count == 2 && ($this->flags & GAME_FEATURE_FLAG_DEATH) != 0)
			{
				// player must be dead of tech fouls
				if (!isset($player->death))
				{
					if ($this->set_issue($fix, 'Player ' . ($i + 1) . ' has 2 tech fouls but they are not dead.', ' Number of tech fouls is set to 1.'))
					{
						if ($this->flags & GAME_FEATURE_FLAG_WARNINGS_DETAILS)
						{
							$player->techFouls = array_slice($player->techFouls, 0, 1);
						}
						else
						{
							$player->techFouls = 1;
						}
						return false;
					}
				}
				else 
				{
					$death_type = NULL;
					$death_round = -1;
					$death_time = NULL;
					if (is_string($player->death))
					{
						$death_type = $player->death;
					}
					else if (is_numeric($player->death))
					{
					}
					else if (is_object($player->death))
					{
						if (isset($player->death->type))
						{
							$death_type = $player->death->type;
						}
						if (isset($player->death->round))
						{
							$death_round = $player->death->round;
						}
						if (isset($player->death->time))
						{
							$death_time = $player->death->time;
						}
					}
					if ($death_type != NULL && $death_type != DEATH_TYPE_TECH_FOULS)
					{
						if ($this->set_issue($fix, 'Player ' . ($i + 1) . ' has 2 tech fouls but their death type is ' . $death_type . '.', ' Number of tech fouls is set to 1.'))
						{
							if ($this->flags & GAME_FEATURE_FLAG_WARNINGS_DETAILS)
							{
								$player->techFouls = array_slice($player->techFouls, 0, 1);
							}
							else
							{
								$player->techFouls = 1;
							}
							return false;
						}
					}
					else if ($this->flags & GAME_FEATURE_FLAG_WARNINGS_DETAILS)
					{
						if ($death_round >= 0 && $death_round != $player->techFouls[1]->round)
						{
							if ($this->set_issue($fix, 'Player ' . ($i + 1) . ' has 2 tech fouls in round ' . $player->techFouls[1]->round . '. But according to death info thery were dead in round '. $death_round . '.', ' The round of the death is set to ' . $player->techFouls[1]->round . '.'))
							{
								$player->death->round = $player->techFouls[1]->round; // see check_warnings()
								return false;
							}
						}
						else if ($death_time != NULL && $this->compare_gametimes($death_time, $player->techFouls[1], true) != 0)
						{
							if ($this->set_issue($fix, 'Player ' . ($i + 1) . ' has 2 tech fouls but second tech foul time does not match death time.', ' Number of tech fouls is set to 1.'))
							{
								$player->techFouls = array_slice($player->techFouls, 0, 1);
								return false;
							}
						}
					}
				}
			}
		}
		return true;
	}
	
	// The winners of one count of a day's voting: the players who got the most votes in it. $voting_round
	// is 0 for the first count, 1 for the revote after the first split, and so on. A vote to lift all the
	// winners (true or false at the end of the array) is not a count.
	private function get_count_winners($round, $voting_round, &$voters)
	{
		$votes = array(0,0,0,0,0,0,0,0,0,0);
		$voters = 0;
		foreach ($this->data->players as $p)
		{
			if (!isset($p->voting) || $round >= count($p->voting) || is_null($p->voting[$round]))
			{
				continue;
			}
			$v = $p->voting[$round];
			$vote = NULL;
			if (is_array($v))
			{
				if ($voting_round < count($v))
				{
					$vote = $v[$voting_round];
				}
			}
			else if ($voting_round == 0)
			{
				$vote = $v;
			}
			if (is_numeric($vote) && !is_bool($vote) && $vote >= 1 && $vote <= 10)
			{
				++$votes[$vote - 1];
				++$voters;
			}
		}

		$max = max($votes);
		$winners = array();
		if ($max > 0)
		{
			for ($i = 0; $i < 10; ++$i)
			{
				if ($votes[$i] == $max)
				{
					$winners[] = $i + 1;
				}
			}
		}
		return $winners;
	}

	// What a split leads to, the way the game client does it (see gameNext() in js/src/game.js): a split
	// is followed by the speeches of the winners and a revote between them; a revote that splits
	// between as many players as before is a repeated result, and is followed by the vote to lift them
	// all. The exceptions are the first day with nobody leaving the table (the night falls after the
	// speeches), and the repeated splits where lifting is not allowed: two of four, three of nine, the
	// whole table.
	function check_splitting($fix)
	{
		if (($this->flags & GAME_FEATURE_FLAG_VOTING) == 0)
		{
			return true;
		}

		$rules = $this->get_rules();
		for ($round = 0; $round < count($this->votings); ++$round)
		{
			if ($this->is_voting_canceled($round) != GAME_NO)
			{
				continue;
			}

			$counts = 0;
			$lift_vote = false;
			foreach ($this->data->players as $p)
			{
				if (isset($p->voting) && $round < count($p->voting) && !is_null($p->voting[$round]))
				{
					$v = $p->voting[$round];
					if (is_array($v))
					{
						$c = count($v);
						if ($c > 0 && is_bool($v[$c - 1]))
						{
							$lift_vote = true;
							--$c;
						}
						$counts = max($counts, $c);
					}
					else
					{
						$counts = max($counts, 1);
					}
				}
			}
			if ($counts == 0)
			{
				continue;
			}

			$winners = $this->get_count_winners($round, $counts - 1, $voters);
			if (count($winners) < 2)
			{
				continue;
			}

			$repeated = false;
			if ($counts > 1)
			{
				$prev_winners = $this->get_count_winners($round, $counts - 2, $prev_voters);
				$repeated = (count($prev_winners) == count($winners));
			}

			if (!$repeated)
			{
				if ($round == 0 && get_rule($rules, RULES_FIRST_DAY_VOTING) == RULES_FIRST_DAY_VOTING_NO_KILLING)
				{
					continue; // nobody leaves the table on the first day: no revote
				}
				// The revote repeated the split; then either everybody voted to lift them, if they all left the table
				// by the day in this round, or nobody did. When the votes can not be shared evenly between all
				// of them (3:3:3:1), the revote split between the first of them (5:5), and so did the next revote.
				$text = 'The voting in round ' . $round . ' ended in a split between ' . implode(', ', $winners) . ', but there was no revote.';
				$revote = $this->get_repeating_revote($round, $counts - 1, $winners);
				if (is_null($revote))
				{
					if ($this->set_issue($fix, $text, ' All votings are removed.'))
					{
						$this->remove_flags(GAME_FEATURE_FLAG_VOTING);
						return false;
					}
					continue;
				}
				list($split, $votes) = $revote;
				$revotes = (count($split) == count($winners) ? 1 : 2);
				$add_lift = ($this->flags & GAME_FEATURE_FLAG_VOTING_KILL_ALL) && $this->can_lift_after_split($round, $split, $voters);
				$lifted = $this->were_lifted($round, $split);
				$fix_text = ($revotes == 1) ?
					' A revote repeating the split is added' :
					' Two revotes splitting between ' . implode(', ', $split) . ' are added';
				$fix_text .= ($add_lift ? (', and a voting to lift them where ' . ($lifted ? 'everybody' : 'nobody') . ' votes for it.') : '.');
				if ($this->set_issue($fix, $text, $fix_text))
				{
					foreach ($votes as $num => $vote)
					{
						$p = $this->data->players[$num - 1];
						$v = $p->voting[$round];
						if (!is_array($v))
						{
							$v = array($v);
						}
						$v = array_slice($v, 0, $counts);
						for ($i = 0; $i < $revotes; ++$i)
						{
							$v[] = $vote;
						}
						if ($add_lift)
						{
							$v[] = $lifted;
						}
						$p->voting[$round] = $v;
					}
					return false;
				}
				continue;
			}

			// The result is repeated. Lift votes are entered only in the games with 'k'.
			if (!$lift_vote && ($this->flags & GAME_FEATURE_FLAG_VOTING_KILL_ALL) && $this->can_lift_after_split($round, $winners, $voters))
			{
				// Everybody voted to lift them if they all left the table by the day in this round; nobody otherwise.
				$lifted = $this->were_lifted($round, $winners);
				if ($this->set_issue($fix, 'The revote in round ' . $round . ' repeated the split between ' . implode(', ', $winners) . ', but there was no voting to lift them all.', ' A voting to lift them is added, where ' . ($lifted ? 'everybody' : 'nobody') . ' votes for it.'))
				{
					foreach ($this->data->players as $p)
					{
						if (isset($p->voting) && $round < count($p->voting) && is_array($p->voting[$round]) && count($p->voting[$round]) >= $counts)
						{
							$v = array_slice($p->voting[$round], 0, $counts);
							$v[] = $lifted;
							$p->voting[$round] = $v;
						}
					}
					return false;
				}
			}
		}
		return true;
	}

	// The revote that keeps a split, as array(the players it splits between, the votes by the numbers of
	// the voters). It splits between all the winners when the votes can be shared between them evenly,
	// otherwise between as many of the first of them as they can be shared between - the first by the
	// order of the nominations, as the revote goes. A vote for one of them stays where it was; the
	// other votes go to the ones short of the even share. NULL when there is no even share at all.
	private function get_repeating_revote($round, $voting_round, $winners)
	{
		$ordered = $this->get_nominees($round, $voting_round + 1);
		if (count($ordered) == count($winners) && count(array_diff($ordered, $winners)) == 0)
		{
			$winners = $ordered;
		}

		$voters = array();
		for ($i = 0; $i < 10; ++$i)
		{
			$p = $this->data->players[$i];
			if (!isset($p->voting) || $round >= count($p->voting) || is_null($p->voting[$round]))
			{
				continue;
			}
			$v = $p->voting[$round];
			$vote = NULL;
			if (is_array($v))
			{
				if ($voting_round < count($v))
				{
					$vote = $v[$voting_round];
				}
			}
			else if ($voting_round == 0)
			{
				$vote = $v;
			}
			if (is_numeric($vote) && !is_bool($vote))
			{
				$voters[$i + 1] = (int)$vote;
			}
		}

		for ($k = count($winners); $k >= 2; --$k)
		{
			if (count($voters) % $k != 0)
			{
				continue;
			}
			$split = array_slice($winners, 0, $k);
			$share = count($voters) / $k;
			$got = array_fill_keys($split, 0);
			$votes = array();
			$others = array();
			foreach ($voters as $num => $vote)
			{
				if (isset($got[$vote]) && $got[$vote] < $share)
				{
					$votes[$num] = $vote;
					++$got[$vote];
				}
				else
				{
					$others[] = $num;
				}
			}
			foreach ($others as $num)
			{
				foreach ($split as $w)
				{
					if ($got[$w] < $share)
					{
						$votes[$num] = $w;
						++$got[$w];
						break;
					}
				}
			}
			ksort($votes);
			return array($split, $votes);
		}
		return NULL;
	}

	// Whether all the players of a split left the table by the day in this round - lifted together.
	private function were_lifted($round, $winners)
	{
		foreach ($winners as $num)
		{
			$p = $this->data->players[$num - 1];
			if (!isset($p->death) || !is_object($p->death) || !isset($p->death->round) || $p->death->round != $round || $p->death->type != DEATH_TYPE_DAY)
			{
				return false;
			}
		}
		return true;
	}
	
	// Whether the players of a repeated split can be lifted all together - see _gameCanKillAll() in
	// js/src/game.js. The players at the table are the ones who voted.
	private function can_lift_after_split($round, $winners, $voters)
	{
		$rules = $this->get_rules();
		if ($round == 0 && get_rule($rules, RULES_FIRST_DAY_VOTING) == RULES_FIRST_DAY_VOTING_NO_KILLING)
		{
			return false;
		}
		if ($voters == 9 && count($winners) == 3)
		{
			$r = get_rule($rules, RULES_SPLIT_ON_NINE);
			return $r != RULES_SPLIT_ON_NINE_NO && ($r != RULES_SPLIT_ON_NINE_AFTER1 || $round > 1);
		}
		if ($voters == 4 && count($winners) == 2)
		{
			return get_rule($rules, RULES_SPLIT_ON_FOUR) == RULES_SPLIT_ON_FOUR_ALLOWED;
		}
		if (count($winners) == $voters)
		{
			return get_rule($rules, RULES_KILL_ALL) == RULES_KILL_ALL_DRAW;
		}
		return true;
	}
	
	// Whether a player had left the table before the given moment of the game. A player whose death is not known
	// well enough to say is taken for one who had not.
	private function left_before($player_num, $gametime)
	{
		$player = $this->data->players[$player_num - 1];
		if (!isset($player->death) || !is_object($player->death) || !isset($player->death->round))
		{
			return false;
		}
		$death_time = $this->get_player_death_time($player_num);
		return !is_null($death_time) && $this->compare_gametimes($death_time, $gametime) < 0;
	}

	// The checks of the don and the sheriff. player->don and player->sheriff are the round of the night the player
	// was checked in (see gameDonCheck() in js/src/game.js). Nobody is checked in night 0, and nobody checks after
	// they left the table - except the one shot this very night, who still checks in it. One check a night. Whom
	// they check is what they showed at the table: a sheriff showing themselves, or the seat of one who has left,
	// lost the check, and that is written down as it was - games are full of it.
	function check_checks($fix)
	{
		$checks = array();
		if ($this->flags & GAME_FEATURE_FLAG_DON_CHECKS)
		{
			$checks['don'] = GAMETIME_DON;
		}
		if ($this->flags & GAME_FEATURE_FLAG_SHERIFF_CHECKS)
		{
			$checks['sheriff'] = GAMETIME_SHERIFF;
		}
		$deaths = GAME_FEATURE_FLAG_DEATH | GAME_FEATURE_FLAG_DEATH_ROUND | GAME_FEATURE_FLAG_DEATH_TYPE;
		$deaths_known = ($this->flags & $deaths) == $deaths && ($this->flags & GAME_FEATURE_FLAG_DEATH_FIRST_NIGHT_ONLY) == 0;

		foreach ($checks as $role => $time)
		{
			$checker = 0;
			for ($i = 0; $i < 10; ++$i)
			{
				$player = $this->data->players[$i];
				if (isset($player->role) && $player->role == $role)
				{
					$checker = $i + 1;
				}
			}

			$checked_in = array(); // night => the player checked in it
			for ($i = 0; $i < 10; ++$i)
			{
				$player = $this->data->players[$i];
				if (!isset($player->$role))
				{
					continue;
				}

				$round = $player->$role;
				if (!is_numeric($round) || is_bool($round) || $round < 1 || $round != (int)$round)
				{
					if ($this->set_issue($fix, 'The ' . $role . ' checked player ' . ($i + 1) . ' in night ' . json_encode($round) . ', and there is no such night.', ' The check is removed.'))
					{
						unset($player->$role);
						return false;
					}
					continue;
				}
				$round = (int)$round;

				if (isset($checked_in[$round]))
				{
					if ($this->set_issue($fix, 'The ' . $role . ' checked two players in night ' . $round . ': ' . $checked_in[$round] . ' and ' . ($i + 1) . '.', ' The check of player ' . ($i + 1) . ' is removed.'))
					{
						unset($player->$role);
						return false;
					}
					continue;
				}
				$checked_in[$round] = $i + 1;

				if ($checker <= 0 || !$deaths_known)
				{
					continue;
				}
				$check_time = new stdClass();
				$check_time->round = $round;
				$check_time->time = $time;
				$c = $this->data->players[$checker - 1];
				if (isset($c->death) && is_object($c->death) && isset($c->death->type) && isset($c->death->round) && $c->death->type == DEATH_TYPE_NIGHT && $c->death->round == $round)
				{
					continue; // shot this night, and still checking in it
				}
				if ($this->left_before($checker, $check_time))
				{
					if ($this->set_issue($fix, 'The ' . $role . ' (player ' . $checker . ') checked player ' . ($i + 1) . ' in night ' . $round . ', after they had left the table.', ' The check is removed.'))
					{
						unset($player->$role);
						return false;
					}
				}
			}
		}
		return true;
	}

	// When everybody who shoots in a night shoots one and the same player, that player is killed - even if one
	// of them leaves the table later that night, as the don kicked out during the shooting (see get_shots(): who
	// shoots is who is still at the table when the shooting begins). A night like that where nobody was killed
	// lost its kill. The kill is put back where it is the last thing that happened in the game; where the one who
	// was shot played on afterwards, it is the shots that are wrong, and the night is made a miss. A player the referee took away
	// later in the same night has their death already: the referee's word stands for it (see night_kill()).
	function check_night_kills($fix)
	{
		$needed = GAME_FEATURE_FLAG_SHOOTING | GAME_FEATURE_FLAG_DEATH | GAME_FEATURE_FLAG_DEATH_ROUND | GAME_FEATURE_FLAG_DEATH_TYPE;
		if (($this->flags & $needed) != $needed || ($this->flags & GAME_FEATURE_FLAG_DEATH_FIRST_NIGHT_ONLY) != 0)
		{
			return true;
		}

		$last_round = $this->get_last_round();
		for ($round = 1; $round <= $last_round; ++$round)
		{
			$target = $this->night_kill($round);
			if ($target <= 0)
			{
				continue;
			}

			$killed = false;
			foreach ($this->data->players as $p)
			{
				if (isset($p->death) && is_object($p->death) && isset($p->death->type) && isset($p->death->round) && $p->death->type == DEATH_TYPE_NIGHT && $p->death->round == $round)
				{
					$killed = true; // the shooting of whom check_deaths() looks after
					break;
				}
			}
			if ($killed)
			{
				continue;
			}

			$shooting_time = new stdClass();
			$shooting_time->round = $round;
			$shooting_time->time = GAMETIME_SHOOTING;
			if ($this->left_before($target, $shooting_time))
			{
				continue; // shooting at one who is not at the table is a miss
			}

			$player = $this->data->players[$target - 1];
			$text = NULL;
			if (isset($player->death))
			{
				if (is_object($player->death) && isset($player->death->round) && $player->death->round == $round && isset($player->death->type) && $player->death->type != DEATH_TYPE_DAY)
				{
					continue; // taken away by the referee later this night
				}
				$text = 'Everybody who was shooting in night ' . $round . ' shot player ' . $target . ', but player ' . $target . ' was not killed - they played on.';
			}
			else if ($round < $last_round)
			{
				$text = 'Everybody who was shooting in night ' . $round . ' shot player ' . $target . ', but nobody was killed in this night, and player ' . $target . ' played on.';
			}
			if (!is_null($text))
			{
				// The game went on with them at the table, so it is the shots that are wrong: the night is a miss.
				if ($this->set_issue($fix, $text, ' The shots of this night are removed: it is a miss.'))
				{
					foreach ($this->data->players as $p)
					{
						if (isset($p->shooting) && is_array($p->shooting) && $round <= count($p->shooting))
						{
							$p->shooting[$round - 1] = NULL;
							$p->shooting = Game::cut_ending_nulls($p->shooting);
							if (count($p->shooting) == 0)
							{
								unset($p->shooting);
							}
						}
					}
					return false;
				}
				continue;
			}
			
			$text = 'Everybody who was shooting in night ' . $round . ' shot player ' . $target . ', but nobody was killed in this night.';
			if ($this->set_issue($fix, $text, ' Player ' . $target . ' is killed in night ' . $round . '.'))
			{
				$player->death = new stdClass();
				$player->death->type = DEATH_TYPE_NIGHT;
				$player->death->round = $round;
				return false;
			}
		}
		return true;
	}

	// Whether the rules let a player leave colours on record in the speech at this time - see gameCanLeaveOnRecord()
	// in js/src/game.js.
	private static function can_leave_on_record($time, $rule)
	{
		switch ($time)
		{
			case GAMETIME_NIGHT_KILL_SPEAKING:
				return $rule > RULES_ON_RECORD_NONE;
			case GAMETIME_DAY_KILL_SPEAKING:
				return $rule > RULES_ON_RECORD_NIGHT_KILLED;
			case GAMETIME_SPEAKING:
				return $rule > RULES_ON_RECORD_KILLED;
			case GAMETIME_VOTING:
				return $rule > RULES_ON_RECORD_EXCEPT_SPLIT;
		}
		return false;
	}

	// Whether the player was the one speaking in the speech of this on-record entry: the last speech of the one shot
	// in this night or voted out in this day, or a speech in the day of one who was still at the table.
	private function spoke_in($player_num, $record)
	{
		$deaths = GAME_FEATURE_FLAG_DEATH | GAME_FEATURE_FLAG_DEATH_ROUND | GAME_FEATURE_FLAG_DEATH_TYPE;
		if (($this->flags & $deaths) != $deaths || ($this->flags & GAME_FEATURE_FLAG_DEATH_FIRST_NIGHT_ONLY) != 0)
		{
			return true; // who left the table when is not known
		}

		$player = $this->data->players[$player_num - 1];
		$death = (isset($player->death) && is_object($player->death) && isset($player->death->type) && isset($player->death->round)) ? $player->death : NULL;
		switch ($record->time)
		{
			case GAMETIME_NIGHT_KILL_SPEAKING:
				return !is_null($death) && $death->type == DEATH_TYPE_NIGHT && $death->round == $record->round;
			case GAMETIME_DAY_KILL_SPEAKING:
				return !is_null($death) && $death->type == DEATH_TYPE_DAY && $death->round == $record->round;
			case GAMETIME_SPEAKING:
			case GAMETIME_VOTING:
				$speech_time = new stdClass();
				$speech_time->round = (int)$record->round;
				$speech_time->time = $record->time;
				$speech_time->speaker = $player_num;
				if ($record->time == GAMETIME_VOTING)
				{
					$speech_time->votingRound = isset($record->votingRound) ? (int)$record->votingRound : 0;
				}
				return !$this->left_before($player_num, $speech_time);
		}
		return false;
	}

	// The colours players left on record (see gameSetOnRecord() in js/src/game.js). Each entry of player->record is
	// one speech - its time and round - and the players named in it: a positive number is left as town, a negative
	// one as mafia. The rules say in which speeches it can be done and how many players a speech can name.
	function check_on_record($fix)
	{
		if (($this->flags & GAME_FEATURE_FLAG_ON_RECORD) == 0)
		{
			return true;
		}

		$rules = $this->get_rules();
		$rule = RULES_ON_RECORD_ALL;
		$max = 0;
		if (!isset($this->data->startTime) || $this->data->startTime >= ON_RECORD_RULES_SINCE)
		{
			$rule = get_rule($rules, RULES_ON_RECORD);
			$max = get_rule($rules, RULES_ON_RECORD_COUNT);
		}
		$all_done = true;
		for ($i = 0; $i < 10; ++$i)
		{
			$player = $this->data->players[$i];
			if (!isset($player->record))
			{
				continue;
			}

			if (!is_array($player->record))
			{
				if ($this->set_issue($fix, 'The on-record data of player ' . ($i + 1) . ' is not an array.', ' On-record data of all players is removed.'))
				{
					$this->remove_flags(GAME_FEATURE_FLAG_ON_RECORD);
					return false;
				}
				continue;
			}

			$kept = array();
			$changed = false;
			foreach ($player->record as $j => $r)
			{
				if (!is_object($r) || !isset($r->time) || !isset($r->round) || !is_numeric($r->round) || $r->round < 0 || !isset($r->record) || !is_array($r->record))
				{
					if ($this->set_issue($fix, 'The on-record entry ' . ($j + 1) . ' of player ' . ($i + 1) . ' is incorrect.', ' On-record data of all players is removed.'))
					{
						$this->remove_flags(GAME_FEATURE_FLAG_ON_RECORD);
						return false;
					}
					$kept[] = $r;
					continue;
				}
				
				// The entries are put right all at once: rules that forbid a speech may leave dozens of them to remove.
				$text = NULL;
				if (!Game::can_leave_on_record($r->time, $rule))
				{
					$text = 'Player ' . ($i + 1) . ' left colours on record at "' . $r->time . '" in round ' . $r->round . ', where the rules do not allow it.';
				}
				else if (!$this->spoke_in($i + 1, $r))
				{
					$text = 'Player ' . ($i + 1) . ' left colours on record at "' . $r->time . '" in round ' . $r->round . ', but it was not their speech.';
				}
				if (!is_null($text))
				{
					if ($this->set_issue($fix, $text, ' The record is removed.'))
					{
						$changed = true;
						continue;
					}
					$kept[] = $r;
					continue;
				}
				
				$names = array();
				$seen = array();
				foreach ($r->record as $num)
				{
					if (is_numeric($num) && !is_bool($num) && $num == (int)$num && abs($num) >= 1 && abs($num) <= 10 && !isset($seen[abs($num)]))
					{
						$names[] = (int)$num;
						$seen[abs($num)] = true;
					}
				}
				if (count($names) != count($r->record))
				{
					if ($this->set_issue($fix, 'The colours player ' . ($i + 1) . ' left on record in round ' . $r->round . ' ' . json_encode($r->record) . ' name a player twice or a number that is not a player.', ' Only the first of each player is kept.'))
					{
						$changed = true;
						$r->record = $names;
					}
				}
				if ($max > 0 && count($names) > $max)
				{
					if ($this->set_issue($fix, 'Player ' . ($i + 1) . ' left ' . count($names) . ' colours on record in round ' . $r->round . ', and the rules allow ' . $max . '.', ' The last ' . $max . ' are kept.'))
					{
						$changed = true;
						$r->record = array_slice($names, -$max);
					}
				}
				if (count($r->record) > 0)
				{
					$kept[] = $r;
				}
			}
			
			if ($changed)
			{
				if (count($kept) > 0)
				{
					$player->record = $kept;
				}
				else
				{
					unset($player->record);
				}
				$all_done = false;
			}
		}
		return $all_done;
	}

	// Who sat at the table, and the technical fouls the rules do not have. A user sits at one seat at most, and the
	// referee at none: a seat taken twice is left empty - the one with the greater number - and so is the seat of
	// the referee, the way the client empties a seat when its user is put elsewhere (see gameSetPlayer() in
	// js/src/game.js). The technical fouls of a game whose rules have none are removed; one who left the table for
	// them was taken away by the referee.
	//
	// The bonuses are not checked: "bestMove" and "worstMove" there are the referee's marks of a move, which anybody
	// can get. The best move of the one shot the first night - the three they name - is the legacy, see
	// check_game_result().
	private function check_players($fix)
	{
		$seats = array();
		for ($i = 0; $i < 10; ++$i)
		{
			$player = $this->data->players[$i];
			if (isset($player->id) && is_numeric($player->id) && $player->id > 0)
			{
				$id = (int)$player->id;
				if (isset($seats[$id]))
				{
					if ($this->set_issue($fix, 'Player ' . ($i + 1) . ' is the same user ' . $id . ' as player ' . $seats[$id] . '.', ' The seat of player ' . ($i + 1) . ' is left empty.'))
					{
						$player->id = 0;
						$player->name = '';
						return false;
					}
				}
				else
				{
					$seats[$id] = $i + 1;
				}
			}
		}
		
		if (isset($this->data->moderator) && isset($this->data->moderator->id) && is_numeric($this->data->moderator->id) && isset($seats[(int)$this->data->moderator->id]))
		{
			$num = $seats[(int)$this->data->moderator->id];
			if ($this->set_issue($fix, 'The referee is also player ' . $num . '.', ' The seat of player ' . $num . ' is left empty.'))
			{
				$player = $this->data->players[$num - 1];
				$player->id = 0;
				$player->name = '';
				return false;
			}
		}
		
		if (get_rule($this->get_rules(), RULES_TECH_FAUL) == RULES_TECH_FAUL_NO)
		{
			$fouls = array();
			for ($i = 0; $i < 10; ++$i)
			{
				$player = $this->data->players[$i];
				if (isset($player->techFouls) && (is_array($player->techFouls) ? count($player->techFouls) : (int)$player->techFouls) > 0)
				{
					$fouls[] = $i + 1;
				}
			}
			if (count($fouls) > 0 && $this->set_issue($fix, 'Player' . (count($fouls) > 1 ? 's ' : ' ') . implode(', ', $fouls) . ' got technical fouls, and the rules of the game have none.', ' The technical fouls are removed.'))
			{
				foreach ($this->data->players as $player)
				{
					if (isset($player->death) && is_object($player->death) && isset($player->death->type) && $player->death->type == DEATH_TYPE_TECH_FOULS)
					{
						$player->death->type = DEATH_TYPE_KICK_OUT;
						if (!isset($player->death->time) && isset($player->techFouls) && is_array($player->techFouls) && count($player->techFouls) > 1 && is_object($player->techFouls[1]))
						{
							$player->death->time = clone $player->techFouls[1];
						}
					}
				}
				$this->remove_flags(GAME_FEATURE_FLAG_TECH_FOULS);
				foreach ($this->data->players as $player)
				{
					unset($player->techFouls); // remove_flags() leaves them where the flag was not set
				}
				return false;
			}
		}
		return true;
	}

	// A game can not end before it starts. Which of the two times is wrong is not known, so the end is put at the
	// start and the time of the game is marked as not known: it is shown without the hour and the length, and is
	// not counted in how long the games last.
	private function check_times($fix)
	{
		if (!isset($this->data->startTime) || !isset($this->data->endTime) || !is_numeric($this->data->startTime) || !is_numeric($this->data->endTime))
		{
			return true;
		}
		if ($this->data->endTime < $this->data->startTime)
		{
			if ($this->set_issue($fix,
					'The game ends ' . round(($this->data->startTime - $this->data->endTime) / 60) . ' minutes before it starts.',
					' The end is put at the start, and the time of the game is marked as not known.'))
			{
				$this->data->endTime = $this->data->startTime;
				$this->flags |= GAME_FEATURE_FLAG_TIME_ESTIMATED;
				$this->data->features = Game::feature_flags_to_leters($this->flags);
				return false;
			}
		}
		return true;
	}
	
	function fix()
	{
		$this->check(true);
	}
	
	function check($fix = false)
	{
		if (!isset($this->data->players))
		{
			throw new Exc(get_label('Field [0] is not set in the [1].', 'players', get_label('game')));
		}
		if (count($this->data->players) != 10)
		{
			throw new Exc(get_label('Field players must be an array of size 10 in the game.'));
		}
		
		if (isset($this->issues))
		{
			unset($this->issues);
		}
		$this->fix_tech_fouls_flag();
		$this->cleanup_features();

		// Maximum 10 attempts to fix
		$done = false;
		for ($i = 0; !$done && $i < 10; ++$i)
		{
			$done = true;
			$this->init_votings(true);
			$done = $done && $this->check_game_result($fix);
			$done = $done && $this->check_after_game_end($fix);
			$done = $done && $this->check_deaths($fix);
			$done = $done && $this->check_nominations($fix);
			$done = $done && $this->check_shooting($fix);
			$done = $done && $this->check_voting($fix);
			$done = $done && $this->check_warnings($fix);
			$done = $done && $this->check_tech_fouls($fix);
			$done = $done && $this->check_splitting($fix);
			$done = $done && $this->check_checks($fix);
			$done = $done && $this->check_night_kills($fix);
			$done = $done && $this->check_on_record($fix);
			$done = $done && $this->check_times($fix);
			$done = $done && $this->check_players($fix);
			$done = $done && $this->check_winner($fix);
		}
	}
	
	function to_json()
	{
		return json_encode($this->data);
	}
	
	static function cut_ending_nulls($array)
	{
		$j = count($array) - 1;
		$cut = false;
		while ($j >= 0)
		{
			if ($array[$j] != NULL)
			{
				break;
			}
			$cut = true;
			--$j;
		}
		if ($cut)
		{
			$array = array_slice($array, 0, $j + 1);
		}
		return $array;
	}

	static function gametime_to_int($gametime)
	{
		switch ($gametime)
		{
			case GAMETIME_START:
				return 0;
			case GAMETIME_ARRANGEMENT:
				return 1;
			case GAMETIME_RELAXED_SITTING:
				return 2;
			case GAMETIME_NIGHT_START:
				return 3;
			case GAMETIME_SHOOTING:
				return 4;
			case GAMETIME_DON:
				return 5;
			case GAMETIME_SHERIFF:
				return 6;
			case GAMETIME_NIGHT_END:
				return 7;
			case GAMETIME_DAY_START:
				return 8;
			case GAMETIME_NIGHT_KILL_SPEAKING:
				return 9;
			case GAMETIME_SPEAKING:
				return 10;
			case GAMETIME_VOTING_START:
				return 11;
			case GAMETIME_VOTING:
				return 12;
			case GAMETIME_VOTING_KILL_ALL:
				return 13;
			case GAMETIME_DAY_KILL_SPEAKING:
				return 14;
		}
		return 15;
	}
	
	static function is_night($gametime)
	{
		if (isset($gametime->time))
		{
			switch ($gametime->time)
			{
				case GAMETIME_START:
				case GAMETIME_ARRANGEMENT:
				case GAMETIME_RELAXED_SITTING:
				case GAMETIME_NIGHT_START:
				case GAMETIME_SHOOTING:
				case GAMETIME_DON:
				case GAMETIME_SHERIFF:
				case GAMETIME_NIGHT_END:
					return true;
			}
		}
		return false;
	}
	
	function get_last_round()
	{
		// While a game is still being played, the round it is in counts too. Without it a game
		// that has reached a round where nothing has been written down yet - nobody nominated,
		// nobody shot, nobody checked - looks as though it ended before that round, and then
		// every player still alive in it is taken for dead.
		//
		// A game that is over is left exactly as it was counted before: it is read back from
		// what was played and nothing else, so no game already written down is counted any
		// differently because of this.
		$last_round = 0;
		if (isset($this->data->time) && isset($this->data->time->round) &&
			(!isset($this->data->time->time) || $this->data->time->time != GAMETIME_END))
		{
			$last_round = (int)$this->data->time->round;
		}
		foreach ($this->data->players as $player)
		{
			if (isset($player->nominating))
			{
				$last_round = max(count($player->nominating), $last_round);
			}
			if (isset($player->voting))
			{
				$last_round = max(count($player->voting), $last_round);
			}
			if (isset($player->shooting))
			{
				$last_round = max(count($player->shooting), $last_round);
			}
			if (isset($player->don))
			{
				$last_round = max($player->don, $last_round);
			}
			if (isset($player->sheriff))
			{
				$last_round = max($player->sheriff, $last_round);
			}
		}
		return $last_round;
	}
	
	function get_last_gametime($including_speech = false)
	{
		$gametime = NULL;
		for ($i = 0; $i < 10; ++$i)
		{
			$player = $this->data->players[$i];
			if (isset($player->death))
			{
				$g = $this->get_player_death_time($i + 1, $including_speech);
				if ($gametime == NULL || $this->compare_gametimes($gametime, $g) < 0)
				{
					$gametime = $g;
				}
			}
			if (isset($player->warnings) && is_array($player->warnings))
			{
				foreach ($player->warnings as $warning)
				{
					if ($gametime == NULL || $this->compare_gametimes($gametime, $warning) < 0)
					{
						$gametime = $warning;
					}
				}
			}
			if (isset($player->techFouls) && is_array($player->techFouls))
			{
				foreach ($player->techFouls as $techFoul)
				{
					if ($gametime == NULL || $this->compare_gametimes($gametime, $techFoul) < 0)
					{
						$gametime = $techFoul;
					}
				}
			}
		}
		return $gametime;
	}
	
	// For players who were shot this is stooting time.
	// For players who were voted out this is voting to them time
	// For players who are not dead - end of the game
	// If unknown - null
	// $player_num - 1 to 10.
	// If $including_speech is true it returns final speech time instead of voting/shooting time.
	function get_player_death_time($player_num, $including_speech = false)
	{
		$death_time = NULL;
		$player = $this->data->players[$player_num - 1];
		if (!isset($player->death))
		{
			$death_time = new stdClass();
			$death_time->time = GAMETIME_END;
			$death_time->round = $this->get_last_round();
		}
		else if (isset($player->death->time))
		{
			$death_time = clone $player->death->time;
		}
		else if (isset($player->death->type))
		{
			switch ($player->death->type)
			{
			case DEATH_TYPE_NIGHT:
				$death_time = new stdClass();
				if (isset($player->death->round))
				{
					$death_time->round = $player->death->round;
				}
				if ($including_speech)
				{
					$death_time->time = GAMETIME_NIGHT_KILL_SPEAKING;
				}
				else
				{
					$death_time->time = GAMETIME_SHOOTING;
				}
				break;
			case DEATH_TYPE_DAY:
				$death_time = new stdClass();
				$death_time->round = $player->death->round;
				if ($including_speech)
				{
					$death_time->time = GAMETIME_DAY_KILL_SPEAKING;
					$death_time->speaker = $player_num;
				}
				else
				{
					$death_time->votingRound = 0;
					foreach ($this->data->players as $p)
					{
						if (isset($p->voting) && count($p->voting) > $death_time->round && is_array($p->voting[$death_time->round]))
						{
							$death_time->votingRound = count($p->voting[$death_time->round]) - 1;
							break;
						}
					}
					
					if ($death_time->votingRound == 0)
					{
						$death_time->time = GAMETIME_VOTING;
						$death_time->nominee = $player_num;
					}
					else
					{
						$death_time->time = GAMETIME_VOTING_KILL_ALL;
					}
				}
				break;
			case DEATH_TYPE_WARNINGS:
				if (isset($player->warnings) && count($player->warnings) > 3)
				{
					$death_time = clone $player->warnings[3];
				}
				break;
			case DEATH_TYPE_TECH_FOULS:
				if (isset($player->techFouls) && count($player->techFouls) > 1)
				{
					$death_time = clone $player->techFouls[1];
				}
				break;
			}
		}
		return $death_time;
	}
	
	private function when_voting_is_decided($round)
	{
		$votes = array(0,0,0,0,0,0,0,0,0,0);
		$kill_all = 0;
		$save_all = 0;
		$max_votes = 0;
		$voting_round = 0;
		for ($i = 0; $i < 10; ++$i)
		{
			$p = $this->data->players[$i];
			if (isset($p->voting) && count($p->voting) > $round)
			{
				$v = $p->voting[$round];
				if (is_array($v))
				{
					if (is_bool($v[count($v) - 1]))
					{
						if ($v[count($v) - 1])
						{
							++$kill_all;
						}
						else
						{
							++$save_all;
						}
						$voting_round = max($voting_round, count($v) - 2);
						$v = $v[count($v) - 2];
					}
					else
					{
						$voting_round = max($voting_round, count($v) - 1);
						$v = $v[count($v) - 1];
					}
				}
				if ($v != NULL)
				{
					$max_votes = max($max_votes, ++$votes[$v - 1]);
				}
			}
		}
		
		$winners = array();
		for ($i = 0; $i < 10; ++$i)
		{
			if ($votes[$i] == $max_votes)
			{
				$winners[] = $i;
			}
		}
		
		$result = NULL;
		if (count($winners) == 1)
		{
			// now we need to find out when the voting was actually decided
			$noms = $this->get_nominees($round, $voting_round);
			if (count($noms) > 0)
			{
				$result = new stdClass();
				$result->round = $round;
				if (count($noms) == 1)
				{
					$result->time = GAMETIME_VOTING_START;
				}
				else
				{
					$result->votingRound = $voting_round;
					$result->time = GAMETIME_VOTING;
					$result->nominee = $noms[count($noms) - 2];
					for ($i = 0; $i < count($noms) - 2; ++$i)
					{
						$n = $noms[$i];
						if ($votes[$n-1] == $max_votes)
						{
							$result->nominee = $n;
							break;
						}
					}
				}
			}
		}
		else if (count($winners) > 0 && $kill_all > $save_all)
		{
			$result = new stdClass();
			$result->round = $round;
			$result->votingRound = $voting_round;
			$result->time = GAMETIME_VOTING_KILL_ALL;
		}
		if (!is_null($result))
		{
			$result->winners = $winners;  // winners is not needed in time definition, but we use it in isVotingCanceled to avoid recalculating winners there
		}
		return $result;
	}
	
	private function get_shots($round)
	{
		$result = array();
		if ($round > 0)
		{
			$shooting_time = new stdClass();
			$shooting_time->round = $round;
			$shooting_time->time = GAMETIME_SHOOTING;
			for ($i = 0; $i < 10; ++$i)
			{
				if ($this->is_maf($i + 1))
				{
					$dt = $this->get_player_death_time($i + 1);
					if ($this->compare_gametimes($shooting_time, $dt) <= 0)
					{
						$player = $this->data->players[$i];
						$shot = NULL;
						if (isset($player->shooting) && $round <= count($player->shooting) && !is_null($player->shooting[$round - 1]))
						{
							$shot = $player->shooting[$round - 1] - 1;
						}
						$result[] = $shot;
					}
				}
			}
		}
		return $result;
	}
	
	// Whom the mafia took in a night, as a seat number, or 0 where the shot missed or there was
	// none. It is the mafia's own record that says it - every one of them still at the table
	// naming the same seat - and that is the only place it is left when a player who was shot is
	// afterwards taken out by the judge: their own death then holds the judge's word and nothing
	// of the night. See api/get/current_game.php, which reads it back out of here.
	function night_kill($round)
	{
		$index = $this->get_night_kill($round);
		return ($index >= 0) ? $index + 1 : 0;
	}

	private function get_night_kill($round)
	{
		$killed_index = -1;
		foreach ($this->get_shots($round) as $s)
		{
			if (is_null($s)) // not == null: seat 1 is index 0
			{
				return -1;
			}
			if ($killed_index < 0)
			{
				$killed_index = $s;
			}
			else if ($killed_index != $s)
			{
				return -1;
			}
		}
		return $killed_index;
	}
	
	function is_voting_canceled($round)
	{
		for ($i = 0; $i < 10; ++$i)
		{
			$player = $this->data->players[$i];
			if (isset($player->death) && is_object($player->death) && isset($player->death->type)) // the old formats say too little
			{
				$r = -2;
				if ($player->death->type == DEATH_TYPE_WARNINGS)
				{
					if (isset($player->death->round))
					{
						$r = $player->death->round;
					}
					else if (isset($player->death->time) && isset($player->death->time->round))
					{
						$r = $player->death->time->round;
					}
					else if (isset($player->warnings) && count($player->warnings) > 3)
					{
						$r = $player->warnings[3]->round;
					}
					else
					{
						return GAME_UNKNOWN;
					}
				}
				else if ($player->death->type == DEATH_TYPE_TECH_FOULS)
				{
					if (isset($player->death->round))
					{
						$r = $player->death->round;
					}
					else if (isset($player->death->time) && isset($player->death->time->round))
					{
						$r = $player->death->time->round;
					}
					else if (isset($player->techFouls) && count($player->techFouls) > 1)
					{
						$r = $player->techFouls[1]->round;
					}
					else
					{
						return GAME_UNKNOWN;
					}
				}
				else if (($player->death->type == DEATH_TYPE_GIVE_UP || $player->death->type == DEATH_TYPE_KICK_OUT || $player->death->type == DEATH_TYPE_TEAM_KICK_OUT))
				{
					if (isset($player->death->round))
					{
						$r = $player->death->round;
					}
					else if (isset($player->death->time) && isset($player->death->time->round))
					{
						$r = $player->death->time->round;
					}
					else
					{
						return GAME_UNKNOWN;
					}
				}

				if ($r == $round)
				{
					$d = $this->when_voting_is_decided($r);
					if ($d == NULL || $this->compare_gametimes($d, $this->get_player_death_time($i + 1), true) >= 0 && $i != $this->get_night_kill($r))
					{
						return GAME_YES;
					}
				}
				else if ($r == $round - 1)
				{
					$d = $this->when_voting_is_decided($r);
					if ($d != NULL && $this->compare_gametimes($d, $this->get_player_death_time($i + 1), true) < 0)
					{
						// when the one who is mod-killed is also voted out, the voting is not canceked in the next round
						$votedOut = false;
						foreach ($d->winners as $w)
						{
							if ($w == $i)
							{
								$votedOut = true;
								break;
							}
						}
						if (!$votedOut)
						{
							return GAME_YES;
						}
					}
				}
			}
		}
		return GAME_NO;
	}
	
	function is_round_critical($round)
	{
		if ($this->is_voting_canceled($round))
		{
			return false;
		}
		
		$voting_time = new stdClass();
		$voting_time->round = $round;
		$voting_time->time = GAMETIME_VOTING_START;
		$this->count_players($voting_time, $civs, $mafs);
		return $civs <= $mafs + 2;
	}
	
	function count_players($time, &$civs, &$mafs)
	{
		$mafs = 0;
		$civs = 0;
		for ($num = 1; $num <= 10; ++$num)
		{
			$death_time = $this->get_player_death_time($num);
			if (is_null($death_time) || $this->compare_gametimes($death_time, $time) > 0)
			{
				if ($this->is_maf($num))
				{
					++$mafs;
				}
				else
				{
					++$civs;
				}
			}
		}
	}
	
	// Note: next two functions are not what you expect. They are just a service functions for who_speaks_first($round)
	// They return next and prev speakers based on their alive status at the beginning of the round. Not based on their speech. 
	// They also do not consider who is speaking first/last. For example _prev_speaker(0, 0) returns 9, though 10 does not speak before 1 in round 0. Same: _next_speaker(9, 0) returns 0, thought 1 does not speak after 10.
	private function _next_speaker($index, $round)
	{
		// -1 is what is returned when nobody is at the table: the search starts from the first seat then, and it ends.
		if ($index < 0 || $index > 9)
		{
			$index = 9;
		}
		$day_start = new stdClass();
		$day_start->round = $round;
		$day_start->time = GAMETIME_NIGHT_KILL_SPEAKING;
		$end = $index;
		do
		{
			if (++$index >= 10)
			{
				$index = 0;
			}
			
			if ($this->compare_gametimes($this->get_player_death_time($index + 1), $day_start) > 0)
			{
				return $index;
			}
		}
		while ($index != $end);
		return -1;
	}

	private function _prev_speaker($index, $round)
	{
		if ($index < 0 || $index > 9)
		{
			$index = 0;
		}
		$day_start = new stdClass();
		$day_start->round = $round;
		$day_start->time = GAMETIME_NIGHT_KILL_SPEAKING;
		$end = $index;
		do
		{
			if (--$index < 0)
			{
				$index = 9;
			}
			
			if ($this->compare_gametimes($this->get_player_death_time($index + 1), $day_start) > 0)
			{
				return $index;
			}
		}
		while ($index != $end);
		return -1;
	}
	
	function who_speaks_first($round)
	{
		if ($round == 0)
		{
			return $this->_next_speaker(9, 0) + 1;
		}

		$prev = $this->who_speaks_first($round - 1) - 1;
		if (get_rule($this->get_rules(), RULES_ROTATION) == RULES_ROTATION_LAST)
		{
			$prev = $this->_next_speaker($this->_prev_speaker($prev, $round - 1), $round);
		}
		return $this->_next_speaker($prev, $round) + 1;
	}
	
		
	// function who_speaks_first($round)
	// {
		// // todo: support mafclub rules
		// $candidate = 1;
		// if ($round > 0)
		// {
			// $candidate = $this->who_speaks_first($round - 1) + 1;
			// if ($candidate > 10)
			// {
				// $candidate = 1;
			// }
		// }
		
		// $day_start = new stdClass();
		// $day_start->round = $round;
		// $day_start->time = GAMETIME_NIGHT_KILL_SPEAKING;
		// for ($i = 0; $i < 10; ++$i)
		// {
			// if ($this->compare_gametimes($this->get_player_death_time($candidate), $day_start) > 0)
			// {
				// break;
			// }
			// else if (++$candidate > 10)
			// {
				// $candidate = 1;
			// }
		// }
		// if ($i >= 10)
		// {
			// return 0;
		// }
		// return $candidate;
	// }
	
	// returns: -1 if num1 was nomimaned earlier; 1 if num2; 0 if none of them was nominated, or they are the same player
	// num1 and num2 are 1 based. The range is 1-10.
	function who_was_nominated_earlier($round, $num1, $num2, $voting_round = 0)
	{
		if ($num1 != $num2)
		{
			$reverse_coeff = (get_rule($this->get_rules(), RULES_SPLIT_ORDER) == RULES_SPLIT_ORDER_REVERSE && ($voting_round & 1) != 0) ? -1 : 1;
			$speaksFirst = $this->who_speaks_first($round);
			if ($speaksFirst < 1) // nobody is at the table that day
			{
				$speaksFirst = 1;
			}
			$i = $speaksFirst;
			do
			{
				$p = $this->data->players[$i - 1];
				if (isset($p->nominating) && $round < count($p->nominating))
				{
					$n = $p->nominating[$round];
					if ($n == $num1)
					{
						return -$reverse_coeff;
					}
					if ($n == $num2)
					{
						return $reverse_coeff;
					}
				}
				
				++$i;
				if ($i > 10)
				{
					$i = 1;
				}
			} while ($i != $speaksFirst);
		}
		return 0;
	}
	
	function init_votings($force = false)
	{
		if (!$force && isset($this->votings))
		{
			return;
		}
		
		$rounds_count = 0;
		for ($i = 0; $i < 10; ++$i)
		{
			$player = $this->data->players[$i];
			if (isset($player->nominating))
			{
				$rounds_count = max($rounds_count, count($player->nominating));
			}
			if (isset($player->voting))
			{
				$rounds_count = max($rounds_count, count($player->voting));
			}
		}
		
		$prev_voting_end_time = NULL;
		$this->votings = array();
		for ($round = 0; $round < $rounds_count; ++$round)
		{
			$voting = new stdClass();
			$first_speaker = $this->who_speaks_first($round);
			if ($first_speaker < 1) // nobody is at the table that day
			{
				$first_speaker = 1;
			}
			
			// nominations
			for ($i = $first_speaker; $i <= 10; ++$i)
			{
				$player = $this->data->players[$i-1];
				if (isset($player->nominating) && $round < count($player->nominating) && $player->nominating[$round] != NULL)
				{
					$nom = new stdClass();
					$nom->nominee = $player->nominating[$round];
					$nom->by = $i;
					if (!isset($voting->nominees))
					{
						$voting->nominees = array();
					}
					$voting->nominees[] = $nom;
				}
			}
			
			for ($i = 1; $i < $first_speaker; ++$i)
			{
				$player = $this->data->players[$i-1];
				if (isset($player->nominating) && $round < count($player->nominating) && $player->nominating[$round] != NULL)
				{
					$nom = new stdClass();
					$nom->nominee = $player->nominating[$round];
					$nom->by = $i;
					if (!isset($voting->nominees))
					{
						$voting->nominees = array();
					}
					$voting->nominees[] = $nom;
				}
			}
			
			// votings
			$total_voting_rounds = 1;
			for ($i = 0; $i < 10; ++$i)
			{
				$player = $this->data->players[$i];
				if (isset($player->voting) && $round < count($player->voting) && $player->voting[$round] != NULL)
				{
					if (!isset($voting->nominees))
					{
						$voting->nominees = array();
					}
					
					$v = $player->voting[$round];
					if (is_array($v))
					{
						$voting_rounds = count($v);
						if ($voting_rounds > 0 && is_bool($v[$voting_rounds-1]))
						{
							--$voting_rounds;
							if (!isset($voting->voted_to_kill))
							{
								$voting->voted_to_kill = array();
							}
							if ($v[$voting_rounds])
							{
								$voting->voted_to_kill[] = $i + 1;
							}
						}
						$total_voting_rounds = max($total_voting_rounds, $voting_rounds);
						
						for ($j = 0; $j < $voting_rounds; ++$j)
						{
							$vote = $v[$j];
							$nom = NULL;
							foreach ($voting->nominees as $n)
							{
								if ($n->nominee == $vote)
								{
									$nom = $n;
									break;
								}
							}
							
							if ($nom == NULL)
							{
								$nom = new stdClass();
								$nom->nominee = $vote;
								$voting->nominees[] = $nom;
							}
							
							if (!isset($nom->voting) || !is_array($nom->voting))
							{
								$nom->voting = array();
							}
							if (count($nom->voting) < $j)
							{
								for ($k = 0; $k < $j; ++$k)
								{
									$nom->voting[] = array();
								}
							}
							$nom->voting[$j][] = $i + 1;
						}
					}
					else
					{
						$nom = NULL;
						foreach ($voting->nominees as $n)
						{
							if ($n->nominee == $v)
							{
								$nom = $n;
								break;
							}
						}
						
						if ($nom == NULL)
						{
							$nom = new stdClass();
							$nom->nominee = $v;
							$voting->nominees[] = $nom;
						}
						
						if (!isset($nom->voting))
						{
							$nom->voting = array($i + 1);
						}
						else if (is_array($nom->voting[0]))
						{
							// There were multiple voting rounds. This player participated in the first round only. Apparently they was kicked off before the next rounds.
							$nom->voting[0][] = $i + 1;
						}
						else
						{
							$nom->voting[] = $i + 1;
						}
					}
				}
			}
			
			// winners
			if (isset($voting->nominees))
			{
				$max_votes = 0;
				$num_voters = 0;
				$voting_rounds = 0;
				foreach ($voting->nominees as $nom)
				{
					if (isset($nom->voting))
					{
						$count = count($nom->voting);
						if ($count > 0)
						{
							$last = $nom->voting[$count-1];
							if (is_array($last))
							{
								if ($voting_rounds > $count)
								{
									$count = 0;
								}
								else
								{									
									if ($voting_rounds < $count)
									{
										$voting_rounds = $count;
										$max_votes = 0;
										$num_voters = 0;
									}
									$count = count($last);
								}
							}
							$max_votes = max($max_votes, $count);
							$num_voters += $count;
						}
					}
				}
				if ($num_voters > 0)
				{
					$voting->voters = $num_voters;
				}
				
				foreach ($voting->nominees as $nom)
				{
					if (isset($nom->voting))
					{
						$count = count($nom->voting);
						if ($count > 0)
						{
							$last = $nom->voting[$count-1];
							if (is_array($last))
							{
								$count = count($last);
							}
							if ($count == $max_votes)
							{
								if (!isset($voting->winner))
								{
									$voting->winner = $nom->nominee;
								}
								else if (is_array($voting->winner))
								{
									$voting->winner[] = $nom->nominee;
								}
								else
								{
									$voting->winner = array($voting->winner);
									$voting->winner[] = $nom->nominee;
								}
							}
						}
					}
				}
				
				// are the winners killed
				$voting->killed = false;
				if (isset($voting->voted_to_kill))
				{
					$voting->killed = (count($voting->voted_to_kill) * 2 > $num_voters);
				}
				else if (isset($voting->winner))
				{
					$player_num = 0;
					if (is_numeric($voting->winner))
					{
						$player_num = $voting->winner;
					}
					else if (count($voting->winner) > 0)
					{
						$player_num = $voting->winner[0];
					}
					if ($player_num > 0)
					{
						$player = $this->data->players[$player_num-1];
						// Without the round and the type of a death (features u and t) it says only that the player left.
						if (isset($player->death) && is_object($player->death) && isset($player->death->round) && isset($player->death->type))
						{
							if ($player->death->round == $round && $player->death->type == DEATH_TYPE_DAY)
							{
								$voting->killed = true;
							}
							else if (isset($player->death->time) && $player->death->type != DEATH_TYPE_DAY && $player->death->type != DEATH_TYPE_NIGHT)
							{
								$last_speech_time = new stdClass();
								$last_speech_time->time = GAMETIME_DAY_KILL_SPEAKING;
								$last_speech_time->round = $round;
								$last_speech_time->speaker = $player_num;
								$last_speech_time->order = 1000000000; // make sure it is greater than any other order value
								$voting->killed = $this->compare_gametimes($player->death->time, $last_speech_time) < 0;
							}
						}
					}
				}
			}
			
			// Was voting canceled
			if ($this->is_voting_canceled($round) == GAME_YES)
			{
				$voting->canceled = true;
			}
			
			$this->votings[] = $voting;
		}
	}
	
	function reset_voting_info()
	{
		if (isset($this->voting))
		{
			unset($this->voting);
		}
	}
	
	function check_gametime($gt)
	{
		if (!isset($gt->round))
		{
			return 'round must be set.';
		}
		if (!is_numeric($gt->round) || $gt->round < 0)
		{
			return 'incorrect round "' . $gt->round . '" - it must a number greater than 0.';
		}
		if (!isset($gt->time))
		{
			return 'time must be set.';
		}
		switch ($gt->time)
		{
			case GAMETIME_START:
			case GAMETIME_ARRANGEMENT:
			case GAMETIME_RELAXED_SITTING:
			case GAMETIME_DAY_START:
			case GAMETIME_VOTING_START:
			case GAMETIME_NIGHT_KILL_SPEAKING:
			case GAMETIME_NIGHT_START:
			case GAMETIME_SHOOTING:
			case GAMETIME_DON:
			case GAMETIME_SHERIFF:
			case GAMETIME_NIGHT_END:
			case GAMETIME_END:
				break;
			case GAMETIME_VOTING_KILL_ALL:
				if (!isset($gt->votingRound))
				{
					return 'votingRound must be set.';
				}
				break;
			case GAMETIME_VOTING:
				if (!isset($gt->votingRound))
				{
					return 'votingRound must be set.';
				}
				if (!is_numeric($gt->votingRound) || $gt->votingRound < 0)
				{
					return 'incorrect votingRound "' . $gt->votingRound . '" - it must a number greater than 0.';
				}
				if (isset($gt->speaker))
				{
					if (!is_numeric($gt->speaker) || $gt->speaker < 1 || $gt->speaker > 10)
					{
						return 'incorect speaker "' . $gt->speaker . '" - it must be a number from 1 to 10.';
					}
				}
				if (isset($gt->nominee))
				{
					if (!is_numeric($gt->nominee) || $gt->nominee < 1 || $gt->nominee > 10)
					{
						return 'incorect nominee "' . $gt->nominee . '" - it must be a number from 1 to 10.';
					}
				}
				break;
			case GAMETIME_SPEAKING:
			case GAMETIME_DAY_KILL_SPEAKING:
				if (!isset($gt->speaker))
				{
					return 'speaker must be set when time is "' . GAMETIME_SPEAKING . '".';
				}
				if (!is_numeric($gt->speaker) || $gt->speaker < 1 || $gt->speaker > 10)
				{
					return 'incorect speaker "' . $gt->speaker . '" - it must be a number from 1 to 10.';
				}
				break;
			default:
				return 'incorrect time "' . $gt->time . '". Time must be one of: "' .
					GAMETIME_START . '", "' . GAMETIME_ARRANGEMENT . '", "' . GAMETIME_RELAXED_SITTING . '", "' . GAMETIME_DAY_START . '", "' . GAMETIME_NIGHT_KILL_SPEAKING . '", "' . GAMETIME_SPEAKING . '", "' . GAMETIME_VOTING_START . '", "' . GAMETIME_VOTING . '", "' . GAMETIME_VOTING_KILL_ALL . '", "' . 
					GAMETIME_DAY_KILL_SPEAKING . '", "' . GAMETIME_NIGHT_START . '", "' . GAMETIME_SHOOTING . '", "' . GAMETIME_DON . '", "' . GAMETIME_SHERIFF . '", "' . GAMETIME_NIGHT_END . '", or "' . GAMETIME_END . '".';
		}
		return NULL;
	}
	
	// returns <0 if $gt1 < $gt2; >0 if $gt1 > $gt2; 0 if $gt1 == $gt2
	function compare_gametimes($gt1, $gt2, $no_order = false)
	{
		$round1 = isset($gt1->round) ? $gt1->round : 0;
		$round2 = isset($gt2->round) ? $gt2->round : 0;
		if ($round1 != $round2)
		{
			return $round1 - $round2;
		}
		
		$time1 = isset($gt1->time) ? $gt1->time : GAMETIME_START;
		$time2 = isset($gt2->time) ? $gt2->time : GAMETIME_START;
		if ($time1 != $time2)
		{
			return Game::gametime_to_int($time1) - Game::gametime_to_int($time2);
		}
		
		$result = 0;
		switch ($time1)
		{
		case GAMETIME_SPEAKING:
			$speaks_first = $this->who_speaks_first($gt1->round);
			$speaker1 = ($gt1->speaker < $speaks_first ? 10 + $gt1->speaker : $gt1->speaker);
			$speaker2 = ($gt2->speaker < $speaks_first ? 10 + $gt2->speaker : $gt2->speaker);
			$result = $speaker1 - $speaker2;
			break;

		case GAMETIME_VOTING:
			if ($gt1->votingRound != $gt2->votingRound)
			{
				$result = $gt1->votingRound - $gt2->votingRound;
			}
			else if (isset($gt1->speaker))
			{
				$result = isset($gt2->speaker) ? $this->who_was_nominated_earlier($gt1->round, $gt1->speaker, $gt2->speaker, $gt1->votingRound) : (isset($gt2->nominee) ? -1 : 1);
			}
			else if (isset($gt1->nominee))
			{
				$result = isset($gt2->nominee) ? $this->who_was_nominated_earlier($gt1->round, $gt1->nominee, $gt2->nominee, $gt1->votingRound) : 1;
			}
			else
			{
				$result = isset($gt2->nominee) || isset($gt2->speaker) ? -1 : 0;
			}
			break;
			
		case GAMETIME_DAY_KILL_SPEAKING:
			$player1 = $this->data->players[$gt1->speaker-1];
			$voting_round = 0;
			if (isset($player1->voting) && $gt1->round < count($player1->voting) && is_array($player1->voting[$gt1->round]))
			{
				$voting_round = count($player1->voting[$gt1->round]);
				if ($voting_round < 0)
				{
					$voting_round = 0;
				}
			}
			$result = $this->who_was_nominated_earlier($gt1->round, $gt1->speaker, $gt2->speaker, $voting_round);
			break;
		}
		
		if ($result == 0 && !$no_order)
		{
			$result = (isset($gt1->order) ? $gt1->order : -1) - (isset($gt2->order) ? $gt2->order : -1);
		}
		return $result;
	}
	
	function cleanup_features()
	{
		if ($this->flags == GAME_FEATURE_MASK_ALL)
		{
			return;
		}

		$reinit_votings = false;
		$all_flags = GAME_FEATURE_MASK_ALL;
		while ($all_flags != 0)
		{
			$new_flags = $all_flags & ($all_flags - 1);
			$flag = $all_flags - $new_flags;
			$all_flags = $new_flags;
			if ($this->flags & $flag)
			{
				continue;
			}
			switch ($flag)
			{
			case GAME_FEATURE_FLAG_ARRANGEMENT:
				foreach ($this->data->players as $player)
				{
					if (isset($player->arranged))
					{
						unset($player->arranged);
					}
				}
				break;
			case GAME_FEATURE_FLAG_DON_CHECKS:
				foreach ($this->data->players as $player)
				{
					if (isset($player->don))
					{
						unset($player->don);
					}
				}
				break;
			case GAME_FEATURE_FLAG_SHERIFF_CHECKS:
				foreach ($this->data->players as $player)
				{
					if (isset($player->sheriff))
					{
						unset($player->sheriff);
					}
				}
				break;
			case GAME_FEATURE_FLAG_DEATH:
				foreach ($this->data->players as $player)
				{
					if (isset($player->death))
					{
						unset($player->death);
					}
				}
				$flag &= ~(GAME_FEATURE_FLAG_DEATH_TYPE | GAME_FEATURE_FLAG_DEATH_ROUND | GAME_FEATURE_FLAG_DEATH_TIME);
				$reinit_votings = true;
				break;
			case GAME_FEATURE_FLAG_DEATH_ROUND:
				foreach ($this->data->players as $player)
				{
					if (isset($player->death))
					{
						if (is_numeric($player->death))
						{
							$player->death = true;
						}
						else if (is_object($player->death))
						{
							if ($this->flags & GAME_FEATURE_FLAG_DEATH_TIME)
							{
								if (isset($player->death->round))
								{
									unset($player->death->round);
								}
							}
							else if (($this->flags & GAME_FEATURE_FLAG_DEATH_TYPE) != 0 && isset($player->death->type) && is_string($player->death->type))
							{
								$player->death = $player->death->type;
							}
							else
							{
								$player->death = true;
							}
						}
					}
				}
				$reinit_votings = true;
				break;
			case GAME_FEATURE_FLAG_DEATH_TYPE:
				foreach ($this->data->players as $player)
				{
					if (isset($player->death))
					{
						if (is_string($player->death))
						{
							$player->death = true;
						}
						else if (is_object($player->death))
						{
							if ($this->flags & GAME_FEATURE_FLAG_DEATH_TIME)
							{
								if (isset($player->death->type))
								{
									unset($player->death->type);
								}
							}
							else if (($this->flags & GAME_FEATURE_FLAG_DEATH_ROUND) != 0 && isset($player->death->round) && is_numeric($player->death->round))
							{
								$player->death = $player->death->round;
							}
							else
							{
								$player->death = true;
							}
						}
					}
				}
				$reinit_votings = true;
				break;
			case GAME_FEATURE_FLAG_DEATH_TIME:
				foreach ($this->data->players as $player)
				{
					if (isset($player->death) && is_object($player->death))
					{
						if ($this->flags & GAME_FEATURE_FLAG_DEATH_ROUND)
						{
							if ($this->flags & GAME_FEATURE_FLAG_DEATH_TYPE)
							{
								if (isset($player->death->time))
								{
									unset($player->death->time);
								}
							}
							else if (isset($player->death->round) && is_numeric($player->death->round))
							{
								$player->death = $player->death->round;
							}
							else
							{
								$player->death = true;
							}
						}
						else if ($this->flags & GAME_FEATURE_FLAG_DEATH_TYPE)
						{
							if (isset($player->death->type) && is_string($player->death->type))
							{
								$player->death = $player->death->type;
							}
							else
							{
								$player->death = true;
							}
						}
						else
						{
							$player->death = true;
						}
					}
				}
				break;
			case GAME_FEATURE_FLAG_LEGACY:
				foreach ($this->data->players as $player)
				{
					if (isset($player->legacy) && is_array($player->legacy))
					{
						unset($player->legacy);
					}
				}
				break;			
			case GAME_FEATURE_FLAG_SIMPLIFIED_LEGACY:
				foreach ($this->data->players as $player)
				{
					if (isset($player->legacy) && !is_array($player->legacy))
					{
						unset($player->legacy);
					}
				}
				break;
			case GAME_FEATURE_FLAG_SHOOTING:
				foreach ($this->data->players as $player)
				{
					if (isset($player->shooting))
					{
						unset($player->shooting);
					}
				}
				break;
			case GAME_FEATURE_FLAG_VOTING:
				foreach ($this->data->players as $player)
				{
					if (isset($player->voting))
					{
						unset($player->voting);
					}
				}
				$flag |= GAME_FEATURE_FLAG_VOTING_KILL_ALL;
				$reinit_votings = true;
				break;
			case GAME_FEATURE_FLAG_VOTING_KILL_ALL:
				foreach ($this->data->players as $player)
				{
					if (isset($player->voting))
					{
						foreach ($player->voting as $vote)
						{
							if (is_array($vote) && count($vote) > 0 && is_bool($vote[count($vote) - 1]))
							{
								array_pop($vote);
							}
						}
					}
				}
				$reinit_votings = true;
				break;
			case GAME_FEATURE_FLAG_NOMINATING:
				foreach ($this->data->players as $player)
				{
					if (isset($player->nominating))
					{
						unset($player->nominating);
					}
				}
				$reinit_votings = true;
				break;
			case GAME_FEATURE_FLAG_WARNINGS:
				foreach ($this->data->players as $player)
				{
					if (isset($player->warnings))
					{
						unset($player->warnings);
					}
				}
				break;
			case GAME_FEATURE_FLAG_TECH_FOULS:
				foreach ($this->data->players as $player)
				{
					if (isset($player->techFouls))
					{
						unset($player->techFouls);
					}
				}
				break;
			case GAME_FEATURE_FLAG_WARNINGS_DETAILS:
				foreach ($this->data->players as $player)
				{
					// Only the lists are counted: a game written down without the details has the numbers
					// already, and count() of a number is a fatal error from PHP 8 on.
					if (isset($player->warnings) && is_array($player->warnings))
					{
						$player->warnings = count($player->warnings);
					}
					if (isset($player->techFouls) && is_array($player->techFouls))
					{
						$player->techFouls = count($player->techFouls);
					}
				}
				break;
			// case GAME_FEATURE_FLAG_SPLITTING:
				// if (isset($this->data->splitting))
				// {
					// unset($this->data->splitting);
				// }
				// break;
			case GAME_FEATURE_FLAG_ON_RECORD:
				foreach ($this->data->players as $player)
				{
					if (isset($player->record))
					{
						unset($player->record);
					}
				}
				break;
			}
		}
		
		if (isset($this->votings) && $reinit_votings)
		{
			$this->init_votings(true);
		}
	}
	
	function remove_flags($flags)
	{
		$this->flags &= ~$flags;
		$this->data->features = Game::feature_flags_to_leters($this->flags);
		$this->cleanup_features();
	}
	
	static function feature_flags_to_leters($flags)
	{
		$letters = '';
		if ($flags & GAME_FEATURE_FLAG_ARRANGEMENT)
		{
			$letters .= 'a';
		}
		if ($flags & GAME_FEATURE_FLAG_DON_CHECKS)
		{
			$letters .= 'g';
		}
		if ($flags & GAME_FEATURE_FLAG_SHERIFF_CHECKS)
		{
			$letters .= 's';
		}
		if ($flags & GAME_FEATURE_FLAG_DEATH)
		{
			$letters .= 'd';
		}
		if ($flags & GAME_FEATURE_FLAG_DEATH_ROUND)
		{
			$letters .= 'u';
		}
		if ($flags & GAME_FEATURE_FLAG_DEATH_TYPE)
		{
			$letters .= 't';
		}
		if ($flags & GAME_FEATURE_FLAG_DEATH_TIME)
		{
			$letters .= 'c';
		}
		if ($flags & GAME_FEATURE_FLAG_LEGACY)
		{
			$letters .= 'l';
		}
		if ($flags & GAME_FEATURE_FLAG_SIMPLIFIED_LEGACY)
		{
			$letters .= 'i';
		}
		if ($flags & GAME_FEATURE_FLAG_DEATH_FIRST_NIGHT_ONLY)
		{
			$letters .= 'f';
		}
		if ($flags & GAME_FEATURE_FLAG_TIME_ESTIMATED)
		{
			$letters .= 'e';
		}
		if ($flags & GAME_FEATURE_FLAG_SHOOTING)
		{
			$letters .= 'h';
		}
		if ($flags & GAME_FEATURE_FLAG_VOTING)
		{
			$letters .= 'v';
		}
		if ($flags & GAME_FEATURE_FLAG_VOTING_KILL_ALL)
		{
			$letters .= 'k';
		}
		if ($flags & GAME_FEATURE_FLAG_NOMINATING)
		{
			$letters .= 'n';
		}
		if ($flags & GAME_FEATURE_FLAG_WARNINGS)
		{
			$letters .= 'w';
		}
		if ($flags & GAME_FEATURE_FLAG_WARNINGS_DETAILS)
		{
			$letters .= 'r';
		}
		if ($flags & GAME_FEATURE_FLAG_TECH_FOULS)
		{
			$letters .= 'x';
		}
		// if ($flags & GAME_FEATURE_FLAG_SPLITTING)
		// {
			// $letters .= 'p';
		// }
		if ($flags & GAME_FEATURE_FLAG_ON_RECORD)
		{
			$letters .= 'o';
		}
		return $letters;
	}
	
	static function leters_to_feature_flags($letters)
	{
		$flags = 0;
		for ($i = 0; $i < strlen($letters); ++$i)
		{
			switch ($letters[$i])
			{
			case 'a':
				$flags |= GAME_FEATURE_FLAG_ARRANGEMENT;
				break;
			case 'g':
				$flags |= GAME_FEATURE_FLAG_DON_CHECKS;
				break;
			case 's':
				$flags |= GAME_FEATURE_FLAG_SHERIFF_CHECKS;
				break;
			case 'd':
				$flags |= GAME_FEATURE_FLAG_DEATH;
				break;
			case 'u':
				$flags |= GAME_FEATURE_FLAG_DEATH_ROUND;
				break;
			case 't':
				$flags |= GAME_FEATURE_FLAG_DEATH_TYPE;
				break;
			case 'c':
				$flags |= GAME_FEATURE_FLAG_DEATH_TIME;
				break;
			case 'l':
				$flags |= GAME_FEATURE_FLAG_LEGACY;
				break;
			case 'i':
				$flags |= GAME_FEATURE_FLAG_SIMPLIFIED_LEGACY;
				break;
			case 'f':
				$flags |= GAME_FEATURE_FLAG_DEATH_FIRST_NIGHT_ONLY;
				break;
			case 'e':
				$flags |= GAME_FEATURE_FLAG_TIME_ESTIMATED;
				break;
			case 'h':
				$flags |= GAME_FEATURE_FLAG_SHOOTING;
				break;
			case 'v':
				$flags |= GAME_FEATURE_FLAG_VOTING;
				break;
			case 'k':
				$flags |= GAME_FEATURE_FLAG_VOTING_KILL_ALL;
				break;
			case 'n':
				$flags |= GAME_FEATURE_FLAG_NOMINATING;
				break;
			case 'w':
				$flags |= GAME_FEATURE_FLAG_WARNINGS;
				break;
			case 'r':
				$flags |= GAME_FEATURE_FLAG_WARNINGS_DETAILS;
				break;
			case 'x':
				$flags |= GAME_FEATURE_FLAG_TECH_FOULS;
				break;
			// case 'p':
				// $flags |= GAME_FEATURE_FLAG_SPLITTING;
				// break;
			case 'o':
				$flags |= GAME_FEATURE_FLAG_ON_RECORD;
				break;
			}
		}
		return $flags;
	}
	
	function get_nominees($round, $voting_round)
	{
		$noms = array();
		if ($voting_round > 0)
		{
			$votes = array(0,0,0,0,0,0,0,0,0,0);
			for ($i = 0; $i < 10; ++$i)
			{
				$p = $this->data->players[$i];
				if (isset($p->voting) && $round < count($p->voting) && !is_null($p->voting[$round]))
				{
					// A hand that was not put up for anybody in that count is not a vote for
					// anybody. Without this it is counted against seat zero, which is nobody's
					// seat and falls outside the tally.
					$vote = NULL;
					if (is_array($p->voting[$round]))
					{
						if ($voting_round <= count($p->voting[$round]))
						{
							$vote = $p->voting[$round][$voting_round - 1];
						}
					}
					else if ($voting_round == 1)
					{
						$vote = $p->voting[$round];
					}
					if (is_numeric($vote) && $vote >= 1 && $vote <= 10)
					{
						++$votes[$vote - 1];
					}
				}
			}
			$max = 0;
			foreach ($votes as $v)
			{
				$max = max($v, $max);
			}
			if ($max > 0)
			{
				$first = $this->who_speaks_first($round) - 1;
				if ($first < 0) // nobody is at the table that day
				{
					return $noms;
				}
				$i = $first;
				do
				{
					$p = $this->data->players[$i];
					if (isset($p->nominating) && !is_null($p->nominating) && $round < count($p->nominating))
					{
						$n = $p->nominating[$round];
						if (!is_null($n) && $votes[$n-1] == $max)
						{
							$noms[] = $n;
						}
					}
					if (++$i >= 10)
					{
						$i = 0;
					}
				}
				while ($i != $first);
			}
		}
		else
		{
			$first = $this->who_speaks_first($round) - 1;
			if ($first < 0) // nobody is at the table that day
			{
				return $noms;
			}
			$i = $first;
			do
			{
				$p = $this->data->players[$i];
				if (isset($p->nominating) && $round < count($p->nominating) && !is_null($p->nominating[$round]))
				{
					$noms[] = $p->nominating[$round];
				}
				if (++$i >= 10)
				{
					$i = 0;
				}
			}
			while ($i != $first);
		}
		if (get_rule($this->get_rules(), RULES_SPLIT_ORDER) == RULES_SPLIT_ORDER_REVERSE && ($voting_round & 1) != 0)
		{
			$beg = 0;
			$end = count($noms) - 1;
			while ($beg < $end)
			{
				$n = $noms[$beg];
				$noms[$beg++] = $noms[$end];
				$noms[$end--] = $n;
			}
		}
		return $noms;
	}
	
	function get_actions()
	{
		$actions = array();
		$arrangement = NULL;
		$shooting = array();
		for($i = 0; $i < 10; ++$i)
		{
			$player = $this->data->players[$i];
			$no_shooting_info = !isset($this->data->features) || strpos($this->data->features, 'h') === false;
			if (isset($player->arranged))
			{
				if ($arrangement == NULL)
				{
					$arrangement = new stdClass();
					$arrangement->round = 0;
					$arrangement->time = GAMETIME_ARRANGEMENT;
					$arrangement->action = GAME_ACTION_ARRANGEMENT;
					$arrangement->players = array();
					$actions[] = $arrangement;
				}
				for ($j = count($arrangement->players); $j < $player->arranged - 1; ++$j)
				{
					$arrangement->players[$j] = NULL;
				}
				$arrangement->players[$player->arranged - 1] = $i + 1;
			}
			if (isset($player->record))
			{
				foreach ($player->record as $record)
				{
					$action = clone $record;
					$action->action = GAME_ACTION_ON_RECORD;
					$action->speaker = $i + 1;
					$actions[] = $action;
				}
			}
			if (isset($player->death))
			{
				$action = $this->get_player_death_time($i + 1, true);
				if ($action == NULL)
				{
					$action = new stdClass();
				}
				$action->action = GAME_ACTION_LEAVING;
				$action->player = $i + 1;
				$actions[] = $action;
				
				if ($no_shooting_info && isset($player->death->type) && isset($player->death->round) && $player->death->type == DEATH_TYPE_NIGHT)
				{
					// add shooting when shooting is missing
					$action = new stdClass();
					$action->round = $player->death->round;
					$action->time = GAMETIME_SHOOTING;
					$action->action = GAME_ACTION_SHOOTING;
					$action->shooting = $i + 1;
					$actions[] = $action;
				}
			}
			if (isset($player->warnings) && is_array($player->warnings))
			{
				foreach ($player->warnings as $warning)
				{
					$action = clone $warning;
					$action->action = GAME_ACTION_WARNING;
					$action->player = $i + 1;
					$actions[] = $action;
				}
			}
			if (isset($player->techFouls) && is_array($player->techFouls))
			{
				foreach ($player->techFouls as $techFoul)
				{
					$action = clone $techFoul;
					$action->action = GAME_ACTION_TECH_FOUL;
					$action->player = $i + 1;
					$actions[] = $action;
				}
			}
			if (isset($player->don))
			{
				$action = new stdClass();
				$action->round = $player->don;
				$action->time = GAMETIME_DON;
				$action->action = GAME_ACTION_DON;
				$action->player = $i + 1;
				$actions[] = $action;
			}
			if (isset($player->sheriff))
			{
				$action = new stdClass();
				$action->round = $player->sheriff;
				$action->time = GAMETIME_SHERIFF;
				$action->action = GAME_ACTION_SHERIFF;
				$action->player = $i + 1;
				$actions[] = $action;
			}
			if (isset($player->legacy))
			{
				$action = new stdClass();
				$action->round = 1;
				if (isset($player->dead))
				{
					if (is_numeric($player->dead))
					{
						$action->round = $player->dead;
					}
					else if(isset($player->dead->round))
					{
						$action->round = $player->dead->round;
					}
				}
				$action->time = GAMETIME_NIGHT_KILL_SPEAKING;
				$action->action = GAME_ACTION_LEGACY;
				$action->player = $i + 1;
				$action->legacy = $player->legacy;
				$actions[] = $action;
			}
			if (isset($player->shooting))
			{
				for ($round = count($shooting); $round < count($player->shooting); ++$round)
				{
					$action = new stdClass();
					$action->round = $round + 1;
					$action->time = GAMETIME_SHOOTING;
					$action->action = GAME_ACTION_SHOOTING;
					$action->shooting = array();
					$actions[] = $action;
					$shooting[] = $action;
				}
				
				for ($round = 0; $round < count($player->shooting); ++$round)
				{
					$shooting[$round]->shooting[$player->shooting[$round]][] = $i+1;
				}
			}
		}
		
		$this->init_votings();
		//print_json($this->votings);
		for ($round = 0; $round < count($this->votings); ++$round)
		{
			$voting = $this->votings[$round];
			if (!isset($voting->nominees))
			{
				continue;
			}
			$voting_rounds = 1;
			foreach ($voting->nominees as $nominee)
			{
				if (isset($nominee->by))
				{
					$action = new stdClass();
					$action->round = $round;
					$action->time = GAMETIME_SPEAKING;
					$action->action = GAME_ACTION_NOMINATING;
					$action->speaker = $nominee->by;
					$action->nominee = $nominee->nominee;
					$actions[] = $action;
				}
				if (isset($nominee->voting) && count($nominee->voting) > 0)
				{
					$voting_rounds = max($voting_rounds, count($nominee->voting));
					if (is_array($nominee->voting[0]))
					{
						for ($votingRound = 0; $votingRound < count($nominee->voting); ++$votingRound)
						{
							$action = new stdClass();
							$action->round = $round;
							$action->time = GAMETIME_VOTING;
							$action->votingRound = $votingRound;
							$action->nominee = $nominee->nominee;
							$action->action = GAME_ACTION_VOTING;
							$action->votes = $nominee->voting[$votingRound];
							$actions[] = $action;
						}
					}
					else
					{
						$action = new stdClass();
						$action->round = $round;
						$action->time = GAMETIME_VOTING;
						$action->votingRound = 0;
						$action->nominee = $nominee->nominee;
						$action->action = GAME_ACTION_VOTING;
						$action->votes = $nominee->voting;
						$actions[] = $action;
					}
				}
			}
			if (isset($voting->voted_to_kill))
			{
				$noms = array();
				foreach ($voting->nominees as $nominee)
				{
					if (isset($nominee->voting) && count($nominee->voting) == $voting_rounds)
					{
						$noms[] = $nominee->nominee;
					}
				}
				
				$action = new stdClass();
				$action->round = $round;
				$action->time = GAMETIME_VOTING_KILL_ALL;
				$action->votingRound = $voting_rounds + 1;
				$action->votes = $voting->voted_to_kill;
				$action->nominees = $noms;
				$action->action = GAME_ACTION_KILL_ALL;
				$actions[] = $action;
			}
		}
		usort($actions, array($this, 'compare_gametimes'));
		return $actions;
	}
	
	function is_maf($player_num)
	{
		$player = $this->data->players[$player_num-1];
		return isset($player->role) && ($player->role == 'don' || $player->role == 'maf');
	}
	
	function is_sheriff($player_num)
	{
		$player = $this->data->players[$player_num-1];
		return isset($player->role) && $player->role == 'sheriff';
	}
	
	function get_mafiaratings_points()
	{
		// Collect all actions related to mafiaratings points
		$actions = array();
		$voting = array();
		$shooting = array();
		$shooting_time = new stdClass();
		$shooting_time->time = GAMETIME_SHOOTING;
		$sheriff_index = 0;
		for($i = 0; $i < 10; ++$i)
		{
			$player = $this->data->players[$i];
			if (isset($player->record))
			{
				foreach ($player->record as $record)
				{
					$action = clone $record;
					$action->speaker = $i + 1;
					$actions[] = $action;
				}
			}
			if (isset($player->sheriff))
			{
				$action = new stdClass();
				$action->round = $player->sheriff;
				$action->time = GAMETIME_SHERIFF;
				if ($this->is_maf($i + 1))
				{
					$action->player = - $i - 1;
				}
				else
				{
					$action->player = $i + 1;
				}
				$actions[] = $action;
				$sheriff_index = $i;
			}
			if (isset($player->legacy) && is_array($player->legacy))
			{
				$action = new stdClass();
				$action->round = 1;
				if (isset($player->dead))
				{
					if (is_numeric($player->dead))
					{
						$action->round = $player->dead;
					}
					else if(isset($player->dead->round))
					{
						$action->round = $player->dead->round;
					}
				}
				$action->time = GAMETIME_NIGHT_KILL_SPEAKING;
				$action->speaker = $i + 1;
				$action->record = array();
				$maf_count = 0;
				foreach ($player->legacy as $l)
				{
					if ($this->is_maf($l))
					{
						++$maf_count;
					}
					$action->record[] = -$l;
				}
				if ($maf_count > 1) // we don't want to penalize player who is forced to leave three black colors without enough options.
				{
					$actions[] = $action;
				}
			}
			if (isset($player->shooting))
			{
				$death_time = $this->get_player_death_time($i + 1);
				for ($round = 0; $round < count($player->shooting) && $round < count($shooting); ++$round)
				{
					$shooting_time->round = $round + 1;
					if ($death_time == NULL || $this->compare_gametimes($death_time, $shooting_time) >= 0)
					{
						if ($shooting[$round] != $player->shooting[$round])
						{
							$shooting[$round] = NULL;
						}
					}						
				}
				
				for (; $round < count($player->shooting); ++$round)
				{
					$shooting_time->round = $round + 1;
					if ($death_time == NULL || $this->compare_gametimes($death_time, $shooting_time) >= 0)
					{
						$shooting[] = $player->shooting[$round];
					}
					else
					{
						$shooting[] = NULL;
					}
				}
				
				for (; $round < count($shooting); ++$round)
				{
					$shooting_time->round = $round + 1;
					if ($death_time == NULL || $this->compare_gametimes($death_time, $shooting_time) >= 0)
					{
						$shooting[$round] = NULL;
					}					
				}
			}
			if (isset($player->voting))
			{
				for ($round = count($voting); $round < count($player->voting); ++$round)
				{
					if ($round == 0)
					{
						$voting[] = NULL;
					}
					else
					{
						$v = new stdClass();
						$v->round = $round;
						$v->time = GAMETIME_VOTING_KILL_ALL; // it is more than possible that voting does not have this phase. We set it for sorting reasons - it is guaranteed before the speaches of killed players, and guaranteed after the splitting speaches.
						$v->voting = array();
						$voting[] = $v;
						$actions[] = $v;
					}
				}
				
				for ($round = 1; $round < count($player->voting); ++$round)
				{
					$v = $voting[$round];
					
					$voted_to = $player->voting[$round];
					if (is_null($voted_to))
					{
						$voted_to = 0;
					}
					else if (is_array($voted_to))
					{
						$last_index = count($voted_to) - 1;
						if ($last_index >= 0)
						{
							if (is_bool($voted_to[$last_index]))
							{
								if (!isset($v->kill_all))
								{
									$v->kill_all = array();
								}
								if ($voted_to[$last_index])
								{
									$v->kill_all[] = $i + 1;
								}
								else
								{
									$v->kill_all[] = - $i - 1;
								}
								if ($last_index > 0)
								{
									$voted_to = $voted_to[$last_index - 1];
								}
							}
							else
							{
								$voted_to = $voted_to[$last_index];
							}
						}
						else
						{
							$voted_to = 0;
						}
					}
					
					if ($voted_to > 0)
					{
						if (!array_key_exists($voted_to, $v->voting))
						{
							$v->voting[$voted_to] = array();
						}
						$v->voting[$voted_to][] = $i + 1;
					}
				}
			}
		}
		
		for ($round = 0; $round < count($shooting); ++$round)
		{
			if ($shooting[$round] != NULL)
			{
				$action = new stdClass();
				$action->time = GAMETIME_SHOOTING;
				$action->round = $round + 1;
				$action->player = $shooting[$round];
				$actions[] = $action;
			}
		}
		
		usort($actions, array($this, 'compare_gametimes'));

		// calculate redness
		$redness = array(0.7, 0.7, 0.7, 0.7, 0.7, 0.7, 0.7, 0.7, 0.7, 0.7);
		foreach ($actions as $action)
		{
			$new_redness = $redness;
			switch ($action->time)
			{
				case GAMETIME_SHOOTING:
					$new_redness[$action->player-1] += (1 - $redness[$action->player-1]) * SHOOTING_REDNESS_COEFF;
					// nothing to do with the points
					break;
				case GAMETIME_SHERIFF:
					if ($action->player > 0)
					{
						$new_redness[$action->player-1] += (1 - $redness[$action->player-1]) * $redness[$sheriff_index] * DAMPING_COEFF;
					}
					else
					{
						$new_redness[-$action->player-1] *= (1 - $redness[$sheriff_index] * DAMPING_COEFF);
					}
					// nothing to do with the points
					break;
				case GAMETIME_VOTING_KILL_ALL: // voted out
					$voting_time = new stdClass();
					$voting_time->round = $action->round;
					$voting_time->time = GAMETIME_VOTING_START;
					$this->count_players($voting_time, $civs, $mafs);
					
					$max_votes = 0;
					foreach ($action->voting as $dst => $votes)
					{
						$max_votes = max($max_votes, count($votes));
					}

					$action->points = array();
					if (isset($action->kill_all))
					{
						$civ_winners = 0;
						$maf_winners = 0;
						$winners = array();
						foreach ($action->voting as $dst => $votes)
						{
							if (count($votes) == $max_votes)
							{
								$winners[] = $dst;
								if ($this->is_maf($dst))
								{
									++$maf_winners;
								}
								else
								{
									++$civ_winners;
								}
							}
						}
						
						$critical = ($civs - count($winners) - $mafs <= 1);
						$killed = 0;
						foreach ($action->kill_all as $src)
						{
							if ($src < 0)
							{
								--$killed;
							}
							else
							{
								++$killed;
							}
						}
						$killed = ($killed > 0);
						
						$kill_all_red_votes_count = 0;
						$kill_all_votes_count = 0;
						foreach ($action->kill_all as $src)
						{
							if ($src < 0)
							{
								continue;
							}
							++$kill_all_votes_count;
							if (!$this->is_maf($src))
							{
								++$kill_all_red_votes_count;
							}
							foreach ($winners as $dst)
							{
								if ($src == $dst)
								{
									continue;
								}
								$new_redness[$dst-1] *= (1 - $redness[$src-1] * DAMPING_COEFF);
							}
						}
						
						foreach ($action->kill_all as $src)
						{
							if ($src < 0 || $this->is_maf($src))
							{
								continue;
							}
							
							foreach ($winners as $dst)
							{
								if ($src == $dst)
								{
									continue;
								}
								
								$pts = ($redness[$dst-1] - $new_redness[$dst-1]) * ($killed ? DECIDING_VOTE_COEFF : 1) / $kill_all_red_votes_count;
								if ($this->is_maf($dst))
								{
									$action->points[] = array($src, $dst, $pts);
									$action->points[] = array($dst, $src, -$pts);
								}
								else if ($critical || $this->is_sheriff($dst))
								{
									$action->points[] = array($src, $dst, -$pts);
								}
							}
						}
					}
					else
					{
						$winner = 0;
						foreach ($action->voting as $dst => $votes)
						{
							if (count($votes) == $max_votes)
							{
								$winner = $dst;
							}
							
							foreach ($votes as $src)
							{
								if ($src == $dst)
								{
									continue;
								}
								$new_redness[$dst-1] *= (1 - $redness[$src-1] * DAMPING_COEFF);
							}
						}
						
						foreach ($action->voting as $dst => $votes)
						{
							$votes_count = 0;
							$red_votes_count = 0;
							foreach ($votes as $src)
							{
								++$votes_count;
								if (!$this->is_maf($src))
								{
									++$red_votes_count;
								}
							}

							foreach ($votes as $src)
							{
								if ($src == $dst || $this->is_maf($src))
								{
									continue;
								}
								
								$pts = ($redness[$dst-1] - $new_redness[$dst-1]) * ($dst == $winner ? DECIDING_VOTE_COEFF : 1) / $red_votes_count;
								if ($this->is_maf($dst))
								{
									$action->points[] = array($src, $dst, $pts);
									$action->points[] = array($dst, $src, -$pts);
								}
								else if ($civs <= $mafs + 2) // critical round
								{
									$action->points[] = array($src, $dst, -$pts);
								}
							}
						}
					}
					break;
				case GAMETIME_NIGHT_KILL_SPEAKING: // legacy and or on record
				case GAMETIME_SPEAKING:
				case GAMETIME_VOTING: // splitting speach
				case GAMETIME_DAY_KILL_SPEAKING:
					$action->points = array();
					foreach ($action->record as $r)
					{
						$src = $action->speaker;
						if ($r > 0)
						{
							$dst = $r;
							$new_redness[$dst-1] += (1 - $redness[$dst-1]) * $redness[$src-1] * DAMPING_COEFF;
						}
						else
						{
							$dst = -$r;
							$new_redness[$dst-1] *= (1 - $redness[$src-1] * DAMPING_COEFF);
						}
						
						if (!$this->is_maf($src))
						{
							$pts = $redness[$dst-1] - $new_redness[$dst-1];
							if ($this->is_maf($dst))
							{
								$action->points[] = array($src, $dst, $pts);
								$action->points[] = array($dst, $src, -$pts);
							}
							else
							{
								$action->points[] = array($src, $dst, -$pts);
							}
						}
					}
					break;
			}
			$redness = $new_redness;
			
			// normalize redness
			$sum = 0;
			foreach ($redness as $r)
			{
				$sum += $r;
			}
			if ($sum > 7.000001)
			{
				$delta = 7 / $sum;
				for ($i = 0; $i < 10; ++$i)
				{
					$redness[$i] *= $delta;
					$redness[$i] = min($redness[$i], max($redness[$i], 0), 1);
				}
			}
			else if ($sum < 6.999999)
			{
				$delta = (7 - $sum) / (10 - $sum);
				for ($i = 0; $i < 10; ++$i)
				{
					$redness[$i] += (1 - $redness[$i]) * $delta;
					$redness[$i] = min($redness[$i], max($redness[$i], 0), 1);
				}
			}
			
			// arrays are copied in php
			$action->redness = $redness; 
		}
		
		// calculate points
		$pos_points = array(array(0,0,0,0,0,0,0,0,0,0));
		$neg_points = array(array(0,0,0,0,0,0,0,0,0,0));
		for ($i = 1; $i < 10; ++$i)
		{
			$pos_points[] = $pos_points[0];
			$neg_points[] = $neg_points[0];
		}
		
		// calculate for civs
		foreach ($actions as $action)
		{
			if (!isset($action->points))
			{
				continue;
			}
			foreach ($action->points as $ap)
			{
				$src = $ap[0];
				$dst = $ap[1];
				$p = $ap[2];
				if ($p < 0)
				{
					$neg_points[$src-1][$dst-1] = min($neg_points[$src-1][$dst-1], $p);
				}
				else
				{
					$pos_points[$src-1][$dst-1] = max($pos_points[$src-1][$dst-1], $p);
				}
			}
		}

		// Now multiply winners positive points by 2 and divide their negative points by 2
		for ($i = 0; $i < 10; ++$i)
		{
			$player = $this->data->players[$i];
			if (isset($player->role) && $player->role != 'civ' && $player->role != 'sheriff')
			{
				$winner = ($this->data->winner == 'maf');
			}
			else
			{
				$winner = ($this->data->winner == 'civ');
			}
			if ($winner)
			{
				for ($j = 0; $j < 10; ++$j)
				{
					$pos_points[$i][$j] *= 2;
					$neg_points[$i][$j] /= 2;
				}
			}
		}
		
		$result = new stdClass();
		$result->actions = $actions;
		$result->pos_points = $pos_points;
		$result->neg_points = $neg_points;
		//throw new Exc($result);
		
		// Now calculate mean and variance for points
		$result->red_stats = new VarianceUpdater();
		$result->black_stats = new VarianceUpdater();
		for ($i = 0; $i < 10; ++$i)
		{
			$player = $this->data->players[$i];
			$points = 0;
			for ($j = 0; $j < 10; ++$j)
			{
				$points += $pos_points[$i][$j] + $neg_points[$i][$j];
			}
			
			if (isset($player->role) && $player->role != 'civ' && $player->role != 'sheriff')
			{
				$result->black_stats->addNumber($points);
			}
			else
			{
				$result->red_stats->addNumber($points);
			}
		}
		
		// Now get current stat params and generate new stats
		$red_stats = new VarianceUpdater();
		$black_stats = new VarianceUpdater();
		$query = new DbQuery(
			'SELECT red_num, red_mean, red_variance, black_num, black_mean, black_variance FROM mr_bonus_stats'.
			' WHERE time < ? OR (time = ? AND game_id < ?)'.
			' ORDER BY time DESC, game_id DESC'.
			' LIMIT 1', $this->data->endTime, $this->data->endTime, $this->data->id);
		if ($row = $query->next())
		{
			list ($red_num, $red_mean, $red_variance, $black_num, $black_mean, $black_variance) = $row;
			$red_stats->addSet($red_num, $red_mean, $red_variance);
			$black_stats->addSet($black_num, $black_mean, $black_variance);
		}
		$result->red_stats->addSet($red_stats);
		$result->black_stats->addSet($black_stats);
		
		if ($black_stats->n <= 24) // it has to be more than 8 games, because mean and variance are too volatile in the first games
		{
			$red_stats = new VarianceUpdater(56, 0.799352, 0.708711);
			$black_stats = new VarianceUpdater(24, -0.491751, 0.196616); // Numbers are taken from the actual 8-th game.
		}
		
		// Now normalize black stats to red stats
		if ($black_stats->variance > 0)
		{
			$result->black_scale = sqrt($red_stats->variance / $black_stats->variance);
		}
		else
		{
			$result->black_scale = 1;
		}
		$result->black_shift = $red_stats->mean - $result->black_scale * $black_stats->mean;
		
		for ($i = 0; $i < 10; ++$i)
		{
			$player = $this->data->players[$i];
			if (isset($player->role) && $player->role != 'civ' && $player->role != 'sheriff')
			{
				for ($j = 0; $j < 10; ++$j)
				{
					$player1 = $this->data->players[$j];
					if (!isset($player1->role) || $player1->role == 'civ' || $player1->role == 'sheriff')
					{
						$result->pos_points[$i][$j] = $result->black_scale * $result->pos_points[$i][$j] + $result->black_shift / 14;
						$result->neg_points[$i][$j] = $result->black_scale * $result->neg_points[$i][$j] + $result->black_shift / 14;
					}
					// $result->pos_points[$i][$j] = $result->black_scale * $result->pos_points[$i][$j] + $result->black_shift / 20;
					// $result->neg_points[$i][$j] = $result->black_scale * $result->neg_points[$i][$j] + $result->black_shift / 20;
				}
			}
		}
		return $result;
	}
	
	private static function add_time_help($param, $event)
	{
		$param->sub_param('round', 'round number when ' . $event . ' starting from 0');
		$param->sub_param('time', 'what was happening in the game when ' . $event . '. Possible values are:<ul>
			<li>"start": the game just started.</li>
			<li>"arrangement": mafia is arranging.</li>
			<li>"day start": a day just started.</li>
			<li>"night kill speaking": a player killed in night is speaking.</li>
			<li>"speaking": a player is speaking their normal day-speach.</li>
			<li>"voting": players are voting</li>
			<li>"day kill speaking": a voted-out player is speaking.</li>
			<li>"shooting": mafia is shooting.</li>
			<li>"don": don is checking.</li>
			<li>"sheriff": sheriff is checking.</li>
			<li>"end": the game just ended.</li>
		</ul>');
		$param->sub_param('speaker', 'an additional parameter specifying who was speaking when ' . $event . '. A number from 1 to 10. It must be set when time is one of: "speaking", "day kill speaking", or "night kill speaking". It can be set when time is "voting". When it is set for "voting" phase, this means that ' . $event . ' when one of the split players was speaking.', 'it is not applicable.');
		$param->sub_param('votingRound', 'voting round number. It can be set when the type is "voting". For example we have 9 players: 1-2-3 voted for 4; 4-5-6 voted for 7; 7-8-9 voted for 1. We call it votingRound 0. Then: 1-2-3-5 voted for 4; 4-6-8-9 voted for 7; 7 voted for 1. We call it votingRound 1. Etc. So for example if our structure is { "time": "voting", "speaker":1, "votingRound":1 }, this means that ' . $event . ' when player 1 was speaking after the second split. If votingRound was 0 or missing, this would mean that 1 was speaking after the first split.', 'either voting round is 0, or type is not "voting"');
		$param->sub_param('nominee', 'who were players voting for when ' . $event . '. It can only be set when time is "voting". For example: { "time":"voting", "nominee":1, "votingRound":1 } means that ' . $event . ' when town was voting for 1 in the second split (voting round 1).', $event . ' not in the voting phase.');
	}
	
	function get_gametime_text($gametime, $output_player_function = 'get_player_number_html')
	{
		// The default names a function that only the pages showing a game define. Anywhere
		// else - include/game_log.php telling a game in words to a text broadcast, for one -
		// it is a function that is not there, and PHP 8 answers a call to one of those with a
		// fatal error rather than with a warning: the whole answer goes, not just the name
		// that was wanted. Where there is nothing to make a name with, the seat says who it is.
		if (!is_callable($output_player_function))
		{
			$output_player_function = function ($game, $num) { return $num; };
		}
		
		if (!isset($gametime->time))
		{
			return get_label('at unknown time');
		}
		
		switch ($gametime->time)
		{
			case GAMETIME_START:
				return get_label('at the beginning of the game');
			case GAMETIME_ARRANGEMENT:
				return get_label('when mafia arranges');
			case GAMETIME_RELAXED_SITTING:
				return get_label('during relaxed sitting');
			case GAMETIME_DAY_START:
				return get_label('at the beginning of the day');
			case GAMETIME_NIGHT_KILL_SPEAKING:
				for ($i = 0; $i < 10; ++$i)
				{
					$player = $this->data->players[$i];
					if (isset($player->death) && isset($player->death->type) && isset($player->death->round) && $player->death->type == DEATH_TYPE_NIGHT && $player->death->round == $gametime->round)
					{
						return get_label('during [0]\'s last speech', call_user_func($output_player_function, $this, $i+1));
					}
				}
				return get_label('during night kill last speech');
			case GAMETIME_SPEAKING:
				return get_label('during [0]\'s speech', call_user_func($output_player_function, $this, $gametime->speaker));
			case GAMETIME_VOTING_START:
				return get_label('at the beginning of the votings');
			case GAMETIME_VOTING:
				if (isset($gametime->nominee))
				{
					return get_label('during voting for [0]', call_user_func($output_player_function, $this, $gametime->nominee));
				}
				else if (isset($gametime->speaker))
				{
					return get_label('when [0] gives their 30 second speech on split', call_user_func($output_player_function, $this, $gametime->speaker));
				}
				return get_label('during votings');
			case GAMETIME_VOTING_KILL_ALL:
				return get_label('during votings for killing all');
			case GAMETIME_DAY_KILL_SPEAKING:
				return get_label('during [0]\'s last speech', call_user_func($output_player_function, $this, $gametime->speaker));
				break;
			case GAMETIME_NIGHT_START:
				return get_label('when the night starts');
			case GAMETIME_SHOOTING:
				return get_label('when the mafia shoots');
			case GAMETIME_DON:
				return get_label('when the don checks');
			case GAMETIME_SHERIFF:
				return get_label('when the sheriff checks');
			case GAMETIME_NIGHT_END:
				return get_label('when the night ends');
			case GAMETIME_END:
				return get_label('at the end of the game');
		}
		return '';
	}
	
	function is_participant($user_id)
	{
		if ($this->data->moderator->id == $user_id)
		{
			return true;
		}
		
		for ($i = 0; $i < 10; ++$i)
		{
			if (isset($this->data->players[$i]->id) && $this->data->players[$i]->id == $user_id)
			{
				return true;
			}
		}
		return false;
	}
	
	function change_user($user_id, $new_user_id, $nickname = NULL)
	{
		if ($user_id == 0 || !$this->is_participant($user_id))
		{
			return false;
		}
		
		$data = $this->data;
		if ($new_user_id != $user_id && $new_user_id > 0 && $this->is_participant($new_user_id))
		{
			throw new Exc(get_label('Unable to change one user to another in the game [0] because they both participated in it.', $data->id));
		}
		
		if ($data->moderator->id == $user_id)
		{
			if ($new_user_id <= 0)
			{
				throw new Exc(get_label('Unable to delete user from the game [0] because they refereed it. Try to merge them with someone instead.', $data->id));
			}
			$data->moderator->id = $new_user_id;
		}
		else for ($i = 0; $i < 10; ++$i)
		{
			$player = $data->players[$i];
			if (isset($player->id) && $player->id == $user_id)
			{
				if ($new_user_id != 0)
				{
					$player->id = $new_user_id;
				}
				else
				{
					unset($player->id);
				}
				if ($nickname != NULL)
				{
					$player->name = $nickname;
				}
				break;
			}
		}
		return true;
	}
	
	function setup_event()
	{
		global $_profile, $_lang;
		
		$data = $this->data;
		list($timezone, $club_rules, $club_scoring_id, $club_langs, $fee, $currency_id) = Db::record(get_label('club'), 'SELECT ct.timezone, c.rules, c.scoring_id, c.langs, c.fee, c.currency_id FROM clubs c JOIN cities ct ON c.city_id = ct.id WHERE c.id = ?', $data->clubId);
		
		if (!isset($data->rules))
		{
			$data->rules = $club_rules;
		}
		
		$tournament_id = NULL;
		if (isset($data->eventId))
		{
			list($tournament_id, $timezone, $event_start, $event_duration) = Db::record(get_label('event'), 'SELECT e.tournament_id, c.timezone, e.start_time, e.duration FROM events e JOIN addresses a ON a.id = e.address_id JOIN cities c ON c.id = a.city_id WHERE e.id = ?', $data->eventId);
		}
		else
		{
			$start_time = $data->startTime;
			if (!is_numeric($start_time))
			{
				$start_time = get_datetime($start_time, $timezone);
			}
			
			$end_time = $data->endTime;
			if (!is_numeric($end_time))
			{
				$end_time = get_datetime($end_time, $timezone);
			}
			
			$events = array();
			$query = new DbQuery('SELECT e.id, c.timezone, e.start_time, e.duration, e.tournament_id FROM events e JOIN addresses a ON a.id = e.address_id JOIN cities c ON c.id = a.city_id WHERE e.club_id = ? AND e.start_time + e.duration + ' . GAME_TO_EVENT_MAX_DISTANCE . ' >= ? AND e.start_time - ' . GAME_TO_EVENT_MAX_DISTANCE . ' <= ?', $data->clubId, $start_time, $end_time);
			while ($row = $query->next())
			{
				$events[] = $row;
			}
			
			switch (count($events))
			{
				case 0:
					// create event
					list($address_id, $address_name, $timezone, $address_count) = Db::record(get_label('address'), 'SELECT a.id, na.name, c.timezone, (SELECT count(*) FROM events e WHERE e.address_id = a.id) cnt FROM addresses a JOIN names na ON na.id = a.name_id AND (na.langs & '.$_lang.') <> 0 JOIN cities c ON c.id = a.city_id WHERE a.club_id = ? AND (a.flags & ' . ADDRESS_FLAG_NOT_USED . ') = 0 ORDER BY cnt DESC, a.id DESC LIMIT 1', $data->clubId);
					list($scoring_version) = Db::record(get_label('scoring'), 'SELECT version FROM scoring_versions WHERE scoring_id = ? ORDER BY version DESC LIMIT 1', $club_scoring_id);
					
					$scoring_options = '{}';
					
					if (!is_numeric($data->startTime))
					{
						$data->startTime = $start_time = get_datetime($data->startTime, $timezone);
					}
					if (!is_numeric($data->endTime))
					{
						$data->endTime = $end_time = get_datetime($data->endTime, $timezone);
					}
					$event_start = $start_time;
					$event_duration = $end_time - $start_time;
					// Named "Games on [date]", as any event given no name - see default_event_name_id().
					$event_name_id = default_event_name_id($event_start, $timezone);

					Db::exec(
						get_label('event'), 
						// This event is made up to hold a game played outside any of them, so it has
						// no notes and belongs to no tournament round. Both columns are NOT NULL
						// with no default and have to be named: a strict MySQL refuses the row
						// rather than filling them in.
						'INSERT INTO events (name_id, address_id, club_id, start_time, duration, notes, flags, languages, rules, scoring_id, scoring_version, scoring_options, fee, currency_id, round) ' .
						'VALUES (?, ?, ?, ?, ?, \'\', ?, ?, ?, ?, ?, ?, ?, ?, 0)',
						$event_name_id, $address_id, $data->clubId, $event_start, $event_duration,
						// Outside a tournament, like every event of its own - see alter202.sql.
						EVENT_FLAG_ALL_CAN_REFEREE | EVENT_FLAG_HIDE_ROLES, $club_langs, $data->rules,
						$club_scoring_id, $scoring_version, $scoring_options, $fee, $currency_id);
					list ($event_id) = Db::record(get_label('event'), 'SELECT LAST_INSERT_ID()');
				
					$log_details = new stdClass();
					$event_names = new Names($event_name_id, get_label('event name'));
					$log_details->name = $event_names->to_string();
					$log_details->name_id = $event_name_id;
					$log_details->address_name = $address_name;
					$log_details->address_id = $address_id;
					$log_details->start = format_date($event_start, $timezone, true);
					$log_details->duration = $event_duration;
					$log_details->flags = EVENT_FLAG_ALL_CAN_REFEREE;
					$log_details->langs = $club_langs;
					$log_details->rules_code = $data->rules;
					$log_details->scoring_id = $club_scoring_id;
					$log_details->scoring_version = $scoring_version;
					db_log(LOG_OBJECT_EVENT, 'created', $log_details, $event_id, $data->clubId);
					break;
					
				case 1:
					list($event_id, $timezone, $event_start, $event_duration, $tournament_id) = $events[0];
					break;
					
				default:
					// find the closest event
					$event = $events[0];
					$distance = GAME_TO_EVENT_MAX_DISTANCE;
					foreach ($events as $row)
					{
						list($event_id, $event_timezone, $event_start, $event_duration, $tournament_id) = $row;
						$event_distance = max($event_start - $end_time, $start_time - $event_start - $event_duration);
						if ($event_distance < $distance)
						{
							$event = $event_id;
							$distance = $event_distance;
						}
					}
					list($event_id, $event_timezone, $event_start, $event_duration, $tournament_id) = $event;
					break;
			}
			$data->eventId = (int)$event_id;
		}
		
		// Change times to timestamps using event timezone if needed
		if (!is_numeric($data->startTime))
		{
			$data->startTime = get_datetime($data->startTime, $timezone);
		}
		if (!is_numeric($data->endTime))
		{
			$data->endTime = get_datetime($data->endTime, $timezone);
		}
		
		// Update event if needed
		$update_event = false;
		if ($event_start > $data->startTime)
		{
			$update_event = true;
			$event_start = $data->startTime;
		}
		// A game left unfinished and written down days later ends when it was written down. It was not
		// played until then, and its event does not last until then.
		if ($event_start + $event_duration < $data->endTime && $data->endTime - $data->startTime <= GAME_MAX_DURATION)
		{
			$update_event = true;
			$event_duration = $data->endTime - $event_start;
		}
		if ($update_event)
		{
			Db::exec(get_label('event'), 'UPDATE events SET start_time = ?, duration = ? WHERE id = ?', $event_start, $event_duration, $data->eventId);
		}
		
		// Now make sure tournament field is ok
		if (isset($data->tournamentId) && $data->tournamentId != $tournament_id)
		{
			list($tournament_name, $tournament_flags) = Db::record(get_label('tournament'), 'SELECT n.name, t.flags FROM tournaments t JOIN names n ON n.id = t.name_id AND (n.langs & '.$_lang.') <> 0 WHERE t.id = ?', $data->tournamentId);
			if (($tournament_flags | TOURNAMENT_FLAG_SINGLE_GAME) == 0)
			{
				throw new Exc(get_label('Game [0] can not be played in the tournament [1]', $this->id, $tournament_name));
			}
		}
		return $timezone;
	}
	
	// Whether the game is canceled - see update().
	static function is_canceled($data)
	{
		return isset($data->canceled) && $data->canceled;
	}

	// returns true if the ratings are to be rebuild as the result of the update
	function update()
	{
		$this->check(false);
		$data = $this->data;
		$json = $this->to_json();
		$old_feature_flags = $this->flags;
		// "rating": false in the json is a game out of competition - it does not count in its event and
		// tournament. The name is older than the rating games: whether a game goes into the ratings is
		// worked out from its players, see update_game_rating_flag().
		$is_counted = !isset($data->rating) || $data->rating;
		// "canceled": true is a game that is as if it was not played - an objection to it was accepted (see
		// api/ops/objection.php): no players, no stats, no ratings. It is in the json, as everything else of the game,
		// so that the game stays canceled whoever saves it again.
		$is_canceled = Game::is_canceled($data);
		
		if (!isset($data->id))
		{
			throw new Exc(get_label('Game number is not set.'));
		}
		list($flags, $old_end_time, $old_event_id, $old_tournament_id, $old_table_num, $old_game_num) = Db::record(get_label('game'),
			'SELECT flags, end_time, event_id, tournament_id, table_num, game_num FROM games WHERE id = ?', $data->id);
		$flags = (int)$flags;
		$old_end_time = (int)$old_end_time;
				
		if (!isset($data->clubId))
		{
			throw new Exc(get_label('Club id is not set.'));
		}
		
		if (!isset($data->startTime))
		{
			throw new Exc(get_label('Game start time is not set.'));
		}
		
		if (!isset($data->endTime))
		{
			throw new Exc(get_label('Game end time is not set.'));
		}
		
		if (!isset($data->language))
		{
			$data->language = 'ru';
		}
		$language = get_lang_by_code($data->language);
		
		if (!isset($data->rules))
		{
			$data->rules = DEFAULT_RULES;
		}
		
		// Fix json if needed and save original json to game_issues table
		Db::exec(get_label('game issue'), 'DELETE FROM game_issues WHERE game_id = ? AND feature_flags = ?', $data->id, $this->flags); 
		if (isset($this->issues))
		{
			$this->check(true);
			$new_json = $this->to_json();
			$issues = '<ul>';
			foreach ($this->issues as $issue)
			{
				$issues .= '<li>' . $issue . '</li>';
			}
			$issues .= '</ul>';
			Db::exec(get_label('game issue'), 'INSERT INTO game_issues (game_id, json, issues, feature_flags, new_feature_flags) VALUES (?, ?, ?, ?, ?)', $data->id, $json, $issues, $old_feature_flags, $this->flags);
			$json = $new_json;
			
			// A number: the id comes from the JSON the client sent, and goes into the HTML of the notification.
			$game_id = (int)$data->id;
			if ($this->notify_admins)
			{
				notify_admins($game_id, 'game_issues.php', function() use ($game_id)
				{
					return get_label('The game #[0] has consistency issues.', $game_id);
				}, true, true); // even if the main administrator saved it: the site tells about the game, not about them
			}
		}
		
		$rebuild_ratings = false;
		$old_user_ids = array();
		if (($flags & GAME_FLAG_CANCELED) == 0)
		{
			// Who was at the table before the change: a player taken out of the game may stop being a
			// rating player, or become one later.
			$old_user_ids = query_user_ids(new DbQuery('SELECT user_id FROM players WHERE game_id = ?', $data->id));

			// clean up stats
			Db::exec(get_label('user'), 'UPDATE users SET games_moderated = games_moderated - 1 WHERE id = (SELECT moderator_id FROM games WHERE id = ?)', $data->id);
			Db::exec(get_label('user'), 'UPDATE players p JOIN users u ON u.id = p.user_id SET u.games = u.games - 1, u.games_won = u.games_won - p.won, u.rating = u.rating - p.rating_earned, u.red_rating = u.red_rating - p.rating_earned WHERE p.game_id = ? AND p.role <= ' . ROLE_SHERIFF, $data->id);
			Db::exec(get_label('user'), 'UPDATE players p JOIN users u ON u.id = p.user_id SET u.games = u.games - 1, u.games_won = u.games_won - p.won, u.rating = u.rating - p.rating_earned, u.black_rating = u.black_rating - p.rating_earned WHERE p.game_id = ? AND p.role >= ' . ROLE_MAFIA, $data->id);
			Db::exec(get_label('player'), 'DELETE FROM dons WHERE game_id = ?', $data->id);
			Db::exec(get_label('player'), 'DELETE FROM sheriffs WHERE game_id = ?', $data->id);
			Db::exec(get_label('player'), 'DELETE FROM mafiosos WHERE game_id = ?', $data->id);
			Db::exec(get_label('player'), 'DELETE FROM players WHERE game_id = ?', $data->id);
		}
		
		// Save game json and feature flags
		$timezone = $this->setup_event();
		
		$tournament_id = isset($data->tournamentId) ? $data->tournamentId : NULL;
		if ($data->winner == 'maf')
		{
			$game_result = GAME_RESULT_MAFIA;
		}
		else if ($data->winner == 'civ')
		{
			$game_result = GAME_RESULT_TOWN;
		}
		else if ($data->winner == 'tie')
		{
			$game_result = GAME_RESULT_TIE;
		}
		else
		{
			throw new Exc(get_label('Unknown [0]', get_label('result')));
		}
		
		$table_num = isset($data->tableNum) ? $data->tableNum : NULL;
		$game_num = isset($data->gameNum) ? $data->gameNum : NULL;

		// Who was still at the table when it ended, which is how a game is talked about
		// afterwards: the town takes the last mafioso out, the mafia draws level at 1 on 1, 2 on
		// 2 or 3 on 3. A player with a death of any kind has left the table, whether they were
		// shot, voted out or sent away by the referee.
		//
		// A team kick out is noted on the way past. One player is sent away and the other team
		// wins there and then, so the game was decided off the table and the numbers above say
		// nothing about how close it was - which is why it is counted as its own kind of result
		// rather than as an ordinary win.
		$maf_alive = 0;
		$civ_alive = 0;
		$team_kick_out = false;
		$game_players = (isset($data->players) && is_array($data->players)) ? $data->players : array();
		foreach ($game_players as $game_player)
		{
			if (!is_object($game_player))
			{
				continue;
			}
			if (isset($game_player->death))
			{
				$death = $game_player->death;
				$death_type = is_string($death) ? $death : (isset($death->type) ? $death->type : '');
				if ($death_type == DEATH_TYPE_TEAM_KICK_OUT)
				{
					$team_kick_out = true;
				}
				continue;
			}
			if (isset($game_player->role) && ($game_player->role == 'maf' || $game_player->role == 'don'))
			{
				++$maf_alive;
			}
			else
			{
				++$civ_alive;
			}
		}

		// What happened in it that the page of the town wins counts - see include/town_wins.php.
		$situations = game_situations($data, $this->flags);

		Db::exec(get_label('game'),
			'UPDATE games SET json = ?, feature_flags = ?, club_id = ?, event_id = ?, tournament_id = ?, moderator_id = ?, ' .
				'language = ?, start_time = ?, end_time = ?, result = ?, ' .
				'rules = ?, flags = ?, table_num = ?, game_num = ?, maf_alive = ?, civ_alive = ?, situations = ? WHERE id = ?',
			$json, $this->flags, $data->clubId, $data->eventId, $tournament_id, $data->moderator->id,
			$language, $data->startTime, $data->endTime, $game_result,
			$data->rules, ($is_counted ? GAME_FLAG_COUNTED : 0) | ($team_kick_out ? GAME_FLAG_TEAM_KICK_OUT : 0) | ($is_canceled ? GAME_FLAG_CANCELED : 0),
			$table_num, $game_num, $maf_alive, $civ_alive, $situations, $data->id);

		// A game of a finished tournament has changed - added by an import, edited afterwards - so
		// whether its rounds were played to their seating has to be asked again: the check is made
		// once and the tournament marked, see extract_seatings in seating_optimization.php. Every
		// game save passes through here, the imports from iMafia, MWT and EMO among them.
		if (!is_null($tournament_id) && $tournament_id > 0)
		{
			Db::exec(get_label('tournament'),
				'UPDATE tournaments SET flags = flags & ~' . TOURNAMENT_FLAG_SEATING_EXTRACTED . ' WHERE id = ? AND (flags & ' . TOURNAMENT_FLAG_SEATING_EXTRACTED . ') <> 0',
				$tournament_id);
		}
		
		if (!$is_canceled)
		{
			$stats = new GamePlayersStats($this);
			$stats->save();
			
			// The players who are at the table now, and the ones who were and are not any more, may have
			// become rating players at another moment: this game may be their thirtieth, or their first in
			// a tournament, or have stopped being it.
			$user_ids = array_merge($old_user_ids, query_user_ids(new DbQuery('SELECT user_id FROM players WHERE game_id = ?', $data->id)));
			$rebuild_from = update_rating_since($user_ids);

			// calculate ratings - and whether the game is a rating one at all
			update_game_ratings($data->id);

			// The games after this one have to be rebuilt if this one is or was a rating game, from where
			// it is or where it was, whichever is earlier.
			list($new_flags) = Db::record(get_label('game'), 'SELECT flags FROM games WHERE id = ?', $data->id);
			if ((($flags | $new_flags) & GAME_FLAG_RATING) != 0)
			{
				$time = min($old_end_time, $data->endTime);
				$rebuild_from = is_null($rebuild_from) ? $time : min($rebuild_from, $time);
			}
			if (!is_null($rebuild_from))
			{
				$rebuild_ratings = Game::rebuild_ratings_from_time($rebuild_from, $data->id);
			}

			Db::exec(get_label('user'), 'UPDATE players p JOIN users u ON u.id = p.user_id SET u.games = u.games + 1, u.games_won = u.games_won + p.won, u.rating = u.rating + p.rating_earned, u.red_rating = u.red_rating + p.rating_earned, u.flags = u.flags & ~' . USER_FLAG_RESET_RED_RATING . ' WHERE p.game_id = ? AND p.role <= ' . ROLE_SHERIFF, $data->id);
			Db::exec(get_label('user'), 'UPDATE players p JOIN users u ON u.id = p.user_id SET u.games = u.games + 1, u.games_won = u.games_won + p.won, u.rating = u.rating + p.rating_earned, u.black_rating = u.black_rating + p.rating_earned, u.flags = u.flags & ~' . USER_FLAG_RESET_BLACK_RATING . ' WHERE p.game_id = ? AND p.role >= ' . ROLE_MAFIA, $data->id);
			Db::exec(get_label('user'), 'UPDATE users SET games_moderated = games_moderated + 1 WHERE id = ?', $data->moderator->id);
		}
		else
		{
			// Canceled now: its players are gone from it, and may stop being rating players or become them later. The
			// games after it have to be rebuilt if it was a rating game.
			$rebuild_from = update_rating_since($old_user_ids);
			if (($flags & GAME_FLAG_RATING) != 0)
			{
				$rebuild_from = is_null($rebuild_from) ? $old_end_time : min($rebuild_from, $old_end_time);
			}
			if (!is_null($rebuild_from))
			{
				$rebuild_ratings = Game::rebuild_ratings_from_time($rebuild_from, $data->id);
			}
		}

		Db::exec(get_label('event'), 'UPDATE events SET flags = (flags & ~' . EVENT_FLAG_FINISHED . ') WHERE id = ?', $data->eventId);
		Db::exec(get_label('tournament'), 'UPDATE tournaments SET flags = (flags & ~' . TOURNAMENT_FLAG_FINISHED . ') WHERE id = ?', $tournament_id);
		Db::exec(get_label('score'), 'DELETE FROM event_scores_cache WHERE event_id = ?', $data->eventId);
		Db::exec(get_label('score'), 'DELETE FROM tournament_scores_cache WHERE tournament_id = ?', $tournament_id);

		// A game moved to another game day - from a round of a tournament to another (see move_to_event() in
		// api/ops/game.php): the game day and the tournament it has left are worked out again too.
		if (!is_null($old_event_id) && $old_event_id != $data->eventId)
		{
			Db::exec(get_label('event'), 'UPDATE events SET flags = (flags & ~' . EVENT_FLAG_FINISHED . ') WHERE id = ?', $old_event_id);
			Db::exec(get_label('score'), 'DELETE FROM event_scores_cache WHERE event_id = ?', $old_event_id);
			Game::close_up_numbers($old_event_id, $old_table_num, $old_game_num);
		}
		if (!is_null($old_tournament_id) && $old_tournament_id != $tournament_id)
		{
			Db::exec(get_label('tournament'), 'UPDATE tournaments SET flags = (flags & ~' . (TOURNAMENT_FLAG_FINISHED | TOURNAMENT_FLAG_SEATING_EXTRACTED) . ') WHERE id = ?', $old_tournament_id);
			Db::exec(get_label('score'), 'DELETE FROM tournament_scores_cache WHERE tournament_id = ?', $old_tournament_id);
		}

		db_log(LOG_OBJECT_GAME, 'updated', NULL, $data->id, $data->clubId);
		return $rebuild_ratings;
	}

	// A game has left a game day: the games after it at its table move a number down, so that the numbers
	// go on with no gap. The number is in the json of a game too. The games being played are left alone - their
	// numbers are in the game screens - and so are the test ones.
	//
	// Not in a game day with a seating: there the number of a game is its tour of the seating (see the test game
	// in api/ops/game.php), and a tour without a game is a game that is not in yet - the one moved away, as a
	// rule, entered here by mistake.
	static function close_up_numbers($event_id, $table_num, $game_num)
	{
		if (is_null($game_num) || (int)$game_num == GAME_NUM_TEST)
		{
			return;
		}
		list ($misc) = Db::record(get_label('event'), 'SELECT misc FROM events WHERE id = ?', $event_id);
		$misc = is_null($misc) ? NULL : json_decode($misc);
		if (is_object($misc) && isset($misc->seating) && isset($misc->seating->rounds))
		{
			return;
		}
		$game_num = (int)$game_num;
		if (is_null($table_num))
		{
			$query = new DbQuery('SELECT id, json, game_num FROM games WHERE event_id = ? AND table_num IS NULL AND game_num > ? ORDER BY game_num', $event_id, $game_num);
		}
		else
		{
			$query = new DbQuery('SELECT id, json, game_num FROM games WHERE event_id = ? AND table_num = ? AND game_num > ? ORDER BY game_num', $event_id, (int)$table_num, $game_num);
		}
		$games = array();
		while ($row = $query->next())
		{
			$games[] = $row;
		}
		foreach ($games as $row)
		{
			list ($id, $json, $num) = $row;
			$num = (int)$num - 1;
			$game_data = json_decode($json);
			if (is_object($game_data))
			{
				$game_data->gameNum = $num;
				$json = json_encode($game_data);
			}
			Db::exec(get_label('game'), 'UPDATE games SET game_num = ?, json = ? WHERE id = ?', $num, $json, $id);
		}
	}
	
	function create()
	{
		global $_profile;
		
		$rebuild_ratings = false;
		$data = $this->data;
		if (isset($data->features))
		{
			$feature_flags = Game::leters_to_feature_flags($data->features);
		}
		
		if (isset($data->eventId) && $data->eventId > 0)
		{
			$tournament_id = isset($data->tournamentId) ? $data->tournamentId : NULL;
			$table_num = isset($data->tableNum) ? $data->tableNum : NULL;
			$game_num = isset($data->gameNum) ? $data->gameNum : NULL;
			check_permissions(PERMISSION_CLUB_REFEREE | PERMISSION_EVENT_REFEREE | PERMISSION_TOURNAMENT_REFEREE, $data->clubId, $data->eventId, $tournament_id);

			// The test game of a table leaves nothing behind: played to the end, it is only taken
			// off the table, as though it had been cancelled. See GAME_NUM_TEST.
			if (isset($data->test) && $data->test && !is_null($game_num) && (int)$game_num == GAME_NUM_TEST && !is_null($table_num))
			{
				Db::exec(get_label('game'), 'DELETE FROM current_games WHERE event_id = ? AND table_num = ? AND game_num = ?', $data->eventId, $table_num, $game_num);
				return false;
			}

			if ($data->winner == 'maf')
			{
				$result_code = GAME_RESULT_MAFIA;
			}
			else if ($data->winner == 'civ')
			{
				$result_code = GAME_RESULT_TOWN;
			}
			else if ($data->winner == 'tie')
			{
				$result_code = GAME_RESULT_TIE;
			}
			else
			{
				throw new Exc(get_label('Unknown [0]', get_label('result')));
			}
			
			// The number this game is being written under may have been taken while it was
			// being played - most often by the very game it was mistaken for. The screen asks
			// when it opens and every save asks again, but a game is written down here, and
			// this is the last moment anything can be said about it. Without it both games
			// went in and the table was left with two first games.
			if (!is_null($table_num) && !is_null($game_num))
			{
				$query = new DbQuery('SELECT id FROM games WHERE event_id = ? AND table_num = ? AND game_num = ?', $data->eventId, $table_num, $game_num);
				if ($row = $query->next())
				{
					list ($gid) = $row;
					throw new Exc(get_label('The game is not saved: game [0] at table [1] has already been played (#[2]). Do not close this page - free the number and save again.', $game_num, $table_num, $gid));
				}
			}

			Db::begin();
			Db::exec(get_label('game'),
				// json is NOT NULL and, being TEXT, cannot carry a default, so it has to be
				// given here: under strict mode leaving it out fails the insert outright.
				'INSERT INTO games (club_id, event_id, tournament_id, moderator_id, user_id, language, start_time, end_time, result, rules, table_num, game_num, json) ' .
					'VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, \'\')',
				$data->clubId, $data->eventId, $tournament_id, $data->moderator->id, $_profile->user_id, get_lang_by_code($data->language),
				$data->startTime, $data->endTime, $result_code, $data->rules, $table_num, $game_num);
			list ($data->id) = Db::record(get_label('game'), 'SELECT LAST_INSERT_ID()');
			$data->id = (int)$data->id;

			$rebuild_ratings = $this->update();

			// Where this game begins in the broadcast of its table, tied to it now rather than
			// afterwards: everything needed is known by now, since an interruption of the
			// stream after the game does not move the game and the ones before it have already
			// been measured. The moment used is the one this site stamped when the roles began to
			// be handed out, not the one the referee's browser stamped - a laptop with the wrong
			// clock would move the game in the recording by exactly as much as the clock is out.
			$query = new DbQuery('SELECT start_time FROM current_games WHERE event_id = ? AND table_num = ? AND game_num = ?',
				$data->eventId, $table_num, $game_num);
			$moment = 0;
			if ($row = $query->next())
			{
				list ($moment) = $row;
				$moment = (int)$moment;
			}
			// And nothing about it may stand between the referee and a game that saves. A game
			// that cannot be placed - no broadcast, none covering that moment, nothing known
			// about its timing yet - is simply left unplaced for the broadcasts page to pick
			// up later.
			if ($moment > 0 && !is_null($table_num))
			{
				require_once __DIR__ . '/broadcast.php';
				try
				{
					broadcast_bind_game($data->id, $data->eventId, $tournament_id, $table_num, $moment,
						get_lang_by_code($data->language), $data->clubId);
				}
				catch (Exception $e)
				{
				}
			}

			Db::exec(get_label('game'), 'DELETE FROM current_games WHERE event_id = ? AND table_num = ? AND game_num = ?', $data->eventId, $table_num, $game_num);
			
			// What the referee is asked about is kept against their account by the features op of
			// api/ops/game.php, when they answer it, and not from here. This used to write the
			// letters of the game that was being saved, which is not the same thing twice over: a
			// game brought in from another site carries the letters of that site - always 'ldutfe'
			// - and reset whoever imported it to almost nothing, and a letter the game lost for
			// want of anything to put under it was lost from the account with it.
			Db::commit();
		}
		else
		{
			unset($_SESSION['demogame']);
		}
		return $rebuild_ratings;
	}
	
	static function convert_to_current_version($game)
	{
		if (!isset($game->version) || $game->version != GAME_CURRENT_VERSION)
		{
			// insert the code for the future versions that converts older versions to the current one
			$game->version = GAME_CURRENT_VERSION;
		}
	}
	
	static function rebuild_ratings($game_id, $end_time)
	{
		$query = new DbQuery('SELECT r.id, r.game_id, g.end_time FROM rebuild_ratings r LEFT OUTER JOIN games g ON g.id = r.game_id WHERE r.start_time = 0');
		if ($row = $query->next())
		{
			list($rebuild_id, $old_game_id, $old_game_end_time) = $row;
			if (is_null($game_id) || (!is_null($old_game_id) && ($end_time < $old_game_end_time || ($end_time == $old_game_end_time && $game_id < $old_game_id))))
			{
				Db::exec(get_label('game'), 'UPDATE rebuild_ratings SET game_id = ? WHERE id = ?', $game_id, $rebuild_id);
			}
		}
		else
		{
			// A start_time and an end_time of 0 are what mark the request as not picked up yet -
			// rebuild_ratings.php looks for exactly that. They are NOT NULL with no default, as
			// are the counters, so under strict mode they have to be named rather than left to
			// the server to zero out.
			Db::exec(get_label('game'),
				'INSERT INTO rebuild_ratings (game_id, start_time, end_time, average_game_proceeding_time, batch_size, games_proceeded, ratings_changed)' .
					' VALUES (?, 0, 0, 0, 0, 0, 0)', $game_id);
		}
	}
	
	// Asks for the ratings to be rebuilt from the games that ended at $time or later - the ones a change
	// may have made rating or non-rating games. $except_game_id is a game that is already done: when it
	// is the only one there, there is nothing to rebuild. Returns whether anything is to be rebuilt.
	static function rebuild_ratings_from_time($time, $except_game_id = NULL)
	{
		$query = new DbQuery('SELECT id FROM games WHERE end_time >= ? AND (flags & ' . GAME_FLAG_CANCELED . ') = 0 AND id <> ? LIMIT 1', $time, is_null($except_game_id) ? 0 : $except_game_id);
		if (!$query->next())
		{
			return false;
		}

		// The rebuilding starts after a game, so it is given the last one before that time - or none,
		// which rebuilds everything.
		$prev_game_id = NULL;
		$prev_end_time = $time;
		$query = new DbQuery('SELECT id, end_time FROM games WHERE end_time < ? ORDER BY end_time DESC, id DESC LIMIT 1', $time);
		if ($row = $query->next())
		{
			list($prev_game_id, $prev_end_time) = $row;
		}
		Game::rebuild_ratings($prev_game_id, $prev_end_time);
		return true;
	}

	private static function feature_flags_help($param, $text)
	{
		$text .= '<ul>';
		$text .= '<li><b>a</b> - the game contains static arrangement information. Players who were staticaly arranged have "arrangement" field with round number that they were arranged for.</li>';
		$text .= '<li><b>g</b> - the game contains don checks. Players checked by don have "don" field with round number when they were checked.</li>';
		$text .= '<li><b>s</b> - the game contains sheriff checks. Players checked by sheriff have "sheriff" field with round number when they were checked.</li>';
		$text .= '<li><b>d</b> - the game contains death information. Players who died during the game have "death" field that contains the details about their death. If u, t, and c are not set it is just a true/false boolean.</li>';
		$text .= '<li><b>u</b> - the game contains death round information (<b>d</b> must be set when <b>u</b> is set). If <b>t</b> and <b>c</b> are not set - "death" is an integer, which means round number. If at least one of them is set, "death" is an object where property "round" contains round number.</li>';
		$text .= '<li><b>t</b> - the game contains death type information (<b>d</b> must be set when <b>t</b> is set). If u and c are not set - "death" is a string containing death type. If at least one of them is set, "death" is an object where property "type" contains death type.';
		$text .= '<li><b>c</b> - the game contains death time information (<b>d</b> must be set when <b>c</b> is set). If a player died of warnings, or was kicked out, or gave up, death.time field is set specifying when in the game it happened.</li>';
		$text .= '<li><b>l</b> - the game contains player legacy. When player dies the first night (or any other night by some rules) they can leave a legacy (aka best move, or prima nota). In this case a player will have a field "legacy" with an array of integers.</li>';
		$text .= '<li><b>h</b> - the game contains mafia shooting details. Mafia players have field "shooting" containing shooting details.</li>';
		$text .= '<li><b>v</b> - the game contains voting details. Players have "voting" field containg the details about their voting.</li>';
		$text .= '<li><b>k</b> - the game contains how players voted for killing all when the table was split (<b>v</b> must be set when <b>k</b> is set). The last value in "voting" array for a specific round is boolean flagging if a player voted for killin all.</li>';
		$text .= '<li><b>n</b> - the game contains nominating details. Players have "nominating" field containg the details about their voting.</li>';
		$text .= '<li><b>w</b> - the game contains warnings information. Players have "warnings" field containing what warnings each of them has.</li>';
		$text .= '<li><b>r</b> - the game contains warnings details (<b>w</b> or <b>x</b> must be set when <b>r</b> is set). Player\'s "warnings" and "techFouls" fields contain arrays with times in the game when each of them was received.</li>';
		$text .= '<li><b>x</b> - the game contains technical fouls information. Players have "techFouls" field containing what technical fouls each of them has. It is not set when the rules of the game have no technical fouls.</li>';
		$text .= '<li><b>f</b> - unlike the letters above, says what the game does not contain: of the deaths only who was killed the first night is entered (<b>d</b> must be set when <b>f</b> is set). Whether the others survived is unknown. The games imported from other sites have it.</li>';
		$text .= '<li><b>e</b> - unlike the letters above, says what the game does not contain: "startTime" and "endTime" are estimated, not real, so how long the game was is unknown. The games imported from other sites have it.</li>';
		$text .= '</ul>';
		$param->sub_param('features', $text);
	}

	// The letters of the features in short, for the parameters that take them - api/get/games.php must_have and
	// exclude. What each one puts into a game is in the help of "features" above.
	static function feature_letters_help()
	{
		return
			'<ul>' .
			'<li><b>a</b> - static arrangement by mafia</li>' .
			'<li><b>g</b> - don checks</li>' .
			'<li><b>s</b> - sheriff checks</li>' .
			'<li><b>d</b> - who died</li>' .
			'<li><b>u</b> - the round of each death</li>' .
			'<li><b>t</b> - how each player died: voted out, killed in the night, warnings, technical fouls, kicked out, gave up</li>' .
			'<li><b>c</b> - when in the game a player died of warnings, was kicked out or gave up</li>' .
			'<li><b>l</b> - the legacy (best move) of the first killed: the players they named</li>' .
			'<li><b>i</b> - the legacy written down only as how many of the named players were mafia</li>' .
			'<li><b>h</b> - whom each mafia player shot</li>' .
			'<li><b>v</b> - how everybody voted</li>' .
			'<li><b>k</b> - how everybody voted for killing all on a split</li>' .
			'<li><b>n</b> - who nominated whom</li>' .
			'<li><b>w</b> - warnings</li>' .
			'<li><b>x</b> - technical fouls</li>' .
			'<li><b>r</b> - when in the game each warning and each technical foul was given</li>' .
			'<li><b>o</b> - the colors players left on record</li>' .
			'<li><b>f</b> - unlike the others, what the game does not have: of the deaths only the first night is known</li>' .
			'<li><b>e</b> - unlike the others, what the game does not have: its start and end are estimated, not real</li>' .
			'</ul>';
	}
	
	static function api_help($param, $for_update)
	{
		$param->add_description('<p>Round numbering works this way. <ul><li>Round 0</li><ul><li>Night 0: mafia is arranging.</li><li>Day 0: town is speaking, may be splitting, normally <u>not</u> killing.</li></ul></li><li>Round 1<ul><li>Night 1: mafia is shooting. Don and sheriff are checking.</li><li>Day 1: town is speaking, may be splitting, normally killing.</li></ul><li>Etc.</li></ul>');
	
		$param->sub_param('id', 'Game id. Unique game identifier.');
		Game::feature_flags_help($param, 'what features this game record contains. This is a combination of letters. For example "gsdutclhnwr". Every letter means that the game contains some information:');
		$param->sub_param('clubId', 'Club id. Unique club identifier.');
		$param->sub_param('eventId', 'Event id. Unique event identifier.');
		$param->sub_param('tournamentId', 'Tournament id. Unique tournament identifier. Event in this case is a tournament round - semifinal, final, etc.', 'this is not a tournament game.');
		$param->sub_param('rating', 'When false the game is out of competition: it is kept in the database for user stats but it does not count in the tournament/event scoring. Whether the game goes into the ratings does not depend on it: a game is a rating one when all ten players at the table are rating players - the ones who played ' . RATING_PLAYER_GAMES . ' games, or a game in any tournament.', 'True. The game counts in its event and tournament.');
		$param->sub_param('canceled', 'True when the game is canceled - an objection to it was accepted: it is as if it was not played, it is in no stats and no ratings. Only the managers of its club, event or tournament can change it.', 'False. The game is not canceled.');
		$param->sub_param('startTime', 'Game start in ISO-8601.');
		$param->sub_param('endTime', 'Game end in ISO-8601.');
		$param->sub_param('timezone', 'Timezone in text format. For example "America/New_York".');
		$param->sub_param('language', 'Two letter code of the language the game was played. For example: "en" for English; "ru" for Russian.');
		$param->sub_param('rules', 'Rules code for the rules used in the game. Use <a href="rules.php?help">Get Rules API</a> to convert it to something readable.');
		$param->sub_param('winner', 'Who won the game. Possible values: "civ", "maf", or "tie".');
		$param->sub_param('endRound', 'The round the game ended in. A tie is checked by it: it is when the mafia missed in the night of this round, and nobody has left the table for three rounds before.', 'the game was written down before the round was.');
		$param1 = $param->sub_param('moderator', 'Game moderator.');
		$param1->sub_param('id', 'User id in ' . PRODUCT_NAME . ' of the moderator.');
		$param1 = $param->sub_param('players', 'The array of players who played. Array size is always 10. Players index in the array matches their player number in the table from 1 to 10.');
			$param1->sub_param('id', 'User id in ' . PRODUCT_NAME, 'the player is unknown. There is no user account for this player.');
			$param1->sub_param('name', 'Name used in this game.');
			$param1->sub_param('role', 'One of: "civ", "maf", "sheriff", or "don".', 'use "civ"');
			$param1->sub_param('arranged', 'Was arranged by mafia to be shot in the night with this number. The first night the mafia shoots in is 1.', ' either the player was not arranged, or the game does not have arrangement information (<b>a</b> is missing from the "features").');
			$param2 = $param1->sub_param('death', 'Player death information. Here are the options:<ul><li>When only <b>d</b> is set in "features": "death" is boolean meaning if the player died in the game or not.</li><li>When only <b>d</b> and <b>u</b> are set: "death" is an integer containing round number when the player died.</li><li>When only <b>d</b> and <b>t</b> are set: "death" is a string explained in death.type.</li><li>In any other case: "death" is an object explaned below.</li></ul>', 'either the player survived the game, or the game does not have death info (<b>d</b> is missing from the "features")');
				$param2->sub_param('round', 'Round number when player died. Starting from 0.', 'the game does not contain death round information (<b>u</b> is missing from the "features").');
				$param2->sub_param('type', 'Player\'s death type. Possible types are: <ul><li>"day" - voted out during a day.</li><li>"night" - killed in night by mafia.</li><li>"warnings" - got 4 warnings.</li><li>"techFouls" - got 2 technical fouls.</li><li>"kickOut" - kicked out from the game by the moderator.</li><li>"teamKickOut" - kicked out from the game by the moderator and their team lost because of that.</li><li>"giveUp" - gave up.</li></ul>.', 'the game does not contain death type information (<b>t</b> is missing from the "features").');
				$param3 = $param2->sub_param('time', 'When the player died. There is no need to specify time when death type is "hight" or "day", so it is normally not set for these death types. But if death type is "warnings", "techFouls", "kickOut", "teamKickOut", or "giveUp", "death" field contains an object with "time" field where death time is specified.', 'either death.type is "day"/"night", or the game does not contain death time information (<b>c</b> is missing from the "features")');
				Game::add_time_help($param3, 'the player died');
			$param2 = $param1->sub_param('warnings', 'If <b>r</b> is set in "features" warnings contain an array of gametime objects specifying when each warning was received. If <b>r</b> is not set, it is just a number of warnings.', 'either the player has no warnings, or the game has no warnings information (<b>w</b> is missing from the "features")');
			Game::add_time_help($param2, 'the player got warning');
			$param2 = $param1->sub_param('techFouls', 'If <b>r</b> is set in "features" techFouls contain an array of gametime objects specifying when each technical foul was received. If <b>r</b> is not set, it is just a number of technical fouls.', 'either the player has no technical fouls, or the game has no technical fouls information (<b>x</b> is missing from the "features")');
			Game::add_time_help($param2, 'the player got technical foul');
			$param1->sub_param('don', 'The night when the don checked this player. The first night with checks is 1.', 'either the player was not checked by don, or the game has no don checking information (<b>g</b> is missing from the "features")');
			$param1->sub_param('sheriff', 'The night when the sheriff checked this player. The first night with checks is 1.', 'either the player was not checked by sheriff, or the game has no sheriff checking information (<b>s</b> is missing from the "features")');
			$param1->sub_param('bonus', 'either number of bonus points for the game, or "bestPlayer", or "bestMove", or "worstMove", or an array with any combination of these three.', 'there is no bonus for the player');
			$param1->sub_param('legacy', 'When player dies the first night (or any other night by some rules) they can leave a legacy (aka best move, or prima nota). In this case a player will have a field "legacy" with an array of integers.', 'either the player was not shot the first night, or the player did not leave a legacy, or there is no legacy information in the game (<b>l</b> is missing from the "features").');
			$param1->sub_param('comment', 'Moderator comment on the player. It is normally set for the players who have bonus. But it can be set for any player.', 'there is no moderator comment');
			$param1->sub_param('voting', 'How the player was voting. An array per round. For example suppose "voting" is [null, 10, [5,5,true]]. The meaning of it is:<ul><li>In round 0 - null. The player did not vote. Apparently no one, or only one was nominated.</li><li>In round 1 - 10. The player voted for player number 10.</li><li>In round 2 - [5,5,true]. The player voted two times for player number 5 and then voted yes to kill all players in the split.</li></ul>', 'either the player never voted in the game, or the game does not contain voting information (<b>v</b> is missing from the "features")');
			$param1->sub_param('nominating', 'How the player was nominating. An array per round. For example if "nominating" is [null,10,null,7], this means that the player nominated player 10 in round 1, player 7 in round 3, and did not nominatin in rounds 0 and 2.', 'either player did not nominate, or the game does not contain nominating information (<b>n</b> is missing from the "features")');
			$param1->sub_param('shooting', 'For mafia only. An array of numbers per round. Unlike nomination and voting the array starts from round 1, because nobody is shooting in night 0. For example [2,null,10] means that the player was shooting 2 in night 1; 10 in night 3; and did not make a shot in night 2.', 'either player did not shoot, or the game does not contain shooting information (<b>h</b> is missing from the "features")');
	}
}

?>
