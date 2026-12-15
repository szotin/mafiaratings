<?php

require_once __DIR__ . '/session.php';
require_once __DIR__ . '/languages.php';
require_once __DIR__ . '/notification.php';

function get_event_email_lang($lang, $langs)
{
	if (($lang & LANG_ALL) == 0)
	{
		$lang = get_next_lang(LANG_NO, $langs);
		if (($lang & LANG_ALL) == 0)
		{
			$lang = LANG_DEFAULT;
		}
	}
	return $lang;
}

// The text of the notification a mailing of a club about its event makes, in the language of the
// page (see in_lang()): the names are given in it already. A mailing that asks whether the user is
// coming has the two answers as links.
function event_mailing_text($mailing_type, $event_id, $event_name, $club_name, $start_time, $timezone, $address)
{
	$event = notification_name($event_name);
	$club = notification_name($club_name);
	$when = format_date($start_time, $timezone, true);
	$address = notification_name($address);
	$ask = false;
	switch ($mailing_type)
	{
		case EVENT_EMAIL_CANCEL:
			$text = get_label('[0] canceled [1] on [2].', $club, $event, $when);
			break;
		case EVENT_EMAIL_CHANGE_ADDRESS:
			$text = get_label('[0] moved [1] on [2] to a new address: [3].', $club, $event, $when, $address);
			break;
		case EVENT_EMAIL_CHANGE_TIME:
			$text = get_label('[0] moved [1] to [2], [3].', $club, $event, $when, $address);
			$ask = true;
			break;
		case EVENT_EMAIL_RESTORE:
			$text = get_label('[0] restored [1] on [2], [3]: it is not canceled any more.', $club, $event, $when, $address);
			$ask = true;
			break;
		default:
			$text = get_label('[0] invites you to [1] on [2], [3].', $club, $event, $when, $address);
			$ask = true;
			break;
	}
	if ($ask)
	{
		$text .= ' <a href="event_info.php?attend&id=' . $event_id . '">' . get_label('I am coming') . '</a> · <a href="event_info.php?decline&id=' . $event_id . '">' . get_label('Not this time') . '</a>';
	}
	return $text;
}


function get_email_recipients($flags, $langs)
{
	$to_flags = ($flags & MAILING_FLAG_TO_ALL);
	if ($to_flags == 0)
	{
		return get_label('nobody');
	}
	
	if ($to_flags == MAILING_FLAG_TO_ALL)
	{
		if (($langs & LANG_ALL) == LANG_ALL)
		{
			return get_label('everybody');
		}
		return get_label('club members who know [0]', get_langs_str($langs, get_label(', or ')));
	}
	
	if ($to_flags & MAILING_FLAG_TO_ATTENDED)
	{
		if ($to_flags & MAILING_FLAG_TO_DECLINED)
		{
			$row = get_label('club members who attended/declined the event');
		}
		else if ($to_flags & MAILING_FLAG_TO_DESIDING)
		{
			$row = get_label('club members who did not decline the event');
		}
		else
		{
			$row = get_label('club members who attended the event');
		}
	}
	else if ($to_flags & MAILING_FLAG_TO_DECLINED)
	{
		if ($to_flags & MAILING_FLAG_TO_DESIDING)
		{
			$row = get_label('club members who did not attend the event');
		}
		else
		{
			$row = get_label('club members who declined the event');
		}
	}
	else
	{
		$row = get_label('club members who have not decided');
	}

	if (($langs & LANG_ALL) == LANG_ALL)
	{
		return $row;
	}
	return $row . ' ' . get_label('and know [0]', get_langs_str($langs, get_label(', or ')));
}

?>