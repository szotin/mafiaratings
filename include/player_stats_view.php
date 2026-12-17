<?php

require_once __DIR__ . '/player_stats.php';

// The stats of a player drawn: user_stats.php, and the stats tab of tournament_player.php, event_player.php
// and series_player.php. Every number is counted only in the games where it was entered (see player_stats.php);
// when these are fewer than all the games, the card says how many they are.

function ps_percent($n, $d)
{
	if ($d <= 0)
	{
		return 0;
	}
	return $n * 100.0 / $d;
}

function ps_format_percent($p)
{
	return number_format($p, 1) . '%';
}

// A count: whole for a player, with a decimal for an average player; the thousands set apart, as everywhere.
function ps_num($n)
{
	if (abs($n - round($n)) < 0.05)
	{
		return number_format(round($n));
	}
	return number_format($n, 1);
}

// $count, when given, is what the card counts with its word ("28,000 players"): then the header always says it is
// so much in so many games, not only when these are fewer than all.
function ps_card_begin($title, $games = NULL, $total = NULL, $class = '', $count = NULL)
{
	echo '<section class="ps-card' . ($class == '' ? '' : ' ' . $class) . '"><header><h3>' . $title . '</h3>';
	if (!is_null($count) && $games > 0)
	{
		echo '<span class="ps-of">' . ps_in_games($count, $games, $total) . '</span>';
	}
	else if (!is_null($games) && $games > 0 && $games < $total)
	{
		echo '<span class="ps-of" title="' . get_label('Only the games where this was entered are counted.') . '">' . get_label('[0] of [1] games', ps_num($games), ps_num($total)) . '</span>';
	}
	echo '</header>';
}

function ps_card_end()
{
	echo '</section>';
}

// One bar split in parts, and what they are under it. $parts: array(array(class, count, label), ...)
function ps_stack($caption, $parts)
{
	$total = 0;
	foreach ($parts as $part)
	{
		$total += $part[1];
	}

	echo '<div class="ps-block">';
	if (!empty($caption))
	{
		echo '<div class="ps-cap">' . $caption . '</div>';
	}
	echo '<div class="ps-stack">';
	foreach ($parts as $part)
	{
		list($class, $count, $label) = $part;
		if ($count > 0)
		{
			$p = ps_percent($count, $total);
			echo '<i class="' . $class . '" style="flex:' . $count . '" title="' . $label . ': ' . ps_num($count) . ' (' . ps_format_percent($p) . ')">' . ($p >= 9 ? round($p) . '%' : '') . '</i>';
		}
	}
	echo '</div><div class="ps-legend">';
	foreach ($parts as $part)
	{
		list($class, $count, $label) = $part;
		echo '<span><i class="' . $class . '"></i>' . $label . ' <b>' . ps_num($count) . '</b> <small>' . ps_format_percent(ps_percent($count, $total)) . '</small></span>';
	}
	echo '</div></div>';
}

function ps_ring($percent, $value, $caption)
{
	echo '<div class="ps-ring" style="--p:' . round($percent, 1) . '"><b>' . $value . '</b><small>' . $caption . '</small></div>';
}

function ps_tile($value, $label, $sub = '')
{
	echo '<div class="ps-tile"><b>' . $value . '</b><span>' . $label . '</span>';
	if (!empty($sub))
	{
		echo '<small>' . $sub . '</small>';
	}
	echo '</div>';
}

// A line: what it is, a bar, and the value. $width is how long the bar is, in percent; the value by default.
function ps_meter($label, $value, $sub, $width, $class = '')
{
	$width = max(0, min(100, $width));
	echo '<div class="ps-m"><span class="ps-m-l">' . $label . '</span>';
	echo '<span class="ps-m-t"><i' . ($class == '' ? '' : ' class="' . $class . '"') . ' style="width:' . round($width, 1) . '%"></i></span>';
	echo '<span class="ps-m-v"><b>' . $value . '</b>';
	if (!empty($sub))
	{
		echo '<small>' . $sub . '</small>';
	}
	echo '</span></div>';
}

// A number with the word it counts: $one for exactly one ('[0] player'), otherwise $many ('[0] players') with
// the form of the word as the context - "~one" for 21, "~few" for 22, "~many" for 25 - since Russian and
// Ukrainian say each differently and English, which has no translation to cut it from, says them all the same.
function ps_counted($n, $one, $many)
{
	$s = ps_num($n);
	if (abs($n - round($n)) >= 0.05)
	{
		return get_label($many . '~many', $s); // an average: "12.5 игр"
	}
	$n = round($n);
	if ($n == 1)
	{
		return get_label($one, $s);
	}
	$tens = $n % 100;
	if ($n % 10 == 1 && $tens != 11)
	{
		return get_label($many . '~one', $s);
	}
	if ($n % 10 >= 2 && $n % 10 <= 4 && ($tens < 12 || $tens > 14))
	{
		return get_label($many . '~few', $s);
	}
	return get_label($many . '~many', $s);
}

// So much in so many games, as "24,639 in 2,823 games". When these games are fewer than $total, the hint says
// only they are counted.
function ps_in_games($count, $games, $total)
{
	$s = $count . ' ' . ps_counted($games, 'in [0] game', 'in [0] games');
	if ($games < $total)
	{
		$s = '<span title="' . get_label('Only the games where this was entered are counted.') . '">' . $s . '</span>';
	}
	return $s;
}

// What a value per game is made of: all of it in so many games.
function ps_per_game_sub($count, $games, $total)
{
	return get_label('per game') . '<br>' . ps_in_games(ps_num($count), $games, $total);
}

// A share of votes: $n of the $d votes.
function ps_vote_share($label, $n, $d)
{
	if ($d <= 0)
	{
		return;
	}
	$p = ps_percent($n, $d);
	ps_meter($label, ps_format_percent($p), get_label('[0] of [1] votes', ps_num($n), ps_num($d)), $p);
}

// How the votings for killing all went - the voting a split ends with: of the votes in them, how many were
// for killing all, in round 0, with four left and in the other rounds, apart. Only
// the votings that were entered count: in many games they were not. Not shown when there was no such voting.
function ps_kill_all_card($votes0, $yes0, $votes, $yes, $votes4, $yes4)
{
	if ($votes0 + $votes <= 0)
	{
		return;
	}
	ps_card_begin(get_label('Voting for killing all'));
	echo '<div class="ps-block">';
	ps_vote_share(get_label('For killing all in round 0'), $yes0, $votes0);
	ps_vote_share(get_label('For killing all with four left'), $yes4, $votes4);
	ps_vote_share(get_label('For killing all in other rounds'), $yes, $votes);
	echo '</div>';
	ps_card_end();
}

// A share of players: $n of the $d players.
function ps_players_share($label, $n, $d)
{
	if ($d <= 0)
	{
		return;
	}
	$p = ps_percent($n, $d);
	ps_meter($label, ps_format_percent($p), get_label('[0] of [1] players', ps_num($n), ps_num($d)), $p);
}

// A share: $n games of the $d where it was entered.
function ps_share($label, $n, $d)
{
	if ($d <= 0)
	{
		return; // not entered in any of the games: nothing to show
	}
	$p = ps_percent($n, $d);
	ps_meter($label, ps_format_percent($p), get_label('[0] of [1] games', ps_num($n), ps_num($d)), $p);
}

// A count over a column: short enough not to run into the next one.
function ps_short($n)
{
	if ($n >= 10000)
	{
		return round($n / 1000) . 'k';
	}
	if ($n >= 1000)
	{
		return number_format($n / 1000, 1) . 'k';
	}
	return ps_num($n);
}

// Columns, each split in parts. $columns: array(array(label, array(array(class, count, title), ...)), ...)
function ps_columns($caption, $columns)
{
	$max = 0;
	foreach ($columns as $column)
	{
		$total = 0;
		foreach ($column[1] as $part)
		{
			$total += $part[1];
		}
		$max = max($max, $total);
	}

	echo '<div class="ps-block">';
	if (!empty($caption))
	{
		echo '<div class="ps-cap">' . $caption . '</div>';
	}
	// Where there are many, a phone stands the numbers over them on end - see site.css.
	echo '<div class="ps-cols' . (count($columns) > 10 ? ' ps-cols-many' : '') . '">';
	foreach ($columns as $column)
	{
		list($label, $parts) = $column;
		$total = 0;
		foreach ($parts as $part)
		{
			$total += $part[1];
		}
		echo '<div class="ps-col"><div class="ps-col-area"><div class="ps-col-bar" style="height:' . round(ps_percent($total, $max), 1) . '%">';
		echo '<b>' . ($total > 0 ? ps_short($total) : '') . '</b>';
		foreach ($parts as $part)
		{
			list($class, $count, $title) = $part;
			if ($count > 0)
			{
				echo '<i class="' . $class . '" style="flex:' . $count . '" title="' . $title . '"></i>';
			}
		}
		echo '</div></div><span>' . $label . '</span></div>';
	}
	echo '</div></div>';
}

// Adds the players who left the game in a round to $rounds, kept for ps_rounds(). Returns how they left it:
// 0 - in the day, 1 - in the night, 2 - in any other way; or -1 if they did not leave it.
function ps_rounds_add(&$rounds, $type, $round, $count)
{
	switch ($type)
	{
		case KILL_TYPE_SURVIVED:
			return -1;
		case KILL_TYPE_DAY:
			$kind = 0;
			$label = get_label('Killed in day') . ' ' . $round;
			break;
		case KILL_TYPE_NIGHT:
			$kind = 1;
			$label = get_label('Killed in night') . ' ' . $round;
			break;
		case KILL_TYPE_WARNINGS:
			$kind = 2;
			$label = get_label('Killed by warnings in round') . ' ' . $round;
			break;
		case KILL_TYPE_TECH_FOULS:
			$kind = 2;
			$label = get_label('Killed by technical fouls in round') . ' ' . $round;
			break;
		case KILL_TYPE_GIVE_UP:
			$kind = 2;
			$label = get_label('Left the game in round') . ' ' . $round;
			break;
		case KILL_TYPE_KICK_OUT:
			$kind = 2;
			$label = get_label('Kicked out in round') . ' ' . $round;
			break;
		case KILL_TYPE_TEAM_KICK_OUT:
			$kind = 2;
			$label = get_label('Made the opposite team win') . ' ' . $round;
			break;
		default:
			$kind = 2;
			$label = get_label('Round') . ' ' . $round;
			break;
	}
	$round = max(0, (int)$round);
	if (!isset($rounds[$round]))
	{
		$rounds[$round] = array(array(0, ''), array(0, ''), array(0, ''));
	}
	$rounds[$round][$kind][0] += $count;
	$rounds[$round][$kind][1] .= ($rounds[$round][$kind][1] == '' ? '' : ', ') . $label . ': ' . ps_num($count);
	return $kind;
}

// When they left the game: a column a round, split into the day, the night and the rest.
function ps_rounds($caption, $rounds)
{
	if (count($rounds) <= 0)
	{
		return;
	}
	$classes = array('ps-c-day', 'ps-c-night', 'ps-c-out');
	$columns = array();
	for ($round = 0; $round <= max(array_keys($rounds)); ++$round)
	{
		$parts = array();
		if (isset($rounds[$round]))
		{
			foreach ($rounds[$round] as $kind => $part)
			{
				$parts[] = array($classes[$kind], $part[0], $part[1]);
			}
		}
		$columns[] = array($round, $parts);
	}
	ps_columns($caption, $columns);
}

// How many mafiosi the legacy of the first killed guessed, out of $total legacies.
// With $close false the block of the meter is left open, for the meters that go on the same list after it.
function ps_legacy($guess3, $guess2, $guess1, $total, $close = true)
{
	ps_stack(get_label('How many mafiosi the legacy guessed'), array(
		array('ps-c-g3', $guess3, get_label('Guessed [0] mafia', 3)),
		array('ps-c-g2', $guess2, get_label('Guessed [0] mafia', 2)),
		array('ps-c-g1', $guess1, get_label('Guessed [0] mafia', 1)),
		array('ps-c-g0', $total - $guess3 - $guess2 - $guess1, get_label('Guessed [0] mafia', 0))));
	$mafs = $guess3 * 3 + $guess2 * 2 + $guess1;
	$p = ps_percent($mafs, $total * 3);
	echo '<div class="ps-block">';
	ps_meter(get_label('Mafia in legacy'), ps_format_percent($p), get_label('[0] of [1]', ps_num($mafs), ps_num($total * 3)), $p, 'ps-c-g3');
	if ($close)
	{
		echo '</div>';
	}
}

// Bars split the same way, one under another, with one legend for all. $legend: array(array(class, label), ...);
// $rows: array(array(label, array(count, ...)), ...), the counts in the order of the legend.
function ps_stack_rows($caption, $legend, $rows)
{
	$totals = array_fill(0, count($legend), 0);
	echo '<div class="ps-block">';
	if (!empty($caption))
	{
		echo '<div class="ps-cap">' . $caption . '</div>';
	}
	echo '<div class="ps-rows">';
	foreach ($rows as $row)
	{
		list($label, $counts) = $row;
		$total = array_sum($counts);
		echo '<span class="ps-rows-l">' . $label . '</span><div class="ps-stack">';
		foreach ($counts as $i => $count)
		{
			$totals[$i] += $count;
			if ($count > 0)
			{
				$p = ps_percent($count, $total);
				echo '<i class="' . $legend[$i][0] . '" style="flex:' . $count . '" title="' . $label . ', ' . $legend[$i][1] . ': ' . ps_num($count) . ' (' . ps_format_percent($p) . ')">' . ($p >= 9 ? round($p) . '%' : '') . '</i>';
			}
		}
		echo '</div>';
	}
	echo '</div><div class="ps-legend">';
	$all = array_sum($totals);
	foreach ($legend as $i => $part)
	{
		echo '<span><i class="' . $part[0] . '"></i>' . $part[1] . ' <b>' . ps_num($totals[$i]) . '</b> <small>' . ps_format_percent(ps_percent($totals[$i], $all)) . '</small></span>';
	}
	echo '</div></div>';
}

function show_player_stats($user_id, $roles, $condition)
{
	$stats = new PlayerStats($user_id, $roles, $condition);
	$games = $stats->games_played;
	if ($games <= 0)
	{
		echo '<p class="empty">' . get_label('No games played.') . '</p>';
		return;
	}

	echo '<div class="ps">';

	// how many, how many won, and the points
	echo '<section class="ps-hero">';
	echo '<div class="ps-total"><b>' . ps_num($games) . '</b><span>' . get_label('Games played') . '</span></div>';
	echo '<div class="ps-win">';
	ps_ring(ps_percent($stats->games_won, $games), ps_format_percent(ps_percent($stats->games_won, $games)), get_label('Wins') . ': ' . ps_num($stats->games_won));
	echo '</div>';
	echo '<div class="ps-tiles">';
	ps_tile(number_format($stats->rating, 2), get_label('Earned rating'), get_label('[0] per game', number_format($stats->rating / $games, 3)));
	// only what the scorings of these games give points for: where there was no best player, nobody was one
	$matters = $user_id > 0 ? stats_scoring_matters($user_id, $condition) : -1;
	if ($matters & SCORING_FLAG_EXTRA_POINTS)
	{
		ps_tile(number_format($stats->bonus, 2), get_label('Bonus points'), get_label('[0] per game', number_format($stats->bonus / $games, 3)));
	}
	if ($matters & SCORING_FLAG_BEST_PLAYER)
	{
		ps_tile(ps_num($stats->best_player), get_label('Best player'), ps_format_percent(ps_percent($stats->best_player, $games)));
	}
	if ($matters & SCORING_FLAG_BEST_MOVE)
	{
		ps_tile(ps_num($stats->best_move), get_label('Best move'), ps_format_percent(ps_percent($stats->best_move, $games)));
	}
	if ($matters & SCORING_FLAG_WORST_MOVE)
	{
		ps_tile(ps_num($stats->worst_move), get_label('Auto-bonus removed'), ps_format_percent(ps_percent($stats->worst_move, $games)));
	}
	echo '</div>';
	echo '</section>';

	echo '<div class="ps-grid">';

	// a card only for what was entered in some of these games: nothing to show of what never was
	if ($stats->voting_games > 0)
	{
		ps_card_begin(get_label('Voting'), $stats->voting_games, $games);
		ps_stack(get_label('Voted against whom'), array(
			array('ps-c-civ', $stats->voted_civil, get_label('Civilians')),
			array('ps-c-maf', $stats->voted_mafia, get_label('Mafiosies')),
			array('ps-c-sher', $stats->voted_sheriff, get_label('Sheriff'))));
		ps_stack(get_label('Who voted against them'), array(
			array('ps-c-civ', $stats->voted_by_civil, get_label('Civilians')),
			array('ps-c-maf', $stats->voted_by_mafia, get_label('Mafiosies')),
			array('ps-c-sher', $stats->voted_by_sheriff, get_label('Sheriff'))));
		// the deciding votes - against the one voted out: how many of all, and how many of them against the blacks
		$votes = $stats->voted_civil + $stats->voted_mafia + $stats->voted_sheriff;
		$out = $stats->out_civil + $stats->out_mafia + $stats->out_sheriff;
		echo '<div class="ps-block">';
		ps_vote_share(get_label('Deciding votes'), $out, $votes);
		ps_vote_share(get_label('Deciding votes against blacks'), $stats->out_mafia, $out);
		echo '</div>';
		ps_card_end();

		// the votes in the critical rounds, where the town loses by voting out a civilian
		$crit = $stats->crit_civil + $stats->crit_mafia + $stats->crit_sheriff;
		if ($crit > 0)
		{
			ps_card_begin(get_label('Votes in critical rounds'));
			ps_stack(get_label('Voted against whom'), array(
				array('ps-c-civ', $stats->crit_civil, get_label('Civilians')),
				array('ps-c-maf', $stats->crit_mafia, get_label('Mafiosies')),
				array('ps-c-sher', $stats->crit_sheriff, get_label('Sheriff'))));
			echo '<div class="ps-block">';
			ps_vote_share(get_label('Votes against blacks'), $stats->crit_mafia, $crit);
			ps_vote_share(get_label('Of all the votes'), $crit, $votes);
			echo '</div>';
			ps_card_end();
		}

		ps_kill_all_card($stats->kill_all_0, $stats->kill_all_yes_0, $stats->kill_all, $stats->kill_all_yes, $stats->kill_all_4, $stats->kill_all_yes_4);
	}

	if ($stats->nominating_games > 0)
	{
		ps_card_begin(get_label('Nominating'), $stats->nominating_games, $games);
		ps_stack(get_label('Nominated whom'), array(
			array('ps-c-civ', $stats->nominated_civil, get_label('Civilians')),
			array('ps-c-maf', $stats->nominated_mafia, get_label('Mafiosies')),
			array('ps-c-sher', $stats->nominated_sheriff, get_label('Sheriff'))));
		ps_stack(get_label('Who nominated them'), array(
			array('ps-c-civ', $stats->nominated_by_civil, get_label('Civilians')),
			array('ps-c-maf', $stats->nominated_by_mafia, get_label('Mafiosies')),
			array('ps-c-sher', $stats->nominated_by_sheriff, get_label('Sheriff'))));
		ps_card_end();
	}

	if ($stats->death_games > 0)
	{
		ps_card_begin(get_label('First night'), $stats->death_games, $games);
		ps_share(get_label('Killed first night'), $stats->killed_first_night, $stats->death_games);
		if ($stats->legacy_games > 0)
		{
			ps_legacy($stats->guess3maf, $stats->guess2maf, $stats->guess1maf, $stats->legacy_games);
		}
		ps_card_end();
	}

	if ($stats->surviving_games > 0)
	{
		ps_card_begin(get_label('Surviving'), $stats->surviving_games, $games);
		// the totals of each kind, and per round: when they left the game, and how
		$survived = 0;
		$kinds = array(0, 0, 0);
		$rounds = array();
		foreach ($stats->surviving as $surviving)
		{
			$kind = ps_rounds_add($rounds, $surviving->type, $surviving->round, $surviving->count);
			if ($kind < 0)
			{
				$survived += $surviving->count;
			}
			else
			{
				$kinds[$kind] += $surviving->count;
			}
		}
		ps_stack(get_label('How the game ended for them'), array(
			array('ps-c-surv', $survived, get_label('Survived to the end')),
			array('ps-c-day', $kinds[0], get_label('Killed in day')),
			array('ps-c-night', $kinds[1], get_label('Killed in night')),
			array('ps-c-out', $kinds[2], get_label('Other'))));
		ps_rounds(get_label('When they left the game, by rounds'), $rounds);
		ps_card_end();
	}

	if ($roles == POINTS_BLACK || $roles == POINTS_MAFIA || $roles == POINTS_DON)
	{
		$mafia_stats = new MafiaStats($user_id, $roles, $condition);
		$shooters = array(
			array(get_label('3 mafia shooters'), $mafia_stats->shots3_ok, $mafia_stats->shots3_miss, $mafia_stats->shots3_fail),
			array(get_label('2 mafia shooters'), $mafia_stats->shots2_ok, $mafia_stats->shots2_miss, 0),
			array(get_label('Single shooter'), $mafia_stats->shots1_ok, $mafia_stats->shots1_miss, 0));
		$nights = 0;
		foreach ($shooters as $shooter)
		{
			$nights += $shooter[1] + $shooter[2];
		}
		if ($nights > 0)
		{
			ps_card_begin(get_label('Mafia shooting'), $mafia_stats->games_played, $games);
			foreach ($shooters as $shooter)
			{
				list($label, $ok, $miss, $fail) = $shooter;
				$count = $ok + $miss;
				if ($count > 0)
				{
					$p = ps_percent($ok, $count);
					$sub = get_label('[0] of [1] nights', ps_num($ok), ps_num($count));
					if ($fail > 0)
					{
						$sub .= ' &middot; ' . get_label('guilty in [0] misses', ps_num($fail));
					}
					ps_meter($label, ps_format_percent($p), $sub, $p, 'ps-c-maf');
				}
			}
			ps_card_end();
		}
	}

	if ($roles == POINTS_SHERIFF)
	{
		$sheriff_stats = new SheriffStats($user_id, $condition);
		if ($sheriff_stats->games_played > 0)
		{
			ps_card_begin(get_label('Sheriff stats'), $sheriff_stats->games_played, $games);
			ps_stack(get_label('Checks'), array(
				array('ps-c-civ', $sheriff_stats->civil_found, get_label('Red checks')),
				array('ps-c-maf', $sheriff_stats->mafia_found, get_label('Black checks'))));
			echo '<div class="ps-block ps-tiles">';
			ps_tile(number_format($sheriff_stats->civil_found / $sheriff_stats->games_played, 2), get_label('Red checks'), get_label('per game'));
			ps_tile(number_format($sheriff_stats->mafia_found / $sheriff_stats->games_played, 2), get_label('Black checks'), get_label('per game'));
			echo '</div>';
			ps_card_end();
		}
	}

	if ($roles == POINTS_DON)
	{
		$don_stats = new DonStats($user_id, $condition);
		if ($don_stats->found_games + $stats->don_check_games + $don_stats->arranged_games + $stats->death_games > 0)
		{
			ps_card_begin(get_label('Don stats'));
			ps_share(get_label('Sheriff found'), $don_stats->sheriff_found, $don_stats->found_games);
			ps_share(get_label('Sheriff found first night'), $stats->sheriff_found_first_night, $stats->don_check_games);
			ps_share(get_label('Sheriff arranged'), $don_stats->sheriff_arranged, $don_stats->arranged_games);
			ps_share(get_label('Sheriff killed first night'), $stats->sheriff_killed_first_night, $stats->death_games);
			ps_card_end();
		}
	}

	if ($stats->warning_games + $stats->tech_foul_games + $stats->arrangement_games + $stats->don_check_games + $stats->sheriff_check_games > 0)
	{
		ps_card_begin(get_label('Miscellaneous'));
		if ($stats->warning_games > 0)
		{
			$per_game = $stats->warnings / $stats->warning_games;
			// four warnings remove a player, so a full bar is four a game
			ps_meter(get_label('Warnings'), number_format($per_game, 2), ps_per_game_sub($stats->warnings, $stats->warning_games, $games), $per_game * 25);
		}
		if ($stats->tech_foul_games > 0)
		{
			$per_game = $stats->tech_fouls / $stats->tech_foul_games;
			// two technical fouls remove a player, so a full bar is two a game
			ps_meter(get_label('Technical fouls'), number_format($per_game, 2), ps_per_game_sub($stats->tech_fouls, $stats->tech_foul_games, $games), $per_game * 50);
		}
		ps_share(get_label('Arranged by mafia'), $stats->arranged, $stats->arrangement_games);
		ps_share(get_label('Checked by don'), $stats->checked_by_don, $stats->don_check_games);
		ps_share(get_label('Checked by sheriff'), $stats->checked_by_sheriff, $stats->sheriff_check_games);
		ps_card_end();
	}

	echo '</div></div>';
}

?>
