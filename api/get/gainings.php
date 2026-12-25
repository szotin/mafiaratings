<?php

require_once '../../include/api.php';
require_once '../../include/scoring.php';
require_once '../../include/gaining.php';

define('CURRENT_VERSION', 0);

class ApiPage extends GetApiPageBase
{
	protected function prepare_response()
	{
		global $_lang;
		$name_contains = get_optional_param('name_contains');
		$name_starts = get_optional_param('name_starts');
		$gaining_id = (int)get_optional_param('gaining_id', -1);
		$gaining_version = (int)get_optional_param('gaining_version', -1);
		$series_id = (int)get_optional_param('series_id', -1);
		$league_id = (int)get_optional_param('league_id', -1);
		$club_id = (int)get_optional_param('club_id', -1);
		$count_only = isset($_REQUEST['count']);
		$page = (int)get_optional_param('page', 0);
		$page_size = (int)get_optional_param('page_size', API_DEFAULT_PAGE_SIZE);

		// A series names the gaining system and the version of it its points are gained by.
		if ($series_id > 0)
		{
			list($gaining_id, $gaining_version) = Db::record(get_label('series~singular'), 'SELECT gaining_id, gaining_version FROM series WHERE id = ?', $series_id);
			$gaining_id = (int)$gaining_id;
			$gaining_version = (int)$gaining_version;
		}

		$condition = new SQL(' WHERE 1');
		if ($gaining_id > 0)
		{
			$condition->add(' AND s.id = ?', $gaining_id);
		}
		else
		{
			if ($name_contains != '')
			{
				$name_contains = '%' . $name_contains . '%';
				$condition->add(' AND s.name_id IN (SELECT id FROM names WHERE name LIKE(?))', $name_contains);
			}

			if ($name_starts != '')
			{
				$name_starts1 = '% ' . $name_starts . '%';
				$name_starts2 = $name_starts . '%';
				$condition->add(' AND s.name_id IN (SELECT id FROM names WHERE name LIKE(?) OR name LIKE(?))', $name_starts1, $name_starts2);
			}

			// A gaining system with neither owner set is global - visible to every league and club.
			if ($league_id > 0)
			{
				$condition->add(' AND (s.league_id = ? OR (s.league_id IS NULL AND s.club_id IS NULL))', $league_id);
			}
			else if ($league_id == 0)
			{
				$condition->add(' AND s.league_id IS NULL');
			}

			if ($club_id > 0)
			{
				$condition->add(' AND (s.club_id = ? OR (s.league_id IS NULL AND s.club_id IS NULL))', $club_id);
			}
			else if ($club_id == 0)
			{
				$condition->add(' AND s.club_id IS NULL');
			}
		}

		if ($gaining_version > 0)
		{
			$condition->add(' AND v.version = ?', $gaining_version);
		}
		else if ($gaining_version == 0)
		{
			$condition->add(' AND v.version = (SELECT MAX(v1.version) FROM gaining_versions v1 WHERE v1.gaining_id = s.id)');
		}

		list($count) = Db::record('gaining', 'SELECT count(DISTINCT s.id) FROM gaining_versions v JOIN gainings s ON s.id = v.gaining_id', $condition);
		$this->response['count'] = (int)$count;
		if ($count_only)
		{
			return;
		}

		$gainings = array();
		$query = new DbQuery(
			// Whether it is the default system of its owner: of the club or the league it belongs to,
			// or of the site when it belongs to neither.
			'SELECT s.id, ns.name, s.league_id, s.club_id, v.version, v.gaining,' .
			' (s.flags & ' . SYSTEM_FLAG_SITE_DEFAULT . ') <> 0 OR EXISTS (SELECT 1 FROM clubs c WHERE c.id = s.club_id AND c.gaining_id = s.id) OR EXISTS (SELECT 1 FROM leagues l WHERE l.id = s.league_id AND l.gaining_id = s.id), (s.flags & ' . SYSTEM_FLAG_DEPRECATED . ') <> 0' .
			' FROM gaining_versions v JOIN gainings s ON s.id = v.gaining_id' .
			' JOIN names ns ON ns.id = s.name_id AND (ns.langs & '.$_lang.') <> 0', $condition);
		if ($page_size > 0)
		{
			// A page is a page of systems, not of their versions: the systems of the page are found
			// first, and then all their versions, so that a system is never cut in two by the page.
			$ids = array();
			$ids_query = new DbQuery(
				'SELECT s.id, ns.name FROM gaining_versions v JOIN gainings s ON s.id = v.gaining_id' .
				' JOIN names ns ON ns.id = s.name_id AND (ns.langs & '.$_lang.') <> 0', $condition);
			$ids_query->add(' GROUP BY s.id, ns.name ORDER BY ns.name, s.id LIMIT ' . ($page * $page_size) . ',' . $page_size);
			while ($row = $ids_query->next())
			{
				$ids[] = (int)$row[0];
			}
			if (count($ids) == 0)
			{
				$this->response['gainings'] = $gainings;
				return;
			}
			$query->add(' AND s.id IN (' . implode(',', $ids) . ')');
		}
		// By the id after the name: two systems can have the same name (every club and league has its
		// own "MWT"), and the versions of each have to come together.
		$query->add(' ORDER BY ns.name, s.id, v.version');

		$this->show_query($query);
		$current_gaining = NULL;
		while ($row = $query->next())
		{
			list ($gaining_id, $gaining_name, $gaining_league_id, $gaining_club_id, $gaining_version, $gaining, $is_default, $is_deprecated) = $row;
			if ($current_gaining == NULL || $current_gaining->id != $gaining_id)
			{
				$current_gaining = new stdClass();
				$current_gaining->id = (int)$gaining_id;
				$current_gaining->name = $gaining_name;
				if (!is_null($gaining_league_id))
				{
					$current_gaining->league_id = (int)$gaining_league_id;
				}
				if (!is_null($gaining_club_id))
				{
					$current_gaining->club_id = (int)$gaining_club_id;
				}
				if ($is_default)
				{
					$current_gaining->default = true;
				}
				if ($is_deprecated)
				{
					$current_gaining->deprecated = true;
				}
				$current_gaining->versions = array();
				$gainings[] = $current_gaining;
			}

			$v = new stdClass();
			$v->version = (int)$gaining_version;
			$v->rules = json_decode($gaining);
			$current_gaining->versions[] = $v;
		}
		$this->response['gainings'] = $gainings;
	}

	protected function get_help()
	{
		$help = new ApiHelp(PERMISSION_EVERYONE);
		$help->request_param('name_contains', 'Search pattern. For example: <a href="gainings.php?name_contains=series">/api/get/gainings.php?name_contains=series</a> returns gaining systems containing "series" in their names.', '-');
		$help->request_param('name_starts', 'Search pattern. For example: <a href="gainings.php?name_starts=mw">/api/get/gainings.php?name_starts=mw</a> returns gaining systems with names starting with "mw".', '-');
		$help->request_param('gaining_id', 'Gaining system id. For example: <a href="gainings.php?gaining_id=1">/api/get/gainings.php?gaining_id=1</a> returns information about MWT gaining system - the default one of the site.', '-');
		$help->request_param('gaining_version', 'Gaining system version. For example: <a href="gainings.php?gaining_id=3&gaining_version=1">/api/get/gainings.php?gaining_id=3&gaining_version=1</a> returns the first version of AML gaining system. When 0, the latest version is returned.', 'all versions are returned');
		$help->request_param('series_id', 'Series id. Returns the gaining system the points of the series are gained by, with only the version of it the series uses. For example: <a href="gainings.php?series_id=10">/api/get/gainings.php?series_id=10</a> returns the gaining system of Mafia World Tour 2024 (America). Other parameters are ignored, except paging.', '-');
		$help->request_param('league_id', 'League id. Returns all gaining systems used in this league. For example: <a href="gainings.php?league_id=2">/api/get/gainings.php?league_id=2</a> returns all gaining systems used in American Mafia League. It can be 0 - then all gaining systems not belonging to any league are reurned.', 'all gaining systems are returned');
		$help->request_param('club_id', 'Club id. Returns the gaining systems of this club plus the global ones. It can be 0 - then all gaining systems not belonging to any club are returned.', 'all gaining systems are returned');
		$help->request_param('page', 'Page number. Pages are counted in gaining systems: all the versions of a system are always on the same page.', '0');
		$help->request_param('page_size', 'The number of gaining systems on a page. All systems are returned when it is 0.', API_DEFAULT_PAGE_SIZE);

		$param = $help->response_param('gainings', 'The array of gaining systems.');
			$param->sub_param('id', 'Gaining system id.');
			$param->sub_param('name', 'Gaining system name.');
			$param->sub_param('league_id', 'League id that this system belongs to. Missing for gaining systems that do not belong to a league.');
			$param->sub_param('club_id', 'Club id that this system belongs to. Missing for gaining systems that do not belong to a club.');
			$param->sub_param('default', 'True when it is the default gaining system of its owner - of the club or the league it belongs to, or, when it belongs to neither, of the site. Every club and league has its own.', 'it is not a default');
			$param->sub_param('deprecated', 'True when the gaining system is deprecated: whatever uses it goes on using it, but it is not offered for anything new.', 'it is not deprecated');
			$versions_param = $param->sub_param('versions', 'List of versions of the gaining system.');
				$versions_param->sub_param('version', 'Version number.');
				api_gaining_help($versions_param->sub_param('rules', 'The rules of the gaining system in this version.'));
		$help->response_param('count', 'Total number of gaining systems satisfying the request parameters.');
		return $help;
	}
}

$page = new ApiPage();
$page->run('Get Gaining Systems', CURRENT_VERSION);

?>
