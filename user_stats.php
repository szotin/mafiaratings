<?php

require_once 'include/user.php';
require_once 'include/player_stats_view.php';
require_once 'include/club.php';
require_once 'include/scoring.php';
require_once 'include/checkbox_filter.php';
require_once 'include/datetime.php';
require_once 'include/ccc_filter.php';

define('FLAG_FILTER_TOURNAMENT', 0x0001);
define('FLAG_FILTER_NO_TOURNAMENT', 0x0002);
define('FLAG_FILTER_RATING', 0x0004);
define('FLAG_FILTER_NO_RATING', 0x0008);

define('FLAG_FILTER_DEFAULT', 0);

class Page extends UserPageBase
{
	protected function show_body()
	{
		global $_profile;
		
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
		
		$filter = FLAG_FILTER_DEFAULT;
		if (isset($_REQUEST['filter']))
		{
			$filter = (int)$_REQUEST['filter'];
		}
		
		$min_time = $max_time = 0;
		$query = new DbQuery('SELECT MIN(game_end_time), MAX(game_end_time) FROM players WHERE user_id = ?', $this->id);
		if ($row = $query->next())
		{
			list($min_time, $max_time) = $row;
		}
		
		echo '<table class="transp" width="100%"><tr><td>';
		$ccc_filter = new CCCFilter('ccc', CCCF_CLUB . CCCF_ALL);
		$ccc_filter->show(get_label('Filter [0] by club/city/country.', get_label('games')));
		echo '&emsp;&emsp;';
		show_roles_select($roles, 'filterChanged()', get_label('Use stats of a specific role.'), ROLE_NAME_FLAG_SINGLE);
		echo '&emsp;&emsp;';
		show_date_filter();
		echo '&emsp;&emsp;';
		show_checkbox_filter(array(get_label('tournament games'), get_label('rating games')), $filter, 'filterChanged');
		echo '</td></tr></table>';
		
		$condition = new SQL(' AND (g.flags & '.GAME_FLAG_CANCELED.') = 0');
		$ccc_id = $ccc_filter->get_id();
		switch($ccc_filter->get_type())
		{
		case CCCF_CLUB:
			if ($ccc_id > 0)
			{
				$condition->add(' AND g.club_id = ?', $ccc_id);
			}
			else if ($ccc_id == 0 && $_profile != NULL)
			{
				$condition->add(' AND g.club_id IN (' . $_profile->get_comma_sep_clubs() . ')');
			}
			break;
		case CCCF_CITY:
			$condition->add(' AND g.event_id IN (SELECT e.id FROM events e JOIN addresses a ON a.id = e.address_id JOIN cities i ON i.id = a.city_id WHERE i.id = ? OR i.area_id = ?)', $ccc_id, $ccc_id);
			break;
		case CCCF_COUNTRY:
			$condition->add(' AND g.event_id IN (SELECT e.id FROM events e JOIN addresses a ON a.id = e.address_id JOIN cities i ON i.id = a.city_id WHERE i.country_id = ?)', $ccc_id);
			break;
		}
		
		if ($filter & FLAG_FILTER_TOURNAMENT)
		{
			$condition->add(' AND g.tournament_id IS NOT NULL');
		}
		if ($filter & FLAG_FILTER_NO_TOURNAMENT)
		{
			$condition->add(' AND g.tournament_id IS NULL');
		}
		if ($filter & FLAG_FILTER_RATING)
		{
			$condition->add(' AND (g.flags & '.GAME_FLAG_RATING.') <> 0');
		}
		if ($filter & FLAG_FILTER_NO_RATING)
		{
			$condition->add(' AND (g.flags & '.GAME_FLAG_RATING.') = 0');
		}
		
		if (isset($_REQUEST['from']) && !empty($_REQUEST['from']))
		{
			$condition->add(' AND g.start_time >= ?', get_datetime($_REQUEST['from'])->getTimestamp());
		}
		if (isset($_REQUEST['to']) && !empty($_REQUEST['to']))
		{
			$condition->add(' AND g.start_time < ?', get_datetime($_REQUEST['to'])->getTimestamp() + 86200);
		}
		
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
		ps_tile($refereed, get_label('Games refereed'), $playing_count > 0 ? get_label('Still playing') . ': ' . $playing_count : '');
		if ($refereed > 0)
		{
			list ($players_refereed) = Db::record(get_label('player'),
				'SELECT COUNT(DISTINCT p.user_id) FROM players p JOIN games g ON g.id = p.game_id' .
				' WHERE g.moderator_id = ? AND g.result > 0 AND (g.flags & '.GAME_FLAG_CANCELED.') = 0', $this->id);
			ps_tile($players_refereed, get_label('Refereed players'));
			
			// warnings only in the games where they were entered
			list ($warning_games, $warnings) = Db::record(get_label('player'),
				'SELECT COUNT(DISTINCT g.id), SUM(p.warns) FROM players p JOIN games g ON g.id = p.game_id' .
				' WHERE g.moderator_id = ? AND g.result > 0 AND (g.flags & '.GAME_FLAG_CANCELED.') = 0 AND ' . stats_feature_sql(GAME_FEATURE_FLAG_WARNINGS), $this->id);
			if ($warning_games > 0)
			{
				$sub = get_label('[0] per game', number_format($warnings / $warning_games, 2));
				if ($warning_games < $refereed)
				{
					$sub .= '<br>' . get_label('counting only the games where they were entered: [0]', $warning_games);
				}
				ps_tile((int)$warnings, get_label('Gave warnings'), $sub);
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
?>
		function filterChanged()
		{
			goTo({filter: checkboxFilterFlags(), roles: $('#roles').val()});
		}
<?php
	}
}

$page = new Page();
$page->run(get_label('General Stats'));

?>
