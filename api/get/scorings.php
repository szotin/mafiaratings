<?php

require_once '../../include/api.php';
require_once '../../include/scoring.php';

define('CURRENT_VERSION', 0);

class ApiPage extends GetApiPageBase
{
	protected function prepare_response()
	{
		global $_lang;
		$name_contains = get_optional_param('name_contains');
		$name_starts = get_optional_param('name_starts');
		$scoring_id = (int)get_optional_param('scoring_id', -1);
		$scoring_version = (int)get_optional_param('scoring_version', -1);
		$tournament_id = (int)get_optional_param('tournament_id', -1);
		$club_id = (int)get_optional_param('club_id', -1);
		$league_id = (int)get_optional_param('league_id', -1);
		$count_only = isset($_REQUEST['count']);
		$page = (int)get_optional_param('page', 0);
		$page_size = (int)get_optional_param('page_size', API_DEFAULT_PAGE_SIZE);

		// A tournament names the system and the version of it it is scored by, and the options it
		// uses it with.
		if ($tournament_id > 0)
		{
			$row = Db::record(get_label('tournament'), 'SELECT scoring_id, scoring_version, scoring_options FROM tournaments WHERE id = ?', $tournament_id);
			list($scoring_id, $scoring_version, $scoring_options) = $row;
			$scoring_id = (int)$scoring_id;
			$scoring_version = (int)$scoring_version;
			$this->response['scoring_options'] = json_decode($scoring_options);
		}

		$condition = new SQL(' WHERE 1');
		if ($scoring_id > 0)
		{
			$condition->add(' AND s.id = ?', $scoring_id);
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

			if ($club_id > 0)
			{
				$condition->add(' AND (s.club_id = ? OR s.club_id IS NULL)', $club_id);
			}
			else
			{
				$condition->add(' AND s.club_id IS NULL');
			}

			if ($league_id > 0)
			{
				$condition->add(' AND (s.league_id = ? OR s.league_id IS NULL)', $league_id);
			}
			else
			{
				$condition->add(' AND s.league_id IS NULL');
			}
		}

		if ($scoring_version > 0)
		{
			$condition->add(' AND v.version = ?', $scoring_version);
		}
		else if ($scoring_version == 0)
		{
			$condition->add(' AND v.version = (SELECT MAX(v1.version) FROM scoring_versions v1 WHERE v1.scoring_id = s.id)');
		}

		list($count) = Db::record('scoring', 'SELECT count(DISTINCT s.id) FROM scoring_versions v JOIN scorings s ON s.id = v.scoring_id', $condition);
		$this->response['count'] = (int)$count;
		if ($count_only)
		{
			return;
		}

		$scorings = array();
		$query = new DbQuery(
			// Whether it is the default system of its owner: of the club or the league it belongs to,
			// or of the site when it belongs to neither.
			'SELECT s.id, ns.name, s.club_id, s.league_id, v.version, v.scoring,' .
			' (s.flags & ' . SYSTEM_FLAG_SITE_DEFAULT . ') <> 0 OR EXISTS (SELECT 1 FROM clubs c WHERE c.id = s.club_id AND c.scoring_id = s.id) OR EXISTS (SELECT 1 FROM leagues l WHERE l.id = s.league_id AND l.scoring_id = s.id), (s.flags & ' . SYSTEM_FLAG_DEPRECATED . ') <> 0' .
			' FROM scoring_versions v JOIN scorings s ON s.id = v.scoring_id' .
			' JOIN names ns ON ns.id = s.name_id AND (ns.langs & '.$_lang.') <> 0', $condition);
		if ($page_size > 0)
		{
			// A page is a page of systems, not of their versions: the systems of the page are found
			// first, and then all their versions, so that a system is never cut in two by the page.
			$ids = array();
			$ids_query = new DbQuery(
				'SELECT s.id, ns.name FROM scoring_versions v JOIN scorings s ON s.id = v.scoring_id' .
				' JOIN names ns ON ns.id = s.name_id AND (ns.langs & '.$_lang.') <> 0', $condition);
			$ids_query->add(' GROUP BY s.id, ns.name ORDER BY ns.name, s.id LIMIT ' . ($page * $page_size) . ',' . $page_size);
			while ($row = $ids_query->next())
			{
				$ids[] = (int)$row[0];
			}
			if (count($ids) == 0)
			{
				$this->response['scorings'] = $scorings;
				return;
			}
			$query->add(' AND s.id IN (' . implode(',', $ids) . ')');
		}
		// By the id after the name: two systems can have the same name, and the versions of each
		// have to come together.
		$query->add(' ORDER BY ns.name, s.id, v.version');

		$this->show_query($query);
		$current_scoring = NULL;
		while ($row = $query->next())
		{
			list ($scoring_id, $scoring_name, $scoring_club_id, $scoring_league_id, $scoring_version, $scoring, $is_default, $is_deprecated) = $row;
			if ($current_scoring == NULL || $current_scoring->id != $scoring_id)
			{
				$current_scoring = new stdClass();
				$current_scoring->id = (int)$scoring_id;
				$current_scoring->name = $scoring_name;
				if (!is_null($scoring_club_id))
				{
					$current_scoring->club_id = (int)$scoring_club_id;
				}
				if (!is_null($scoring_league_id))
				{
					$current_scoring->league_id = (int)$scoring_league_id;
				}
				if ($is_default)
				{
					$current_scoring->default = true;
				}
				if ($is_deprecated)
				{
					$current_scoring->deprecated = true;
				}
				$current_scoring->versions = array();
				$scorings[] = $current_scoring;
			}

			$v = new stdClass();
			$v->version = (int)$scoring_version;
			$v->rules = json_decode($scoring);
			$current_scoring->versions[] = $v;
		}
		$this->response['scorings'] = $scorings;
	}

	protected function get_help()
	{
		$help = new ApiHelp(PERMISSION_EVERYONE);
		$help->request_param('name_contains', 'Search pattern. For example: <a href="scorings.php?name_contains=wa">' . PRODUCT_URL . '/api/get/scorings.php?name_contains=wa</a> returns scoring systems containing "wa" in their names.', '-');
		$help->request_param('name_starts', 'Search pattern. For example: <a href="scorings.php?name_starts=фи">' . PRODUCT_URL . '/api/get/scorings.php?name_starts=фи</a> returns scoring systems with names starting with "фи".', '-');
		$help->request_param('scoring_id', 'Scoring system id. For example: <a href="scorings.php?scoring_id=19">/api/get/scorings.php?scoring_id=19</a> returns information about FIIM scoring system.', '-');
		$help->request_param('scoring_version', 'Scoring system version. For example: <a href="scorings.php?scoring_id=21&scoring_version=1">/api/get/scorings.php?scoring_id=21&scoring_version=1</a> returns information about VaWaCa scoring system version 1 (current version is 2). When 0, the latest version is returned.', 'all versions are returned');
		$help->request_param('tournament_id', 'Tournament id. Returns the scoring system the tournament is scored by, with only the version of it the tournament uses, and the options the tournament uses it with in <q>scoring_options</q>. For example: <a href="scorings.php?tournament_id=11">/api/get/scorings.php?tournament_id=11</a> returns the scoring of tournament 11. Other parameters are ignored, except paging.', '-');
		$help->request_param('club_id', 'Club id. Returns all scoring systems used in this club. For example: <a href="scorings.php?club_id=1">/api/get/scorings.php?club_id=1</a> returns all scoring systems used in Vancouver Mafia Club.', '-');
		$help->request_param('league_id', 'League id. Returns all scoring systems used in this league. For example: <a href="scorings.php?league_id=2">/api/get/scorings.php?league_id=2</a> returns all scoring systems used in American Mafia League.', '-');
		$help->request_param('page', 'Page number. Pages are counted in scoring systems: all the versions of a system are always on the same page.', '0');
		$help->request_param('page_size', 'The number of scoring systems on a page. All systems are returned when it is 0.', API_DEFAULT_PAGE_SIZE);

		$param = $help->response_param('scorings', 'The array of scoring systems.');
			$param->sub_param('id', 'Scoring system id.');
			$param->sub_param('name', 'Scoring system name.');
			$param->sub_param('club_id', 'Club id that this system belongs to. Missing for scoring systems that do not belong to a club.');
			$param->sub_param('league_id', 'League id that this system belongs to. Missing for scoring systems that do not belong to a league.');
			$param->sub_param('default', 'True when it is the default scoring system of its owner - of the club or the league it belongs to, or, when it belongs to neither, of the site. Every club and league has its own.', 'it is not a default');
			$param->sub_param('deprecated', 'True when the scoring system is deprecated: whatever uses it goes on using it, but it is not offered for anything new.', 'it is not deprecated');
			$versions_param = $param->sub_param('versions', 'List of versions of the scoring system.');
				$versions_param->sub_param('version', 'Version number.');
				api_scoring_help($versions_param->sub_param('rules', 'The rules of the scoring system in this version.'));
		api_scoring_options_help($help->response_param('scoring_options', 'The options the tournament uses the scoring system with: the weight of its points, its group and the flags. Only when <q>tournament_id</q> is set.'));
		$help->response_param('count', 'Total number of scoring systems satisfying the request parameters.');
		return $help;
	}
}

$page = new ApiPage();
$page->run('Get Scoring Systems', CURRENT_VERSION);

?>
