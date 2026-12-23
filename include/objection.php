<?php

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/constants.php';
require_once __DIR__ . '/notification.php';

// An objection to the results of a game, and what is written under it. The player files it from their
// own account; it goes to the referee of the game. A referee answers it, from their own account too,
// with a decision or without one - a question - and the author may answer a question. Accepting it and
// canceling the game are two decisions: an objection to the bonus points is accepted, and the referee
// changes the points in the game; only one that makes the game wrong as a whole cancels it - the
// referee says so when accepting it (OBJECTION_ACCEPT_CANCEL, api/ops/objection.php). Declined, it may
// be appealed once, and a second decline is final. The appeal goes to the chief referee and the video
// referees of the tournament (USER_TOURNAMENT_FLAG_CHIEF_REFEREE, _VIDEO_REFEREE), and only they decide it;
// a tournament without them, or a game outside of tournaments, has it go to all its referees. It is
// emailed to them at once (notify_urgent()): the tournament goes on, and the daily email is too late.
//
// A thread is the objection (objection_id NULL) and the messages under it (objection_id - the
// objection), in the order they were written. Where it stands is not stored, it is read from them
// (objection_status()): one that accepts it - accept 1 or 2 - accepts it; the author writing after the
// first decline (accept -1) appeals; the second decline is the last word.
//
// Who writes what:
// - a referee of the game (is_objection_referee()) answers while it waits for a decision, and decides if
//   they want to; appealed, only the ones it is appealed to (objection_judge()). Not on an objection of
//   their own: there they are its author. An administrator is not a referee for being an administrator;
// - the author answers a referee while it waits, and appeals once when it is declined;
// - a message is changed or deleted by the one who wrote it, and only while it is the last one: once it
//   is answered, the thread is what happened.

// The decision of a message - objections.accept. Before the two were told apart an accepted objection
// canceled the game, but none of the accepted ones has its game canceled now: 1 is what they are.
define('OBJECTION_DECLINE', -1);
define('OBJECTION_NO_DECISION', 0);
define('OBJECTION_ACCEPT', 1);        // accepted; the game stands - what was wrong is corrected in it
define('OBJECTION_ACCEPT_CANCEL', 2); // accepted, and the game is canceled for it while this stands

// Where a thread stands.
define('OBJECTION_WAITING', 0);  // nobody has decided yet
define('OBJECTION_ACCEPTED', 1); // accepted, the game canceled or not
define('OBJECTION_DECLINED', 2); // declined once; the author may appeal
define('OBJECTION_APPEALED', 3); // appealed; the chief and the video referees decide again, or all the referees
define('OBJECTION_FINAL', 4);    // declined twice; the last word

// What the one who looks at a thread may write in it.
define('OBJECTION_WRITE_NONE', 0);
define('OBJECTION_WRITE_DECIDE', 1); // a referee: an answer, with a decision or without
define('OBJECTION_WRITE_REPLY', 2);  // the author: an answer to the referee
define('OBJECTION_WRITE_APPEAL', 3); // the author: the appeal against the decline

// Where a notification about an objection leads: the objections of the game - VIEW_OBJECTIONS of
// view_game.php.
function objection_url($game_id)
{
	return 'view_game.php?id=' . (int)$game_id . '&view=7';
}

// What the objections need to know about a game: who refereed it, whose account it was played on, and
// where it was played.
function objection_game($game_id)
{
	$game = new stdClass();
	list ($game->id, $game->club_id, $game->event_id, $game->tournament_id, $game->owner_id, $game->moderator_id) =
		Db::record(get_label('game'), 'SELECT id, club_id, event_id, tournament_id, user_id, moderator_id FROM games WHERE id = ?', $game_id);
	$game->id = (int)$game->id;
	$game->club_id = (int)$game->club_id;
	$game->event_id = (int)$game->event_id;
	$game->tournament_id = is_null($game->tournament_id) ? 0 : (int)$game->tournament_id;
	$game->owner_id = (int)$game->owner_id;
	$game->moderator_id = (int)$game->moderator_id;
	return $game;
}

// Whether the user is a referee of the game for its objections: the one who refereed it, a referee of its
// game day, and a referee of its tournament - of the tournament itself, or of a series it is in, or of the
// league of such a series (as is_tournament_series_referee() says) - or, for a game outside of
// tournaments, of its club. Read from the database and not from the permissions of the session: those let
// an administrator do everything, and an administrator does not decide on objections for being one.
function is_objection_referee($user_id, $game)
{
	$user_id = (int)$user_id;
	if ($user_id <= 0)
	{
		return false;
	}
	if ($user_id == $game->moderator_id)
	{
		return true;
	}

	list ($count) = Db::record(get_label('registration'), 'SELECT count(*) FROM event_regs WHERE event_id = ? AND user_id = ? AND (flags & ' . USER_PERM_REFEREE . ') <> 0', $game->event_id, $user_id);
	if ($count > 0)
	{
		return true;
	}

	if ($game->tournament_id > 0)
	{
		list ($count) = Db::record(get_label('registration'),
			'SELECT count(*) FROM tournament_regs WHERE tournament_id = ? AND user_id = ? AND (flags & ' . USER_PERM_REFEREE . ') <> 0 AND (flags & ' . USER_TOURNAMENT_FLAG_NOT_ACCEPTED . ') = 0',
			$game->tournament_id, $user_id);
		if ($count > 0)
		{
			return true;
		}
		list ($count) = Db::record(get_label('tournament'),
			'SELECT count(*) FROM series_tournaments st JOIN series s ON s.id = st.series_id' .
			' LEFT OUTER JOIN series_regs sr ON sr.series_id = s.id AND sr.user_id = ?' .
			' LEFT OUTER JOIN league_managers lm ON lm.league_id = s.league_id AND lm.user_id = ?' .
			' WHERE st.tournament_id = ? AND ((sr.flags & ' . USER_PERM_REFEREE . ') <> 0 OR (lm.flags & ' . USER_PERM_REFEREE . ') <> 0)',
			$user_id, $user_id, $game->tournament_id);
		return $count > 0;
	}

	list ($count) = Db::record(get_label('registration'), 'SELECT count(*) FROM club_regs WHERE club_id = ? AND user_id = ? AND (flags & ' . USER_PERM_REFEREE . ') <> 0', $game->club_id, $user_id);
	return $count > 0;
}

// The referees told about an appeal - user id => language: the one who refereed the game, the referees
// of its game day, and of its tournament, or of its club when it is not in one. Not those of the series
// and the leagues: they may decide (is_objection_referee()), but a league has referees for all its
// tournaments, and an appeal is the business of the referees of this one.
function objection_referees($game)
{
	$query = new DbQuery(
		'SELECT u.id, u.def_lang FROM users u WHERE u.id = ?' .
		' UNION DISTINCT SELECT u.id, u.def_lang FROM event_regs er JOIN users u ON u.id = er.user_id WHERE er.event_id = ? AND (er.flags & ' . USER_PERM_REFEREE . ') <> 0' .
		($game->tournament_id > 0 ?
			' UNION DISTINCT SELECT u.id, u.def_lang FROM tournament_regs tr JOIN users u ON u.id = tr.user_id WHERE tr.tournament_id = ? AND (tr.flags & ' . USER_PERM_REFEREE . ') <> 0 AND (tr.flags & ' . USER_TOURNAMENT_FLAG_NOT_ACCEPTED . ') = 0' :
			' UNION DISTINCT SELECT u.id, u.def_lang FROM club_regs cr JOIN users u ON u.id = cr.user_id WHERE cr.club_id = ? AND (cr.flags & ' . USER_PERM_REFEREE . ') <> 0'),
		$game->moderator_id, $game->event_id, $game->tournament_id > 0 ? $game->tournament_id : $game->club_id);
	$referees = array();
	while ($row = $query->next())
	{
		$referees[(int)$row[0]] = (int)$row[1];
	}
	return $referees;
}

// The ones an appeal goes to - user id => language: the chief referee and the video referees of the tournament
// of the game. Empty when it has none of them, or the game is not in a tournament: then it goes to all the
// referees (objection_referees()), and any of them decides it.
function objection_appeal_referees($game)
{
	$referees = array();
	if ($game->tournament_id > 0)
	{
		$query = new DbQuery(
			'SELECT u.id, u.def_lang FROM tournament_regs tr JOIN users u ON u.id = tr.user_id' .
			' WHERE tr.tournament_id = ? AND (tr.flags & ' . USER_TOURNAMENT_FLAG_APPEAL_REFEREES . ') <> 0 AND (tr.flags & ' . USER_PERM_REFEREE . ') <> 0 AND (tr.flags & ' . USER_TOURNAMENT_FLAG_NOT_ACCEPTED . ') = 0',
			$game->tournament_id);
		while ($row = $query->next())
		{
			$referees[(int)$row[0]] = (int)$row[1];
		}
	}
	return $referees;
}

// What the user is for the objections to the game: referee - is_objection_referee(); appeal - they decide an
// appeal: one of objection_appeal_referees(), or any referee when there are none of those.
function objection_judge($user_id, $game)
{
	$judge = new stdClass();
	$judge->referee = is_objection_referee($user_id, $game);
	$appeal_referees = objection_appeal_referees($game);
	$judge->appeal = count($appeal_referees) > 0 ? isset($appeal_referees[(int)$user_id]) : $judge->referee;
	$judge->has_appeal_referees = count($appeal_referees) > 0;
	return $judge;
}

// The users with these ids - user id => language.
function objection_users($user_ids)
{
	$ids = array();
	foreach ($user_ids as $user_id)
	{
		if ($user_id > 0)
		{
			$ids[] = (int)$user_id;
		}
	}
	$users = array();
	if (count($ids) > 0)
	{
		$query = new DbQuery('SELECT id, def_lang FROM users WHERE id IN (' . implode(',', array_unique($ids)) . ')');
		while ($row = $query->next())
		{
			$users[(int)$row[0]] = (int)$row[1];
		}
	}
	return $users;
}

// The thread of a message - the objection and what is written under it, in order - as an array of
// objects with id, user_id, accept and message; the objection first. Returns array(game id, messages).
// $for_update - locks the objection, so that two referees answering at once do not both decide.
function objection_thread($objection_id, $for_update = false)
{
	list ($root_id, $game_id) = Db::record(get_label('objection'), 'SELECT IFNULL(objection_id, id), game_id FROM objections WHERE id = ?', $objection_id);
	if ($for_update)
	{
		Db::record(get_label('objection'), 'SELECT id FROM objections WHERE id = ? FOR UPDATE', $root_id);
	}
	$messages = array();
	$query = new DbQuery('SELECT id, user_id, accept, message FROM objections WHERE id = ? OR objection_id = ? ORDER BY objection_id IS NOT NULL, timestamp, id', $root_id, $root_id);
	while ($row = $query->next())
	{
		$m = new stdClass();
		list ($m->id, $m->user_id, $m->accept, $m->message) = $row;
		$m->id = (int)$m->id;
		$m->user_id = (int)$m->user_id;
		$m->accept = (int)$m->accept;
		$messages[] = $m;
	}
	return array((int)$game_id, $messages);
}

// Where a thread stands - OBJECTION_* - read from its messages (objects with user_id and accept, the
// objection first). Marks the message that appeals ($m->is_appeal).
//
// Accepted when any message accepted it, as api/ops/objection.php cancels the game: the old threads, from
// before an objection was filed only from one's own account, have decisions on the objection itself, and
// a decline after an acceptance.
function objection_status($messages)
{
	$author_id = $messages[0]->user_id;
	$declines = 0;
	$appealed = false;
	$accepted = false;
	foreach ($messages as $m)
	{
		$m->is_appeal = false;
		if ($m->accept > 0)
		{
			$accepted = true;
		}
		else if ($m->accept < 0)
		{
			++$declines;
		}
		else if ($declines == 1 && !$appealed && $m->user_id == $author_id)
		{
			$m->is_appeal = true;
			$appealed = true;
		}
	}
	if ($accepted)
	{
		return OBJECTION_ACCEPTED;
	}
	if ($declines >= 2)
	{
		return OBJECTION_FINAL;
	}
	if ($declines == 1)
	{
		return $appealed ? OBJECTION_APPEALED : OBJECTION_DECLINED;
	}
	return OBJECTION_WAITING;
}

// What the user may write in the thread - OBJECTION_WRITE_*. $judge - objection_judge() for the game: a
// referee answers it while it waits, and once it is appealed only the ones it is appealed to do. The author
// answers a referee, not themselves: their own last message they change instead.
function objection_write_mode($messages, $user_id, $judge)
{
	if ($user_id <= 0)
	{
		return OBJECTION_WRITE_NONE;
	}
	$status = objection_status($messages);
	if ($user_id == $messages[0]->user_id)
	{
		switch ($status)
		{
			case OBJECTION_DECLINED:
				return OBJECTION_WRITE_APPEAL;
			case OBJECTION_WAITING:
			case OBJECTION_APPEALED:
				if (count($messages) > 1 && $messages[count($messages) - 1]->user_id != $user_id)
				{
					return OBJECTION_WRITE_REPLY;
				}
				break;
		}
		return OBJECTION_WRITE_NONE;
	}
	if (($status == OBJECTION_WAITING && $judge->referee) || ($status == OBJECTION_APPEALED && $judge->appeal))
	{
		return OBJECTION_WRITE_DECIDE;
	}
	return OBJECTION_WRITE_NONE;
}

// Whether the user may change or delete the message: their own, and the last one of the thread.
function objection_can_change($messages, $message_id, $user_id)
{
	$last = $messages[count($messages) - 1];
	return $user_id > 0 && $last->id == $message_id && $last->user_id == $user_id;
}

// The choice of the decision in the forms of a referee answering an objection, one in a line: accepting it
// and canceling the game are not the same - see the top of this file. The form reads the checked one:
// $('input[name=accept]:checked').val().
function show_objection_decision_input($accept)
{
	$choices = array(
		OBJECTION_NO_DECISION => get_label('without a decision'),
		OBJECTION_DECLINE => get_label('decline objection'),
		OBJECTION_ACCEPT => get_label('accept objection, the game stands'),
		OBJECTION_ACCEPT_CANCEL => get_label('accept objection and cancel the game'));
	foreach ($choices as $value => $text)
	{
		echo '<label style="display:block; margin:4px 0"><input type="radio" name="accept" value="' . $value . '"' . ($value == $accept ? ' checked' : '') . '/> ' . $text . '</label>';
	}
}

// Tells the users - user id => language, as objection_users() and objection_referees() give them - about
// an objection of the game. Whoever does it is not told. $make($message) returns the text and is called
// in the language of each of them; $message is what was written, ready to be quoted. $subject - for what
// cannot wait: called in the language of each of them too, it returns the subject of the email that is
// sent at once (notify_urgent()).
function notify_objection($users, $game_id, $objection_id, $message, $make, $subject = NULL)
{
	global $_profile;

	$me = is_null($_profile) ? 0 : $_profile->user_id;
	$quote = notification_quote(stripslashes($message));
	foreach ($users as $user_id => $user_lang)
	{
		if ($user_id == $me)
		{
			continue;
		}
		$text = in_lang($user_lang, function() use ($make, $quote)
		{
			return $make($quote);
		});
		if (is_null($subject))
		{
			notify($user_id, NOTIFICATION_OBJECTION, $objection_id, $text, objection_url($game_id));
		}
		else
		{
			notify_urgent($user_id, NOTIFICATION_OBJECTION, $objection_id, $text, objection_url($game_id), in_lang($user_lang, $subject));
		}
	}
}

?>
