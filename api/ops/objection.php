<?php

require_once '../../include/api.php';
require_once '../../include/club.php';
require_once '../../include/email.php';
require_once '../../include/message.php';
require_once '../../include/game.php';
require_once '../../include/objection.php';

define('CURRENT_VERSION', 0);

// An objection accepted with canceling the game (OBJECTION_ACCEPT_CANCEL) cancels it; when none is left that
// does, the game is back. Accepted without it, the game stands. The game says it is
// canceled in its json, and Game::update() does the rest: the players, the stats and the ratings, the game day
// and the tournament.
function set_game_canceled($game_id, $club_id, $canceled)
{
	$game = new Game($game_id);
	$was_canceled = Game::is_canceled($game->data);
	if ($was_canceled == $canceled)
	{
		return;
	}
	if ($canceled)
	{
		$game->data->canceled = true;
	}
	else
	{
		unset($game->data->canceled);
	}
	$game->update();

	$log_details = new stdClass();
	$log_details->canceled = $canceled;
	db_log(LOG_OBJECT_GAME, 'changed', $log_details, $game_id, $club_id);
}

// The game after a decision that canceled it has been changed or has gone: canceled while any of its
// objections cancels it (OBJECTION_ACCEPT_CANCEL). Called only then - a game canceled in its editor, with
// no objection to it, stays canceled whatever is decided on its objections.
function update_game_canceled($game_id, $club_id)
{
	list ($cancel_count) = Db::record(get_label('objection'), 'SELECT count(*) FROM objections WHERE game_id = ? AND accept = ' . OBJECTION_ACCEPT_CANCEL, $game_id);
	set_game_canceled($game_id, $club_id, $cancel_count > 0);
}

// Tells the author of the objection what a referee has written to them: a decision, or a question.
function notify_objection_author($game_id, $messages, $message, $accept)
{
	$status = objection_status($messages);
	notify_objection(objection_users(array($messages[0]->user_id)), $game_id, $messages[0]->id, $message, function($quote) use ($game_id, $accept, $status)
	{
		global $_profile;
		$name = notification_name($_profile->user_name);
		if ($accept == OBJECTION_ACCEPT_CANCEL)
		{
			return get_label('[0] accepted your objection and canceled the game #[1]: [2]', $name, $game_id, $quote);
		}
		if ($accept > 0)
		{
			return get_label('[0] accepted your objection to the game #[1]: [2]', $name, $game_id, $quote);
		}
		if ($accept < 0)
		{
			if ($status == OBJECTION_FINAL)
			{
				return get_label('[0] finally declined your objection to the game #[1]: [2]', $name, $game_id, $quote);
			}
			return get_label('[0] declined your objection to the game #[1]: [2]', $name, $game_id, $quote);
		}
		return get_label('[0] answered your objection to the game #[1]: [2]', $name, $game_id, $quote);
	});
}

class ApiPage extends OpsApiPageBase
{
	//-------------------------------------------------------------------------------------------------------
	// create
	//-------------------------------------------------------------------------------------------------------
	function create_op()
	{
		global $_profile;

		check_permissions(PERMISSION_USER);

		$message = get_required_param('message');
		if (trim($message) == '')
		{
			throw new Exc(get_label('The reason can not be empty'));
		}

		Db::begin();
		$parent_id = (int)get_optional_param('parent_id', 0);
		$accept = 0;
		if ($parent_id <= 0)
		{
			// An objection, from the account of the one who files it. It goes to the referee of the game,
			// and to the account the game was played on when that is somebody else.
			$parent_id = NULL;
			$game = objection_game((int)get_required_param('game_id'));
			$mode = OBJECTION_WRITE_NONE; // nothing is written under: it is a new objection
		}
		else
		{
			list ($game_id, $messages) = objection_thread($parent_id, true);
			$parent_id = $messages[0]->id;
			$game = objection_game($game_id);
			$mode = objection_write_mode($messages, $_profile->user_id, objection_judge($_profile->user_id, $game));
			switch ($mode)
			{
				case OBJECTION_WRITE_DECIDE:
					$accept = max(min((int)get_optional_param('accept', OBJECTION_NO_DECISION), OBJECTION_ACCEPT_CANCEL), OBJECTION_DECLINE);
					break;
				case OBJECTION_WRITE_REPLY:
				case OBJECTION_WRITE_APPEAL:
					break;
				default:
					throw new Exc(get_label('You can not write to this objection now.'));
			}
		}

		Db::exec(get_label('objection'), 'INSERT INTO objections (timestamp, user_id, game_id, message, objection_id, accept) VALUES (UNIX_TIMESTAMP(), ?, ?, ?, ?, ?)', $_profile->user_id, $game->id, $message, $parent_id, $accept);
		list ($objection_id) = Db::record(get_label('objection'), 'SELECT LAST_INSERT_ID()');
		$log_details = new stdClass();
		$log_details->game_id = $game->id;
		$log_details->user_id = $_profile->user_id;
		$log_details->message = $message;
		if ($accept != 0)
		{
			$log_details->accept = $accept;
		}
		db_log(LOG_OBJECT_OBJECTION, 'created', $log_details, $objection_id, $game->club_id);

		if ($accept == OBJECTION_ACCEPT_CANCEL)
		{
			set_game_canceled($game->id, $game->club_id, true);
		}

		$game_id = $game->id;
		switch ($mode)
		{
			case OBJECTION_WRITE_NONE:
				notify_objection(objection_users(array($game->moderator_id, $game->owner_id)), $game_id, $objection_id, $message, function($quote) use ($game_id)
				{
					global $_profile;
					return get_label('[0] filed an objection to the game #[1]: [2]', notification_name($_profile->user_name), $game_id, $quote);
				});
				break;
			case OBJECTION_WRITE_DECIDE:
				$m = new stdClass();
				$m->id = (int)$objection_id;
				$m->user_id = (int)$_profile->user_id;
				$m->accept = $accept;
				$messages[] = $m;
				notify_objection_author($game_id, $messages, $message, $accept);
				break;
			case OBJECTION_WRITE_REPLY:
				// To the referees who have answered it, and to the ones it was filed to.
				$user_ids = array($game->moderator_id, $game->owner_id);
				foreach ($messages as $m)
				{
					$user_ids[] = $m->user_id;
				}
				notify_objection(objection_users($user_ids), $game_id, $parent_id, $message, function($quote) use ($game_id)
				{
					global $_profile;
					return get_label('[0] answered in the objection to the game #[1]: [2]', notification_name($_profile->user_name), $game_id, $quote);
				});
				break;
			case OBJECTION_WRITE_APPEAL:
				// To the chief referee and the video referees, who decide it, or to all the referees when the
				// tournament has none of them - by email at once: the tournament goes on. The account the game
				// was played on learns of it as of anything else.
				$appeal_make = function($quote) use ($game_id)
				{
					global $_profile;
					return get_label('[0] appealed against the decline of the objection to the game #[1]: [2]', notification_name($_profile->user_name), $game_id, $quote);
				};
				$referees = objection_appeal_referees($game);
				if (count($referees) == 0)
				{
					$referees = objection_referees($game);
				}
				notify_objection($referees, $game_id, $parent_id, $message, $appeal_make, function() use ($game_id)
				{
					return get_label('Appeal against the decline of the objection to the game #[0]', $game_id);
				});
				notify_objection(array_diff_key(objection_users(array($game->owner_id)), $referees), $game_id, $parent_id, $message, $appeal_make);
				break;
		}
		Db::commit();
		$this->response['objection_id'] = $objection_id;
	}

	function create_op_help()
	{
		$help = new ApiHelp(PERMISSION_USER, 'Create a game result objection, or write under one. The message is always from the current user.');
		$help->request_param('game_id', 'Game id.', 'parent_id must be set.');
		$help->request_param('parent_id', 'Objection id to write under. The referees of the game answer it while it waits for a decision; its author answers a referee, and appeals once when it is declined. The appeal is emailed at once to the chief referee and the video referees of the tournament, and only they answer it; when the tournament has none of them, or the game is not in a tournament, all the referees.', 'game_id is used to create a top level objection.');
		$help->request_param('message', 'Objection explanation.');
		$help->request_param('accept', 'Only for a referee answering an objection: 1 to accept it, the game stands (what was wrong is corrected in the game); 2 to accept it and cancel the game; -1 to decline; 0 to answer without a decision. The second decline is final.', '0 is used.');
		$help->response_param('objection_id', 'Newly created objection id.');
		return $help;
	}

	//-------------------------------------------------------------------------------------------------------
	// change
	//-------------------------------------------------------------------------------------------------------
	function change_op()
	{
		global $_profile;

		check_permissions(PERMISSION_USER);
		$objection_id = (int)get_required_param('objection_id');

		Db::begin();
		list ($game_id, $messages) = objection_thread($objection_id, true);
		if (!objection_can_change($messages, $objection_id, $_profile->user_id))
		{
			throw new Exc(get_label('Only its author can change it, and only until it is answered.'));
		}
		$game = objection_game($game_id);
		$last = $messages[count($messages) - 1];
		$old_message = $last->message;
		$old_accept = $last->accept;

		// The decision is of a referee answering the objection; the author changes the words.
		$accept = $old_accept;
		if ($last->id != $messages[0]->id && $last->user_id != $messages[0]->user_id && is_objection_referee($_profile->user_id, $game))
		{
			$accept = max(min((int)get_optional_param('accept', $old_accept), OBJECTION_ACCEPT_CANCEL), OBJECTION_DECLINE);
		}
		$message = get_optional_param('message', $old_message);
		if (trim($message) == '')
		{
			throw new Exc(get_label('The reason can not be empty'));
		}

		Db::exec(get_label('objection'), 'UPDATE objections SET message = ?, accept = ? WHERE id = ?', $message, $accept, $objection_id);
		if (Db::affected_rows() > 0)
		{
			$log_details = new stdClass();
			if ($message != $old_message)
			{
				$log_details->message = $message;
			}
			if ($accept != $old_accept)
			{
				$log_details->accept = $accept;
			}
			db_log(LOG_OBJECT_OBJECTION, 'changed', $log_details, $objection_id, $game->club_id);
		}

		if ($accept != $old_accept)
		{
			if ($accept == OBJECTION_ACCEPT_CANCEL || $old_accept == OBJECTION_ACCEPT_CANCEL)
			{
				update_game_canceled($game_id, $game->club_id);
			}
			$last->accept = $accept;
			notify_objection_author($game_id, $messages, $message, $accept);
		}
		Db::commit();
	}

	function change_op_help()
	{
		$help = new ApiHelp(PERMISSION_USER, 'Change a game result objection, or a message under it. Only its author changes it, and only while it is the last message of the objection.');
		$help->request_param('objection_id', 'Objection id.');
		$help->request_param('message', 'Objection explanation.', 'remains the same.');
		$help->request_param('accept', 'Only for a referee changing their answer: 1 to accept the objection, the game stands; 2 to accept it and cancel the game (changed from 2, the game is back unless another objection cancels it); -1 to decline; 0 for no decision.', 'remains the same.');
		return $help;
	}

	//-------------------------------------------------------------------------------------------------------
	// delete
	//-------------------------------------------------------------------------------------------------------
	function delete_op()
	{
		global $_profile;

		check_permissions(PERMISSION_USER);
		$objection_id = (int)get_required_param('objection_id');

		Db::begin();
		list ($game_id, $messages) = objection_thread($objection_id, true);
		if (!objection_can_change($messages, $objection_id, $_profile->user_id))
		{
			throw new Exc(get_label('Only its author can delete it, and only until it is answered.'));
		}
		$game = objection_game($game_id);
		$accept = $messages[count($messages) - 1]->accept;

		Db::exec(get_label('objection'), 'DELETE FROM objections WHERE id = ?', $objection_id);
		db_log(LOG_OBJECT_OBJECTION, 'deleted', NULL, $objection_id, $game->club_id);

		if ($accept == OBJECTION_ACCEPT_CANCEL)
		{
			update_game_canceled($game_id, $game->club_id);
		}
		Db::commit();
	}

	function delete_op_help()
	{
		$help = new ApiHelp(PERMISSION_USER, 'Delete a game result objection, or a message under it. Only its author deletes it, and only while it is the last message of the objection.');
		$help->request_param('objection_id', 'Objection id.');
		return $help;
	}
}

$page = new ApiPage();
$page->run('Objection Operations', CURRENT_VERSION);

?>
