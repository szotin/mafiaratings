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
		$normalizer_id = (int)get_optional_param('normalizer_id', -1);
		$normalizer_version = (int)get_optional_param('normalizer_version', -1);
		$tournament_id = (int)get_optional_param('tournament_id', -1);
		$club_id = (int)get_optional_param('club_id', -1);
		$league_id = (int)get_optional_param('league_id', -1);
		$count_only = isset($_REQUEST['count']);
		$page = (int)get_optional_param('page', 0);
		$page_size = (int)get_optional_param('page_size', API_DEFAULT_PAGE_SIZE);

		$normalizers = array();

		// A tournament names the normalizer and the version of it its scores are normalized by. A
		// tournament with none has nothing to return.
		if ($tournament_id > 0)
		{
			list($normalizer_id, $normalizer_version) = Db::record(get_label('tournament'), 'SELECT normalizer_id, normalizer_version FROM tournaments WHERE id = ?', $tournament_id);
			if (is_null($normalizer_id))
			{
				$this->response['count'] = 0;
				if (!$count_only)
				{
					$this->response['normalizers'] = $normalizers;
				}
				return;
			}
			$normalizer_id = (int)$normalizer_id;
			$normalizer_version = (int)$normalizer_version;
		}

		$condition = new SQL(' WHERE 1');
		if ($normalizer_id > 0)
		{
			$condition->add(' AND s.id = ?', $normalizer_id);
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

		if ($normalizer_version > 0)
		{
			$condition->add(' AND v.version = ?', $normalizer_version);
		}
		else if ($normalizer_version == 0)
		{
			$condition->add(' AND v.version = (SELECT MAX(v1.version) FROM normalizer_versions v1 WHERE v1.normalizer_id = s.id)');
		}

		list($count) = Db::record('normalizer', 'SELECT count(DISTINCT s.id) FROM normalizer_versions v JOIN normalizers s ON s.id = v.normalizer_id', $condition);
		$this->response['count'] = (int)$count;
		if ($count_only)
		{
			return;
		}

		$query = new DbQuery(
			// Whether it is the default normalizer of its owner: of the club or the league it belongs
			// to, or of the site when it belongs to neither.
			'SELECT s.id, ns.name, s.club_id, s.league_id, v.version, v.normalizer,' .
			' (s.flags & ' . SYSTEM_FLAG_SITE_DEFAULT . ') <> 0 OR EXISTS (SELECT 1 FROM clubs c WHERE c.id = s.club_id AND c.normalizer_id = s.id) OR EXISTS (SELECT 1 FROM leagues l WHERE l.id = s.league_id AND l.normalizer_id = s.id), (s.flags & ' . SYSTEM_FLAG_DEPRECATED . ') <> 0' .
			' FROM normalizer_versions v JOIN normalizers s ON s.id = v.normalizer_id' .
			' JOIN names ns ON ns.id = s.name_id AND (ns.langs & '.$_lang.') <> 0', $condition);
		if ($page_size > 0)
		{
			// A page is a page of normalizers, not of their versions: the normalizers of the page are
			// found first, and then all their versions, so that one is never cut in two by the page.
			$ids = array();
			$ids_query = new DbQuery(
				'SELECT s.id, ns.name FROM normalizer_versions v JOIN normalizers s ON s.id = v.normalizer_id' .
				' JOIN names ns ON ns.id = s.name_id AND (ns.langs & '.$_lang.') <> 0', $condition);
			$ids_query->add(' GROUP BY s.id, ns.name ORDER BY ns.name, s.id LIMIT ' . ($page * $page_size) . ',' . $page_size);
			while ($row = $ids_query->next())
			{
				$ids[] = (int)$row[0];
			}
			if (count($ids) == 0)
			{
				$this->response['normalizers'] = $normalizers;
				return;
			}
			$query->add(' AND s.id IN (' . implode(',', $ids) . ')');
		}
		// By the id after the name: two normalizers can have the same name (every club and league has
		// its own "Mafia Ratings"), and the versions of each have to come together.
		$query->add(' ORDER BY ns.name, s.id, v.version');

		$this->show_query($query);
		$current_normalizer = NULL;
		while ($row = $query->next())
		{
			list ($normalizer_id, $normalizer_name, $normalizer_club_id, $normalizer_league_id, $normalizer_version, $normalizer, $is_default, $is_deprecated) = $row;
			if ($current_normalizer == NULL || $current_normalizer->id != $normalizer_id)
			{
				$current_normalizer = new stdClass();
				$current_normalizer->id = (int)$normalizer_id;
				$current_normalizer->name = $normalizer_name;
				if (!is_null($normalizer_club_id))
				{
					$current_normalizer->club_id = (int)$normalizer_club_id;
				}
				if (!is_null($normalizer_league_id))
				{
					$current_normalizer->league_id = (int)$normalizer_league_id;
				}
				if ($is_default)
				{
					$current_normalizer->default = true;
				}
				if ($is_deprecated)
				{
					$current_normalizer->deprecated = true;
				}
				$current_normalizer->versions = array();
				$normalizers[] = $current_normalizer;
			}

			$v = new stdClass();
			$v->version = (int)$normalizer_version;
			$v->rules = json_decode($normalizer);
			$current_normalizer->versions[] = $v;
		}
		$this->response['normalizers'] = $normalizers;
	}

	protected function get_help()
	{
		$help = new ApiHelp(PERMISSION_EVERYONE);
		$help->request_param('name_contains', 'Search pattern. For example: <a href="normalizers.php?name_contains=show">/api/get/normalizers.php?name_contains=show</a> returns scoring normalizers containing "show" in their names.', '-');
		$help->request_param('name_starts', 'Search pattern. For example: <a href="normalizers.php?name_starts=maf">/api/get/normalizers.php?name_starts=maf</a> returns scoring normalizers with names starting with "maf".', '-');
		$help->request_param('normalizer_id', 'Scoring normalizer id. For example: <a href="normalizers.php?normalizer_id=3">/api/get/normalizers.php?normalizer_id=3</a> returns information about the club normalizer of American Mafia League.', '-');
		$help->request_param('normalizer_version', 'Scoring normalizer version. For example: <a href="normalizers.php?normalizer_id=3&normalizer_version=1">/api/get/normalizers.php?normalizer_id=3&normalizer_version=1</a> returns version 1 of the club normalizer of American Mafia League (current version is 2). When 0, the latest version is returned.', 'all versions are returned');
		$help->request_param('tournament_id', 'Tournament id. Returns the scoring normalizer the scores of the tournament are normalized by, with only the version of it the tournament uses. For example: <a href="normalizers.php?tournament_id=414">/api/get/normalizers.php?tournament_id=414</a> returns the normalizer of tournament 414. Nothing is returned for a tournament that does not normalize its scores. Other parameters are ignored, except paging.', '-');
		$help->request_param('club_id', 'Club id. Returns all scoring normalizers used in this club. For example: <a href="normalizers.php?club_id=1">/api/get/normalizers.php?club_id=1</a> returns all scoring normalizers used in Vancouver Mafia Club.', '-');
		$help->request_param('league_id', 'League id. Returns all scoring normalizers used in this league. For example: <a href="normalizers.php?league_id=2">/api/get/normalizers.php?league_id=2</a> returns all scoring normalizers used in American Mafia League.', '-');
		$help->request_param('page', 'Page number. Pages are counted in normalizers: all the versions of a normalizer are always on the same page.', '0');
		$help->request_param('page_size', 'The number of normalizers on a page. All normalizers are returned when it is 0.', API_DEFAULT_PAGE_SIZE);

		$param = $help->response_param('normalizers', 'The array of scoring normalizers.');
			$param->sub_param('id', 'Scoring normalizer id.');
			$param->sub_param('name', 'Scoring normalizer name.');
			$param->sub_param('club_id', 'Club id that this normalizer belongs to. Missing for scoring normalizers that do not belong to a club.');
			$param->sub_param('league_id', 'League id that this normalizer belongs to. Missing for scoring normalizers that do not belong to a league.');
			$param->sub_param('default', 'True when it is the default scoring normalizer of its owner - of the club or the league it belongs to, or, when it belongs to neither, of the site. Every club and league has its own.', 'it is not a default');
			$param->sub_param('deprecated', 'True when the scoring normalizer is deprecated: whatever uses it goes on using it, but it is not offered for anything new.', 'it is not deprecated');
			$versions_param = $param->sub_param('versions', 'List of versions of the scoring normalizer.');
				$versions_param->sub_param('version', 'Version number.');
				$versions_param->sub_param('rules', 'Normalizer rules. Todo: make a detailed description of the format.');
		$help->response_param('count', 'Total number of scoring normalizers satisfying the request parameters.');
		return $help;
	}
}

$page = new ApiPage();
$page->run('Get Scoring Normalizers', CURRENT_VERSION);

?>
