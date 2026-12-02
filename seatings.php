<?php

require_once 'include/general_page_base.php';
require_once 'include/seating.php';
require_once 'include/pages.php';
require_once 'include/cards.php';

define('PAGE_SIZE', TOURNAMENTS_PAGE_SIZE);

class Page extends GeneralPageBase
{
	// The button that makes a seating, beside the menu "≡" of the band, as every list has it - see
	// PageBase::create_button(). A seating is made in a dialog rather than on create.php.
	protected function title_actions()
	{
		if (!is_permitted(PERMISSION_CLUB_MANAGER | PERMISSION_TOURNAMENT_MANAGER | PERMISSION_TOURNAMENT_REFEREE, ANY_ID, ANY_ID))
		{
			return '';
		}
		return '<a class="btn eh-create" href="#" onclick="createSeating(); return false;">' . PageBase::icon('plus') . '<span>' . get_label('Create seating') . '</span></a>';
	}

	protected function prepare()
	{
		parent::prepare();
		$this->flt_players = isset($_REQUEST['players']) && $_REQUEST['players'] !== '' ? (int)$_REQUEST['players'] : 0;
		$this->flt_tables  = isset($_REQUEST['tables'])  && $_REQUEST['tables']  !== '' ? (int)$_REQUEST['tables']  : 0;
		$this->flt_games   = isset($_REQUEST['games'])   && $_REQUEST['games']   !== '' ? (int)$_REQUEST['games']   : 0;
	}

	protected function show_body()
	{
		global $_page;

		// Hash is "{players}_{tables}_{games}[_restrictions...]" — extract the first three
		// underscore-separated parts to filter by.
		$condition = new SQL(' FROM seatings WHERE 1');
		if ($this->flt_players > 0)
		{
			$condition->add(' AND CAST(SUBSTRING_INDEX(hash, \'_\', 1) AS UNSIGNED) = ?', $this->flt_players);
		}
		if ($this->flt_tables > 0)
		{
			$condition->add(' AND CAST(SUBSTRING_INDEX(SUBSTRING_INDEX(hash, \'_\', 2), \'_\', -1) AS UNSIGNED) = ?', $this->flt_tables);
		}
		if ($this->flt_games > 0)
		{
			$condition->add(' AND CAST(SUBSTRING_INDEX(SUBSTRING_INDEX(hash, \'_\', 3), \'_\', -1) AS UNSIGNED) = ?', $this->flt_games);
		}

		echo '<p><table class="transp"><tr>';
		echo '<td>' . get_label('Players') . ': <input type="number" min="0" step="1" style="width:55px;" id="flt-players" value="' . ($this->flt_players > 0 ? $this->flt_players : '') . '" onchange="applyFilter()"></td>';
		echo '<td>&emsp;' . get_label('Tables') . ': <input type="number" min="0" step="1" style="width:55px;" id="flt-tables" value="' . ($this->flt_tables > 0 ? $this->flt_tables : '') . '" onchange="applyFilter()"></td>';
		echo '<td>&emsp;' . get_label('Games per player') . ': <input type="number" min="0" step="1" style="width:55px;" id="flt-games" value="' . ($this->flt_games > 0 ? $this->flt_games : '') . '" onchange="applyFilter()"></td>';
		echo '</tr></table></p>';

		list($count) = Db::record(get_label('seating'), 'SELECT count(*)', $condition);

		$seatings = array();
		$query = new DbQuery('SELECT hash, players_score, numbers_score, tables_score, seating', $condition);
		// By players, then tables, then games per player - as numbers, which is not what
		// ordering by the hash gives: as text "10_1_10" comes before "10_1_2". The hash itself
		// breaks the remaining ties so that paging through the list is stable.
		$query->add(
			' ORDER BY CAST(SUBSTRING_INDEX(hash, \'_\', 1) AS UNSIGNED),'.
			' CAST(SUBSTRING_INDEX(SUBSTRING_INDEX(hash, \'_\', 2), \'_\', -1) AS UNSIGNED),'.
			' CAST(SUBSTRING_INDEX(SUBSTRING_INDEX(hash, \'_\', 3), \'_\', -1) AS UNSIGNED),'.
			' hash'.
			' LIMIT ' . ((int)$_page * PAGE_SIZE) . ', ' . PAGE_SIZE);
		while ($row = $query->next())
		{
			list ($hash, $players_score, $numbers_score, $tables_score, $seating_json) = $row;
			$parts = explode('_', $hash);
			if (count($parts) < 3)
			{
				continue;
			}

			$hash_parts = seating_hash_parts($hash);
			$seating = new stdClass();
			$seating->hash = $hash;
			$seating->players = $hash_parts->players;
			$seating->tables  = $hash_parts->tables;
			$seating->games   = $hash_parts->games;
			$seating->team_size = $hash_parts->team_size;
			$seating->restrictions = format_seating_restrictions($hash_parts->restrictions);
			// A single table can not honour a pair restriction unless there are enough rounds to
			// keep the two players apart. Mark that, otherwise the 0% optimization level below
			// looks like a defect rather than something no seating can avoid.
			$forced_meetings = (new SeatingDef($hash))->forcedMeetings();
			if ($forced_meetings > 0)
			{
				$seating->restrictions .= ' <b style="color:#c00;" title="' .
					htmlspecialchars(get_label('Impossible with one table: these players are forced to share at least [0] games. That is why the optimization level stays at 0%.', $forced_meetings)) .
					'">(!)</b>';
			}
			// Same one place as every other page: seating_quality() in include/seating.php.
			// This page used to repeat the formula, and so kept hiding the tables column for
			// two-table seatings after they started being scored. A measure that says nothing
			// for a configuration comes back null, and shows as an empty cell here.
			$quality = seating_quality($hash, $players_score, $numbers_score, $tables_score);
			$pct = function($value)
			{
				return is_null($value) ? '' : number_format($value, 0) . '%';
			};
			$seating->players_opt_level = $pct($quality->players);
			$seating->numbers_opt_level = $pct($quality->numbers);
			$seating->tables_opt_level  = $pct($quality->tables);
			// Read off the seating itself, which is why the seating is asked for above - see
			// seating_mixing() in include/seating.php.
			$seating->mixing_opt_level  = $pct(seating_mixing(reindex_seating(json_decode($seating_json, true)))->percent);
			$seatings[] = $seating;
		}

		show_pages_navigation(PAGE_SIZE, $count);
		echo '<p>';
		echo '<table class="bordered light" width="100%">';

		// Header row: the column of the menus "≡" of the rows, then the columns.
		echo '<tr class="darker">';
		echo '<td width="48"></td>';
		echo '<td width="70" align="center"><b>' . get_label('Players') . '</b></td>';
		echo '<td width="70" align="center"><b>' . get_label('Tables') . '</b></td>';
		echo '<td width="70" align="center"><b>' . get_label('Games per player') . '</b></td>';
		echo '<td width="70" align="center"><b>' . get_label('Team') . '</b></td>';
		echo '<td><b>' . get_label('Restrictions') . '</b></td>';
		echo '<td width="70" align="center"><b>' . get_label('Players opt level') . '</b></td>';
		echo '<td width="70" align="center"><b>' . get_label('Numbers opt level') . '</b></td>';
		echo '<td width="70" align="center"><b>' . get_label('Tables opt level') . '</b></td>';
		echo '<td width="70" align="center"><b>' . get_label('Neighbours opt level') . '</b></td>';
		echo '</tr>';

		$is_admin = is_permitted(PERMISSION_ADMIN);

		foreach ($seatings as $seating)
		{
			echo '<tr>';
			// What can be done with the seating, under "≡" - see card_row_menu().
			$items = array(array('goTo(' . json_encode('seating.php?bck=1&hash=' . urlencode($seating->hash)) . ')', 'details.png', get_label('View')));
			if ($is_admin)
			{
				$items[] = array('deleteSeating(' . json_encode($seating->hash) . ')', 'delete.png', get_label('Delete'));
			}
			echo '<td class="tb-btns" align="center">' . card_row_menu($items) . '</td>';
			echo '<td align="center">' . $seating->players . '</td>';
			echo '<td align="center">' . $seating->tables . '</td>';
			echo '<td align="center">' . $seating->games . '</td>';
			// An individual seating has a team size of 1, which says nothing worth a column
			// full of ones - only real teams are shown.
			echo '<td align="center">' . ($seating->team_size > 1 ? $seating->team_size : '') . '</td>';
			echo '<td>' . $seating->restrictions . '</td>';
			echo '<td align="center">' . $seating->players_opt_level . '</td>';
			echo '<td align="center">' . $seating->numbers_opt_level . '</td>';
			echo '<td align="center">' . $seating->tables_opt_level . '</td>';
			echo '<td align="center">' . $seating->mixing_opt_level . '</td>';
			echo '</tr>';
		}

		echo '</table>';
		echo '</p>';
		show_pages_navigation(PAGE_SIZE, $count);
	}
	protected function js()
	{
?>
		function createSeating()
		{
			dlg.form("form/seating_create.php", refr);
		}

		function deleteSeating(hash)
		{
			dlg.yesNo("<?php echo get_label('Are you sure you want to delete this seating?'); ?>", null, null, function()
			{
				json.post("api/ops/seating.php", { op: 'delete', hash: hash }, refr);
			});
		}

		function applyFilter()
		{
			goTo({
				players: $('#flt-players').val(),
				tables:  $('#flt-tables').val(),
				games:   $('#flt-games').val(),
				page:    0
			});
		}
<?php
	}
}

$page = new Page();
$page->run(get_label('Seatings'));

?>
