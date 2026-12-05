<?php

require_once __DIR__ . '/constants.php';
require_once __DIR__ . '/db.php';

// This is a part of rating descenting code. The lock period is updated but not used. This part will most likely remain the same in the final implementation.
define('MAX_LOCK_TIME', 31536000); // one year
// // This is a rating descenting code that is not implemented yet.
// define('RATING_DESCEND_PERIOD', 126144000); // four years

function adjust_rating($rating, $lock_time_end, $time)
{
	// // This is a rating descenting code that is not implemented yet.
	// if ($time <= $lock_time_end)
	// {
		// return $rating;
	// }
	// if ($time >= $lock_time_end + RATING_DESCEND_PERIOD)
	// {
		// return 0;
	// }
	// return ($rating * ($lock_time_end + RATING_DESCEND_PERIOD - $time)) / RATING_DESCEND_PERIOD;
	
	// Currently we are not adjusting rating based on the idle time. Rating descenting code will do it in the future.
	return $rating;
}

//-------------------------------------------------------------------------------------------------------
// Rating players and rating games
//
// A game goes into the ratings only when everybody at the table is a rating player. A player becomes
// one with their RATING_PLAYER_GAMES-th game, or with their first game in a tournament, whichever
// comes first, and stays one from that game on. users.rating_since is the end time of that game, NULL
// while the player is not a rating player yet. It is worked out from the games themselves, so a game
// added, moved, canceled or deleted afterwards - an imported tournament, most often - moves it, and
// with it whether the games of that player after it are rating ones.
//
// Whether a game is in the ratings has nothing to do with whether it counts in its event or tournament
// (GAME_FLAG_COUNTED, set by hand in the game): either can be without the other.
//-------------------------------------------------------------------------------------------------------
define('RATING_PLAYER_GAMES', 10);

// The ids in the first column of a query, as integers.
function query_user_ids($query)
{
	$ids = array();
	while ($row = $query->next())
	{
		$ids[] = (int)$row[0];
	}
	return $ids;
}

// The moment the player became a rating player, from their games as they are now; NULL if they are not
// one. The players table holds only the games that were not canceled.
function get_rating_since($user_id)
{
	$since = NULL;
	$query = new DbQuery('SELECT game_end_time FROM players WHERE user_id = ? ORDER BY game_end_time, game_id LIMIT ' . (RATING_PLAYER_GAMES - 1) . ', 1', $user_id);
	if ($row = $query->next())
	{
		$since = (int)$row[0];
	}
	$query = new DbQuery('SELECT MIN(p.game_end_time) FROM players p JOIN games g ON g.id = p.game_id WHERE p.user_id = ? AND g.tournament_id IS NOT NULL', $user_id);
	if (($row = $query->next()) && !is_null($row[0]))
	{
		$since = is_null($since) ? (int)$row[0] : min($since, (int)$row[0]);
	}
	return $since;
}

// Sets users.rating_since of these players to what their games say now. Returns the earliest end time
// from which the games of any of them may have changed their rating status, or NULL if none of them
// changed.
function update_rating_since($user_ids)
{
	$earliest = NULL;
	foreach (array_unique($user_ids) as $user_id)
	{
		$query = new DbQuery('SELECT rating_since FROM users WHERE id = ?', $user_id);
		if (!($row = $query->next()))
		{
			continue;
		}
		$old_since = is_null($row[0]) ? NULL : (int)$row[0];
		$since = get_rating_since($user_id);
		if ($since === $old_since)
		{
			continue;
		}
		Db::exec(get_label('user'), 'UPDATE users SET rating_since = ? WHERE id = ?', $since, $user_id);

		// The games between the old moment and the new one are the ones that may change.
		$from = is_null($old_since) ? $since : (is_null($since) ? $old_since : min($old_since, $since));
		$earliest = is_null($earliest) ? $from : min($earliest, $from);
	}
	return $earliest;
}

// Whether the game goes into the ratings, from the players at its table as they are now. Writes the
// answer to games.flags and players.is_rating and returns the new flags of the game.
function update_game_rating_flag($game_id)
{
	list($flags, $players_count, $rating_players_count) = Db::record(get_label('game'),
		'SELECT g.flags, COUNT(p.user_id), SUM(IF(u.rating_since IS NOT NULL AND u.rating_since <= p.game_end_time, 1, 0))' .
		' FROM games g' .
		' LEFT OUTER JOIN players p ON p.game_id = g.id' .
		' LEFT OUTER JOIN users u ON u.id = p.user_id' .
		' WHERE g.id = ? GROUP BY g.id', $game_id);
	$flags = (int)$flags;

	// All ten seats taken by rating players: a player who is not registered on the site is not a
	// rating player either.
	$new_flags = $flags & ~GAME_FLAG_RATING;
	if (($flags & GAME_FLAG_CANCELED) == 0 && $players_count == 10 && $rating_players_count == 10)
	{
		$new_flags |= GAME_FLAG_RATING;
	}

	if ($new_flags != $flags)
	{
		Db::exec(get_label('game'), 'UPDATE games SET flags = ? WHERE id = ?', $new_flags, $game_id);
	}
	Db::exec(get_label('player'), 'UPDATE players SET is_rating = ? WHERE game_id = ?', ($new_flags & GAME_FLAG_RATING) ? 1 : 0, $game_id);
	return $new_flags;
}

// The players of these games may have stopped or started being rating players: the games are being
// deleted, canceled or moved to another tournament. $user_ids are taken before that, the call is made
// after it. Asks for the ratings to be rebuilt from where it matters.
function refresh_rating_players($user_ids)
{
	$time = update_rating_since($user_ids);
	if (!is_null($time))
	{
		Game::rebuild_ratings_from_time($time);
	}
	return !is_null($time);
}

function update_game_ratings($game_id)
{
	update_game_rating_flag($game_id);

	$players = array();
	$query = new DbQuery(
		'SELECT p.user_id, p1.role_rating_before + p1.rating_earned, p2.rating_before + p2.rating_earned, p2.rating_lock_until, p.role, p.won, g.flags, t.id, t.flags, g.end_time'.
		' FROM players p'.
		' JOIN games g ON g.id = p.game_id'.
		' LEFT OUTER JOIN tournaments t ON t.id = g.tournament_id'.
		' LEFT OUTER JOIN players p1 ON p.user_id = p1.user_id AND p1.game_id = (SELECT p11.game_id FROM players p11 WHERE p11.is_rating <> 0 AND p11.user_id = p.user_id AND (p11.game_end_time < p.game_end_time OR (p11.game_end_time = p.game_end_time AND p11.game_id < p.game_id)) AND (p11.role DIV 2) = (p.role DIV 2) ORDER BY p11.game_end_time DESC, p11.game_id DESC LIMIT 1)'.
		' LEFT OUTER JOIN players p2 ON p.user_id = p2.user_id AND p2.game_id = (SELECT p21.game_id FROM players p21 WHERE p21.is_rating <> 0 AND p21.user_id = p.user_id AND (p21.game_end_time < p.game_end_time OR (p21.game_end_time = p.game_end_time AND p21.game_id < p.game_id)) ORDER BY p21.game_end_time DESC, p21.game_id DESC LIMIT 1)'.
		' WHERE g.id = ?', $game_id);
	while ($row = $query->next())
	{
		$player = new stdClass();
		list ($player->user_id, $player->role_rating, $player->rating, $player->rating_lock_until, $player->role, $player->won, $flags, $tournament_id, $tournament_flags, $game_end_time) = $row;
		if (is_null($player->rating))
		{
			$player->rating = 0;
		}
		if (is_null($player->role_rating))
		{
			$player->role_rating = 0;
		}
		if (is_null($player->rating_lock_until))
		{
			$player->rating_lock_until = $game_end_time;
		}
		$players[] = $player;
	}
	
	if (!isset($flags))
	{
		echo get_label('Game [0] has no players. Deleting it makes much sense.', $game_id) . '<br>';
		return;
	}
	
	if (($flags & GAME_FLAG_RATING) == 0)
	{
		foreach ($players as $player)
		{
			$player->role_rating = adjust_rating($player->role_rating, $player->rating_lock_until, $game_end_time);
			$player->rating = adjust_rating($player->rating, $player->rating_lock_until, $game_end_time);
			// The game may have been a rating one before, so the rating of the player is worked out
			// again from their rating games - see the red and black ratings in rebuild_ratings.php.
			Db::exec(get_label('player'),
				'UPDATE players p JOIN users u ON u.id = p.user_id SET p.role_rating_before = ?, p.rating_before = ?, p.rating_earned = 0, p.rating_lock_until = ?, u.flags = u.flags | ' . (USER_FLAG_RESET_RED_RATING | USER_FLAG_RESET_BLACK_RATING) .
				' WHERE p.user_id = ? AND p.game_id = ?', $player->role_rating, $player->rating, $player->rating_lock_until, $player->user_id, $game_id);
		}
		return;
	}
	
	if (count($players) < 10)
	{
		if (is_null($tournament_id))
		{
			$WINNING_K = 2;
			$LOOSING_K = 1.5;
			$LOCK_PERIOD = 1209600; // two weeks
		}
		else if ($tournament_flags & TOURNAMENT_FLAG_ELITE)
		{
			$WINNING_K = 32;
			$LOOSING_K = 24;
			$LOCK_PERIOD = 2419200; // four weeks
		}
		else
		{
			$WINNING_K = 8;
			$LOOSING_K = 6;
			$LOCK_PERIOD = 2419200; // four weeks
		}
	}
	else if (is_null($tournament_id))
	{
		$WINNING_K = 4;
		$LOOSING_K = 3;
		$LOCK_PERIOD = 1209600; // two weeks
	}
	else if ($tournament_flags & TOURNAMENT_FLAG_ELITE)
	{
		$WINNING_K = 64;
		$LOOSING_K = 48;
		$LOCK_PERIOD = 2419200; // four weeks
	}
	else
	{
		$WINNING_K = 16;
		$LOOSING_K = 12;
		$LOCK_PERIOD = 2419200; // four weeks
	}
	
	$maf_sum = 0.0;
	$maf_count = 0;
	$civ_sum = 0.0;
	$civ_count = 0;
	foreach ($players as $player)
	{
		$player->role_rating = adjust_rating($player->role_rating, $player->rating_lock_until, $game_end_time);
		$player->rating = adjust_rating($player->rating, $player->rating_lock_until, $game_end_time);
		$player->rating_lock_until = min(max($player->rating_lock_until + $LOCK_PERIOD, $game_end_time + $LOCK_PERIOD), $game_end_time + MAX_LOCK_TIME);
		switch ($player->role)
		{
		case ROLE_CIVILIAN:
		case ROLE_SHERIFF:
			$civ_sum += $player->role_rating;
			++$civ_count;
			break;
		case ROLE_MAFIA:
		case ROLE_DON:
			$maf_sum += $player->role_rating;
			++$maf_count;
			break;
		}
	}
	
	$civ_odds = 0.0;
	if ($maf_count > 0 && $civ_count > 0)
	{
		$civ_odds = 1.0 / (1.0 + pow(10.0, ($maf_sum / $maf_count - $civ_sum / $civ_count) / 400));
	}
	
	if ($flags & GAME_FLAG_RATING)
	{
		foreach ($players as $player)
		{
			$rating_earned = 0;
			switch ($player->role)
			{
				case ROLE_CIVILIAN:
				case ROLE_SHERIFF:
					if ($player->won)
					{
						$rating_earned = $WINNING_K * (1 - $civ_odds);
					}
					else
					{
						$rating_earned = - $LOOSING_K * $civ_odds;
					}
					Db::exec(get_label('player'), 'UPDATE players p JOIN users u ON u.id = p.user_id SET p.role_rating_before = ?, p.rating_before = ?, p.rating_earned = ?, p.rating_lock_until = ?, u.flags = u.flags | ' . USER_FLAG_RESET_RED_RATING . ' WHERE p.user_id = ? AND p.game_id = ?', $player->role_rating, $player->rating, $rating_earned, $player->rating_lock_until, $player->user_id, $game_id);
					break;
				case ROLE_MAFIA:
				case ROLE_DON:
					if ($player->won)
					{
						$rating_earned = $WINNING_K * $civ_odds;
					}
					else
					{
						$rating_earned = $LOOSING_K * ($civ_odds - 1);
					}
					Db::exec(get_label('player'), 'UPDATE players p JOIN users u ON u.id = p.user_id SET p.role_rating_before = ?, p.rating_before = ?, p.rating_earned = ?, p.rating_lock_until = ?, u.flags = u.flags | ' . USER_FLAG_RESET_BLACK_RATING . ' WHERE p.user_id = ? AND p.game_id = ?', $player->role_rating, $player->rating, $rating_earned, $player->rating_lock_until, $player->user_id, $game_id);
					break;
			}
		}
	}
	else
	{
	}
	Db::exec(get_label('game'), 'UPDATE games g SET civ_odds = ? WHERE id = ?', $civ_odds, $game_id);
}

?>