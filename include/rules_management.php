<?php

require_once __DIR__ . '/rules.php';
require_once __DIR__ . '/scoring.php';
require_once __DIR__ . '/series.php'; // get_series_types()
require_once __DIR__ . '/cards.php'; // card_row_menu()

// The Rules page of the management menu: the rules and the scoring systems of one owner, a tab
// for each kind. The owner is a club (club_scorings.php), a league (league_scorings.php) or the
// site (scorings.php, both ids null). An owner that does not have a kind gets no tab for it.

define('RULES_TAB_RULES', 0);
define('RULES_TAB_SCORINGS', 1);
define('RULES_TAB_NORMALIZERS', 2);
define('RULES_TAB_GAININGS', 3);
define('RULES_TAB_COUNT', 4);

class RulesManagement
{
	private $club_id;
	private $league_id;
	private $tab;

	function __construct($club_id, $league_id)
	{
		$this->club_id = $club_id;
		$this->league_id = $league_id;

		$this->tab = RULES_TAB_RULES;
		if (isset($_REQUEST['view']))
		{
			$this->tab = (int)$_REQUEST['view'];
		}
		if ($this->tab < 0 || $this->tab >= RULES_TAB_COUNT)
		{
			$this->tab = RULES_TAB_RULES;
		}
	}

	// The condition picking the rows of this owner out of a table with club_id and league_id - the
	// table aliased $alias, if it is.
	private function owner_condition($alias = NULL)
	{
		$a = is_null($alias) ? '' : $alias . '.';
		if ($this->club_id != NULL)
		{
			return new SQL($a . 'club_id = ?', $this->club_id);
		}
		if ($this->league_id != NULL)
		{
			return new SQL($a . 'league_id = ?', $this->league_id);
		}
		return new SQL($a . 'club_id IS NULL AND ' . $a . 'league_id IS NULL');
	}

	// The arguments mr.createScoringSystem() and mr.createNormalizer() take for this owner:
	// (clubId, leagueId), with -1 for the site.
	private function scoring_owner_args()
	{
		if ($this->club_id != NULL)
		{
			return $this->club_id;
		}
		if ($this->league_id != NULL)
		{
			return 'null, ' . $this->league_id;
		}
		return '-1';
	}

	// And the ones mr.createGainingSystem() takes: (leagueId, clubId).
	private function gaining_owner_args()
	{
		if ($this->club_id != NULL)
		{
			return 'null, ' . $this->club_id;
		}
		if ($this->league_id != NULL)
		{
			return $this->league_id;
		}
		return '-1';
	}

	// The default scoring system, normalizer and gaining system of this owner - see own_system()
	// in scoring.php. The normalizer is NULL only when the owner has none yet - the site before it
	// has a default.
	private function default_systems()
	{
		if ($this->club_id != NULL)
		{
			list($scoring_id, $normalizer_id, $gaining_id) = Db::record(get_label('club'), 'SELECT scoring_id, normalizer_id, gaining_id FROM clubs WHERE id = ?', $this->club_id);
		}
		else if ($this->league_id != NULL)
		{
			list($scoring_id, $normalizer_id, $gaining_id) = Db::record(get_label('league'), 'SELECT scoring_id, normalizer_id, gaining_id FROM leagues WHERE id = ?', $this->league_id);
		}
		else
		{
			$scoring_id = get_site_scoring_id();
			$normalizer_id = get_site_normalizer_id();
			$gaining_id = get_site_gaining_id();
		}
		return array((int)$scoring_id, $normalizer_id == NULL ? NULL : (int)$normalizer_id, (int)$gaining_id);
	}

	// The header of the column saying which systems are deprecated - see SYSTEM_FLAG_DEPRECATED.
	// The rules are many where a system is one, so they are told about in words of their own.
	private function deprecated_header($is_rules = false)
	{
		if ($is_rules)
		{
			$title = get_label('Deprecated rules go on being played wherever they are played already, but they are not offered for anything new.');
			$label = get_label('Deprecated rules');
		}
		else
		{
			$title = get_label('A deprecated system goes on being used wherever it is used already, but it is not offered for anything new.');
			$label = get_label('Deprecated');
		}
		echo '<td width="80" align="center" title="' . $title . '">' . $label . '</td>';
	}

	// The cell of that column for one system; the default one gets none - it can not be deprecated.
	private function deprecated_cell($kind, $id, $flags)
	{
		echo '<td align="center">';
		if (!is_null($id))
		{
			echo '<input type="checkbox" class="toggle" onclick="deprecateSystem(\'' . $kind . '\', ' . (int)$id . ', this)"' . (((int)$flags & SYSTEM_FLAG_DEPRECATED) ? ' checked' : '') . '>';
		}
		echo '</td>';
	}

	// The headers of the columns saying which types of series a gaining system is meant for - see
	// GAINING_FLAG_NOT_FOR_SERIES.
	private function series_types_header()
	{
		foreach (get_series_types() as $type => $type_name)
		{
			echo '<td width="80" align="center">' . $type_name . '</td>';
		}
	}

	// The cells of those columns for one gaining system. A box takes effect when it is clicked, the
	// way it does in the editor of the system.
	private function series_types_cells($id, $flags)
	{
		foreach (get_series_types() as $type => $type_name)
		{
			echo '<td align="center"><input type="checkbox" class="toggle" id="gt-' . (int)$id . '-' . $type . '"' . (((int)$flags & gaining_not_for_flag($type)) ? '' : ' checked') . ' onclick="setGainingSeriesTypes(' . (int)$id . ', this)"></td>';
		}
	}

	// The name of a system in its list: greyed out when it is deprecated.
	private static function system_name($name, $flags)
	{
		if ((int)$flags & SYSTEM_FLAG_DEPRECATED)
		{
			return '<span style="color:#888;">' . $name . '</span>';
		}
		return $name;
	}

	private function tab_button($tab, $label)
	{
		echo '<button ' . ($this->tab == $tab ? 'class="active" ' : '') . 'onclick="goTo({view:' . $tab . '})">' . $label . '</button>';
	}

	// The button that makes a new one of what the current tab lists, on the band of the page beside
	// its menu "≡", as every list has it - see PageBase::create_button(). The page puts it there
	// (create_action() or title_actions()), so the management is made in its prepare().
	function create_button()
	{
		switch ($this->tab)
		{
			case RULES_TAB_SCORINGS:
				$onclick = 'mr.createScoringSystem(' . $this->scoring_owner_args() . ')';
				$text = get_label('New scoring system');
				break;
			case RULES_TAB_NORMALIZERS:
				$onclick = 'mr.createNormalizer(' . $this->scoring_owner_args() . ')';
				$text = get_label('New scoring normalizer');
				break;
			case RULES_TAB_GAININGS:
				$onclick = 'mr.createGainingSystem(' . $this->gaining_owner_args() . ')';
				$text = get_label('New gaining system');
				break;
			default:
				$onclick = 'createRules()';
				$text = get_label('New rules');
				break;
		}
		return '<a class="btn eh-create" href="#" onclick="' . $onclick . '; return false;">' . PageBase::icon('plus') . '<span>' . $text . '</span></a>';
	}

	// The first cell of a row: what can be done with it, under "≡" - see card_row_menu(). The default
	// one is only edited, so it gets the button of editing alone.
	// $delete is the call of deleting up to its last argument, the question asking whether to.
	// $make_default is the call making the system the default of the site, without its question -
	// see default_call().
	private static function actions_cell($name, $edit, $delete = NULL, $delete_message = NULL, $make_default = NULL)
	{
		$items = array();
		if (!is_null($edit))
		{
			$items[] = array($edit, 'edit.png', get_label('Edit [0]', $name));
		}
		if (!is_null($make_default))
		{
			$items[] = array($make_default, 'star.png', get_label('Make default'));
		}
		if (!is_null($delete))
		{
			$items[] = array($delete . json_encode($delete_message) . ')', 'delete.png', get_label('Delete [0]', $name));
		}
		echo '<td class="tb-btns" align="center">' . card_row_menu($items, $name) . '</td>';
	}

	// The call making a system of the site the default of the site - see set_site_default_system().
	// Only the site has it: a club or a league edits its default, it does not pick another. Nor does
	// a deprecated system, which is not offered for anything new.
	private function default_call($kind, $id, $name, $flags)
	{
		if ($this->club_id != NULL || $this->league_id != NULL || ((int)$flags & SYSTEM_FLAG_DEPRECATED))
		{
			return NULL;
		}
		$message = get_label('Make [0] the default? New clubs and leagues will get a copy of it. The ones that already have a copy of the current default keep it.', $name);
		return 'setDefaultSystem(\'' . $kind . '\', ' . (int)$id . ', ' . json_encode($message) . ')';
	}

	function show()
	{
		echo '<div class="tab">';
		$this->tab_button(RULES_TAB_RULES, get_label('Rules'));
		$this->tab_button(RULES_TAB_SCORINGS, get_label('Tournament points'));
		$this->tab_button(RULES_TAB_NORMALIZERS, get_label('Tournament points normalization'));
		$this->tab_button(RULES_TAB_GAININGS, get_label('Series points'));
		echo '</div>';

		echo '<div class="tabcontent">';
		switch ($this->tab)
		{
			case RULES_TAB_RULES:
				$this->show_rules();
				break;
			case RULES_TAB_SCORINGS:
				$this->show_scorings();
				break;
			case RULES_TAB_NORMALIZERS:
				$this->show_normalizers();
				break;
			case RULES_TAB_GAININGS:
				$this->show_gainings();
				break;
		}
		echo '</div>';
	}

	// The default rules first, then the named ones. The rules of a league are filters and have a
	// dialog of their own; the default rules of the site are the row of the site with no name.
	private function show_rules()
	{
		global $_lang;

		$is_league = $this->league_id != NULL;
		echo '<table class="bordered light" width="100%">';
		echo '<tr class="darker"><td width="48"></td>';
		echo '<td>' . get_label('Rules name') . '</td>';
		$this->deprecated_header(true);
		echo '</tr>';

		// The name opens the rules in a dialog (form/rules_show.php), as the name of a system does.
		if ($this->club_id != NULL)
		{
			$edit_default = 'editClubRules()';
			$show_default = 'club_id=' . $this->club_id;
		}
		else if ($is_league)
		{
			$edit_default = 'mr.editLeagueRules(' . $this->league_id . ')';
			$show_default = 'league_id=' . $this->league_id;
		}
		else
		{
			$query = new DbQuery('SELECT id FROM rules WHERE club_id IS NULL AND league_id IS NULL AND name_id IS NULL');
			$row = $query->next();
			$edit_default = $row ? 'editRules(' . (int)$row[0] . ')' : NULL;
			$show_default = $row ? 'rules_id=' . (int)$row[0] : NULL;
		}
		echo '<tr>';
		self::actions_cell(get_label('[default]'), $edit_default);
		if (is_null($show_default))
		{
			echo '<td>' . get_label('[default]') . '</td>';
		}
		else
		{
			echo '<td><a href="javascript:showRules(\'' . $show_default . '\')">' . get_label('[default]') . '</a></td>';
		}
		$this->deprecated_cell('rules', NULL, 0);
		echo '</tr>';

		$query = new DbQuery('SELECT r.id, n.name, r.flags FROM rules r JOIN names n ON n.id = r.name_id AND (n.langs & '.$_lang.') <> 0 WHERE ', $this->owner_condition('r'));
		$query->add(' ORDER BY n.name');
		while ($row = $query->next())
		{
			list ($id, $name, $flags) = $row;
			// The rules keep the flag in their own column, as the first bit - see RULES_FLAG_DEPRECATED.
			$flags = ((int)$flags & RULES_FLAG_DEPRECATED) ? SYSTEM_FLAG_DEPRECATED : 0;
			echo '<tr>';
			self::actions_cell($name, 'editRules(' . $id . ')', 'deleteRules(' . $id . ', ', get_label('Are you sure you want to delete rules [0]?', $name));
			echo '<td><a href="javascript:showRules(\'rules_id=' . $id . '\')">' . self::system_name($name, $flags) . '</a></td>';
			$this->deprecated_cell('rules', $id, $flags);
			echo '</tr>';
		}
		echo '</table>';
	}

	// The default system first - it is edited, never deleted - then the others.
	private function show_scorings()
	{
		global $_lang;
		list($default_id) = $this->default_systems();
		echo '<table class="bordered light" width="100%">';
		echo '<tr class="darker"><td width="48"></td>';
		echo '<td>' . get_label('Scoring system name') . '</td>';
		$this->deprecated_header();
		echo '</tr>';

		list($default_version) = Db::record(get_label('scoring system'), 'SELECT version FROM scorings WHERE id = ?', $default_id);
		echo '<tr>';
		self::actions_cell(get_label('[default]'), 'mr.editScoringSystem(' . $default_id . ')');
		echo '<td><a href="javascript:showScoring(' . $default_id . ', ' . (int)$default_version . ')">' . get_label('[default]') . '</a></td>';
		$this->deprecated_cell('scoring', NULL, 0);
		echo '</tr>';

		$query = new DbQuery('SELECT s.id, ns.name, s.version, s.flags FROM scorings s JOIN names ns ON ns.id = s.name_id AND (ns.langs & '.$_lang.') <> 0 WHERE ', $this->owner_condition('s'));
		$query->add(' AND s.id <> ? ORDER BY ns.name', $default_id);
		while ($row = $query->next())
		{
			list ($id, $name, $version, $flags) = $row;
			echo '<tr>';
			self::actions_cell($name, 'mr.editScoringSystem(' . $id . ')', 'mr.deleteScoringSystem(' . $id . ', ', get_label('Are you sure you want to delete [0]?', $name), $this->default_call('scoring', $id, $name, $flags));
			echo '<td><a href="javascript:showScoring(' . $id . ', ' . $version . ')">' . self::system_name($name, $flags) . '</a></td>';
			$this->deprecated_cell('scoring', $id, $flags);
			echo '</tr>';
		}
		echo '</table>';
	}

	// The default normalizer first - it is edited, never deleted - then the others. Going without
	// normalization is for a tournament to choose, not for its club or league.
	private function show_normalizers()
	{
		global $_lang;
		list($scoring_id, $default_id) = $this->default_systems();
		echo '<table class="bordered light" width="100%">';
		echo '<tr class="darker"><td width="48"></td>';
		echo '<td>' . get_label('Scoring normalizer name') . '</td>';
		$this->deprecated_header();
		echo '</tr>';

		echo '<tr>';
		self::actions_cell(get_label('[default]'), $default_id == NULL ? NULL : 'mr.editNormalizer(' . $default_id . ')');
		if ($default_id == NULL)
		{
			echo '<td>' . get_label('[default]') . '</td>';
		}
		else
		{
			list($default_version) = Db::record(get_label('scoring normalizer'), 'SELECT version FROM normalizers WHERE id = ?', $default_id);
			echo '<td><a href="javascript:showNormalizer(' . $default_id . ', ' . (int)$default_version . ')">' . get_label('[default]') . '</a></td>';
		}
		$this->deprecated_cell('normalizer', NULL, 0);
		echo '</tr>';

		$query = new DbQuery('SELECT s.id, ns.name, s.version, s.flags FROM normalizers s JOIN names ns ON ns.id = s.name_id AND (ns.langs & '.$_lang.') <> 0 WHERE ', $this->owner_condition('s'));
		$query->add(' AND s.id <> ? ORDER BY ns.name', (int)$default_id);
		while ($row = $query->next())
		{
			list ($id, $name, $version, $flags) = $row;
			echo '<tr>';
			self::actions_cell($name, 'mr.editNormalizer(' . $id . ')', 'mr.deleteNormalizer(' . $id . ', ', get_label('Are you sure you want to delete [0]?', $name), $this->default_call('normalizer', $id, $name, $flags));
			echo '<td><a href="javascript:showNormalizer(' . $id . ', ' . (int)$version . ')">' . self::system_name($name, $flags) . '</a></td>';
			$this->deprecated_cell('normalizer', $id, $flags);
			echo '</tr>';
		}
		echo '</table>';
	}

	// The default system first - it is edited, never deleted - then the others.
	private function show_gainings()
	{
		global $_lang;
		list($scoring_id, $normalizer_id, $default_id) = $this->default_systems();
		echo '<table class="bordered light" width="100%">';
		echo '<tr class="darker"><td width="48"></td>';
		echo '<td>' . get_label('Gaining system name') . '</td>';
		$this->series_types_header();
		$this->deprecated_header();
		echo '</tr>';
		list($default_version, $default_flags) = Db::record(get_label('gaining system'), 'SELECT version, flags FROM gainings WHERE id = ?', $default_id);
		echo '<tr>';
		self::actions_cell(get_label('[default]'), 'mr.editGainingSystem(' . $default_id . ')');
		echo '<td><a href="javascript:showGaining(' . $default_id . ', ' . (int)$default_version . ')">' . get_label('[default]') . '</a></td>';
		$this->series_types_cells($default_id, $default_flags);
		$this->deprecated_cell('gaining', NULL, 0);
		echo '</tr>';
		$query = new DbQuery('SELECT s.id, ns.name, s.version, s.flags FROM gainings s JOIN names ns ON ns.id = s.name_id AND (ns.langs & '.$_lang.') <> 0 WHERE ', $this->owner_condition('s'));
		$query->add(' AND s.id <> ? ORDER BY ns.name', $default_id);
		while ($row = $query->next())
		{
			list ($id, $name, $version, $flags) = $row;
			echo '<tr>';
			self::actions_cell($name, 'mr.editGainingSystem(' . $id . ')', 'mr.deleteGainingSystem(' . $id . ', ', get_label('Are you sure you want to delete [0]?', $name), $this->default_call('gaining', $id, $name, $flags));
			echo '<td><a href="javascript:showGaining(' . $id . ', ' . $version . ')">' . self::system_name($name, $flags) . '</a></td>';
			$this->series_types_cells($id, $flags);
			$this->deprecated_cell('gaining', $id, $flags);
			echo '</tr>';
		}
		echo '</table>';
	}

	function js()
	{
		$rules_form = $this->league_id != NULL ? 'form/league_rules_edit.php' : 'form/rules_edit.php';
		if ($this->club_id != NULL)
		{
			$create_query = 'create&club_id=' . $this->club_id;
		}
		else if ($this->league_id != NULL)
		{
			$create_query = 'create&league_id=' . $this->league_id;
		}
		else
		{
			$create_query = 'create';
		}
?>
		function editRules(rulesId)
		{
			dlg.form("<?php echo $rules_form; ?>?rules_id=" + rulesId, refr);
		}

		function editClubRules()
		{
			dlg.form("form/rules_edit.php?club_id=<?php echo (int)$this->club_id; ?>", refr);
		}

		function createRules()
		{
			dlg.form("<?php echo $rules_form . '?' . $create_query; ?>", refr);
		}

		function deleteRules(rulesId, message)
		{
			dlg.yesNo(message, null, null, function()
			{
				json.post("api/ops/rules.php", { op: 'delete', rules_id: rulesId }, refr);
			});
		}

		// params: rules_id=, club_id= or league_id= - see form/rules_show.php.
		function showRules(params)
		{
			dlg.infoForm("form/rules_show.php?" + params);
		}

		function showScoring(id, version)
		{
			dlg.infoForm("form/scoring_show.php?id=" + id + "&version=" + version);
		}

		// A normalizer alone - see form/scoring_show.php.
		function showNormalizer(id, version)
		{
			dlg.infoForm("form/scoring_show.php?nid=" + id + "&nver=" + version);
		}

		function showGaining(id, version)
		{
			dlg.infoForm("form/gaining_show.php?id=" + id + "&version=" + version);
		}

		// All three boxes of the row go, so what is sent is what the row shows. A refused change -
		// the last type unticked - puts the box back.
		function setGainingSeriesTypes(id, box)
		{
			json.post("api/ops/gaining.php",
			{
				op: 'set_series_types'
				, gaining_id: id
				, series: $('#gt-' + id + '-<?php echo SERIES_TYPE_SERIES; ?>').prop('checked') ? 1 : 0
				, season: $('#gt-' + id + '-<?php echo SERIES_TYPE_SEASON; ?>').prop('checked') ? 1 : 0
				, recurring: $('#gt-' + id + '-<?php echo SERIES_TYPE_RECURRING; ?>').prop('checked') ? 1 : 0
			}, undefined, function() { box.checked = !box.checked; });
		}

		// kind is scoring, normalizer or gaining - the name of its api/ops page and of its id. A
		// refused change puts the box back, and the error says why.
		function deprecateSystem(kind, id, box)
		{
			var params = { op: 'deprecate', deprecated: box.checked ? 1 : 0 };
			params[kind + '_id'] = id;
			json.post("api/ops/" + kind + ".php", params, refr, function() { box.checked = !box.checked; });
		}

		// kind as above. The page is drawn again: the system goes to the first row.
		function setDefaultSystem(kind, id, message)
		{
			dlg.yesNo(message, null, null, function()
			{
				var params = { op: 'set_default' };
				params[kind + '_id'] = id;
				json.post("api/ops/" + kind + ".php", params, refr);
			});
		}
<?php
	}
}

?>
