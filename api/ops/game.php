<?php

require_once '../../include/api.php';
require_once '../../include/event.php';
require_once '../../include/notification.php';
require_once '../../include/video.php';
require_once '../../include/game.php';
require_once '../../include/tournament.php';
require_once '../../include/event.php';
require_once '../../include/user.php';
require_once '../../include/mwt_game.php';
require_once '../../include/stream.php'; // whether this table switches the OBS scenes by itself
require_once '../../include/music.php'; // the music of the night

define('CURRENT_VERSION', 4); // must match _version in js/src/game.js

class ApiPage extends OpsApiPageBase
{
	private function set_issues_text($game)
	{
		if (isset($game->issues))
		{
			$text = get_label('The game contains the next issues:') . '<ul>';
			foreach ($game->issues as $issue)
			{
				$text .= '<li>' . $issue . '</li>';
			}
			$text .= '</ul>' . get_label('What could be fixed is fixed, and the original version of the game is also saved. What could not be fixed has to be corrected by hand. Please check Game Issues in the management menu.');
			$this->response['message'] = $text;
		}
	}

	//-------------------------------------------------------------------------------------------------------
	// create
	//-------------------------------------------------------------------------------------------------------
	function create_op()
	{
		global $_profile;
		
		$json = get_required_param('json');
		if ($json == NULL)
		{
			throw new Exc(get_label('Invalid json format.'));
		}
		$json = check_json($json);
		
		$feature_flags = GAME_FEATURE_MASK_ALL;
		$game = new Game($json, $feature_flags);
		
		Db::begin();
		$this->response['rebuild_ratings'] = $game->create();
		Db::commit();
		
		$this->set_issues_text($game);
	}
	
	function create_op_help()
	{
		$help = new ApiHelp(PERMISSION_OWNER | PERMISSION_CLUB_REFEREE | PERMISSION_EVENT_REFEREE | PERMISSION_TOURNAMENT_REFEREE, 'Create the game.');
		$param = $help->request_param('json', 'Game description in json format.');
		Game::api_help($param, true);
		$param = $help->response_param('json', 'Game description in json format.');
		Game::api_help($param, true);
		return $help;
	}
	
	//-------------------------------------------------------------------------------------------------------
	// change
	//-------------------------------------------------------------------------------------------------------
	function change_op()
	{
		$game_id = (int)get_required_param('game_id');
		$json = get_required_param('json');
		if ($json == NULL)
		{
			throw new Exc(get_label('Invalid json format.'));
		}
		$json = check_json($json);
		
		Db::begin();
		list($club_id, $user_id, $event_id, $tournament_id, $feature_flags) = Db::record(get_label('game'), 'SELECT club_id, user_id, event_id, tournament_id, feature_flags FROM games WHERE id = ?', $game_id);
		check_permissions(PERMISSION_OWNER | PERMISSION_CLUB_REFEREE | PERMISSION_EVENT_REFEREE | PERMISSION_TOURNAMENT_REFEREE, $user_id, $club_id, $event_id, $tournament_id);
		
		$game = new Game($json, $feature_flags);
		$game->by_hand = true;
		if (!isset($game->data->id))
		{
			$game->data->id = $game_id;
		}
		else if ($game->data->id != $game_id)
		{
			throw new Exc(get_label('Game id does not match the one in the game'));
		}
		$this->move_to_event($game, $game_id, $event_id);

		$this->check_numbers($game, $game_id);

		// A game edited by hand is not fixed and saved like the one the game screen sends: there the game
		// must not be lost whatever the screen did wrong, here the one who edits is still at the json and
		// can correct it. Nothing is saved until the game is free of issues.
		$game->check(false);
		if (isset($game->issues))
		{
			$text = get_label('The game is not saved, because it contains the next issues:') . '<ul>';
			foreach ($game->issues as $issue)
			{
				$text .= '<li>' . htmlspecialchars($issue, ENT_QUOTES) . '</li>';
			}
			$text .= '</ul>' . get_label('Correct them and save again.');
			throw new Exc($text);
		}

		$this->response['rebuild_ratings'] = $game->update();
		Db::commit();

		$this->set_issues_text($game);
	}

	// A game moved to another game day - from a round of a tournament to another, as a rule (see movable_to() in
	// game_edit.php). The one who edits has to referee there too, the game day must not be canceled, and the game
	// has to be played in its time - as far around it as Game::setup_event() looks for the game day of a game, for
	// the game day is stretched to hold its games. The club and the tournament of the game are the ones of the
	// game day, whatever the json says.
	private function move_to_event($game, $game_id, $event_id)
	{
		$data = $game->data;
		if (!isset($data->eventId) || $data->eventId == $event_id)
		{
			return;
		}
		$new_event_id = (int)$data->eventId;
		list ($new_club_id, $new_tournament_id, $event_start, $event_duration, $event_flags) = Db::record(get_label('event'),
			'SELECT club_id, tournament_id, start_time, duration, flags FROM events WHERE id = ?', $new_event_id);
		check_permissions(PERMISSION_CLUB_REFEREE | PERMISSION_EVENT_REFEREE | PERMISSION_TOURNAMENT_REFEREE, $new_club_id, $new_event_id, is_null($new_tournament_id) ? 0 : $new_tournament_id);
		if ($event_flags & EVENT_FLAG_CANCELED)
		{
			throw new Exc(get_label('The game can not be moved to a canceled game day.'));
		}
		list ($start_time, $end_time) = Db::record(get_label('game'), 'SELECT start_time, end_time FROM games WHERE id = ?', $game_id);
		if ($event_start - GAME_TO_EVENT_MAX_DISTANCE > $end_time || $event_start + $event_duration + GAME_TO_EVENT_MAX_DISTANCE < $start_time)
		{
			throw new Exc(get_label('The game can not be moved to a game day it was not played in the time of.'));
		}
		$data->clubId = (int)$new_club_id;
		if (is_null($new_tournament_id))
		{
			unset($data->tournamentId);
		}
		else
		{
			$data->tournamentId = (int)$new_tournament_id;
		}
	}

	// The game must not take the number another game of its game day has - see the creating of a game in
	// Game::update(). Only when the numbers or the game day are changed: a game day may have such games from before.
	private function check_numbers($game, $game_id)
	{
		$data = $game->data;
		$table_num = isset($data->tableNum) ? (int)$data->tableNum : NULL;
		$game_num = isset($data->gameNum) ? (int)$data->gameNum : NULL;
		if (is_null($game_num) || !isset($data->eventId))
		{
			return;
		}
		list ($old_event_id, $old_table_num, $old_game_num) = Db::record(get_label('game'), 'SELECT event_id, table_num, game_num FROM games WHERE id = ?', $game_id);
		$old_table_num = is_null($old_table_num) ? NULL : (int)$old_table_num;
		$old_game_num = is_null($old_game_num) ? NULL : (int)$old_game_num;
		if ($old_event_id == $data->eventId && $old_table_num === $table_num && $old_game_num === $game_num)
		{
			return;
		}
		if (is_null($table_num))
		{
			$query = new DbQuery('SELECT id FROM games WHERE event_id = ? AND table_num IS NULL AND game_num = ? AND id <> ?', $data->eventId, $game_num, $game_id);
		}
		else
		{
			$query = new DbQuery('SELECT id FROM games WHERE event_id = ? AND table_num = ? AND game_num = ? AND id <> ?', $data->eventId, $table_num, $game_num, $game_id);
		}
		if ($query->next())
		{
			throw new Exc(is_null($table_num) ?
				get_label('Game [0] is in this game day already.', $game_num) :
				get_label('Game [0] at table [1] is in this game day already.', $game_num, $table_num));
		}
	}

	function change_op_help()
	{
		$help = new ApiHelp(PERMISSION_OWNER | PERMISSION_CLUB_REFEREE | PERMISSION_EVENT_REFEREE | PERMISSION_TOURNAMENT_REFEREE, 'Change the game.');
		$help->request_param('game_id', 'Game id.');
		$param = $help->request_param('json', 'Game description in json format.');
		Game::api_help($param, true);
		$param = $help->response_param('json', 'Game description in json format.');
		Game::api_help($param, true);
		return $help;
	}

	//-------------------------------------------------------------------------------------------------------
	// check
	//-------------------------------------------------------------------------------------------------------
	// The game editor (game_edit.php) asking after every change what is wrong with the game as it is now, and
	// what follows from it (see Game::editor_info()). Nothing is written: the game is saved by the change op,
	// which asks the same question and saves only a game that has no issues.
	function check_op()
	{
		$game_id = (int)get_required_param('game_id');
		$json = get_required_param('json');
		$json = check_json($json);

		list($club_id, $user_id, $event_id, $tournament_id, $feature_flags) = Db::record(get_label('game'), 'SELECT club_id, user_id, event_id, tournament_id, feature_flags FROM games WHERE id = ?', $game_id);
		check_permissions(PERMISSION_OWNER | PERMISSION_CLUB_REFEREE | PERMISSION_EVENT_REFEREE | PERMISSION_TOURNAMENT_REFEREE, $user_id, $club_id, $event_id, $tournament_id);

		$issues = array();
		try
		{
			$game = new Game($json, $feature_flags);
			$game->by_hand = true;
			$game->check(false);
			if (isset($game->issues))
			{
				$issues = $game->issues;
			}
			$this->response['info'] = $game->editor_info();
			if (isset($_REQUEST['normalize']) && $_REQUEST['normalize'])
			{
				// The check takes away from the game what its features say was not entered into it (see
				// Game::cleanup_features()); the editor asks for the game as it is then when a feature is taken away.
				$this->response['game'] = $game->data;
			}
		}
		catch (Exception $e)
		{
			// What the check throws on is broken as badly as it gets - roles that are not roles, nine players -
			// and it is an issue like any other here.
			$issues[] = $e->getMessage();
		}
		$this->response['issues'] = $issues;
	}

	function check_op_help()
	{
		$help = new ApiHelp(PERMISSION_OWNER | PERMISSION_CLUB_REFEREE | PERMISSION_EVENT_REFEREE | PERMISSION_TOURNAMENT_REFEREE, 'Check the game without saving it: what is wrong with it, and what follows from it. Nothing is written.');
		$help->request_param('game_id', 'Game id.');
		$param = $help->request_param('json', 'Game description in json format.');
		Game::api_help($param, true);
		$help->request_param('normalize', 'When set, the game is returned as it is after taking away what its features say was not entered into it.', 'the game is not returned.');
		$help->response_param('issues', 'Array of the issues of the game, as text. Empty when the game can be saved.');
		$help->response_param('info', 'What follows from the game: the winner by who is left, and for each round who speaks first, the nominees in order, the winners of each count of the voting, the night kill, who was at the table.');
		$help->response_param('game', 'The game without what its features say was not entered into it. Only when normalize is set.');
		return $help;
	}
	
	//-------------------------------------------------------------------------------------------------------
	// delete
	//-------------------------------------------------------------------------------------------------------
	function delete_op()
	{
		$game_id = (int)get_required_param('game_id');
		
		Db::begin();
		list($club_id, $user_id, $event_id, $tournament_id, $end_time, $flags) = Db::record(get_label('game'), 'SELECT club_id, user_id, event_id, tournament_id, end_time, flags FROM games WHERE id = ?', $game_id);
		check_permissions(PERMISSION_OWNER | PERMISSION_CLUB_REFEREE | PERMISSION_EVENT_REFEREE | PERMISSION_TOURNAMENT_REFEREE, $user_id, $club_id, $event_id, $tournament_id);
		
		$prev_game_id = NULL;
		$query = new DbQuery('SELECT id FROM games WHERE end_time < ? OR (end_time = ? AND id < ?) ORDER BY end_time DESC, id DESC', $end_time, $end_time, $game_id);
		if ($row = $query->next())
		{
			list($prev_game_id) = $row;
		}
		
		if ($flags & GAME_FLAG_RATING)
		{
			Game::rebuild_ratings($prev_game_id, $end_time);
		}
		$user_ids = query_user_ids(new DbQuery('SELECT user_id FROM players WHERE game_id = ?', $game_id));

		Db::exec(get_label('game'), 'UPDATE rebuild_ratings SET game_id = ? WHERE game_id = ?', $prev_game_id, $game_id); // it also triggers rebuilding mr_bonus_stats
		Db::exec(get_label('game'), 'UPDATE rebuild_ratings SET current_game_id = ? WHERE current_game_id = ?', $prev_game_id, $game_id);
		Db::exec(get_label('game'), 'UPDATE mwt_games SET game_id = NULL WHERE game_id = ?', $game_id);
		Db::exec(get_label('game'), 'DELETE FROM dons WHERE game_id = ?', $game_id);
		Db::exec(get_label('game'), 'DELETE FROM mafiosos WHERE game_id = ?', $game_id);
		Db::exec(get_label('game'), 'DELETE FROM sheriffs WHERE game_id = ?', $game_id);
		Db::exec(get_label('game'), 'DELETE FROM players WHERE game_id = ?', $game_id);
		Db::exec(get_label('game'), 'DELETE FROM objections WHERE game_id = ?', $game_id);
		Db::exec(get_label('game'), 'DELETE FROM game_issues WHERE game_id = ?', $game_id);
		Db::exec(get_label('game'), 'DELETE FROM mr_bonus_stats WHERE game_id = ?', $game_id);
		Db::exec(get_label('score'), 'DELETE FROM event_scores_cache WHERE event_id = ?', $event_id);
		Db::exec(get_label('score'), 'DELETE FROM tournament_scores_cache WHERE tournament_id = ?', $tournament_id);
		Db::exec(get_label('game'), 'DELETE FROM games WHERE id = ?', $game_id);

		// Without this game its players may become rating players later, or stop being them.
		refresh_rating_players($user_ids);

		db_log(LOG_OBJECT_GAME, 'deleted', NULL, $game_id, $club_id);
		Db::commit();
	}
	
	function delete_op_help()
	{
		$help = new ApiHelp(PERMISSION_OWNER | PERMISSION_CLUB_REFEREE | PERMISSION_EVENT_REFEREE | PERMISSION_TOURNAMENT_REFEREE, 'Delete game.');
		$help->request_param('game_id', 'Game id.');
		return $help;
	}
	
	//-------------------------------------------------------------------------------------------------------
	// mwt_create
	//-------------------------------------------------------------------------------------------------------
	function mwt_create_op()
	{
		global $_profile;
		
		check_permissions(PERMISSION_USER);
		
		$json_str = get_required_param('json');
		$json = json_decode($json_str);
		if ($json == NULL)
		{
			throw new Exc(get_label('Invalid json format.'));
		}
		$game_id = NULL;
		$throw_error = get_optional_param('throw_error', false);
		
		Db::begin();
		try
		{
			$game = convert_mwt_game($json);
			
			if ($game->winner == 'maf')
			{
				$result_code = GAME_RESULT_MAFIA;
			}
			else if ($game->winner == 'civ')
			{
				$result_code = GAME_RESULT_TOWN;
			}
			else if ($game->winner == 'tie')
			{
				$result_code = GAME_RESULT_TIE;
			}
			else
			{
				throw new Exc(get_label('Unknown [0]', get_label('result')));
			}
			Db::exec(get_label('game'),
				// json is NOT NULL and, being TEXT, cannot carry a default, so it has to be
				// given here: under strict mode leaving it out fails the insert outright.
				'INSERT INTO games (club_id, event_id, tournament_id, moderator_id, user_id, language, start_time, end_time, result, rules, json) ' .
					'VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, \'\')',
				$game->clubId, $game->eventId, $game->tournamentId, $game->moderator->id, $_profile->user_id, LANG_RUSSIAN,
				$game->startTime, $game->endTime, $result_code, $game->rules);
			list ($game->id) = Db::record(get_label('game'), 'SELECT LAST_INSERT_ID()');
			$game->id = (int)$game->id;
			
			$game = new Game($game, GAME_FEATURE_MASK_MWT);
			$game->update();
			
			Db::exec(get_label('tournament'), 'UPDATE tournaments SET flags = (flags & ~' . TOURNAMENT_FLAG_FINISHED . ') WHERE id = ?', $game->data->tournamentId);
			Db::exec(get_label('round'), 'UPDATE events SET flags = (flags & ~' . EVENT_FLAG_FINISHED . ') WHERE id = ?', $game->data->eventId);
			Db::exec(get_label('game'), 'INSERT INTO mwt_games (user_id, time, json, game_id) VALUES (?, UNIX_TIMESTAMP(), ?, ?)', $_profile->user_id, $json_str, $game->data->id);
			Db::commit();
		}
		catch (Exception $e)
		{
			Db::rollback();
			Db::exec(get_label('game'), 'INSERT INTO mwt_games (user_id, time, json) VALUES (?, UNIX_TIMESTAMP(), ?)', $_profile->user_id, $json_str);
			Exc::log($e);
			if ($throw_error)
			{
				throw $e;
			}
		}
	}
	
	function mwt_create_op_help()
	{
		$help = new ApiHelp(PERMISSION_OWNER | PERMISSION_CLUB_MANAGER | PERMISSION_EVENT_MANAGER | PERMISSION_TOURNAMENT_MANAGER | PERMISSION_CLUB_REFEREE | PERMISSION_EVENT_REFEREE | PERMISSION_TOURNAMENT_REFEREE, 'Add the game from MWT site.');
		$help->request_param('json', 'Game description in json format specific for mwt site.');
		$help->request_param('throw_error', '0 for not throwing errors; 1 for throwing.', '0');
		return $help;
	}
	
	//-------------------------------------------------------------------------------------------------------
	// comment
	//-------------------------------------------------------------------------------------------------------
	function comment_op()
	{
		global $_profile, $_lang;
		
		check_permissions(PERMISSION_USER);
		$game_id = (int)get_required_param('id');
		$comment = prepare_message(get_required_param('comment'));
		$lang = detect_lang($comment);
		if ($lang == LANG_NO)
		{
			$lang = $_lang;
		}
		
		Db::exec(get_label('comment'), 'INSERT INTO game_comments (time, user_id, comment, game_id, lang) VALUES (UNIX_TIMESTAMP(), ?, ?, ?, ?)', $_profile->user_id, $comment, $game_id, $lang);
		// The players of the game and those who have commented on it, apart from the one who comments now.
		$query = new DbQuery(
			'(SELECT u.id, u.def_lang'.
			' FROM players p'.
			' JOIN users u ON u.id = p.user_id'.
			' WHERE p.game_id = ?)' .
			' UNION DISTINCT' .
			' (SELECT DISTINCT u.id, u.def_lang'.
			' FROM game_comments c'.
			' JOIN users u ON c.user_id = u.id'.
			' WHERE c.game_id = ?)',
			$game_id, $game_id);
		while ($row = $query->next())
		{
			list($user_id, $user_lang) = $row;
			if ($user_id == $_profile->user_id)
			{
				continue;
			}
			$text = in_lang($user_lang, function() use ($game_id, $comment)
			{
				global $_profile;
				return get_label('[0] commented on the game #[1]: [2]', notification_name($_profile->user_name), $game_id, notification_quote($comment));
			});
			notify($user_id, NOTIFICATION_COMMENT_GAME, $game_id, $text, 'view_game.php?id=' . $game_id);
		}
	}
	
	function comment_op_help()
	{
		$help = new ApiHelp(PERMISSION_USER, 'Comment game.');
		$help->request_param('id', 'Game id.');
		$help->request_param('comment', 'Comment text.');
		return $help;
	}

	//-------------------------------------------------------------------------------------------------------
	// delete_issue
	//-------------------------------------------------------------------------------------------------------
	function delete_issue_op()
	{
		$game_id = (int)get_required_param('game_id');
		$feature_flags = (int)get_optional_param('features', -1);
		check_permissions(PERMISSION_ADMIN);
	
		Db::begin();
		if ($feature_flags < 0)
		{
			Db::exec(get_label('game'), 'DELETE FROM game_issues WHERE game_id = ?', $game_id);
		}
		else
		{
			Db::exec(get_label('game'), 'DELETE FROM game_issues WHERE game_id = ? AND feature_flags = ?', $game_id, $feature_flags);
		}
		Db::commit();
	}
	
	// function delete_op_help()
	// {
		// $help = new ApiHelp(PERMISSION_ADMIN, 'Delete game.');
		// $help->request_param('game_id', 'Game id.');
		// return $help;
	// }
	
	//-------------------------------------------------------------------------------------------------------
	// reapply_issue
	//-------------------------------------------------------------------------------------------------------
	function reapply_issue_op()
	{
		$game_id = (int)get_required_param('game_id');
		check_permissions(PERMISSION_ADMIN);
	
		Db::begin();
		list($json, $feature_flags) = Db::record(get_label('game'), 'SELECT json, feature_flags FROM game_issues WHERE game_id = ? LIMIT 1', $game_id);
		
		$game = new Game($json, $feature_flags);
		if (!isset($game->data->id))
		{
			$game->data->id = $game_id;
		}
		else if ($game->data->id != $game_id)
		{
			throw new Exc(get_label('Game id does not match the one in the game'));
		}	

		// The json the issue was found in may be older than the game being canceled or back.
		list($current_json) = Db::record(get_label('game'), 'SELECT json FROM games WHERE id = ?', $game_id);
		$current = json_decode($current_json);
		if (is_object($current) && Game::is_canceled($current))
		{
			$game->data->canceled = true;
		}
		else
		{
			unset($game->data->canceled);
		}
		
		$this->response['rebuild_ratings'] = $game->update();
		Db::commit();
		
		$this->set_issues_text($game);
	}
	
	// function reapply_issue_op_help()
	// {
		// $help = new ApiHelp(PERMISSION_ADMIN, 'Delete game.');
		// $help->request_param('game_id', 'Game id.');
		// return $help;
	// }
	
	//-------------------------------------------------------------------------------------------------------
	// set_bonus
	//-------------------------------------------------------------------------------------------------------
	function set_bonus_op()
	{
		global $_profile, $_lang;
		$player_num = (int)get_required_param('player_num');
		if ($player_num < 1 || $player_num > 10)
		{
			throw new Exc(get_label('Invalid [0]', get_label('player number')));
		}
		
		$game_id = (int)get_optional_param('game_id', 0);
		if ($game_id <= 0)
		{
			$event_id = (int)get_required_param('event_id');
			$table_num = (int)get_required_param('table_num');
			$game_num = (int)get_required_param('game_num');
			
			$query = new DbQuery('SELECT id FROM games WHERE event_id = ? AND table_num = ? AND game_num = ?', $event_id, $table_num, $game_num);
			if ($row = $query->next())
			{
				list ($game_id) = $row;
				$game_id = (int)$game_id;
			}
		}
		
		$points = (float)get_optional_param('points', 0);
		$best_player = (int)get_optional_param('best_player', 0);
		$best_move = (int)get_optional_param('best_move', 0);
		$worst_move = (int)get_optional_param('worst_move', 0);
		
		Db::begin();
		if ($game_id > 0)
		{
			list($json, $feature_flags, $club_id, $user_id, $event_id, $tournament_id) = Db::record(get_label('game'), 'SELECT json, feature_flags, club_id, user_id, event_id, tournament_id FROM games WHERE id = ?', $game_id);
		}
		else
		{
			list($json, $club_id, $user_id, $event_id, $tournament_id) = Db::record(get_label('game'), 'SELECT g.game, e.club_id, g.user_id, g.event_id, e.tournament_id FROM current_games g JOIN events e ON e.id = g.event_id WHERE g.event_id = ? AND g.table_num = ? AND g.game_num = ?', $event_id, $table_num, $game_num);
			$feature_flags = GAME_FEATURE_MASK_ALL;
		}
		check_permissions(PERMISSION_OWNER | PERMISSION_CLUB_REFEREE | PERMISSION_EVENT_REFEREE | PERMISSION_TOURNAMENT_REFEREE, $user_id, $club_id, $event_id, $tournament_id);
		
		$game = new Game($json, $feature_flags);
		if ($game_id > 0 && $game->data->id != $game_id)
		{
			throw new Exc(get_label('Game id does not match the one in the game'));
		}	
		
		$bonus = 0;
		if ($points != 0)
		{
			$bonus = $points;
		}
		if ($best_player)
		{
			if (is_array($bonus))
			{
				$bonus[] = 'bestPlayer';
			}
			else if ($bonus != 0)
			{
				$bonus = array($bonus, 'bestPlayer');
			}
			else
			{
				$bonus = 'bestPlayer';
			}
		}
		if ($best_move)
		{
			if (is_array($bonus))
			{
				$bonus[] = 'bestMove';
			}
			else if ($bonus != 0)
			{
				$bonus = array($bonus, 'bestMove');
			}
			else
			{
				$bonus = 'bestMove';
			}
		}
		if ($worst_move)
		{
			if (is_array($bonus))
			{
				$bonus[] = 'worstMove';
			}
			else if ($bonus != 0)
			{
				$bonus = array($bonus, 'worstMove');
			}
			else
			{
				$bonus = 'worstMove';
			}
		}
		
		$player = $game->data->players[$player_num - 1];
		if ($bonus === 0)
		{
			unset($player->comment);
			unset($player->bonus);
		}
		else 
		{
			$player->comment = get_required_param('comment');
			if (empty($player->comment))
			{
				throw new Exc('Please enter comment.');
			}
			$player->bonus = $bonus;
		}
		
		if ($game_id > 0)
		{
			$game->update();
		}
		else
		{
			Db::exec(get_label('game'), 'UPDATE current_games SET game = ? WHERE event_id = ? AND table_num = ? AND game_num = ?', json_encode($game->data), $event_id, $table_num, $game_num);
		}
		Db::commit();
	}
	
	function set_bonus_op_help()
	{
		$help = new ApiHelp(PERMISSION_OWNER | PERMISSION_CLUB_REFEREE | PERMISSION_EVENT_REFEREE | PERMISSION_TOURNAMENT_REFEREE, 'Get currently playing game.');
		$help->request_param('game_id', 'Game id.');
		$help->request_param('player_num', 'Number of the player in the game from 1 to 10.');
		$help->request_param('points', 'Bonus points.', '0 is used');
		$help->request_param('best_player', 'Any non-zero value to award "best player" title to the player.', '0 is used');
		$help->request_param('best_move', 'Any non-zero value to award "best move" title to the player.', '0 is used');
		$help->request_param('worst_move', 'Any non-zero value to set "worst move" title to the player.', '0 is used');
		$help->request_param('comment', 'Comments about the bonus.');
		return $help;
	}
	
	//-------------------------------------------------------------------------------------------------------
	// own_current
	//-------------------------------------------------------------------------------------------------------
	function own_current_op()
	{
		global $_profile, $_lang;
		
		$event_id = (int)get_required_param('event_id');
		$table_num = (int)get_required_param('table_num');
		$game_num = (int)get_required_param('game_num');
		
		list($club_id, $tournament_id) = Db::record(get_label('event'), 'SELECT club_id, tournament_id FROM events WHERE id = ?', $event_id);
		check_permissions(PERMISSION_CLUB_REFEREE | PERMISSION_EVENT_REFEREE | PERMISSION_TOURNAMENT_REFEREE, $club_id, $event_id, $tournament_id);
	
		Db::exec(get_label('game'), 'UPDATE current_games SET user_id = ? WHERE event_id = ? AND table_num = ? AND game_num = ?', $_profile->user_id, $event_id, $table_num, $game_num);
	}
	
	function own_current_op_help()
	{
		$help = new ApiHelp(PERMISSION_CLUB_REFEREE | PERMISSION_EVENT_REFEREE | PERMISSION_TOURNAMENT_REFEREE, 'Take over the currently playing game from the old owner.');
		$help->request_param('event_id', 'Event id.');
		$help->request_param('table_num', 'Table number in the event. Starting from 1.');
		$help->request_param('game_num', 'Game number. Starting from 1.');
		return $help;
	}
	
	//-------------------------------------------------------------------------------------------------------
	// cancel_current
	//-------------------------------------------------------------------------------------------------------
	function cancel_current_op()
	{
		global $_profile, $_lang;
		
		$event_id = (int)get_required_param('event_id');
		$table_num = (int)get_required_param('table_num');
		$game_num = (int)get_required_param('game_num');
		
		if ($event_id > 0)
		{
			list($club_id, $tournament_id) = Db::record(get_label('event'), 'SELECT club_id, tournament_id FROM events WHERE id = ?', $event_id);
			check_permissions(PERMISSION_CLUB_REFEREE | PERMISSION_EVENT_REFEREE | PERMISSION_TOURNAMENT_REFEREE, $club_id, $event_id, $tournament_id);
		
			Db::begin();
			$query = new DbQuery('SELECT user_id FROM current_games WHERE event_id = ? AND table_num = ? AND game_num = ?', $event_id, $table_num, $game_num);
			if ($row = $query->next())
			{
				list ($user_id) = $row;
				if ($user_id != $_profile->user_id)
				{
					list($user_name) = Db::record(get_label('user'), 'SELECT n.name FROM users u JOIN names n ON n.id = u.name_id AND (n.langs & '.$_lang.') <> 0 WHERE u.id = ?', $user_id);
					throw new Exc(get_label('The game is moderated by [0].', $user_name));
				}
			}
			Db::exec(get_label('game'), 'DELETE FROM current_games WHERE event_id = ? AND table_num = ? AND game_num = ?', $event_id, $table_num, $game_num);
			Db::commit();
		}
		else
		{
			unset($_SESSION['demogame']);
		}
	}
	
	function cancel_current_op_help()
	{
		$help = new ApiHelp(PERMISSION_CLUB_REFEREE | PERMISSION_EVENT_REFEREE | PERMISSION_TOURNAMENT_REFEREE, 'Cancel current game and delete it from the database. The game will start over again.');
		$help->request_param('event_id', 'Event id.');
		$help->request_param('table_num', 'Table number in the event. Starting from 1.');
		$help->request_param('game_num', 'Game number. Starting from 1.');
		return $help;
	}
	
	//-------------------------------------------------------------------------------------------------------
	// features
	//-------------------------------------------------------------------------------------------------------
	// What the referee says they enter, kept against their account so that their next game starts
	// the way they left this one - see GAME_CONFIGURABLE_FEATURES and the dialog uiConfig() puts up
	// in js/src/game-ui.js. Their own answer and nothing else: this used to be written at the end of
	// every saved game from the letters of the game itself, which reset anybody who imported games
	// from another site - those carry that site's letters, always 'ldutfe' - and quietly dropped a
	// letter whenever a game happened to have nothing to put under it.
	//
	// The letters that are not theirs to answer are left as they stand: a game played on its own,
	// outside any event, is given the whole of what is stored here - see get_current.
	function features_op()
	{
		global $_profile;
		check_permissions(PERMISSION_USER);

		$set = Game::leters_to_feature_flags(get_required_param('features')) & GAME_CONFIGURABLE_FEATURES;
		$query = new DbQuery('SELECT feature_flags FROM game_settings WHERE user_id = ?', $_profile->user_id);
		if ($row = $query->next())
		{
			list ($flags) = $row;
			$flags = (int)$flags;
			$new_flags = ($flags & ~GAME_CONFIGURABLE_FEATURES) | $set;
			if ($new_flags != $flags)
			{
				Db::exec(get_label('user'), 'UPDATE game_settings SET feature_flags = ? WHERE user_id = ?', $new_flags, $_profile->user_id);
			}
		}
		else
		{
			Db::exec(get_label('user'),
				'INSERT INTO game_settings (user_id, flags, feature_flags) VALUES (?, 0, ?)',
				$_profile->user_id, (GAME_FEATURE_MASK_ALL & ~GAME_CONFIGURABLE_FEATURES) | $set);
		}
	}

	function features_op_help()
	{
		$help = new ApiHelp(PERMISSION_USER, 'Remembers which parts of a game this referee enters, so that their next game starts with the same ones. Only the parts a referee is asked about are taken from here; the rest are left as they are.');
		$help->request_param('features', 'The letters of the parts they do enter, of "a" arrangement, "g" don\'s checks, "s" sheriff\'s checks, "l" the best move, "v" voting, "k" who voted to kill all, "n" nominating, "o" on record. Anything else in it is ignored.');
		return $help;
	}

	//-------------------------------------------------------------------------------------------------------
	// get_current
	//-------------------------------------------------------------------------------------------------------

	// Who the test game of a table can be played by. It is played before the event, when the event
	// may have nobody registered yet, and it must not register anybody: so everybody the event and
	// its tournament know - the referees of a tournament are on the tournament - and, where that is
	// not a table yet, the members of the club too. A player found in the dialog is added to this
	// list on the screen only - see form/event_register_player.php.
	private function test_game_regs($event_id, $tournament_id)
	{
		global $_lang;

		$sql =
			'SELECT u.id, nu.name FROM users u' .
			' JOIN names nu ON nu.id = u.name_id AND (nu.langs & '.$_lang.') <> 0' .
			' WHERE u.id IN (SELECT user_id FROM event_regs WHERE event_id = ' . (int)$event_id . ')';
		if (!is_null($tournament_id))
		{
			$sql .= ' OR u.id IN (SELECT user_id FROM tournament_regs WHERE tournament_id = ' . (int)$tournament_id . ')';
		}
		$regs = array();
		$query = new DbQuery($sql . ' ORDER BY nu.name');
		while ($row = $query->next())
		{
			$reg = new stdClass();
			list ($reg->id, $reg->name) = $row;
			$reg->id = (int)$reg->id;
			$regs[] = $reg;
		}
		if (count($regs) < 11)
		{
			$query = new DbQuery(
				'SELECT u.id, nu.name FROM club_regs r' .
				' JOIN events e ON e.club_id = r.club_id' .
				' JOIN users u ON u.id = r.user_id' .
				' JOIN names nu ON nu.id = u.name_id AND (nu.langs & '.$_lang.') <> 0' .
				' WHERE e.id = ? ORDER BY nu.name', $event_id);
			$ids = array();
			foreach ($regs as $reg)
			{
				$ids[$reg->id] = true;
			}
			while ($row = $query->next())
			{
				$reg = new stdClass();
				list ($reg->id, $reg->name) = $row;
				$reg->id = (int)$reg->id;
				if (!isset($ids[$reg->id]))
				{
					$regs[] = $reg;
				}
			}
		}
		return $regs;
	}

	function get_current_op()
	{
		global $_profile, $_lang;
		
		$event_id = (int)get_required_param('event_id');
		$table_num = (int)get_required_param('table_num');
		$game_num = (int)get_required_param('game_num');
		$lod = (int)get_optional_param('lod', 0);
		
		$settings_flags = 0;
		$feature_flags = GAME_FEATURE_MASK_ALL;
		$prompt_sound = NULL;
		$end_sound = NULL;
		$music_collection = NULL;
		// Nobody logged in can get here only for the demo game: it has no settings of theirs to read.
		if ($_profile != NULL)
		{
			$query = new DbQuery('SELECT prompt_sound_id, end_sound_id, flags, feature_flags, music_collection_id FROM game_settings WHERE user_id = ?', $_profile->user_id);
			if ($row = $query->next())
			{
				list($prompt_sound, $end_sound, $settings_flags, $feature_flags, $music_collection) = $row;
			}
		}
		
		if ($event_id > 0)
		{
			list($club_id, $tournament_id, $rules, $misc, $languages, $event_flags, $event_start, $event_duration) = Db::record(get_label('event'), 'SELECT club_id, tournament_id, rules, misc, languages, flags, start_time, duration FROM events WHERE id = ?', $event_id);
			check_permissions(PERMISSION_CLUB_REFEREE | PERMISSION_EVENT_REFEREE | PERMISSION_TOURNAMENT_REFEREE, $club_id, $event_id, $tournament_id);

			// Before $regs is read below: the referees of a tournament are registered on the
			// tournament and the event has never heard of them, so the moderator dropdown came up
			// without a single one of them in it.
			//
			// Not for the test game, which writes nothing anywhere: its players and its moderator are
			// picked out of everybody the event and the tournament have - see test_game_regs().
			$test = ($game_num == GAME_NUM_TEST);
			$referees = array();
			if (!is_null($tournament_id) && !$test)
			{
				$referees = register_tournament_referees($event_id, $tournament_id);
			}

			$langs = array();
			$lang = LANG_NO;
			while (($lang = get_next_lang($lang, $languages)) != LANG_NO)
			{
				$l = new stdClass();
				$l->code = get_lang_code($lang);
				$l->name = get_lang_str($lang);
				$langs[] = $l;
			}
			if (count($langs) == 0)
			{
				throw new Exc(get_label('Please check the event languages. None of them is specified.'));
			}

			if ($test)
			{
				// A test game that is over is not opened again: it would stay over, invisible to the
				// broadcast it is opened for. It makes room for a new one instead.
				Db::exec(get_label('game'),
					'DELETE FROM current_games WHERE event_id = ? AND table_num = ? AND game_num = ? AND NOT ' . current_game_alive_sql(''),
					$event_id, $table_num, GAME_NUM_TEST);
			}
			else
			{
				// A game of the table is being opened, so the table is playing for real and its
				// broadcast is set up: whatever test game was left at it is over. In any round of
				// the tournament - the tables, and their broadcasts, are the tournament's - and the
				// test game is opened in its first one.
				if (is_null($tournament_id))
				{
					Db::exec(get_label('game'),
						'DELETE FROM current_games WHERE event_id = ? AND table_num = ? AND game_num = ?',
						$event_id, $table_num, GAME_NUM_TEST);
				}
				else
				{
					Db::exec(get_label('game'),
						'DELETE FROM current_games WHERE event_id IN (SELECT id FROM events WHERE tournament_id = ?) AND table_num = ? AND game_num = ?',
						$tournament_id, $table_num, GAME_NUM_TEST);
				}
			}

			$query = new DbQuery('SELECT game, log, user_id FROM current_games WHERE event_id = ? AND table_num = ? AND game_num = ?', $event_id, $table_num, $game_num);
			if ($row = $query->next())
			{
				list ($game, $log, $user_id) = $row;
				if ($user_id != $_profile->user_id)
				{
					list($user_name) = Db::record(get_label('user'), 'SELECT n.name FROM users u JOIN names n ON n.id = u.name_id AND (n.langs & '.$_lang.') <> 0 WHERE u.id = ?', $user_id);
					// As in set_current_op(): who holds it now, beside the sentence saying so,
					// because the screen offers to take the game back and cannot pick a name
					// out of a sentence written in whichever language this moderator reads.
					$this->response['takenBy'] = $user_name;
					throw new Exc(get_label('The game is moderated by [0].', $user_name));
				}
				$game = json_decode($game);
				if (!$test && !isset($game->time))
				{
					// The screen of it was opened and nothing was played, so it is as good as a new one.
					check_event_open_for_games($tournament_id, $event_start, $event_duration);
				}
				Game::convert_to_current_version($game);
				if ($lod > 0)
				{
					if (is_null($log))
					{
						$log = array();
					}
					else
					{
						$log = json_decode($log);
						if (!is_array($log))
						{
							$log = array();
						}
					}
				}
			}
			else
			{
				$query = new DbQuery('SELECT id FROM games WHERE event_id = ? AND table_num = ? AND game_num = ?', $event_id, $table_num, $game_num);
				if ($row = $query->next())
				{
					list ($gid) = $row;
					throw new Exc(get_label('Game [0] table [1] has already been played (#[2]). Remove the existing game if you want to replay it.', $game_num, $table_num, $gid));
				}
				
				if (!$test)
				{
					check_event_open_for_games($tournament_id, $event_start, $event_duration);
				}

				$seating = NULL;
				$misc = json_decode($misc);
				if (isset($misc->seating) && !$test)
				{
					$rounds = $misc->seating->rounds;
					if ($game_num <= count($rounds) && $table_num <= count($rounds[$game_num - 1]))
					{
						$seating = $rounds[$game_num - 1][$table_num - 1];
						if (isset($misc->seating->mapping))
						{
							for ($i = 0; $i < count($seating); ++$i)
							{
								$player_id = $misc->seating->mapping[$seating[$i]];
								if (is_object($player_id))
								{
									$player_id = isset($player_id->id) ? $player_id->id : 0;
								}
								$seating[$i] = $player_id;
							}
						}
					}
				}

				// Make sure the event knows everybody the seating names, before $regs is read
				// below: the game screen builds each seat's dropdown out of the registrations and
				// then selects the seated player in it, so an unregistered one has no option to
				// select and the seat comes up empty. assign_seating_to_event() registers them when
				// the seating is applied; this is both a second guard and what fixes the events
				// whose seating was applied before that was so.
				if (isset($misc->seating->mapping) && !$test)
				{
					register_seating_players($event_id, $misc->seating->mapping);
				}
				
				// Where this table's broadcast is set up: a round of a tournament keeps its
				// tables on the tournament, an event played on its own on itself.
				$stream_owner = stream_owner(is_null($tournament_id) ? 0 : (int)$tournament_id, $event_id);

				$game = new stdClass();
				$game->version = GAME_CURRENT_VERSION;
				$game->clubId = (int)$club_id;
				$game->eventId = $event_id;
				$game->tableNum = $table_num;
				$game->gameNum = $game_num;
				$game->language = $langs[0]->code;
				$game->rules = $rules;
				$game->features = Game::feature_flags_to_leters($feature_flags | GAME_NON_CONFIGURABLE_FEATURES);
				if (!is_null($tournament_id))
				{
					$game->tournamentId = (int)$tournament_id;
				}
				if ($test)
				{
					// What Game::create() goes by to drop the game rather than write it down.
					$game->test = true;
				}
				$game->moderator = new stdClass();
				$game->moderator->id = 0;
				if (!is_null($seating) && count($seating) > 10)
				{
					// Some seatings name the referee of the table themselves, in the 11th seat.
					$game->moderator->id = $seating[10];
				}
				else if (isset($referees[$table_num - 1]))
				{
					// Otherwise the referees take the tables in the order they are registered in.
					$game->moderator->id = $referees[$table_num - 1];
				}
				// A streamed game takes one more step at the end of the night, so that the stream
				// can show the night before the moderator says what came of it. What makes it a
				// streamed game is that its table switches the OBS scenes by the phase of the
				// game - there is no second switch to say so, and the game screen keeps this up
				// to date as the table is set up and unset - see sceneButtonsRead() in game.php.
				$game->streaming = !is_null($stream_owner) && stream_table_switches_scenes($stream_owner, $table_num);
				
				$game->players = array(
					new stdClass(), new stdClass(), new stdClass(), new stdClass(), new stdClass(),
					new stdClass(), new stdClass(), new stdClass(), new stdClass(), new stdClass());
					
				for ($i = 0; $i < 10; ++$i)
				{
					$player = $game->players[$i];
					$player->id = 0;
					$player->name = '';
					if (isset($seating[$i]))
					{
						$query = new DbQuery('SELECT nu.name FROM users u JOIN names nu ON nu.id = u.name_id AND (nu.langs & '.$_lang.') <> 0 WHERE u.id = ?', $seating[$i]);
						if ($row = $query->next())
						{
							$player->id = $seating[$i];
							list ($player->name) = $row;
						}
					}
				}
				$log = array();

				// The table and the number are taken here, as the screen is opened, rather than
				// left until the first save. Until they were, two moderators could have the same
				// table and game open at once and neither screen would show anything of the other,
				// there being nothing written down yet to show. The one who saved second was told
				// the game was not his by a message the screen says nothing about, so he played it
				// out and wrote it down as well, and the table ended up with two first games.
				//
				// Two screens opened in the same breath both find the number free, so the row is
				// offered rather than placed: whoever loses is told who has the game, which is the
				// answer they would have been given a minute later anyway.
				Db::exec(get_label('game'),
					'INSERT IGNORE INTO current_games (event_id, table_num, game_num, user_id, game, start_time)'.
					' VALUES (?, ?, ?, ?, ?, ' . ($test ? 'UNIX_TIMESTAMP()' : '0') . ')', // the test game lives from now on - see TEST_GAME_LIFETIME
					$event_id, $table_num, $game_num, $_profile->user_id, json_encode($game));
				list ($owner_id) = Db::record(get_label('game'),
					'SELECT user_id FROM current_games WHERE event_id = ? AND table_num = ? AND game_num = ?',
					$event_id, $table_num, $game_num);
				if ($owner_id != $_profile->user_id)
				{
					list($user_name) = Db::record(get_label('user'), 'SELECT n.name FROM users u JOIN names n ON n.id = u.name_id AND (n.langs & '.$_lang.') <> 0 WHERE u.id = ?', $owner_id);
					// And here too, so that the screen can offer to take it over rather than
					// only say it is not yours - this is the one a moderator meets without
					// having done anything wrong.
					$this->response['takenBy'] = $user_name;
					throw new Exc(get_label('The game is moderated by [0].', $user_name));
				}
			}
			
			if ($test)
			{
				// And whoever is at the table already: a player found in the dialog was put there
				// without being registered anywhere, and after a reload the screen has to know them.
				$regs = $this->test_game_regs($event_id, $tournament_id);
				$ids = array();
				foreach ($regs as $reg)
				{
					$ids[$reg->id] = true;
				}
				$seated = isset($game->players) ? $game->players : array();
				if (isset($game->moderator))
				{
					$seated[] = $game->moderator;
				}
				foreach ($seated as $p)
				{
					if (isset($p->id) && $p->id > 0 && !isset($ids[$p->id]) && isset($p->name) && $p->name != '')
					{
						$reg = new stdClass();
						$reg->id = (int)$p->id;
						$reg->name = $p->name;
						$regs[] = $reg;
						$ids[$reg->id] = true;
					}
				}
			}
			else
			{
				$regs = get_event_reg_array($event_id);
			}
		}
		else if (isset($_SESSION['demogame']))
		{
			$data = $_SESSION['demogame'];
			$game = $data->game;
			$regs = $data->regs;
			$langs = $data->langs;
			$log = $data->log;
			Game::convert_to_current_version($game);
		}
		else
		{
			$game = new stdClass();
			$regs = array();
			$langs = array();
			$log = array();
			
			$lang = LANG_NO;
			while (($lang = get_next_lang($lang, LANG_ALL)) != LANG_NO)
			{
				$l = new stdClass();
				$l->code = get_lang_code($lang);
				$l->name = get_lang_str($lang);
				$langs[] = $l;
			}
			
			$game->version = GAME_CURRENT_VERSION;
			$game->eventId = 0;
			if ($_profile != NULL && !is_null($_profile->user_club_id))
			{
				$game->clubId = (int)$_profile->user_club_id;
			}
			else if ($_profile != NULL && count($_profile->clubs) > 0)
			{
				reset($_profile->clubs);
				$game->clubId = current($_profile->clubs)->id;
			}
			else
			{
				list($game->clubId) = Db::record(get_label('club'), 'SELECT MIN(id) FROM clubs');
			}
			$game->tableNum = 0;
			$game->gameNum = 0;
			$game->language = get_lang_code($_lang);
			$game->rules = DEFAULT_RULES;
			$game->features = Game::feature_flags_to_leters($feature_flags);
			$game->moderator = new stdClass();
			$game->moderator->id = 0;
			$game->streaming = false;
			
			$game->players = array(
				new stdClass(), new stdClass(), new stdClass(), new stdClass(), new stdClass(),
				new stdClass(), new stdClass(), new stdClass(), new stdClass(), new stdClass());
				
			for ($i = 0; $i < 10; ++$i)
			{
				$player = $game->players[$i];
				$player->id = 0;
				$player->name = '';
			}
			
			$data = new stdClass();
			$data->game = $game;
			$data->regs = $regs;
			$data->langs = $langs;
			$data->log = $log;
			$_SESSION['demogame'] = $data;
		}
		
		if (is_null($prompt_sound) || is_null($end_sound))
		{
			list ($club_prompt_sound, $club_end_sound) = Db::record(get_label('club'), 'SELECT prompt_sound_id, end_sound_id FROM clubs WHERE id = ?', $game->clubId);
			if (is_null($prompt_sound))
			{
				$prompt_sound = is_null($club_prompt_sound) ? GAME_DEFAULT_PROMPT_SOUND : $club_prompt_sound;
			}
			if (is_null($end_sound))
			{
				$end_sound = is_null($club_end_sound) ? GAME_DEFAULT_END_SOUND : $club_end_sound;
			}
		}
		
		$this->response['game'] = $game;
		if ($lod > 0)
		{
			$this->response['log'] = $log;
		}
		$this->response['regs'] = $regs;
		$this->response['langs'] = $langs;
		$this->response['prompt_sound'] = SOUNDS_DIR . $prompt_sound . '.mp3';
		$this->response['end_sound'] = SOUNDS_DIR . $end_sound . '.mp3';
		$this->response['flags'] = $settings_flags;
		// The music of the night - see js/src/game-music.js. Nobody logged in has none: the demo game.
		$this->response['music'] = is_null($music_collection) ? array() : music_tracks_for_game($music_collection);
	}
	
	function get_current_op_help()
	{
		$help = new ApiHelp(PERMISSION_CLUB_REFEREE | PERMISSION_EVENT_REFEREE | PERMISSION_TOURNAMENT_REFEREE, 'Get currently playing game.');
		$help->request_param('event_id', 'Event id.');
		$help->request_param('table_num', 'Table number in the event. Starting from 1.');
		$help->request_param('game_num', 'Game number. Starting from 1.');
		$help->response_param('game', 'Game description in json format.');
		$help->response_param('log', 'Array of the previous states of the game. It can be used to navigate through the game.', NULL, 1);
		$param = $help->response_param('regs', 'Array containing players registered for the event.');
		$param->response_param('id', 'User id');
		$param->response_param('name', 'Player name');
		$param->response_param('flags', 'Permission bit-flags: 1 - player; 2 - referee; 4 - manager.');
		$help->response_param('prompt_sound', 'URL of the sound to play in 10 sec before the speach end.');
		$help->response_param('end_sound', 'URL of the sound to play at the speach end.');
		$help->response_param('flags', 'Game settings flags: 1 - not used; 2 - start timer on speaches automatically; 4 - can change roles during arrangement; 8 - no timer blinking.');
		$param = $help->response_param('music', 'The tracks of the music the game plays at night, in the order of the collection; empty - no music. A track is given out by api/get/music_track.php?id=<id>.');
			$param->sub_param('id', 'Track id.');
			$param->sub_param('duration', 'How long it plays in seconds; 0 - unknown.');
			$param->sub_param('name', 'The name of the track, as the referee may pick it.');
		return $help;
	}
	
	//-------------------------------------------------------------------------------------------------------
	// set_current
	//-------------------------------------------------------------------------------------------------------
	function update_game_log(&$log, &$log_tail, $log_tail_index)
	{
		if ($log_tail_index < 0)
		{
			$log_tail_index = count($log);
		}
		
		$log_changed = false;
		$new_log_length = $log_tail_index + count($log_tail);
		for ($i = count($log); $i < $new_log_length; ++$i)
		{
			$log[] = NULL;
			$log_changed = true;
		}
		for ($i = $log_tail_index; $i < $new_log_length; ++$i)
		{
			$log[$i] = $log_tail[$i - $log_tail_index];
			$log_changed = true;
		}
		if (count($log) > $new_log_length)
		{
			$log = array_slice($log, 0, $new_log_length);
			$log_changed = true;
		}
		return $log_changed;
	}
	
	function set_current_op()
	{
		global $_profile, $_lang;
		
		$event_id = (int)get_required_param('event_id');
		$table_num = (int)get_required_param('table_num');
		$game_num = (int)get_required_param('game_num');
		$game = get_required_param('game');
		$log_tail_index = get_optional_param('logIndex', -1);
		$log_tail = get_optional_param('log', NULL);

		// The game has begun once it carries a time of its own: the moderator has left the dialog
		// that names them and the roles are being handed out. Before that the game is on the screen
		// but nothing has happened at the table yet, and a recording must not be cut from there -
		// see start_time below.
		$data = json_decode($game);
		$started = (is_object($data) && isset($data->time));
		if (!is_null($log_tail))
		{
			$log_tail = json_decode($log_tail);
			if (!is_array($log_tail))
			{
				throw new Exc('Log must be an array.');
			}
		}
		
		if ($event_id > 0)
		{
			list($club_id, $tournament_id, $event_start, $event_duration) = Db::record(get_label('event'), 'SELECT club_id, tournament_id, start_time, duration FROM events WHERE id = ?', $event_id);
			check_permissions(PERMISSION_CLUB_REFEREE | PERMISSION_EVENT_REFEREE | PERMISSION_TOURNAMENT_REFEREE, $club_id, $event_id, $tournament_id);

			Db::begin();

			// A test game that is over - its time is up, or a game of the table has been opened -
			// is not brought back by a screen still standing open on it: it would be at the table
			// again, under the game being played there. See TEST_GAME_LIFETIME.
			if ($game_num == GAME_NUM_TEST)
			{
				$query = new DbQuery('SELECT game_num FROM current_games WHERE event_id = ? AND table_num = ? AND game_num = ? AND ' . current_game_alive_sql(''), $event_id, $table_num, $game_num);
				if (!$query->next())
				{
					throw new Exc(get_label('The test game is over. Open it again for a new one.'));
				}
			}

			$query = new DbQuery('SELECT id FROM games WHERE event_id = ? AND table_num = ? AND game_num = ?', $event_id, $table_num, $game_num);
			if ($row = $query->next())
			{
				list ($gid) = $row;
				throw new Exc(get_label('Game [0] table [1] has already been played (#[2]). Remove the existing game if you want to replay it.', $game_num, $table_num, $gid));
			}
			
			$query = new DbQuery('SELECT user_id, log, start_time FROM current_games WHERE event_id = ? AND table_num = ? AND game_num = ?', $event_id, $table_num, $game_num);
			if ($row = $query->next())
			{
				list ($user_id, $log, $game_start) = $row;
				$log_changed = false;
				if (!is_null($log_tail))
				{
					if (is_null($log))
					{
						$log = array();
						$log_changed = true;
					}
					else
					{
						$log = json_decode($log);
						if (!is_array($log))
						{
							$log = array();
						}
					}
					$log_changed = $this->update_game_log($log, $log_tail, $log_tail_index);
				}
				
				if ($user_id != $_profile->user_id)
				{
					list($user_name) = Db::record(get_label('user'), 'SELECT n.name FROM users u JOIN names n ON n.id = u.name_id AND (n.langs & '.$_lang.') <> 0 WHERE u.id = ?', $user_id);
					// Who holds it now, beside the sentence that says so. The screen offers to
					// take the game back, and it cannot pick a name out of a sentence written
					// in whichever language this moderator reads. Set before the throw: what an
					// operation puts in the answer is still in it when the error joins it.
					$this->response['takenBy'] = $user_name;
					throw new Exc(get_label('The game is moderated by [0].', $user_name));
				}
				if ($started && $game_num != GAME_NUM_TEST && (int)$game_start <= 0)
				{
					// Beginning only now, on a screen that may have stood open since the week before.
					check_event_open_for_games($tournament_id, $event_start, $event_duration, EVENT_GOING_TIME);
				}
				if ($log_changed)
				{
					$log = json_encode($log);
					Db::exec(get_label('game'), 'UPDATE current_games SET game = ?, log = ? WHERE event_id = ? AND table_num = ? AND game_num = ?', $game, $log, $event_id, $table_num, $game_num);
				}
				else
				{
					Db::exec(get_label('game'), 'UPDATE current_games SET game = ? WHERE event_id = ? AND table_num = ? AND game_num = ?', $game, $event_id, $table_num, $game_num);
				}

				// The moment the game began, stamped by the site rather than taken from the clock of
				// the browser it is being run on - a laptop that is a minute out would move the game
				// in the recording by exactly a minute. Written once, on the first save that says the
				// roles are being handed out, and never moved after that.
				if ($started)
				{
					Db::exec(get_label('game'),
						'UPDATE current_games SET start_time = UNIX_TIMESTAMP()' .
						' WHERE event_id = ? AND table_num = ? AND game_num = ? AND (start_time IS NULL OR start_time = 0)',
						$event_id, $table_num, $game_num);
				}
			}
			else if (is_null($log_tail))
			{
				Db::exec(get_label('game'), 'INSERT INTO current_games (event_id, table_num, game_num, user_id, game, start_time) VALUES (?, ?, ?, ?, ?, ' . ($started ? 'UNIX_TIMESTAMP()' : '0') . ')', $event_id, $table_num, $game_num, $_profile->user_id, $game);
			}
			else
			{
				$log_tail = json_encode($log_tail);
				Db::exec(get_label('game'), 'INSERT INTO current_games (event_id, table_num, game_num, user_id, game, log, start_time) VALUES (?, ?, ?, ?, ?, ?, ' . ($started ? 'UNIX_TIMESTAMP()' : '0') . ')', $event_id, $table_num, $game_num, $_profile->user_id, $game, $log_tail);
			}
			if ($started && $game_num != GAME_NUM_TEST)
			{
				keep_event_going($event_id, $club_id, $tournament_id, $event_start, $event_duration);
			}
			Db::commit();
		}
		else
		{
			// Demo game
			if (!isset($_SESSION['demogame']))
			{
				throw new Exc(get_label('Unknown [0]', get_label('event')));
			}
			
			$data = $_SESSION['demogame'];
			$data->game = json_decode($game);
			$this->update_game_log($data->log, $log_tail, $log_tail_index);
			$_SESSION['demogame'] = $data;
		}
	}
	
	function set_current_op_help()
	{
		$help = new ApiHelp(PERMISSION_CLUB_REFEREE | PERMISSION_EVENT_REFEREE | PERMISSION_TOURNAMENT_REFEREE, 'Save currently played game state.');
		$help->request_param('event_id', 'Event id.');
		$help->request_param('table_num', 'Table number in the event. Starting from 1.');
		$help->request_param('game_num', 'Game number. Starting from 1.');
		$help->request_param('game', 'Json string defining current game state.');
		$help->request_param('log', 'Addition to the array of previous states of the game.', 'log is not modified');
		$help->request_param('logIndex', 'At which index should the provided log be added to the prev states of the game. The records after the logIndex+log.length are cut.<p>Examples:<br>recorded log is []. We send logIndex:1,log:[1,2]. Result is [null,1,2].<br>We send logIndex:2,log[3,4,5]. Result is: [null,1,3,4,5]<br>We send logIndex:3,log:[]. Result is: [null,1,3,4].<br>We send logIndex:0,log:[1,2]. Result is: [1,2]', 'end of the log is used');
		return $help;
	}

	//-------------------------------------------------------------------------------------------------------
	// report_bug
	//-------------------------------------------------------------------------------------------------------
	function report_bug_op()
	{
		global $_profile, $_lang;
		
		$event_id = (int)get_required_param('event_id');
		$table_num = (int)get_required_param('table_num');
		$game_num = (int)get_required_param('game_num');
		$comment = get_required_param('comment');
		
		Db::begin();
		list($club_id, $tournament_id) = Db::record(get_label('event'), 'SELECT club_id, tournament_id FROM events WHERE id = ?', $event_id);
		check_permissions(PERMISSION_CLUB_REFEREE | PERMISSION_EVENT_REFEREE | PERMISSION_TOURNAMENT_REFEREE, $club_id, $event_id, $tournament_id);
		
		list ($count) = Db::record(get_label('game'), 'SELECT COUNT(*) FROM bug_reports WHERE event_id = ? AND table_num = ? AND game_num = ?', $event_id, $table_num, $game_num);
		if ($count < 3) // allow only 3 bug reports per game
		{
			Db::exec(get_label('game'), 'INSERT INTO bug_reports (event_id, table_num, game_num, user_id, game, log, comment) SELECT event_id, table_num, game_num, user_id, game, log, ? FROM current_games WHERE event_id = ? AND table_num = ? AND game_num = ?', $comment, $event_id, $table_num, $game_num);
			notify_admins($event_id, 'game_bugs.php', function()
			{
				global $_profile;
				return get_label('[0] reported a bug in the game.', notification_name($_profile->user_name));
			}, true);
		}
		Db::commit();
	}
	
	function report_bug_op_help()
	{
		$help = new ApiHelp(PERMISSION_CLUB_REFEREE | PERMISSION_EVENT_REFEREE | PERMISSION_TOURNAMENT_REFEREE, 'Report a bug on the currently playing game.');
		$help->request_param('event_id', 'Event id.');
		$help->request_param('table_num', 'Table number in the event. Starting from 1.');
		$help->request_param('game_num', 'Game number. Starting from 1.');
		$help->request_param('comment', 'Explanation of the bug.');
		return $help;
	}

	//-------------------------------------------------------------------------------------------------------
	// bug_resolved
	//-------------------------------------------------------------------------------------------------------
	function bug_resolved_op()
	{
		global $_profile, $_lang;
		
		$bug_id = (int)get_required_param('bug_id');
		check_permissions(PERMISSION_ADMIN);
		Db::exec(get_label('game'), 'DELETE FROM bug_reports WHERE id = ?', $bug_id);
	}
	
	function bug_resolved_op_help()
	{
		$help = new ApiHelp(PERMISSION_ADMIN, 'Delete the bug because it is resolved.');
		$help->request_param('bug_id', 'Bug id.');
		return $help;
	}

	//-------------------------------------------------------------------------------------------------------
	// rules
	//-------------------------------------------------------------------------------------------------------
	private function changeRules($game, $log, $rules_code)
	{
		$changed = false;
		if ($game->rules !== $rules_code)
		{
			$game->rules = $rules_code;
			$changed = true;
		}
		
		if ($log != null)
		{
			foreach ($log as $g)
			{
				if ($g != null && $g->rules !== $rules_code)
				{
					$g->rules = $rules_code;
					$changed = true;
				}
			}
		}
		return $changed;
	}
	
	function rules_op()
	{
		global $_profile;
		
		$event_id = (int)get_required_param('event_id');
		if ($event_id > 0)
		{
			$table_num = (int)get_required_param('table_num');
			$game_num = (int)get_required_param('game_num');
			$update_flags = (int)get_optional_param('update_flags', 0);
			
			Db::begin();
			list ($user_id, $game, $log) = Db::record(get_label('game'), 'SELECT user_id, game, log FROM current_games WHERE event_id = ? AND table_num = ? AND game_num = ?', $event_id, $table_num, $game_num);
			check_permissions(PERMISSION_OWNER, $user_id);
			
			$game = json_decode($game);
			$log = json_decode($log);
			$rules_code = check_rules_code(get_optional_param('rules_code', $game->rules));
			
			if ($this->changeRules($game, $log, $rules_code))
			{
				Db::exec(get_label('game'), 'UPDATE current_games SET game = ?, log = ? WHERE event_id = ? AND table_num = ? AND game_num = ?', json_encode($game), json_encode($log), $event_id, $table_num, $game_num);
			}
			
			if ($update_flags & UPDATE_FLAG_CLUB)
			{
				Db::exec(get_label('club'), 'UPDATE clubs SET rules = ? WHERE id = ?', $rules_code, $game->clubId);
				Db::exec(get_label('tournament'), 'UPDATE tournaments SET rules = ? WHERE club_id = ? AND start_time > UNIX_TIMESTAMP()', $rules_code, $game->clubId);
				Db::exec(get_label('events'), 'UPDATE events SET rules = ? WHERE club_id = ? AND start_time > UNIX_TIMESTAMP()', $rules_code, $game->clubId);
				if (isset($_profile->clubs[$game->clubId]))
				{
					$_profile->clubs[$game->clubId]->rules_code = $rules_code;
				}
			}
			
			if (($update_flags & UPDATE_FLAG_TOURNAMENT) != 0 && isset($game->tournamentId) && $game->tournamentId > 0)
			{
				Db::exec(get_label('tournament'), 'UPDATE tournaments SET rules = ? WHERE id = ?', $rules_code, $game->tournamentId);
				Db::exec(get_label('events'), 'UPDATE events SET rules = ? WHERE tournament_id = ?', $rules_code, $game->tournamentId);
			}
			
			if ($update_flags & UPDATE_FLAG_EVENT)
			{
				Db::exec(get_label('events'), 'UPDATE events SET rules = ? WHERE id = ?', $rules_code, $game->eventId);
			}
			Db::commit();
		}
		else if (isset($_SESSION['demogame']))
		{
			$data = $_SESSION['demogame'];
			$game = $data->game;
			$log = $data->log;
			$rules_code = check_rules_code(get_optional_param('rules_code', $game->rules));
			$this->changeRules($game, $log, $rules_code);
		}
	}
	
	function rules_op_help()
	{
		$help = new ApiHelp(PERMISSION_OWNER, 'Set game rules.');
						// , event_id: 
						// , table_num:
						// , game_num: 
						// , rules_code: rulesCode
						// , update_flags: flags
		
		$help->request_param('event_id', 'Event id.');
		$help->request_param('table_num', 'Table number in the event. Starting from 1.');
		$help->request_param('game_num', 'Game number. Starting from 1.');
		$help->request_param('rules_code', 'Rules code for this game.');
		$help->request_param('update_flags', 'A combination of bit flags where 1 applies these rules to the event; 2 - to the tournament (if exists); 4 to the club.', '0 is used');
		return $help;
	}

	//-------------------------------------------------------------------------------------------------------
	// settings
	//-------------------------------------------------------------------------------------------------------
	function settings_op()
	{
		global $_profile;
		
		$club_id = (int)get_optional_param('club_id', 0);
		$user_id = (int)get_optional_param('user_id', $_profile->user_id);
		
		check_permissions(PERMISSION_OWNER, $user_id);
		
		Db::begin();
		if ($club_id > 0)
		{
			list ($old_prompt_sound_id, $old_end_sound_id) = Db::record(get_label('club'), 'SELECT prompt_sound_id, end_sound_id FROM clubs WHERE id = ?', $club_id);
			
			$prompt_sound_id = (int)get_optional_param('prompt_sound_id', $old_prompt_sound_id);
			if ($prompt_sound_id <= 0)
			{
				$prompt_sound_id = NULL;
			}
			$end_sound_id = (int)get_optional_param('end_sound_id', $old_end_sound_id);
			if ($end_sound_id <= 0)
			{
				$end_sound_id = NULL;
			}
			
			if ($prompt_sound_id != $old_prompt_sound_id || $end_sound_id != $old_end_sound_id)
			{
				Db::exec(get_label('club'), 'UPDATE clubs SET prompt_sound_id = ?, end_sound_id = ? WHERE id = ?', $prompt_sound_id, $end_sound_id, $club_id);
				$log_details = new stdClass();
				if ($prompt_sound_id != $old_prompt_sound_id)
				{
					$log_details->prompt_sound_id = $prompt_sound_id;
				}
				if ($end_sound_id != $old_end_sound_id)
				{
					$log_details->end_sound_id = $end_sound_id;
				}
				db_log(LOG_OBJECT_CLUB, 'changed', $log_details, $club_id, $club_id);
			}
		}
		else
		{
			$exists = false;
			$old_flags = 0;
			$old_prompt_sound_id = NULL;
			$old_end_sound_id = NULL;
			$old_music_collection_id = NULL;

			$query = new DbQuery('SELECT flags, prompt_sound_id, end_sound_id, music_collection_id FROM game_settings WHERE user_id = ?', $user_id);
			if ($row = $query->next())
			{
				list ($old_flags, $old_prompt_sound_id, $old_end_sound_id, $old_music_collection_id) = $row;
				$exists = true;
			}
			
			$flags = (int)get_optional_param('flags', $old_flags);
			$flags = ($flags & GAME_SETTINGS_EDITABLE_MASK) + ($old_flags & ~GAME_SETTINGS_EDITABLE_MASK);
			
			$prompt_sound_id = (int)get_optional_param('prompt_sound_id', $old_prompt_sound_id);
			if ($prompt_sound_id <= 0)
			{
				$prompt_sound_id = NULL;
			}
			
			$end_sound_id = (int)get_optional_param('end_sound_id', $old_end_sound_id);
			if ($end_sound_id <= 0)
			{
				$end_sound_id = NULL;
			}
			
			// The music of the night: a collection of the user or a common one - see include/music.php.
			$music_collection_id = $old_music_collection_id;
			if (isset($_REQUEST['music_collection_id']))
			{
				$music_collection_id = (int)$_REQUEST['music_collection_id'];
				if ($music_collection_id <= 0)
				{
					$music_collection_id = NULL;
				}
				else
				{
					list ($music_owner) = Db::record(get_label('music collection'), 'SELECT user_id FROM music_collections WHERE id = ?', $music_collection_id);
					if (!is_null($music_owner) && $music_owner != $user_id)
					{
						throw new Exc(get_label('No permissions'));
					}
				}
			}

			if (!$exists)
			{
				Db::exec(get_label('user'), 'INSERT INTO game_settings (user_id, flags, prompt_sound_id, end_sound_id, feature_flags, music_collection_id) VALUES (?, ?, ?, ?, ?, ?)', $user_id, $flags, $prompt_sound_id, $end_sound_id, GAME_FEATURE_MASK_ALL, $music_collection_id);
			}
			else
			{
				Db::exec(get_label('user'), 'UPDATE game_settings SET prompt_sound_id = ?, end_sound_id = ?, flags = ?, music_collection_id = ? WHERE user_id = ?', $prompt_sound_id, $end_sound_id, $flags, $music_collection_id, $user_id);
			}

			// No need to log game_settings.
			// $log_details = new stdClass();
			// if ($prompt_sound_id != $old_prompt_sound_id)
			// {
				// $log_details->prompt_sound_id = $prompt_sound_id;
			// }
			// if ($end_sound_id != $old_end_sound_id)
			// {
				// $log_details->end_sound_id = $end_sound_id;
			// }
			// if ($flags != $old_flags)
			// {
				// $log_details->flags = $flags;
			// }
			// db_log(LOG_OBJECT_USER, 'game settings', $log_details, $user_id);
		}
		Db::commit();
	}
	
	function settings_op_help()
	{
		$help = new ApiHelp(PERMISSION_OWNER, 'Set game settings for a club or a user.');
		$help->request_param('club_id', 'Club id to set default game settings for.', 'the default settings are set for the current user.');
		$help->request_param('prompt_sound_id', 'Sound id for the ten second prompt before the end of the speech.', 'remains the same');
		$help->request_param('end_sound_id', 'Sound id for the the end of the speech.', 'remains the same');
		$help->request_param('flags', 'Game settings flags: 1 - not used; 2 - start timer on speaches automatically; 4 - can change roles during arrangement; 8 - no timer blinking; 16 - ability to randomize seating; 32 - in the voting of day 0 the first vote marks only the voter; 64 - the music of the night is turned on and off by the referee only.', 'remains the same');
		$help->request_param('music_collection_id', 'The collection of music the game of the user plays at night: one of theirs or a common one. 0 - no music. Not for a club.', 'remains the same');
		return $help;
	}
}

$page = new ApiPage();
$page->run('Game Operations', CURRENT_VERSION);

?>
