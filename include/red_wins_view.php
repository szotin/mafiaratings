<?php

require_once __DIR__ . '/general_stats_view.php';
require_once __DIR__ . '/red_wins.php';

// The red wins: how often the town wins after what may decide a game - see game_situations() in red_wins.php -
// against how often it wins at all. red_wins.php and the pages of an address, a club, an event, a league, a
// series and a tournament, each with its $condition on the games as g.

// A line of the page: the town won $won of the $games with the situation, and $average percent of all the games,
// which is the mark on the bar; how far from it is said under the value.
function rw_meter($label, $won, $games, $average)
{
	if ($games <= 0)
	{
		return;
	}
	$p = ps_percent($won, $games);
	$d = round($p - $average, 1);
	$delta = ($d > 0 ? '+' : ($d < 0 ? '−' : '±')) . number_format(abs($d), 1) . '%';
	echo '<div class="ps-m rw-m"><span class="ps-m-l">' . $label . '</span>';
	echo '<span class="ps-m-t"><i style="width:' . round(max(0, min(100, $p)), 1) . '%"></i><em style="left:' . round(max(0, min(100, $average)), 1) . '%"></em></span>';
	echo '<span class="ps-m-v"><b>' . ps_format_percent($p) . '</b>';
	echo '<small class="rw-d' . ($d > 0 ? ' rw-up' : ($d < 0 ? ' rw-down' : '')) . '" title="' . get_label('Against the town wins in all the games') . '">' . $delta . '</small>';
	echo '<small>' . get_label('[0] of [1] games', ps_num($won), ps_num($games)) . '</small>';
	echo '</span></div>';
}

function show_red_wins($condition, $games_url)
{
	$finished = ' FROM games g WHERE (g.flags & ' . GAME_FLAG_CANCELED . ') = 0 AND g.result > 0';

	// the games, and the ones of them with the deaths entered: the situations are known only for these
	$bits = array(
		SITUATION_BROKEN_0_RED, SITUATION_BROKEN_0_BLACK, SITUATION_KILLED_0_REDS, SITUATION_KILLED_0_MIXED, SITUATION_KILLED_0_BLACKS,
		SITUATION_SHERIFF_NIGHT_1, SITUATION_SELF_NIGHT_1, SITUATION_SELF_LATER, SITUATION_MISS_NIGHT_1, SITUATION_MISS_LATER,
		SITUATION_OUT_9_CIVILIAN, SITUATION_OUT_9_BLACK, SITUATION_OUT_9_SHERIFF, SITUATION_KILLED_3_AT_9,
		SITUATION_KILLED_4, SITUATION_KILLED_2_AT_4);
	$sql = 'SELECT COUNT(*), IFNULL(SUM(g.result = ' . GAME_RESULT_TOWN . '), 0), IFNULL(SUM(g.result = ' . GAME_RESULT_MAFIA . '), 0), ' .
		'IFNULL(SUM(g.situations IS NOT NULL), 0), IFNULL(SUM(g.situations IS NOT NULL AND g.result = ' . GAME_RESULT_TOWN . '), 0)';
	foreach ($bits as $bit)
	{
		$sql .= ', IFNULL(SUM((g.situations & ' . $bit . ') <> 0), 0), IFNULL(SUM((g.situations & ' . $bit . ') <> 0 AND g.result = ' . GAME_RESULT_TOWN . '), 0)';
	}
	$row = Db::record(get_label('game'), $sql . $finished, $condition);
	list($games, $town, $mafia, $known, $known_town) = $row;
	if ($games <= 0)
	{
		echo '<p class="empty">' . get_label('No games played.') . '</p>';
		return;
	}
	$s = array();
	foreach ($bits as $i => $bit)
	{
		$s[$bit] = array((int)$row[5 + $i * 2 + 1], (int)$row[5 + $i * 2]);
	}

	// the situations are compared with the town wins in the games where they are known
	$average = ps_percent($known_town, $known);

	echo '<div class="ps">';

	echo '<section class="ps-hero">';
	echo '<div class="ps-total"><b><a href="' . $games_url . '">' . number_format($games) . '</a></b><span>' . get_label('Games played') . '</span></div>';
	echo '<div class="ps-win">';
	ps_ring(ps_percent($town, $games), ps_format_percent(ps_percent($town, $games)), get_label('Town wins') . ': ' . number_format($town));
	echo '</div>';
	echo '<div class="ps-tiles">';
	ps_tile(number_format($mafia), get_label('Mafia wins'), ps_format_percent(ps_percent($mafia, $games)));
	if ($games > $mafia + $town)
	{
		$tie = $games - $mafia - $town;
		ps_tile(number_format($tie), get_label('Ties'), ps_format_percent(ps_percent($tie, $games)));
	}
	echo '</div>';
	echo '</section>';

	if ($known <= 0)
	{
		echo '</div>';
		return;
	}
	echo '<p class="rw-note">' . get_label('How often the town wins after each of these. The mark on a bar is the town wins in all the games: [0].', ps_format_percent($average)) . '</p>';

	echo '<div class="ps-grid">';

	$cards = array(
		array(get_label('Round 0'), array(
			array(get_label('Broken on a red player'), SITUATION_BROKEN_0_RED),
			array(get_label('Broken on a black player'), SITUATION_BROKEN_0_BLACK),
			array(get_label('Two reds killed all'), SITUATION_KILLED_0_REDS),
			array(get_label('A red and a black killed all'), SITUATION_KILLED_0_MIXED),
			array(get_label('Two blacks killed all'), SITUATION_KILLED_0_BLACKS))),
		array(get_label('Night shooting'), array(
			array(get_label('Sheriff killed first night'), SITUATION_SHERIFF_NIGHT_1),
			array(get_label('Self-shot in the first night'), SITUATION_SELF_NIGHT_1),
			array(get_label('Self-shot in a later night'), SITUATION_SELF_LATER),
			array(get_label('Miss in the first night'), SITUATION_MISS_NIGHT_1),
			array(get_label('Miss in a later night'), SITUATION_MISS_LATER))),
		array(get_label('Nine at the table'), array(
			array(get_label('A civilian voted out'), SITUATION_OUT_9_CIVILIAN),
			array(get_label('A black player voted out'), SITUATION_OUT_9_BLACK),
			array(get_label('The sheriff voted out'), SITUATION_OUT_9_SHERIFF),
			array(get_label('Three killed all'), SITUATION_KILLED_3_AT_9))),
		array(get_label('Killing all'), array(
			array(get_label('Four killed all, in any round'), SITUATION_KILLED_4),
			array(get_label('Two killed all with four at the table'), SITUATION_KILLED_2_AT_4))));

	foreach ($cards as $card)
	{
		list($title, $lines) = $card;
		$count = 0;
		foreach ($lines as $line)
		{
			$count += $s[$line[1]][1];
		}
		if ($count <= 0)
		{
			continue;
		}
		ps_card_begin($title, $known, $games);
		echo '<div class="ps-block">';
		foreach ($lines as $line)
		{
			list($won, $with) = $s[$line[1]];
			rw_meter($line[0], $won, $with, $average);
		}
		echo '</div>';
		ps_card_end();
	}

	echo '</div>';
	echo '</div>';
}

?>
