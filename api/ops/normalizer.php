<?php

require_once '../../include/api.php';
require_once '../../include/scoring.php';
require_once '../../include/systems.php';
require_once '../../include/names.php';
require_once '../../include/tournament_schema.php';

define('CURRENT_VERSION', 0);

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
		$normalizer = get_optional_param('normalizer', '{}');
		if (!is_string($normalizer))
		{
			$normalizer = json_encode($normalizer);
		}
		else
		{
			$normalizer = check_json($normalizer);
		}
		
		Db::begin();
		$names = get_system_names('normalizers', get_label('Scoring normalizer name'), $club_id, $league_id);
		
		Db::exec(get_label('scoring normalizer'), 'INSERT INTO normalizers (club_id, league_id, name_id, version) VALUES (?, ?, ?, NULL)', $club_id, $league_id, $names->get_id());
		list ($normalizer_id) = Db::record(get_label('note'), 'SELECT LAST_INSERT_ID()');
		
		if ($copy_id > 0)
		{
			$query = new DbQuery('SELECT normalizer FROM normalizer_versions WHERE normalizer_id = ? ORDER BY version DESC LIMIT 1', $copy_id);
			if ($row = $query->next())
			{
				list ($normalizer) = $row;
			}
		}
		
		Db::exec(get_label('scoring normalizer'), 'INSERT INTO normalizer_versions (normalizer_id, version, normalizer) VALUES (?, 1, ?)', $normalizer_id, $normalizer);
		Db::exec(get_label('scoring normalizer'), 'UPDATE normalizers SET version = 1 WHERE id = ?', $normalizer_id);

		$log_details = new stdClass();
		$log_details->name = $names->to_string();
		$log_details->name_id = $names->get_id();
		$log_details->version = 1;
		$log_details->normalizer = $normalizer;
		db_log(LOG_OBJECT_SCORING_NORMALIZER, 'created', $log_details, $normalizer_id, $club_id, $league_id);
		Db::commit();
		$this->response['normalizer_id'] = (int)$normalizer_id;
	}
	
	function create_op_help()
	{
		$help = new ApiHelp(PERMISSION_CLUB_MANAGER, 'Create scoring normalizer in the club. Or create a global scoring normalizer. "Global" means that it can be used in any club. Creating global scoring normalizer requires <em>admin</em> permissions.');
		$help->request_param('club_id', 'Club id.', 'global scoring normalizer is created.');
		$help->request_param('league_id', 'League id.', 'global scoring normalizer is created.');
		Names::help($help, 'Scoring normalizer', false);
		$help->request_param('copy_id', 'Id of the existing scoring normalizer to be used as an initial template.', 'parameter <q>normalizer</q> is used to create the new system.');
		api_normalizer_help($help->request_param('normalizer', 'The rules of the normalizer.', 'empty scoring normalizer is created.'));
		$help->response_param('normalizer_id', 'Id of the newly created scoring normalizer.');
		return $help;
	}
	
	//-------------------------------------------------------------------------------------------------------
	// change
	//-------------------------------------------------------------------------------------------------------
	function change_op()
	{
		$normalizer_id = (int)get_required_param('normalizer_id');
		
		Db::begin();
		
		list ($club_id, $league_id, $old_name_id) = Db::record(get_label('scoring normalizer'), 'SELECT club_id, league_id, name_id FROM normalizers WHERE id = ?', $normalizer_id);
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
		if (!is_default_system('normalizers', $normalizer_id) && isset($_REQUEST['name']))
		{
			$names = get_system_names('normalizers', get_label('Scoring normalizer name'), $club_id, $league_id, $normalizer_id);
			$name_id = $names->get_id();
		}
		
		list ($current_version) = Db::record(get_label('scoring normalizer'), 'SELECT version FROM normalizers WHERE id = ?', $normalizer_id);
		
		// The version to write. An existing one is rewritten in place - that is what Save does,
		// and the editor warns first when something already runs on it. One above the highest
		// there is gets created and becomes the current version - that is the New version
		// button, which only picks the number and leaves the writing to the save.
		$versions = get_system_versions('normalizer', $normalizer_id);
		$version = (int)get_optional_param('normalizer_version', $current_version);
		$exists = in_array($version, $versions, true);
		if (!$exists && $version != max($versions) + 1)
		{
			throw new Exc(get_label('Unknown [0]', get_label('version')));
		}
		
		// What is in it now - or in the current version when the one asked for is about to be
		// created, so that a request naming only a new version gets a copy of the current one.
		list ($old_normalizer) = Db::record(get_label('scoring normalizer'),
			'SELECT normalizer FROM normalizer_versions WHERE normalizer_id = ? AND version = ?',
			$normalizer_id, $exists ? $version : $current_version);
		
		$normalizer = get_optional_param('normalizer', $old_normalizer);
		if (!is_string($normalizer))
		{
			$normalizer = json_encode($normalizer);
		}
		else
		{
			$normalizer = check_json($normalizer);
		}
		
		// Rewriting a version with what it already holds leaves it alone. Creating one is a
		// change even when its contents are a copy.
		$changed = (!$exists || $old_normalizer != $normalizer);
		
		Db::exec(get_label('scoring normalizer'), 'UPDATE normalizers SET name_id = ? WHERE id = ?', $name_id, $normalizer_id);
		if (Db::affected_rows() > 0)
		{
			$log_details = new stdClass();
			$log_details->name = (new Names($name_id, get_label('Scoring normalizer name')))->to_string();
			$log_details->name_id = $name_id;
			db_log(LOG_OBJECT_SCORING_NORMALIZER, 'changed', $log_details, $normalizer_id, $club_id, $league_id);
		}
		
		if ($changed)
		{
			if ($exists)
			{
				Db::exec(get_label('scoring normalizer'), 'UPDATE normalizer_versions SET normalizer = ? WHERE normalizer_id = ? AND version = ?', $normalizer, $normalizer_id, $version);
				if (Db::affected_rows() > 0)
				{
					$log_details = new stdClass();
					$log_details->normalizer = $normalizer;
					db_log(LOG_OBJECT_SCORING_NORMALIZER, 'changed', $log_details, $normalizer_id, $club_id, $league_id);
					
					// A tournament normalized by what was just rewritten has to be counted again.
					Db::exec(get_label('tournament'), 'UPDATE tournaments SET flags = flags & ~' . TOURNAMENT_FLAG_FINISHED . ' WHERE normalizer_id = ? AND normalizer_version = ?', $normalizer_id, $version);
					Db::exec(get_label('score'), 'DELETE FROM tournament_scores_cache WHERE normalizer_id = ? AND normalizer_version = ?', $normalizer_id, $version);
				}
			}
			else
			{
				$current_version = $version;
				Db::exec(get_label('scoring normalizer'), 'INSERT INTO normalizer_versions (normalizer_id, version, normalizer) VALUES (?, ?, ?)', $normalizer_id, $version, $normalizer);
				Db::exec(get_label('scoring normalizer'), 'UPDATE normalizers SET version = ? WHERE id = ?', $version, $normalizer_id);
				if (Db::affected_rows() > 0)
				{
					$log_details = new stdClass();
					$log_details->normalizer = $normalizer;
					$log_details->version = $version;
					db_log(LOG_OBJECT_SCORING_NORMALIZER, 'changed', $log_details, $normalizer_id, $club_id, $league_id);
				}
			}
		}
		Db::commit();
		
		// Which version the change landed on, and which one is current now - the same thing
		// unless an older version was rewritten in place.
		$this->response['normalizer_version'] = (int)$version;
		$this->response['current_version'] = (int)$current_version;
	}
	
	function change_op_help()
	{
		$help = new ApiHelp(PERMISSION_CLUB_MANAGER, 'Change a scoring normalizer. Which version is written is up to the <em>normalizer_version</em> parameter: an existing one is rewritten where it is, and every tournament normalized by it is marked to be counted again; one number above the highest version there is creates that version and makes it the current one, leaving the tournaments on the older versions as they were.');
		$help->request_param('normalizer_id', 'Scoring normalizer id. If the scoring normalizer is global (shared between clubs) updating requires <em>admin</em> permissions.');
		Names::help($help, 'Scoring normalizer', true);
		api_normalizer_help($help->request_param('normalizer', 'The rules of the normalizer.', 'remain the same.'));
		$help->request_param('normalizer_version', 'The version to write. An existing version is rewritten where it is, and every tournament normalized by it is counted again. One number above the highest version there is creates that version and makes it current. Any other number is refused.', 'is the current version.');
		$help->response_param('normalizer_version', 'The version the change landed on.');
		$help->response_param('current_version', 'Current scoring normalizer version. The same as <em>normalizer_version</em> unless an older version was rewritten where it is.');
		return $help;
	}

	//-------------------------------------------------------------------------------------------------------
	// delete_version
	//-------------------------------------------------------------------------------------------------------
	function delete_version_op()
	{
		$normalizer_id = (int)get_required_param('normalizer_id');
		$version = (int)get_required_param('normalizer_version');
		
		Db::begin();
		
		list ($club_id, $league_id, $current_version) = Db::record(get_label('scoring normalizer'), 'SELECT club_id, league_id, version FROM normalizers WHERE id = ?', $normalizer_id);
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
		
		$versions = get_system_versions('normalizer', $normalizer_id);
		if (!in_array($version, $versions, true))
		{
			throw new Exc(get_label('Unknown [0]', get_label('version')));
		}
		
		// A system is its versions, so the last one left cannot go.
		if (count($versions) < 2)
		{
			throw new Exc(get_label('The only version of a system can not be deleted.'));
		}
		
		// Neither can one a tournament is normalized by. The page does not offer it and the foreign keys
		// would refuse it, but the answer should say what the matter is.
		$used = get_used_system_versions('normalizer', $normalizer_id, array('tournaments'));
		if (isset($used[$version]))
		{
			throw new Exc(get_label('This version is used in competitions and can not be deleted.'));
		}
		
		// The system points at its current version, so that has to move off it first.
		if ($version == $current_version)
		{
			$current_version = max(array_diff($versions, array($version)));
			Db::exec(get_label('scoring normalizer'), 'UPDATE normalizers SET version = ? WHERE id = ?', $current_version, $normalizer_id);
		}
		
		Db::exec(get_label('scoring normalizer'), 'DELETE FROM normalizer_versions WHERE normalizer_id = ? AND version = ?', $normalizer_id, $version);
		
		// Nothing is on this version, so nothing is cached for it either - except that its
		// number comes free again, and a row left behind would be read as the next one's.
		Db::exec(get_label('score'), 'DELETE FROM tournament_scores_cache WHERE normalizer_id = ? AND normalizer_version = ?', $normalizer_id, $version);
		
		$log_details = new stdClass();
		$log_details->deleted_version = $version;
		db_log(LOG_OBJECT_SCORING_NORMALIZER, 'changed', $log_details, $normalizer_id, $club_id, $league_id);
		
		Db::commit();
		
		$this->response['current_version'] = (int)$current_version;
	}
	
	function delete_version_op_help()
	{
		$help = new ApiHelp(PERMISSION_CLUB_MANAGER, 'Delete one version of a scoring normalizer. Only a version no tournament is normalized by, and never the only version there is. When the version deleted is the current one, the highest of the rest takes its place.');
		$help->request_param('normalizer_id', 'Scoring normalizer id. If the scoring normalizer is global (shared between clubs) deleting requires <em>admin</em> permissions.');
		$help->request_param('normalizer_version', 'The version to delete.');
		$help->response_param('current_version', 'Current scoring normalizer version after the deletion.');
		return $help;
	}
	
	//-------------------------------------------------------------------------------------------------------
	// delete
	//-------------------------------------------------------------------------------------------------------
	function delete_op()
	{
		global $_lang;

		$normalizer_id = (int)get_required_param('normalizer_id');
		
		list ($club_id, $league_id) = Db::record(get_label('Scoring normalizer'), 'SELECT club_id, league_id FROM normalizers WHERE id = ?', $normalizer_id);
		check_permissions(PERMISSION_CLUB_MANAGER | PERMISSION_LEAGUE_MANAGER, $club_id, $league_id);

		Db::begin();
		// The default normalizer of a club, a league or the site can be edited but not deleted.
		if (is_default_system('normalizers', $normalizer_id))
		{
			throw new Exc(get_label('The default scoring normalizer can not be deleted.'));
		}
		// A normalizer of both a club and a league is given up by the one who deletes it and stays
		// with the other; otherwise it is deleted.
		if ($club_id != NULL && $league_id != NULL && !is_permitted(PERMISSION_CLUB_MANAGER, $club_id))
		{
			Db::exec(get_label('scoring normalizer'), 'UPDATE normalizers SET league_id = NULL WHERE id = ?', $normalizer_id);
			$log_details = new stdClass();
			$log_details->league_id = NULL;
			db_log(LOG_OBJECT_SCORING_NORMALIZER, 'changed', $log_details, $normalizer_id, $club_id, $league_id);
		}
		else if ($club_id != NULL && $league_id != NULL && !is_permitted(PERMISSION_LEAGUE_MANAGER, $league_id))
		{
			Db::exec(get_label('scoring normalizer'), 'UPDATE normalizers SET club_id = NULL WHERE id = ?', $normalizer_id);
			$log_details = new stdClass();
			$log_details->club_id = NULL;
			db_log(LOG_OBJECT_SCORING_NORMALIZER, 'changed', $log_details, $normalizer_id, $club_id, $league_id);
		}
		else
		{
			list($normalizer_name) = Db::record(get_label('scoring normalizer'), 'SELECT n.name FROM normalizers s JOIN names n ON n.id = s.name_id AND (n.langs & '.$_lang.') <> 0 WHERE s.id = ?', $normalizer_id);
			check_not_in_tournament_schemas('normalizer_id', $normalizer_id, $normalizer_name);
			check_system_not_used('normalizers', $normalizer_id, $normalizer_name);
			Db::exec(get_label('scoring normalizer'), 'UPDATE normalizers SET version = NULL WHERE id = ?', $normalizer_id);
			Db::exec(get_label('scoring normalizer'), 'DELETE FROM normalizer_versions WHERE normalizer_id = ?', $normalizer_id);
			Db::exec(get_label('scoring normalizer'), 'DELETE FROM normalizers WHERE id = ?', $normalizer_id);
			db_log(LOG_OBJECT_SCORING_NORMALIZER, 'deleted', NULL, $normalizer_id, $club_id, $league_id);
		}
		Db::commit();
	}
	
	function delete_op_help()
	{
		$help = new ApiHelp(PERMISSION_CLUB_MANAGER, 'Delete scoring normalizer.');
		$help->request_param('normalizer_id', 'Scoring normalizer id. If the scoring normalizer is global (shared between clubs) deleting requires <em>admin</em> permissions.');
		return $help;
	}

	//-------------------------------------------------------------------------------------------------------
	// deprecate
	//-------------------------------------------------------------------------------------------------------
	function deprecate_op()
	{
		$normalizer_id = (int)get_required_param('normalizer_id');
		$deprecated = (int)get_optional_param('deprecated', 1) != 0;

		Db::begin();
		set_system_deprecated('normalizers', $normalizer_id, $deprecated, LOG_OBJECT_SCORING_NORMALIZER);
		Db::commit();
	}

	function deprecate_op_help()
	{
		$help = new ApiHelp(PERMISSION_CLUB_MANAGER | PERMISSION_LEAGUE_MANAGER, 'Deprecate a scoring normalizer, or bring it back. A deprecated scoring normalizer goes on being used wherever it is used already, but it is not offered for anything new. A default scoring normalizer can not be deprecated.');
		$help->request_param('normalizer_id', 'Scoring normalizer id. Deprecating a scoring normalizer that is not owned by a club or a league requires <em>admin</em> permissions.');
		$help->request_param('deprecated', '1 to deprecate, 0 to bring it back.', '1.');
		return $help;
	}

	//-------------------------------------------------------------------------------------------------------
	// set_default
	//-------------------------------------------------------------------------------------------------------
	function set_default_op()
	{
		$normalizer_id = (int)get_required_param('normalizer_id');

		Db::begin();
		set_site_default_system('normalizers', $normalizer_id, LOG_OBJECT_SCORING_NORMALIZER);
		Db::commit();
	}

	function set_default_op_help()
	{
		$help = new ApiHelp(PERMISSION_ADMIN, 'Make a scoring normalizer of the site the default scoring normalizer of the site. New clubs and leagues get a copy of it; the ones that have a copy of the old default keep it.');
		$help->request_param('normalizer_id', 'Scoring normalizer id. It must belong to the site, not to a club or a league, and must not be deprecated.');
		return $help;
	}
}

$page = new ApiPage();
$page->run('Scoring Normalizer Operations', CURRENT_VERSION);

?>