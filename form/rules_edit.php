<?php

require_once '../include/session.php';
require_once '../include/security.php';
require_once '../include/rules.php';

initiate_session();

function show_rules_select($club_id, $rules_code)
{
	global $_lang;
	
	$club_rules_code = null;
	$club_name = null;
	if ($club_id != null)
	{
		list ($club_rules_code, $club_name) = Db::record(get_label('club'), 'SELECT c.rules, n.name FROM clubs c JOIN names n ON n.id = c.name_id AND (n.langs & '.$_lang.') <> 0 WHERE c.id = ?', $club_id);
	}
	
	$found = false;
	
	$all_rules = get_available_rules($club_id, $club_name, $club_rules_code, $rules_code);
	$r = new stdClass();
	$r->rules = $rules_code;
	$r->name = get_label('Custom...');
	$all_rules[] = $r;
	
	echo '<select id="form-rules" onchange="rulesChanged()">';
	foreach ($all_rules as $r)
	{
		if (show_option($r->rules, $rules_code, $r->name))
		{
			$rules_code = '';
		}
	}
	echo '</select>';
}

try
{
	$create = isset($_REQUEST['create']);
	$club_id = 0;
	if (isset($_REQUEST['club_id']))
	{
		$club_id = (int)$_REQUEST['club_id'];
	}
	
	$demo_game = null;
	$event_id = 0;
	if (isset($_REQUEST['event_id']))
	{
		$event_id = (int)$_REQUEST['event_id'];
		if ($event_id > 0)
		{
			$table_num = 0;
			if (isset($_REQUEST['table']))
			{
				$table_num = (int)$_REQUEST['table'];
			}
			
			$game_num = 0;
			if (isset($_REQUEST['game']))
			{
				$game_num = (int)$_REQUEST['game'];
			}
		}
		else if (isset($_SESSION['demogame']))
		{
			$demo_game = $_SESSION['demogame']->game;
		}
	}
	
	$tournament_id = 0;
	if (isset($_REQUEST['tournament_id']))
	{
		$tournament_id = (int)$_REQUEST['tournament_id'];
	}
	
	$league_id = 0;
	if (isset($_REQUEST['league_id']))
	{
		$league_id = (int)$_REQUEST['league_id'];
	}
	
	$rules_id = 0;
	if (isset($_REQUEST['rules_id']))
	{
		$rules_id = $_REQUEST['rules_id'];
	}

	$last_rule = 0;
	if (isset($_SESSION['last_edited_rule']))
	{
		$last_rule = (int)$_SESSION['last_edited_rule'];
	}

	$rules_filter = 'null';
	if ($rules_id > 0)
	{
		// Named rules of a club or of the site. Those of a league are a filter, edited in
		// form/league_rules_edit.php. The default rules of the site have no name, and keep it.
		list($club_id, $league_id, $rules_code, $name_id, $rules_name) = Db::record(get_label('rules'), 'SELECT r.club_id, r.league_id, r.rules, r.name_id, n.name FROM rules r LEFT OUTER JOIN names n ON n.id = r.name_id AND (n.langs & '.$_lang.') <> 0 WHERE r.id = ?', $rules_id);
		if ($league_id != NULL)
		{
			throw new FatalExc(get_label('Unknown [0]', get_label('rules')));
		}
		if ($club_id != NULL)
		{
			check_permissions(PERMISSION_CLUB_MANAGER | PERMISSION_CLUB_REFEREE, $club_id);
		}
		else
		{
			check_permissions(PERMISSION_ADMIN);
		}
		$has_name = !is_null($name_id);
		if (!$has_name)
		{
			$rules_name = get_label('[default]');
		}

		dialog_title(get_label('Edit [0]', get_label('rules [0]', $rules_name)));
?>
		<script>
		function commit(onSuccess)
		{
			var params =
			{
				op: 'change'
				, rules_id: <?php echo $rules_id; ?>
				, rules: rulesCode
			};
<?php if ($has_name) { ?>
			nameControl.fillRequest(params);
<?php } ?>
			json.post("api/ops/rules.php", params, onSuccess);
		}
		</script>
<?php
		echo '<table class="transp" width="100%"><tr><td>';
		if ($has_name)
		{
			echo '<p>';
			Names::show_control(new Names($name_id, get_label('Rules name')));
			echo '</p>';
		}
		echo '<p>';
		show_rules_select($club_id, $rules_code);
		echo '</p></td></tr>';
	}
	else if ($event_id > 0)
	{
		if ($table_num > 0 && $game_num > 0)
		{
			list($club_id, $tournament_id, $rules_code, $game, $rules_name, $tournament_name) = Db::record(get_label('game'), 
				'SELECT e.club_id, e.tournament_id, e.rules, g.game, ne.name, nt.name'.
				' FROM current_games g'.
				' JOIN events e ON e.id = g.event_id'.
				' JOIN names ne ON ne.id = e.name_id AND (ne.langs & '.$_lang.') <> 0'.
				' LEFT OUTER JOIN tournaments t ON t.id = e.tournament_id'.
				' LEFT OUTER JOIN names nt ON nt.id = t.name_id AND (nt.langs & '.$_lang.') <> 0'.
				' WHERE g.event_id = ? AND table_num = ? AND game_num = ?', $event_id, $table_num, $game_num);
			$game = json_decode($game);
			if (isset($game->clubId))
			{
				$club_id = $game->clubId;
			}
			if (isset($game->eventId))
			{
				$event_id = $game->eventId;
			}
			if (isset($game->tournamentId))
			{
				$tournament_id = $game->tournamentId;
			}
			if (isset($game->rules))
			{
				$rules_code = upgrade_rules_code($game->rules);
			}
			
			if ($tournament_name != null)
			{
				$rules_name = $tournament_name . ' - ' . $rules_name;
			}
			$rules_name .= ' ' . get_label('Table [0] / Game [1]', $table_num, $game_num);
?>			
			<script>
			function commit(onSuccess)
			{
				let text = '<p><?php echo get_label('Also use these rules:'); ?></p><table class="transp">';
<?php
				if ($tournament_id != null)
				{
?>
					text += '<tr><td><input type="checkbox" id="form-tournament" checked></td><td><label for="form-tournament"><?php echo get_label('in the tournament'); ?></label></td></tr>';
<?php
				}
				else
				{
?>
					text += '<tr><td><input type="checkbox" id="form-event" checked></td><td><label for="form-event"><?php echo get_label('in the event'); ?></label></td></tr>';
<?php
				}
?>
				text += '<tr><td><input type="checkbox" id="form-club"></td><td><label for="form-club"><?php echo get_label('in the club'); ?></label></td></tr></table>';
	
				dlg.okCancel(text, null, 360, function()
				{
					let flags = 0;
					if ($('#form-event').attr("checked"))
						flags |= <?php echo UPDATE_FLAG_EVENT; ?>;
					if ($('#form-club').attr("checked"))
						flags |= <?php echo UPDATE_FLAG_CLUB; ?>;
<?php
					if ($tournament_id != null)
					{
?>
						if ($('#form-tournament').attr("checked"))
							flags |= <?php echo UPDATE_FLAG_TOURNAMENT; ?>;
<?php
					}
?>
					var params =
					{
						op: 'rules'
						, event_id: <?php echo $event_id; ?>
						, table_num: <?php echo $table_num; ?>
						, game_num: <?php echo $game_num; ?>
						, rules_code: rulesCode
						, update_flags: flags
					};
					json.post("api/ops/game.php", params, onSuccess);
				});
			}
			</script>
<?php
		}
		else
		{
			list($club_id, $tournament_id, $rules_code, $rules_name) = Db::record(get_label('event'), 'SELECT e.club_id, e.tournament_id, e.rules, n.name FROM events e JOIN names n ON n.id = e.name_id AND (n.langs & '.$_lang.') <> 0 WHERE e.id = ?', $event_id);
			
?>
			<script>
			function commit(onSuccess)
			{
				let text = '<p><?php echo get_label('Also use these rules:'); ?></p><table class="transp">';
<?php
				if ($tournament_id != null)
				{
?>
					text += '<tr><td><input type="checkbox" id="form-tournament"></td><td><label for="form-tournament"><?php echo get_label('in the tournament'); ?></label></td></tr>';
<?php
				}
?>
				text += '<tr><td><input type="checkbox" id="form-club"></td><td><label for="form-club"><?php echo get_label('in the club'); ?></label></td></tr></table>';
	
				dlg.okCancel(text, null, 360, function()
				{
					let flags = 0;
					if ($('#form-club').attr("checked"))
						flags |= <?php echo UPDATE_FLAG_CLUB; ?>;
<?php
					if ($tournament_id != null)
					{
?>
						if ($('#form-tournament').attr("checked"))
							flags |= <?php echo UPDATE_FLAG_TOURNAMENT; ?>;
<?php
					}
?>
					var params =
					{
						op: 'change'
						, event_id: <?php echo $event_id; ?>
						, rules_code: rulesCode
						, update_flags: flags
					};
					json.post("api/ops/event.php", params, onSuccess);
				});
			}
			</script>
<?php
		}
		if (is_null($tournament_id))
		{
			$tournament_id = 0;
			check_permissions(PERMISSION_CLUB_MANAGER | PERMISSION_CLUB_REFEREE | PERMISSION_EVENT_MANAGER | PERMISSION_EVENT_REFEREE, $club_id, $event_id);
		}
		else
		{
			check_permissions(PERMISSION_CLUB_MANAGER | PERMISSION_CLUB_REFEREE | PERMISSION_EVENT_MANAGER | PERMISSION_EVENT_REFEREE | PERMISSION_TOURNAMENT_MANAGER | PERMISSION_TOURNAMENT_REFEREE, $club_id, $event_id, $tournament_id);
		}
		
		dialog_title(get_label('Edit [0]', get_label('rules for [0]', $rules_name)));
		echo '<table class="transp" width="100%"><tr><td><h3>';
		show_rules_select($club_id, $rules_code);
		echo '</h3><br></td></tr>';
	}
	else if ($demo_game)
	{
		$club_id = $demo_game->clubId;
		$rules_code = upgrade_rules_code($demo_game->rules);
		$rules_name = get_label('Demo');
		
?>			
			<script>
			function commit(onSuccess)
			{
				var params =
				{
					op: 'rules'
					, event_id: 0
					, rules_code: rulesCode
				};
				json.post("api/ops/game.php", params, onSuccess);
			}
			</script>
<?php
		
		dialog_title(get_label('Edit [0]', get_label('rules for [0]', $rules_name)));
		echo '<table class="transp" width="100%"><tr><td><h3>';
		show_rules_select($club_id, $rules_code);
		echo '</h3><br></td></tr>';
	}
	else if ($tournament_id > 0)
	{
		list($club_id, $rules_code, $rules_name) = Db::record(get_label('rules'), 'SELECT t.club_id, t.rules, n.name FROM tournaments t JOIN names n ON n.id = t.name_id AND (n.langs & '.$_lang.') <> 0 WHERE t.id = ?', $tournament_id);
		check_permissions(PERMISSION_CLUB_MANAGER | PERMISSION_CLUB_REFEREE | PERMISSION_TOURNAMENT_MANAGER | PERMISSION_TOURNAMENT_REFEREE, $club_id, $tournament_id);

		dialog_title(get_label('Edit [0]', get_label('rules for [0]', $rules_name)));
		
?>
			<script>
			function commit(onSuccess)
			{
				let text = '<p><?php echo get_label('Also use these rules:'); ?></p><table class="transp">';
				text += '<tr><td><input type="checkbox" id="form-club"></td><td><label for="form-club"><?php echo get_label('in the club'); ?></label></td></tr></table>';
	
				dlg.okCancel(text, null, 360, function()
				{
					let flags = 0;
					if ($('#form-club').attr("checked"))
						flags |= <?php echo UPDATE_FLAG_CLUB; ?>;
					var params =
					{
						op: 'change'
						, tournament_id: <?php echo $tournament_id; ?>
						, rules_code: rulesCode
						, update_flags: flags
					};
					json.post("api/ops/tournament.php", params, onSuccess);
				});
			}
			</script>
<?php
		echo '<table class="transp" width="100%"><tr><td><h3>';
		show_rules_select($club_id, $rules_code);
		echo '</h3><br></td></tr>';
	}
	else if ($create)
	{
		// New rules of a club, or of the site when there is no club. They start as the
		// default rules of their owner.
		if ($club_id > 0)
		{
			list($rules_code, $rules_name) = Db::record(get_label('club'), 'SELECT c.rules, n.name FROM clubs c JOIN names n ON n.id = c.name_id AND (n.langs & '.$_lang.') <> 0 WHERE c.id = ?', $club_id);
			check_permissions(PERMISSION_CLUB_MANAGER | PERMISSION_CLUB_REFEREE, $club_id);
		}
		else
		{
			check_permissions(PERMISSION_ADMIN);
			$rules_code = get_site_rules();
			$rules_name = PRODUCT_NAME;
		}
		
		dialog_title(get_label('Create [0]', get_label('rules for [0]', $rules_name)));
?>
		<script>
		function commit(onSuccess)
		{
			var params =
			{
				op: 'create'
<?php if ($club_id > 0) { ?>
				, club_id: <?php echo $club_id; ?>
<?php } ?>
				, rules: rulesCode
			};
			nameControl.fillRequest(params);
			json.post("api/ops/rules.php", params, onSuccess);
		}
		</script>
<?php
		echo '<table class="transp" width="100%"><tr><td>';
		echo '<p>';
		Names::show_control(new Names(0, get_label('Rules name'), NULL, 0, NULL, 'name', false));
		echo '</p><p>';
		show_rules_select($club_id > 0 ? $club_id : null, $rules_code);
		echo '</p></td></tr>';
	}
	else if ($club_id <= 0)
	{
		throw new Exc(get_label('Unknown [0]', get_label('club')));
	}
	else
	{
		list($rules_code, $rules_name) = Db::record(get_label('club'), 'SELECT c.rules, n.name FROM clubs c JOIN names n ON n.id = c.name_id AND (n.langs & '.$_lang.') <> 0 WHERE c.id = ?', $club_id);
		check_permissions(PERMISSION_CLUB_MANAGER | PERMISSION_CLUB_REFEREE, $club_id);
		
		dialog_title(get_label('Edit [0]', get_label('rules for [0]', $rules_name)));
?>
		<script>
		function commit(onSuccess)
		{
			var params =
			{
				op: 'change'
				, club_id: <?php echo $club_id; ?>
				, rules: rulesCode
			};
			json.post("api/ops/rules.php", params, onSuccess);
		}
		</script>
<?php
		// The default rules of the club can start from any of the rules the club has.
		echo '<table class="transp" width="100%"><tr><td><p>';
		show_rules_select($club_id, $rules_code);
		echo '</p></td></tr>';
	}
	
	echo '<tr><td><span id="form-rules-edit"></span></td></tr>';
	
	echo '</table><script>';
	
	$rules = include '../include/languages/' . get_lang_code($_lang) . '/rules.php';
	$rules_array = array();
	// The options are shown in the order of the rules, and the last field of each is its place in the rules code.
	foreach (get_rule_options_order() as $i)
	{
		$option = $_rules_options[$i];
		$paragraph = $option[RULE_OPTION_PARAGRAPH];
		$item = $option[RULE_OPTION_ITEM];
		$rule = $rules[$paragraph][RULE_PARAGRAPH_ITEMS][$item];
		$rules_array[] = array($rule[RULE_ITEM_NAME], ($paragraph + 1) . '.' . ($item + 1), $rule[RULE_ITEM_OPTIONS], $rule[RULE_ITEM_OPTIONS_SHORT], $option[RULE_OPTION_NAME], $option[RULE_OPTION_VALUES], $i);
	}
	echo "\nvar rulesOptions = " . json_encode($rules_array) . ";\n";
	
?>	
	var rulesCode = "<?php echo $rules_code; ?>";
	var rulesFilter = <?php echo $rules_filter; ?>;
	var currentRule = <?php echo $last_rule; ?>;
	
	function rulesChanged()
	{
		rulesCode = $('#form-rules').val();
		showRule(currentRule);
	}

	function getRule(ruleNum)
	{
		return rulesCode.substr(rulesOptions[ruleNum][6], 1);
	}

	function setRule(ruleNum, value)
	{
		var pos = rulesOptions[ruleNum][6];
		rulesCode = rulesCode.substr(0, pos) + value + rulesCode.substr(pos + 1);
		$('#form-full-text').html('<p>' + rulesOptions[ruleNum][1] + '. ' + rulesOptions[ruleNum][2][value] + '</p>');
		if ($('#form-rules').length > 0)
		{
			$('#form-rules option:last').val(rulesCode);
			$('#form-rules').val(rulesCode);
		}
	}
	
	function isRuleAllowed(ruleNum, value)
	{
		if (rulesFilter == null)
			return true;
		
		var ruleName = rulesOptions[ruleNum][4];
		var ruleValue = rulesOptions[ruleNum][5][value];
		var rule = rulesFilter[ruleName];
		if (typeof rule == "object")
		{
			for (var i = 0; i < rule.length; ++i)
				if (rule[i] == ruleValue)
					return true;
			return rule.length <= 0;
		}
		return typeof rule == "undefined" || rule == ruleValue;
	}
	
	function isRuleConfigurable(ruleNum)
	{
		if (rulesFilter == null)
			return true;
		
		var ruleName = rulesOptions[ruleNum][4];
		var rule = rulesFilter[ruleName];
		return typeof rule == "undefined" || (typeof rule == "object" && rule.length != 1);
	}		
		
	function showRule(ruleNum)
	{
		if (currentRule != ruleNum)
		{
			currentRule = ruleNum;
			json.post("api/ops/rules.php", 
			{
				op: 'set_last_rule',
				rule: currentRule
			});
		}
		
		var html = '<table class="bordered" width="100%"><tr class="bordered"><td class="bordered" width="300" valign="top" style="vertical-align: top">';
		var prev = -1;
		var next = -1;
		for (i = 0; i < rulesOptions.length; ++i)
		{
			if (!isRuleConfigurable(i))
			{
				if (i == ruleNum)
				{
					++ruleNum;
				}
				continue;
			}
			
			if (i == ruleNum)
			{
				html += '<p><strong>' + rulesOptions[i][1] + ". " + rulesOptions[i][0] + "</strong></p>";
			}
			else
			{
				html += '<p><a href="javascript:showRule(' + i + ')"> ' + rulesOptions[i][1] + ". " + rulesOptions[i][0] + "</a></p>";
				if (i < ruleNum)
				{
					prev = i;
				}
				else if (next < 0 && i > ruleNum)
				{
					next = i;
				}
			}
		}
		
		if (ruleNum < rulesOptions.length)
		{
			var curOp = getRule(ruleNum);
			var op = rulesOptions[ruleNum];
			var ops = op[3];
			
			html += '</td><td valign="top" style="vertical-align: top"><table width="100%"><tr><td align="left" width="32">';
			if (prev >= 0)
			{
				html += '<button class="icon" onclick="showRule(' + prev + ')">' + siteIcon('chev-l') + '</button>';
			}
			html += '</td><td><b>' + op[1] + ". " + op[0] + '</b></td><td align="right">';
			if (next >= 0)
			{
				html += '<button class="icon" onclick="showRule(' + next + ')">' + siteIcon('chev-r') + '</button>';
			}
			html += '</td></tr>';
			
			for (i = 0; i < ops.length; ++i)
			{
				if (isRuleAllowed(ruleNum, i))
				{
					html += '<tr><td align="center" valign="center"><input name="rb" type="radio" id="form-rb-' + i + '" onclick="setRule(' + ruleNum + ', ' + i + ')"';
					if (curOp == i)
					{
						html += ' checked';
					}
					html += '><td colspan="2"><p><label for="form-rb-' + i + '"><b>' + ops[i] + '</b></label></p></td></tr><tr><td></td><td style="padding-left:10pt;">' + op[2][i] + "</td></tr>";
				}
			}
			html += '</table>';
		}
		else
		{
			html += "<?php echo get_label('[0] does not allow custom rules.', $rules_name); ?>";
		}
		html += "</td></tr></table>";
		$('#form-rules-edit').html(html);
	}
	
	showRule(currentRule);
	</script>
<?php
	echo '<ok>';
}
catch (Exception $e)
{
	Exc::log($e);
	echo '<error=' . $e->getMessage() . '>';
}

?>