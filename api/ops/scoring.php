<?php

require_once '../../include/api.php';
require_once '../../include/scoring.php';
require_once '../../include/systems.php';
require_once '../../include/names.php';
require_once '../../include/tournament_schema.php';

define('CURRENT_VERSION', 0);

// Tries an expression of a policy out, and returns NULL when it can be calculated or what is wrong
// with it when it cannot.
//
// Parsing it is not enough: the evaluator builds a tree with a hole in it out of a malformed
// expression and only trips over the hole when it runs, and it trips with an Error rather than an
// Exception. So the expression is evaluated, with the values the scoring gives it during a game
// made up - none of them can break a sound expression, since a division by zero is not an error to
// the evaluator and a counter or a function with nothing to read gives zero.
function check_scoring_expression($expr, $scoring)
{
	$counters = array();
	if (isset($scoring->counters) && is_array($scoring->counters))
	{
		$counters = array_fill(0, max(count($scoring->counters), 1), 1);
	}

	// Trying out an expression that may well be broken is what this function is for, so the
	// notices the evaluator emits on its way down are noise here by construction.
	$reporting = error_reporting(error_reporting() & ~E_NOTICE & ~E_WARNING);
	try
	{
		$evaluator = new Evaluator($expr, get_scoring_functions());
		$evaluator->set_var('difficulty', 0.5);
		$evaluator->set_var('counter', array($counters, $counters));
		$evaluator->set_var('bonus', 1);
		$evaluator->set_var('role', 0);
		$evaluator->set_var('matter', 0);
		$evaluator->evaluate();
		return NULL;
	}
	catch (Throwable $e)
	{
		// An Exc from the parser says something useful - "Unexpected lexem" and where. Anything else
		// is the evaluator tripping over a hole in the tree it built itself, and its wording would
		// tell the author nothing.
		return ($e instanceof Exc) ? $e->getMessage() : get_label('the formula is malformed.');
	}
	finally
	{
		error_reporting($reporting);
	}
}

// Refuses a scoring system whose expressions cannot be calculated: left unchecked, such a system
// saves cleanly and breaks the standings of every competition using it later. Both the points and
// the mvp points of a policy can be expressions.
function check_scoring($scoring)
{
	global $_scoring_groups;
	foreach ($_scoring_groups as $group_name)
	{
		if (!isset($scoring->$group_name))
		{
			continue;
		}

		$group = $scoring->$group_name;
		for ($i = 0; $i < count($group); ++$i)
		{
			$policy = $group[$i];
			$points_error = NULL;
			if (isset($policy->points) && is_string($policy->points) && !is_numeric($policy->points))
			{
				$points_error = check_scoring_expression($policy->points, $scoring);
			}
			$mvp_error = NULL;
			if (isset($policy->mvp) && is_string($policy->mvp) && !is_numeric($policy->mvp))
			{
				$mvp_error = check_scoring_expression($policy->mvp, $scoring);
			}
			if (is_null($points_error) && is_null($mvp_error))
			{
				continue;
			}

			$group_title = $group_name;
			switch ($group_name)
			{
			case 'main':
				$group_title = get_label('Main points');
				break;
			case 'legacy':
				$group_title = get_label('Legacy points');
				break;
			case 'extra':
				$group_title = get_label('Extra points');
				break;
			case 'penalty':
				$group_title = get_label('Penalty points');
				break;
			case 'night1':
				$group_title = get_label('Points for being killed first night');
				break;
			}
			if (!is_null($points_error))
			{
				throw new Exc(get_label('Invalid expression in "[0]" ([1]): [2]', $group_title, ($i+1), $points_error));
			}
			throw new Exc(get_label('Invalid MVP expression in "[0]" ([1]): [2]', $group_title, ($i+1), $mvp_error));
		}
	}
}

class ApiPage extends OpsApiPageBase
{
	//-------------------------------------------------------------------------------------------------------
	// create
	//-------------------------------------------------------------------------------------------------------
	function create_op()
	{
		$league_id = (int)get_optional_param('league_id', -1);
		$club_id = (int)get_optional_param('club_id', -1);
		if ($club_id > 0)
		{
			check_permissions(PERMISSION_CLUB_MANAGER, $club_id);
			if ($league_id > 0)
			{
				check_permissions(PERMISSION_LEAGUE_MANAGER, $league_id);
			}
			else
			{
				$league_id = NULL;
			}
		}
		else if ($league_id > 0)
		{
			check_permissions(PERMISSION_LEAGUE_MANAGER, $league_id);
			$club_id = NULL;
		}
		else
		{
			check_permissions(PERMISSION_ADMIN);
			$club_id = NULL;
			$league_id = NULL;
		}
		
		$copy_id = (int)get_optional_param('copy_id', -1);
		$scoring = get_optional_param('scoring', '{}');
		if (is_string($scoring))
		{
			$scoring = json_decode($scoring);
		}
		check_scoring($scoring);
		$function_flags = get_scoring_function_flags($scoring);
		$matter_flags = get_scoring_matter_flags($scoring);
		$scoring = json_encode($scoring);
		
		Db::begin();
		$names = get_system_names('scorings', get_label('Scoring system name'), $club_id, $league_id);
		
		Db::exec(get_label('scoring system'), 'INSERT INTO scorings (club_id, league_id, name_id, version) VALUES (?, ?, ?, NULL)', $club_id, $league_id, $names->get_id());
		list ($scoring_id) = Db::record(get_label('note'), 'SELECT LAST_INSERT_ID()');
		
		if ($copy_id > 0)
		{
			$query = new DbQuery('SELECT scoring, functions, matters FROM scoring_versions WHERE scoring_id = ? ORDER BY version DESC LIMIT 1', $copy_id);
			if ($row = $query->next())
			{
				list ($scoring, $function_flags, $matter_flags) = $row;
			}
		}

		Db::exec(get_label('scoring system'), 'INSERT INTO scoring_versions (scoring_id, version, scoring, functions, matters) VALUES (?, 1, ?, ?, ?)', $scoring_id, $scoring, $function_flags, $matter_flags);
		Db::exec(get_label('scoring system'), 'UPDATE scorings SET version = 1 WHERE id = ?', $scoring_id);
		
		$log_details = new stdClass();
		$log_details->name = $names->to_string();
		$log_details->name_id = $names->get_id();
		$log_details->version = 1;
		$log_details->scoring = $scoring;
		db_log(LOG_OBJECT_SCORING_SYSTEM, 'created', $log_details, $scoring_id, $club_id, $league_id);
		Db::commit();
		$this->response['scoring_id'] = (int)$scoring_id;
	}
	
	function create_op_help()
	{
		$help = new ApiHelp(PERMISSION_CLUB_MANAGER, 'Create scoring system in the club. Or create a global scoring system. "Global" means that it can be used in any club. Creating global scoring system requires <em>admin</em> permissions.');
		$help->request_param('club_id', 'Club id.', 'global scoring system is created.');
		$help->request_param('league_id', 'League id.', 'global scoring system is created.');
		Names::help($help, 'Scoring system', false);
		$help->request_param('copy_id', 'Id of the existing scoring system to be used as an initial template. If set, the latest version of scoring rules from this system are copied to the new system.', 'parameter <q>scoring</q> is used to create the new system.');
		api_scoring_help($help->request_param('scoring', 'The rules of the scoring system.', 'empty scoring system is created.'));
		$help->response_param('scoring_id', 'Id of the newly created scoring system.');
		return $help;
	}
	
	//-------------------------------------------------------------------------------------------------------
	// change
	//-------------------------------------------------------------------------------------------------------
	function change_op()
	{
		$scoring_id = (int)get_required_param('scoring_id');
		$function_flags = 0;
		
		Db::begin();
		
		list ($club_id, $league_id, $old_name_id) = Db::record(get_label('scoring system'), 'SELECT club_id, league_id, name_id FROM scorings WHERE id = ?', $scoring_id);
		if (!is_null($club_id))
		{
			check_permissions(PERMISSION_CLUB_MANAGER, $club_id);
			if (!is_null($league_id))
			{
				check_permissions(PERMISSION_LEAGUE_MANAGER, $league_id);
			}
		}
		else if (!is_null($league_id))
		{
			check_permissions(PERMISSION_LEAGUE_MANAGER, $league_id);
		}
		else
		{
			check_permissions(PERMISSION_ADMIN);
		}
		
		// A default system is called by the name of its owner, so its own names stay as they are; so do
		// the names of any system when the request has none.
		$name_id = $old_name_id;
		if (!is_default_system('scorings', $scoring_id) && isset($_REQUEST['name']))
		{
			$names = get_system_names('scorings', get_label('Scoring system name'), $club_id, $league_id, $scoring_id);
			$name_id = $names->get_id();
		}
		
		list ($current_version) = Db::record(get_label('scoring system'), 'SELECT version FROM scorings WHERE id = ?', $scoring_id);
		
		// The version to write. An existing one is rewritten in place - that is what Save does,
		// and the editor warns first when something already runs on it. One above the highest
		// there is gets created and becomes the current version - that is the New version
		// button, which only picks the number and leaves the writing to the save.
		$versions = get_system_versions('scoring', $scoring_id);
		$version = (int)get_optional_param('scoring_version', $current_version);
		$exists = in_array($version, $versions, true);
		if (!$exists && $version != max($versions) + 1)
		{
			throw new Exc(get_label('Unknown [0]', get_label('version')));
		}
		
		// What is in it now - or in the current version when the one asked for is about to be
		// created, so that a request naming only a new version gets a copy of the current one.
		list ($old_scoring) = Db::record(get_label('scoring system'),
			'SELECT scoring FROM scoring_versions WHERE scoring_id = ? AND version = ?',
			$scoring_id, $exists ? $version : $current_version);
		
		$scoring = get_optional_param('scoring', $old_scoring);
		if (is_string($scoring))
		{
			$scoring = json_decode($scoring);
		}
		check_scoring($scoring);
		$function_flags = get_scoring_function_flags($scoring);
		$matter_flags = get_scoring_matter_flags($scoring);
		$scoring = json_encode($scoring);
		
		// Rewriting a version with what it already holds leaves it alone. Creating one is a
		// change even when its contents are a copy.
		$changed = (!$exists || $old_scoring != $scoring);
		
		Db::exec(get_label('scoring system'), 'UPDATE scorings SET name_id = ? WHERE id = ?', $name_id, $scoring_id);
		if (Db::affected_rows() > 0)
		{
			$log_details = new stdClass();
			$log_details->name = (new Names($name_id, get_label('Scoring system name')))->to_string();
			$log_details->name_id = $name_id;
			db_log(LOG_OBJECT_SCORING_SYSTEM, 'changed', $log_details, $scoring_id, $club_id, $league_id);
		}
		
		if (!$changed)
		{
			// The formulas are the same, so only what they add up to may have moved.
			Db::exec(get_label('scoring system'), 'UPDATE scoring_versions SET functions = ?, matters = ? WHERE scoring_id = ? AND version = ?', $function_flags, $matter_flags, $scoring_id, $version);
		}
		else
		{
			if ($exists)
			{
				Db::exec(get_label('scoring system'), 'UPDATE scoring_versions SET scoring = ?, functions = ?, matters = ? WHERE scoring_id = ? AND version = ?', $scoring, $function_flags, $matter_flags, $scoring_id, $version);
				if (Db::affected_rows() > 0)
				{
					$log_details = new stdClass();
					$log_details->scoring = $scoring;
					db_log(LOG_OBJECT_SCORING_SYSTEM, 'changed', $log_details, $scoring_id, $club_id, $league_id);
					
					Db::exec(get_label('tournament'), 'UPDATE tournaments SET flags = flags & ~' . TOURNAMENT_FLAG_FINISHED . ' WHERE scoring_id = ? AND scoring_version = ?', $scoring_id, $version);
					Db::exec(get_label('event'), 'UPDATE events SET flags = flags & ~' . EVENT_FLAG_FINISHED . ' WHERE scoring_id = ? AND scoring_version = ?', $scoring_id, $version);
					Db::exec(get_label('score'), 'DELETE FROM event_scores_cache WHERE scoring_id = ? AND scoring_version = ?', $scoring_id, $version);
					Db::exec(get_label('score'), 'DELETE FROM tournament_scores_cache WHERE scoring_id = ? AND scoring_version = ?', $scoring_id, $version);
				}
			}
			else
			{
				$current_version = $version;
				Db::exec(get_label('scoring system'), 'INSERT INTO scoring_versions (scoring_id, version, scoring, functions, matters) VALUES (?, ?, ?, ?, ?)', $scoring_id, $version, $scoring, $function_flags, $matter_flags);
				Db::exec(get_label('scoring system'), 'UPDATE scorings SET version = ? WHERE id = ?', $version, $scoring_id);
				if (Db::affected_rows() > 0)
				{
					$log_details = new stdClass();
					$log_details->scoring = $scoring;
					$log_details->version = $version;
					db_log(LOG_OBJECT_SCORING_SYSTEM, 'changed', $log_details, $scoring_id, $club_id, $league_id);
				}
			}
		}
		Db::commit();
		
		// Which version the change landed on, and which one is current now - the same thing
		// unless an older version was rewritten in place.
		$this->response['scoring_version'] = (int)$version;
		$this->response['current_version'] = (int)$current_version;
	}
	
	function change_op_help()
	{
		$help = new ApiHelp(PERMISSION_CLUB_MANAGER, 'Change a scoring system. Which version is written is up to the <em>scoring_version</em> parameter: an existing one is rewritten where it is, and every tournament and round already scored on it is marked to be counted again; one number above the highest version there is creates that version and makes it the current one, leaving everything scored on the older versions as it was.');
		$help->request_param('scoring_id', 'Scoring system id. If the scoring system is global (shared between clubs) updating requires <em>admin</em> permissions.');
		Names::help($help, 'Scoring system', true);
		$help->request_param('scoring_version', 'The version to write. An existing version is rewritten where it is, and whatever was scored on it is counted again. One number above the highest version there is creates that version and makes it current. Any other number is refused.', 'is the current version.');
		api_scoring_help($help->request_param('scoring', 'The rules of the scoring system.', 'remain the same.'));
		$help->response_param('scoring_version', 'The version the change landed on.');
		$help->response_param('current_version', 'Current scoring system version. The same as <em>scoring_version</em> unless an older version was rewritten in place.');
		return $help;
	}

	//-------------------------------------------------------------------------------------------------------
	// delete_version
	//-------------------------------------------------------------------------------------------------------
	function delete_version_op()
	{
		$scoring_id = (int)get_required_param('scoring_id');
		$version = (int)get_required_param('scoring_version');
		
		Db::begin();
		
		list ($club_id, $league_id, $current_version) = Db::record(get_label('scoring system'), 'SELECT club_id, league_id, version FROM scorings WHERE id = ?', $scoring_id);
		if (is_null($club_id))
		{
			if (is_null($league_id))
			{
				check_permissions(PERMISSION_ADMIN);
			}
			else
			{
				check_permissions(PERMISSION_LEAGUE_MANAGER, $league_id);
			}
		}
		else
		{
			check_permissions(PERMISSION_CLUB_MANAGER, $club_id);
			if (!is_null($league_id))
			{
				check_permissions(PERMISSION_LEAGUE_MANAGER, $league_id);
			}
		}
		
		$versions = get_system_versions('scoring', $scoring_id);
		if (!in_array($version, $versions, true))
		{
			throw new Exc(get_label('Unknown [0]', get_label('version')));
		}
		
		// A system is its versions, so the last one left cannot go.
		if (count($versions) < 2)
		{
			throw new Exc(get_label('The only version of a system can not be deleted.'));
		}
		
		// Neither can one anything was scored on. The page does not offer it and the foreign keys
		// would refuse it, but the answer should say what the matter is.
		$used = get_used_system_versions('scoring', $scoring_id, array('tournaments', 'events'));
		if (isset($used[$version]))
		{
			throw new Exc(get_label('This version is used in competitions and can not be deleted.'));
		}
		
		// The system points at its current version, so that has to move off it first.
		if ($version == $current_version)
		{
			$current_version = max(array_diff($versions, array($version)));
			Db::exec(get_label('scoring system'), 'UPDATE scorings SET version = ? WHERE id = ?', $current_version, $scoring_id);
		}
		
		Db::exec(get_label('scoring system'), 'DELETE FROM scoring_versions WHERE scoring_id = ? AND version = ?', $scoring_id, $version);
		
		// Nothing is on this version, so nothing is cached for it either - except that its
		// number comes free again, and a row left behind would be read as the next one's.
		Db::exec(get_label('score'), 'DELETE FROM event_scores_cache WHERE scoring_id = ? AND scoring_version = ?', $scoring_id, $version);
		Db::exec(get_label('score'), 'DELETE FROM tournament_scores_cache WHERE scoring_id = ? AND scoring_version = ?', $scoring_id, $version);
		
		$log_details = new stdClass();
		$log_details->deleted_version = $version;
		db_log(LOG_OBJECT_SCORING_SYSTEM, 'changed', $log_details, $scoring_id, $club_id, $league_id);
		
		Db::commit();
		
		$this->response['current_version'] = (int)$current_version;
	}
	
	function delete_version_op_help()
	{
		$help = new ApiHelp(PERMISSION_CLUB_MANAGER, 'Delete one version of a scoring system. Only a version nothing was scored on, and never the only version there is. When the version deleted is the current one, the highest of the rest takes its place.');
		$help->request_param('scoring_id', 'Scoring system id. If the scoring system is global (shared between clubs) deleting requires <em>admin</em> permissions.');
		$help->request_param('scoring_version', 'The version to delete.');
		$help->response_param('current_version', 'Current scoring system version after the deletion.');
		return $help;
	}
	
	//-------------------------------------------------------------------------------------------------------
	// delete
	//-------------------------------------------------------------------------------------------------------
	function delete_op()
	{
		global $_lang;

		$scoring_id = (int)get_required_param('scoring_id');
		
		list ($club_id, $league_id) = Db::record(get_label('scoring system'), 'SELECT club_id, league_id FROM scorings WHERE id = ?', $scoring_id);
		check_permissions(PERMISSION_CLUB_MANAGER | PERMISSION_LEAGUE_MANAGER, $club_id, $league_id);

		Db::begin();
		// The default system of a club, a league or the site can be edited but not deleted.
		if (is_default_system('scorings', $scoring_id))
		{
			throw new Exc(get_label('The default scoring system can not be deleted.'));
		}
		// A system of both a club and a league is given up by the one who deletes it and stays
		// with the other; otherwise it is deleted.
		if ($club_id != NULL && $league_id != NULL && !is_permitted(PERMISSION_CLUB_MANAGER, $club_id))
		{
			Db::exec(get_label('scoring system'), 'UPDATE scorings SET league_id = NULL WHERE id = ?', $scoring_id);
			$log_details = new stdClass();
			$log_details->league_id = NULL;
			db_log(LOG_OBJECT_SCORING_SYSTEM, 'changed', $log_details, $scoring_id, $club_id, $league_id);
		}
		else if ($club_id != NULL && $league_id != NULL && !is_permitted(PERMISSION_LEAGUE_MANAGER, $league_id))
		{
			Db::exec(get_label('scoring system'), 'UPDATE scorings SET club_id = NULL WHERE id = ?', $scoring_id);
			$log_details = new stdClass();
			$log_details->club_id = NULL;
			db_log(LOG_OBJECT_SCORING_SYSTEM, 'changed', $log_details, $scoring_id, $club_id, $league_id);
		}
		else
		{
			list($scoring_name) = Db::record(get_label('scoring system'), 'SELECT n.name FROM scorings s JOIN names n ON n.id = s.name_id AND (n.langs & '.$_lang.') <> 0 WHERE s.id = ?', $scoring_id);
			check_not_in_tournament_schemas('scoring_id', $scoring_id, $scoring_name);
			check_system_not_used('scorings', $scoring_id, $scoring_name);
			Db::exec(get_label('scoring system'), 'UPDATE scorings SET version = NULL WHERE id = ?', $scoring_id);
			Db::exec(get_label('scoring system'), 'DELETE FROM scoring_versions WHERE scoring_id = ?', $scoring_id);
			Db::exec(get_label('scoring system'), 'DELETE FROM scorings WHERE id = ?', $scoring_id);
			db_log(LOG_OBJECT_SCORING_SYSTEM, 'deleted', NULL, $scoring_id, $club_id, $league_id);
		}
		Db::commit();
	}
	
	function delete_op_help()
	{
		$help = new ApiHelp(PERMISSION_CLUB_MANAGER, 'Delete scoring system.');
		$help->request_param('scoring_id', 'Scoring system id. If the scoring system is global (shared between clubs) deleting requires <em>admin</em> permissions.');
		return $help;
	}

	//-------------------------------------------------------------------------------------------------------
	// deprecate
	//-------------------------------------------------------------------------------------------------------
	function deprecate_op()
	{
		$scoring_id = (int)get_required_param('scoring_id');
		$deprecated = (int)get_optional_param('deprecated', 1) != 0;

		Db::begin();
		set_system_deprecated('scorings', $scoring_id, $deprecated, LOG_OBJECT_SCORING_SYSTEM);
		Db::commit();
	}

	function deprecate_op_help()
	{
		$help = new ApiHelp(PERMISSION_CLUB_MANAGER | PERMISSION_LEAGUE_MANAGER, 'Deprecate a scoring system, or bring it back. A deprecated scoring system goes on being used wherever it is used already, but it is not offered for anything new. A default scoring system can not be deprecated.');
		$help->request_param('scoring_id', 'Scoring system id. Deprecating a scoring system that is not owned by a club or a league requires <em>admin</em> permissions.');
		$help->request_param('deprecated', '1 to deprecate, 0 to bring it back.', '1.');
		return $help;
	}

	//-------------------------------------------------------------------------------------------------------
	// set_default
	//-------------------------------------------------------------------------------------------------------
	function set_default_op()
	{
		$scoring_id = (int)get_required_param('scoring_id');

		Db::begin();
		set_site_default_system('scorings', $scoring_id, LOG_OBJECT_SCORING_SYSTEM);
		Db::commit();
	}

	function set_default_op_help()
	{
		$help = new ApiHelp(PERMISSION_ADMIN, 'Make a scoring system of the site the default scoring system of the site. New clubs and leagues get a copy of it; the ones that have a copy of the old default keep it.');
		$help->request_param('scoring_id', 'Scoring system id. It must belong to the site, not to a club or a league, and must not be deprecated.');
		return $help;
	}
}

$page = new ApiPage();
$page->run('Scoring Operations', CURRENT_VERSION);

?>