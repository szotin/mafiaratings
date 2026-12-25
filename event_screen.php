<?php

require_once 'include/event.php';
require_once 'include/club.php';
require_once 'include/pages.php';
require_once 'include/user.php';
require_once 'include/scoring.php';
require_once 'include/picture.php';

try
{
	initiate_session();
	check_maintenance();
	
	$club_pic = new Picture(CLUB_PICTURE);
	$event_pic = new Picture(EVENT_PICTURE, new Picture(TOURNAMENT_PICTURE, $club_pic));
	$event_reg_pic =
		new Picture(USER_EVENT_PICTURE, 
		new Picture(USER_TOURNAMENT_PICTURE,
		new Picture(USER_CLUB_PICTURE,
		new Picture(USER_PICTURE))));
	
	$event_id = (int)$_REQUEST['id'];
	list ($event_name, $event_flags, $event_icon, $tournament_id, $tournament_name, $tournament_flags, $tournament_icon, $club_id, $club_name, $club_flags, $club_icon, $scoring_id, $scoring_version, $scoring_options, $round_num, $standings_settings) = Db::record(get_label('event'), 
		'SELECT ne.name, e.flags, e.icon, t.id, nt.name, t.flags, t.icon, c.id, nc.name, c.flags, c.icon, e.scoring_id, e.scoring_version, e.scoring_options, e.round, e.standings_settings'.
		' FROM events e'.
		' JOIN names ne ON ne.id = e.name_id AND (ne.langs & '.$_lang.') <> 0'.
		' LEFT OUTER JOIN tournaments t ON t.id = e.tournament_id'.
		' LEFT OUTER JOIN names nt ON nt.id = t.name_id AND (nt.langs & '.$_lang.') <> 0'.
		' JOIN clubs c ON c.id = e.club_id'.
		' JOIN names nc ON nc.id = c.name_id AND (nc.langs & '.$_lang.') <> 0'.
		' WHERE e.id = ?', $event_id);

	$is_manager = is_permitted(PERMISSION_CLUB_MANAGER | PERMISSION_EVENT_MANAGER | PERMISSION_TOURNAMENT_MANAGER | PERMISSION_CLUB_REFEREE | PERMISSION_EVENT_REFEREE | PERMISSION_TOURNAMENT_REFEREE, $club_id, $event_id, $tournament_id);
	$rows = 0;
	$cols = 0;
	$refr = 0;
	$title = 1;
	$logo_height = TNAIL_HEIGHT;
	$edit_settings = isset($_REQUEST['settings']);
	
	if ($is_manager && isset($_REQUEST['save']))
	{
		if (isset($_REQUEST['r']))
		{
			$rows = (int)$_REQUEST['r'];
		}
		
		if (isset($_REQUEST['c']))
		{
			$cols = (int)$_REQUEST['c'];
		}

		$title = isset($_REQUEST['t']);

		if (isset($_REQUEST['refr']))
		{
			$refr = (int)$_REQUEST['refr'];
		}
		
		if (isset($_REQUEST['l']))
		{
			$logo_height = (int)$_REQUEST['l'];
		}
		$json = json_encode(array($rows, $cols, $logo_height, $title, $refr));
		$query = Db::exec(get_label('event'), 'UPDATE events SET standings_settings = ? WHERE id = ?', $json, $event_id);
		header('location: event_screen.php?id=' . $event_id);
	}
	else
	{
		echo '<!DOCTYPE HTML>';
		echo '<html>';
		echo '<head>';
		echo '<META content="text/html; charset=utf-8" http-equiv=Content-Type>';
		echo '<meta name="robots" content="noindex, nofollow">';
		echo '<script src="' . versioned_asset('js/labels_' . get_lang_code($_lang) . '.js') . '"></script>';
		echo '<meta name="viewport" content="width=device-width, initial-scale=1">';
		echo '<link rel="stylesheet" href="' . versioned_asset('common.css') . '" type="text/css" media="screen" />';
		// The look of the site, dark: the screen hangs in the hall and is read from across it.
		echo '<link rel="stylesheet" href="' . versioned_asset('site.css') . '" type="text/css" />';
		
		echo '</head><body class="scr">';
		
		if (is_null($standings_settings))
		{
			$edit_settings = true;
			$query = Db::query('SELECT e.standings_settings FROM events e WHERE e.standings_settings IS NOT NULL AND e.club_id = ? ORDER BY e.id DESC LIMIT 1', $club_id);
			if ($row = $query->next())
			{
				list ($standings_settings) = $row;
			}
		}
		
		if (!is_null($standings_settings))
		{
			list ($rows, $cols, $logo_height, $title, $refr) = json_decode($standings_settings);
		}
	
		if ($rows <= 0)
		{
			$rows = 10;
		}
		if ($cols <= 0)
		{
			$cols = 2;
		}
		if ($refr <= 0)
		{
			$refr = 60;
		}
		
		if ($edit_settings && $is_manager)
		{
			echo '<h1>' . get_label('Standings screen settings') . '</h1>';
			echo '<form method="get" action="event_screen.php">';
			echo '<input type="hidden" name="id" value="' . $event_id . '">';
			echo '<input type="hidden" name="save">';
			echo '<table class="dialog_form" width="100%">';
			echo '<tr><td width="100"><label for="form-rows">'.get_label('Rows').':</label></td><td><input id="form-rows" name="r" value="' . $rows . '"></td></tr>';
			echo '<tr><td width="100"><label for="form-cols">'.get_label('Columns').':</label></td><td><input id="form-cols" name="c" value="' . $cols . '"></td></tr>';
			echo '<tr><td width="100"><label for="form-logo-height">'.get_label('Logo height').':</label></td><td><input id="form-logo-height" name="l" value="' . $logo_height . '"> (' . get_label('Use 0 for no logo') . ')</td></tr>';
			echo '<tr><td width="100"><label for="form-refr">'.get_label('Refresh every').':</label></td><td><input id="form-refr" name="refr" value="' . $refr . '"> ' . get_label('sec') . '</td></tr>';
			echo '<tr><td colspan="2"><label><input type="checkbox" name="t"';
			if ($title)
			{
				echo ' checked';
			}
			echo '> ' . get_label('show title') . '</label></td></tr>';
			echo '</table>';
			echo '<br><input value="'.get_label('Save').'" class="btn norm" type="submit">';
			// echo ' <input value="'.get_label('Default values').'" type="submit" class="btn long" onClick="resetToDefault()">';
			echo '</form>';
		}
		else
		{
			$page_size = $rows * $cols;
			
			if ($title)
			{
				echo '<table class="scr-hd" width="100%"><tr><td><h2>' . $event_name . '</h2>';
				if ($logo_height > 0)
				{
					echo '</td><td align="right">';
					$icon = (abs($logo_height - ICON_HEIGHT) < abs($logo_height - TNAIL_HEIGHT));
					$event_pic->
						set($event_id, $event_name, $event_flags, $event_icon)->
						set($tournament_id, $tournament_name, $tournament_flags, $tournament_icon)->
						set($club_id, $club_name, $club_flags, $club_icon);
					$event_pic->show($icon ? ICONS_DIR : TNAILS_DIR, false, 0, $logo_height);
				}
				echo '</td></tr></table>';
			}
			
			list($scoring, $scoring_id, $scoring_version) = Db::record(get_label('scoring'), 'SELECT scoring, scoring_id, version FROM scoring_versions WHERE scoring_id = ? AND version = ?', $scoring_id, $scoring_version);
			$scoring = json_decode($scoring);
			$scoring->id = (int)$scoring_id; // it is needed for caching
			$scoring->version = (int)$scoring_version; // it is needed for caching
			$scoring_options = json_decode($scoring_options);
			$players = event_scores($event_id, NULL, SCORING_LOD_PER_GROUP, $scoring, $scoring_options, $tournament_flags, $round_num);
			$players_count = count($players);
				
			if ($players_count == 0)
			{
				$players = array();
				$page_size = $rows * $cols;
			
				echo '<center><h2>' . get_label('The event hasn\'t started yet. Current ratings:') . '</h2></center>';
				$query = new DbQuery(
					'SELECT u.id, nu.name, r.nickname, ' . USER_INITIAL_RATING . ' + u.rating, u.games, u.games_won, u.icon, c.id, nc.name, c.flags, c.icon, r.icon, tu.icon, cu.icon' . 
						' FROM event_regs r' . 
						' JOIN users u ON r.user_id = u.id' .
						' JOIN names nu ON nu.id = u.name_id AND (nu.langs & '.$_lang.') <> 0'.
						' LEFT OUTER JOIN clubs c ON u.club_id = c.id' .
						' LEFT OUTER JOIN names nc ON nc.id = c.name_id AND (nc.langs & '.$_lang.') <> 0'.
						' LEFT OUTER JOIN tournament_regs tu ON tu.user_id = u.id AND tu.tournament_id = ?' .
						' LEFT OUTER JOIN club_regs cu ON cu.user_id = u.id AND cu.club_id = ?' .
						' WHERE r.event_id = ? ORDER BY u.rating DESC, u.games, u.games_won DESC, u.id LIMIT ' . $page_size,
					$tournament_id, $club_id, $event_id);
				while ($row = $query->next())
				{
					$players[] = $row;
				}

				if (count($players) == 0)
				{
					$query = new DbQuery(
						'SELECT u.id, nu.name, nu.name, ' . USER_INITIAL_RATING . ' + u.rating, u.games, u.games_won, u.icon, c.id, nc.name, c.flags, c.icon, NULL, NULL, cu.icon'.
						' FROM users u' . 
						' JOIN names nu ON nu.id = u.name_id AND (nu.langs & '.$_lang.') <> 0'.
						' LEFT OUTER JOIN clubs c ON u.club_id = c.id' .
						' LEFT OUTER JOIN names nc ON nc.id = c.name_id AND (nc.langs & '.$_lang.') <> 0'.
						' LEFT OUTER JOIN club_regs cu ON cu.user_id = u.id AND cu.club_id = c.id' .
						' WHERE c.id = ? ORDER BY u.rating DESC, u.games, u.games_won DESC, u.id LIMIT ' . $page_size,
						$club_id);
					while ($row = $query->next())
					{
						$players[] = $row;
					}
				}
				
				$number = 0;
				echo '<table class="scr-cols" width="100%"><tr>';
				for ($i = 0; $i < $cols; ++$i)
				{
					for ($j = 0; $j < $rows; ++$j)
					{
						
						if ($number >= count($players))
						{
							break;
						}
						list ($id, $name, $nick, $points, $games_played, $games_won, $user_icon, $club_id, $club_name, $club_flags, $club_icon, $event_reg_icon, $tournament_reg_icon, $club_reg_icon) = $players[$number++];
						
						if (!empty($nick) && $nick != $name)
						{
							$name = $nick . ' (' . $name . ')';
						}
						
						if ($j == 0)
						{
							echo '<td width="' . (100 / $cols) . '%" valign="top"><table class="bordered light" width="100%">';
							echo '<tr class="th-long darker">';
							echo '<td width="20">';
							if ($is_manager)
							{
								echo '<button class="icon" onclick="window.location.replace(\'event_screen.php?id=' . $event_id . '&settings\')" title="' . get_label('Settings') . '">' . PageBase::icon('settings') . '</button>';
							}
							echo '</td>';
							echo '<td colspan="3">'.get_label('Player').'</td>';
							echo '<td width="60" align="center">'.get_label('Rating').'</td>';
							echo '<td width="60" align="center">'.get_label('Games played').'</td>';
							echo '<td width="60" align="center">'.get_label('Wins').'</td>';
							echo '</tr>';
						}
						
						echo '<tr' . ($number <= 3 ? ' class="top"' : '') . '>';
						echo '<td align="center" class="dark">' . $number . '</td>';
						echo '<td width="50">';
						$event_reg_pic->
							set($id, $nick, 0, $event_reg_icon, 'e' . $event_id)->
							set($id, $name, 0, $tournament_reg_icon, 't' . $tournament_id)->
							set($id, $name, 0, $club_reg_icon, 'c' . $club_id)->
							set($id, $name, 0, $user_icon);
						$event_reg_pic->show(ICONS_DIR, false, 50);
						echo '</td><td>' . $name . '</td>';
						echo '<td width="50" align="center">';
						$club_pic->set($club_id, $club_name, $club_flags, $club_icon);
						$club_pic->show(ICONS_DIR, false, 40);
						echo '</td>';
						echo '<td align="center" class="lighter">';
						echo format_rating($points);
						echo '</td>';
						echo '<td align="center">' . $games_played . '</td>';
						echo '<td align="center">' . $games_won . '</td>';
						echo '</tr>';
					}
					echo '</table></td>';
				}
				echo '</tr></table>';
			}
			else
			{
				$number = 0;
				echo '<table class="scr-cols" width="100%"><tr>';
				for ($i = 0; $i < $cols; ++$i)
				{
					for ($j = 0; $j < $rows; ++$j)
					{
						if ($number >= $players_count)
						{
							break;
						}
						$player = $players[$number++];
						
						if ($j == 0)
						{
							echo '<td width="' . (100 / $cols) . '%" valign="top"><table class="bordered light" width="100%">';
							echo '<tr class="th darker">';
							echo '<td width="20" rowspan="2"><button class="icon" onclick="window.location.replace(\'event_screen.php?id=' . $event_id . '&settings\')" title="' . get_label('Settings') . '">' . PageBase::icon('settings') . '</button></td>';
							echo '<td colspan="3" rowspan="2">'.get_label('Player').'</td>';
							echo '<td align="center" colspan="6">'.get_label('Points').'</td>';
							echo '<td width="36" align="center" rowspan="2">'.get_label('Games played').'</td>';
							echo '<td width="36" align="center" rowspan="2">'.get_label('Wins').'</td>';
							echo '</tr>';
							echo '<tr class="th darker" align="center"><td width="36">' . get_label('Sum') . '</td><td width="36">' . get_label('Main') . '</td><td width="36">' . get_label('Legacy') . '</td><td width="36">' . get_label('Bonus') . '</td><td width="36">' . get_label('Penlt') . '</td><td width="36">' . get_label('FK') . '</td></tr>';
						}
						
						echo '<tr' . ($number <= 3 ? ' class="top"' : '') . '>';
						echo '<td align="center" class="dark">' . $number . '</td>';
						echo '<td width="50">';
						$event_reg_pic->
							set($player->id, $player->nickname, 0, $player->event_reg_icon, 'e' . $event_id)->
							set($player->id, $player->name, 0, $player->tournament_reg_icon, 't' . $tournament_id)->
							set($player->id, $player->name, 0, $player->club_reg_icon, 'c' . $club_id)->
							set($player->id, $player->name, 0, $player->icon);
						$event_reg_pic->show(ICONS_DIR, false, 50);
						echo '</td><td>' . $player->name . '</td>';
						echo '<td width="50" align="center">';
						if (!is_null($player->club_id) && $player->club_id > 0)
						{
							$club_pic->set($player->club_id, $player->club_name, $player->club_flags, $player->club_icon);
							$club_pic->show(ICONS_DIR, false, 40);
						}
						echo '</td>';
						
						echo '<td align="center" class="dark">' . format_score($player->points) . '</td>';
						echo '<td align="center">' . format_score($player->main_points) . '</td>';
						echo '<td align="center">' . format_score($player->legacy_points) . '</td>';
						echo '<td align="center">' . format_score($player->extra_points) . '</td>';
						echo '<td align="center">' . format_score($player->penalty_points) . '</td>';
						echo '<td align="center">' . format_score($player->night1_points) . '</td>';
						echo '<td align="center">' . $player->games_count . '</td>';
						echo '<td align="center">' . $player->wins . '</td>';
						
						echo '</tr>';
					}
					echo '</table></td>';
				}
				echo '</tr></table>';
			}
			echo '</body>';
		}
	}
}
catch (Exception $e)
{
	echo $e->getMessage();
	Exc::log($e);
}
?>

<script>
setTimeout(function() { window.location.replace(document.URL); }, <?php echo $refr * 1000; ?>);
</script>
