<?php

require_once '../include/session.php';
require_once '../include/rules.php';
require_once '../include/security.php';

initiate_session();

// The rules as the list of the rules shows them (include/rules_management.php): what each of the
// rules that can be chosen is set to, as the rulebook of a club shows it when asked for less
// (RULES_VIEW_SHORT). Named rules by their id (rules_id); the default ones by their owner - a club
// (club_id) or a league (league_id), whose rules are a filter of what may be played rather than a
// code. The default rules of the site are a row with no name, so they come by their id too.
try
{
	if (isset($_REQUEST['rules_id']))
	{
		list($rules, $league_id, $name) = Db::record(get_label('rules'),
			'SELECT r.rules, r.league_id, n.name FROM rules r' .
			' LEFT OUTER JOIN names n ON n.id = r.name_id AND (n.langs & '.$_lang.') <> 0' .
			' WHERE r.id = ?', (int)$_REQUEST['rules_id']);
		if (!is_null($league_id))
		{
			$rules = json_decode($rules);
		}
		$title = is_null($name) ? get_label('Game Rules') : get_label('Rules [0]', $name);
	}
	else if (isset($_REQUEST['club_id']))
	{
		list($rules, $name) = Db::record(get_label('club'), 'SELECT c.rules, n.name FROM clubs c JOIN names n ON n.id = c.name_id AND (n.langs & '.$_lang.') <> 0 WHERE c.id = ?', (int)$_REQUEST['club_id']);
		$title = get_label('Rules of the game in [0]', $name);
	}
	else if (isset($_REQUEST['league_id']))
	{
		list($rules, $name) = Db::record(get_label('league'), 'SELECT l.rules, n.name FROM leagues l JOIN names n ON n.id = l.name_id AND (n.langs & '.$_lang.') <> 0 WHERE l.id = ?', (int)$_REQUEST['league_id']);
		$rules = json_decode($rules);
		$title = get_label('Rules of the game in [0]', $name);
	}
	else
	{
		throw new Exc(get_label('Unknown [0]', get_label('rules')));
	}

	dialog_title($title);
	show_rules($rules, RULES_VIEW_SHORT);
	echo '<ok>';
}
catch (Exception $e)
{
	Exc::log($e);
	echo '<error=' . $e->getMessage() . '>';
}

?>