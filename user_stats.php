<?php

require_once 'include/user.php';
require_once 'include/general_stats_view.php';

class Page extends UserPageBase
{
	protected $login_required = true; // see PageBase

	protected function show_body()
	{
		if (LOCK_DATE != NULL && !is_permitted(PERMISSION_ADMIN))
		{
			$dt = new DateTime(LOCK_DATE, new DateTimeZone(get_timezone()));
			if (time() < $dt->getTimestamp())
			{
				throw new Exc(get_label('Page is temporarily inavalable until [0].', LOCK_DATE));
			}
		}
			
		$roles = POINTS_ALL;
		if (isset($_REQUEST['roles']))
		{
			$roles = (int)$_REQUEST['roles'];
		}
		$filter = isset($_REQUEST['filter']) ? (int)$_REQUEST['filter'] : 0;
		$kinds = array('tournament', 'rating');
		
		// the toolbar of the stats pages, with the role whose stats these are starting its second line
		$ccc_filter = new CCCFilter('ccc', CCCF_CLUB . CCCF_ALL);
		ob_start();
		show_role_groups($roles, role_urls(), get_label('Use stats of a specific role.'));
		show_stats_toolbar($ccc_filter, $kinds, $filter, '', 'filterChanged', ob_get_clean());
		
		$condition = new SQL(' AND (g.flags & ' . GAME_FLAG_CANCELED . ') = 0');
		$condition->add(stats_ccc_condition($ccc_filter));
		$condition->add(stats_filter_condition($kinds, $filter));
		
		show_player_stats($this->id, $roles, $condition);
		
		if ($this->games_moderated > 0)
		{
			$this->show_refereeing();
		}
	}
	
	// The games this player refereed - not narrowed by the filters above, which are about the games they played.
	private function show_refereeing()
	{
		$playing_count = $civils_win_count = $mafia_win_count = $tie_count = 0;
		$query = new DbQuery('SELECT result, count(*) FROM games WHERE moderator_id = ? AND (flags & '.GAME_FLAG_CANCELED.') = 0 GROUP BY result', $this->id);
		while ($row = $query->next())
		{
			switch ($row[0])
			{
				case 0: // still playing
					$playing_count = $row[1];
					break;
				case GAME_RESULT_TOWN:
					$civils_win_count = $row[1];
					break;
				case GAME_RESULT_MAFIA:
					$mafia_win_count = $row[1];
					break;
				case GAME_RESULT_TIE:
					$tie_count = $row[1];
					break;
			}
		}
		$refereed = $civils_win_count + $mafia_win_count + $tie_count;
		
		echo '<div class="ps">';
		ps_card_begin(get_label('Refereeing'), NULL, NULL, 'wide');
		echo '<div class="ps-tiles">';
		ps_tile(number_format($refereed), get_label('Games refereed'), $playing_count > 0 ? get_label('Still playing') . ': ' . $playing_count : '');
		if ($refereed > 0)
		{
			list ($players_refereed) = Db::record(get_label('player'),
				'SELECT COUNT(DISTINCT p.user_id) FROM players p JOIN games g ON g.id = p.game_id' .
				' WHERE g.moderator_id = ? AND g.result > 0 AND (g.flags & '.GAME_FLAG_CANCELED.') = 0', $this->id);
			ps_tile(number_format($players_refereed), get_label('Refereed players'));
			
			// warnings only in the games where they were entered
			list ($warning_games, $warnings) = Db::record(get_label('player'),
				'SELECT COUNT(DISTINCT g.id), SUM(p.warns) FROM players p JOIN games g ON g.id = p.game_id' .
				' WHERE g.moderator_id = ? AND g.result > 0 AND (g.flags & '.GAME_FLAG_CANCELED.') = 0 AND ' . stats_feature_sql(GAME_FEATURE_FLAG_WARNINGS), $this->id);
			if ($warning_games > 0)
			{
				ps_tile(number_format($warnings / $warning_games, 2), get_label('Gave warnings'), ps_per_game_sub($warnings, $warning_games, $refereed));
			}

			// and the technical fouls the same way: only where the rules had them and they were entered
			list ($tech_foul_games, $tech_fouls) = Db::record(get_label('player'),
				'SELECT COUNT(DISTINCT g.id), SUM(p.tech_fouls) FROM players p JOIN games g ON g.id = p.game_id' .
				' WHERE g.moderator_id = ? AND g.result > 0 AND (g.flags & '.GAME_FLAG_CANCELED.') = 0 AND ' . stats_feature_sql(GAME_FEATURE_FLAG_TECH_FOULS), $this->id);
			if ($tech_foul_games > 0)
			{
				ps_tile(number_format($tech_fouls / $tech_foul_games, 2), get_label('Gave technical fouls'), ps_per_game_sub($tech_fouls, $tech_foul_games, $refereed));
			}
		}
		echo '</div>';
		if ($refereed > 0)
		{
			ps_stack('', array(
				array('ps-c-civ', $civils_win_count, get_label('Town wins')),
				array('ps-c-maf', $mafia_win_count, get_label('Mafia wins')),
				array('ps-c-out', $tie_count, get_label('Ties'))));
		}
		ps_card_end();
		echo '</div>';
	}
	
	protected function js()
	{
		parent::js();
?>
		function filterChanged()
		{
			goTo({filter: checkboxFilterFlags()});
		}
<?php
	}
}

$page = new Page();
$page->run(get_label('Stats'));

?>
