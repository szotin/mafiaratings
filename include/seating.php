<?php

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/json.php';

define('SEATING_MAX_PLAYERS_OPTIMIZATIONS', 1000000);
define('SEATING_MAX_NUMBERS_OPTIMIZATIONS', 1000000);

// Keeping players from the tables of the referees they are kept apart from - see
// SeatingDef::applyTableRestrictions() and seating_keep_from_tables().
//
// How many times the order of the tables is looked for, each time with the games taken in
// another sequence; and what a game at a forbidden table costs while it is - more than any
// difference in how the players are spread over the tables, so that fewer such games always
// wins.
define('SEATING_TABLE_ORDER_ATTEMPTS', 10);
define('SEATING_TABLE_ORDER_VIOLATION', 1000000);
// How many moves the search that follows is given, and how long it may take at the very most.
// It is the moves that bound it: the number is the same every time, so a round is seated the
// same way however busy the server is. The seconds are for a server that has all but stopped,
// and are not there to be reached - thirty thousand moves take a fifth of one.
define('SEATING_KEEP_FROM_TABLES_MOVES', 30000);
define('SEATING_KEEP_FROM_TABLES_SECONDS', 2);

define('PAIR_POLICY_SEPARATE', 0);
define('PAIR_POLICY_AVOID', 1);
define('PAIR_POLICY_WELCOME', 2);
define('PAIR_POLICY_NOTHING', 3);

function get_pair_policy_name($policy)
{
	switch ($policy)
	{
	case PAIR_POLICY_SEPARATE:
		return get_label('Separate players.');
		break;
	case PAIR_POLICY_AVOID:
		return get_label('Reduce number of games together but do not separate completely.');
		break;
	case PAIR_POLICY_NOTHING:
		return get_label('As usual. No separation.');
		break;
	case PAIR_POLICY_WELCOME:
		return get_label('Increase number of games together.');
		break;
	}
	return '';
}

// Returns array of pair objects for all pairs affecting this tournament,
// applying priority rules: tournament_pairs > club_pairs > league_pairs > pairs.
// For conflicts between multiple leagues, the one with smaller abs(policy) wins.
// Each returned object has:
//   user1_id, user1_name, user1_icon, user1_tournament_icon, user1_club_icon
//   user2_id, user2_name, user2_icon, user2_tournament_icon, user2_club_icon
//   policy, source (display string)
// The pairs a tournament must keep apart, as [user1_id, user2_id] with user1_id < user2_id.
//
// Same four sources and the same priority order as get_tournament_pairs(), but without the names
// and flags that only the UI needs. Those come from a join filtered by language, which silently
// drops a pair whose players have no name in the language asked for - harmless on a page that is
// being rendered in that language, wrong here, where this runs from the updater with no language
// chosen and every rule matters.
//
// Unlike get_tournament_pairs() this is not restricted to the tournament's registrations: a
// seating extracted from a played tournament is matched against the people who actually played,
// and the caller drops any pair it cannot place.
function get_tournament_separate_pairs($tournament_id, $club_id)
{
	// [key => [policy, priority]], highest priority wins, as in get_tournament_pairs().
	$policies = array();
	$add = function($u1, $u2, $policy, $priority) use (&$policies)
	{
		$u1 = (int)$u1;
		$u2 = (int)$u2;
		if ($u1 == $u2)
		{
			return;
		}
		$key = min($u1, $u2) . '_' . max($u1, $u2);
		if (!isset($policies[$key]) || $priority > $policies[$key][1])
		{
			$policies[$key] = array((int)$policy, $priority);
		}
	};

	// Priority 0: global pairs.
	$query = new DbQuery('SELECT user1_id, user2_id, policy FROM pairs');
	while ($row = $query->next())
	{
		$add($row[0], $row[1], $row[2], 0);
	}

	// Priority 1: pairs of every league this tournament runs a series for.
	$query = new DbQuery(
		'SELECT p.user1_id, p.user2_id, p.policy FROM league_pairs p'.
		' WHERE p.league_id IN (SELECT s.league_id FROM series_tournaments st'.
		' JOIN series s ON s.id = st.series_id WHERE st.tournament_id = ?)',
		$tournament_id);
	while ($row = $query->next())
	{
		$add($row[0], $row[1], $row[2], 1);
	}

	// Priority 2: pairs of the club running it.
	if ((int)$club_id > 0)
	{
		$query = new DbQuery('SELECT user1_id, user2_id, policy FROM club_pairs WHERE club_id = ?', $club_id);
		while ($row = $query->next())
		{
			$add($row[0], $row[1], $row[2], 2);
		}
	}

	// Priority 3: the tournament's own pairs.
	$query = new DbQuery('SELECT user1_id, user2_id, policy FROM tournament_pairs WHERE tournament_id = ?', $tournament_id);
	while ($row = $query->next())
	{
		$add($row[0], $row[1], $row[2], 3);
	}

	$result = array();
	foreach ($policies as $key => $p)
	{
		if ($p[0] == PAIR_POLICY_SEPARATE)
		{
			list($u1, $u2) = explode('_', $key);
			$result[] = array((int)$u1, (int)$u2);
		}
	}
	return $result;
}

function get_tournament_pairs($tournament_id, $club_id, $lang, $accepted_only = false)
{
	$players_list = '';
	$delim = '';
	$accepted_filter = $accepted_only ? ' AND (flags & ' . USER_TOURNAMENT_FLAG_NOT_ACCEPTED . ') = 0' : '';
	$query = new DbQuery('SELECT user_id FROM tournament_regs WHERE tournament_id = ?' . $accepted_filter, $tournament_id);
	while ($row = $query->next())
	{
		$players_list .= $delim . (int)$row[0];
		$delim = ',';
	}

	if (empty($players_list))
	{
		return array();
	}

	// $pairs_map: key = "user1_id_user2_id" => stdClass with all pair fields + priority
	$pairs_map = array();

	$add_pair = function($row, $priority, $source) use (&$pairs_map)
	{
		list ($user1_id, $user1_name, $user1_icon, $user1_tournament_icon, $user1_club_icon,
		      $user2_id, $user2_name, $user2_icon, $user2_tournament_icon, $user2_club_icon,
		      $policy) = $row;
		$key = $user1_id . '_' . $user2_id;
		if (isset($pairs_map[$key]))
		{
			$existing = $pairs_map[$key];
			if ($priority > $existing->priority)
			{
				$existing->policy = (int)$policy;
				$existing->priority = $priority;
				$existing->source = $source;
			}
			else if ($priority == $existing->priority && abs((int)$policy) < abs($existing->policy))
			{
				// League conflict: prefer smaller absolute policy value
				$existing->policy = (int)$policy;
				$existing->source = $source;
			}
		}
		else
		{
			$pair = new stdClass();
			$pair->user1_id = (int)$user1_id;
			$pair->user1_name = $user1_name;
			$pair->user1_icon = is_null($user1_icon) ? NULL : (int)$user1_icon;
			$pair->user1_tournament_icon = is_null($user1_tournament_icon) ? NULL : (int)$user1_tournament_icon;
			$pair->user1_club_icon = is_null($user1_club_icon) ? NULL : (int)$user1_club_icon;
			$pair->user2_id = (int)$user2_id;
			$pair->user2_name = $user2_name;
			$pair->user2_icon = is_null($user2_icon) ? NULL : (int)$user2_icon;
			$pair->user2_tournament_icon = is_null($user2_tournament_icon) ? NULL : (int)$user2_tournament_icon;
			$pair->user2_club_icon = is_null($user2_club_icon) ? NULL : (int)$user2_club_icon;
			$pair->policy = (int)$policy;
			$pair->priority = $priority;
			$pair->source = $source;
			$pairs_map[$key] = $pair;
		}
	};

	// Priority 0: global pairs
	$query = new DbQuery(
		'SELECT u1.id, nu1.name, u1.icon, tu1.icon, cu1.icon,' .
		' u2.id, nu2.name, u2.icon, tu2.icon, cu2.icon, p.policy' .
		' FROM pairs p' .
		' JOIN users u1 ON u1.id = p.user1_id' .
		' JOIN users u2 ON u2.id = p.user2_id' .
		' JOIN names nu1 ON nu1.id = u1.name_id AND (nu1.langs & ' . $lang . ') <> 0' .
		' JOIN names nu2 ON nu2.id = u2.name_id AND (nu2.langs & ' . $lang . ') <> 0' .
		' LEFT OUTER JOIN tournament_regs tu1 ON tu1.user_id = u1.id AND tu1.tournament_id = ?' .
		' LEFT OUTER JOIN tournament_regs tu2 ON tu2.user_id = u2.id AND tu2.tournament_id = ?' .
		' LEFT OUTER JOIN club_regs cu1 ON cu1.user_id = u1.id AND cu1.club_id = ?' .
		' LEFT OUTER JOIN club_regs cu2 ON cu2.user_id = u2.id AND cu2.club_id = ?' .
		' WHERE u1.id IN (' . $players_list . ') AND u2.id IN (' . $players_list . ')',
		$tournament_id, $tournament_id, $club_id, $club_id);
	while ($row = $query->next())
	{
		$add_pair($row, 0, get_label('Global'));
	}

	// Priority 1: league pairs (multiple leagues possible; conflict resolved by min abs(policy))
	$query = new DbQuery(
		'SELECT u1.id, nu1.name, u1.icon, tu1.icon, cu1.icon,' .
		' u2.id, nu2.name, u2.icon, tu2.icon, cu2.icon, p.policy, nl.name' .
		' FROM league_pairs p' .
		' JOIN leagues l ON l.id = p.league_id' .
		' JOIN names nl ON nl.id = l.name_id AND (nl.langs & ' . $lang . ') <> 0' .
		' JOIN users u1 ON u1.id = p.user1_id' .
		' JOIN users u2 ON u2.id = p.user2_id' .
		' JOIN names nu1 ON nu1.id = u1.name_id AND (nu1.langs & ' . $lang . ') <> 0' .
		' JOIN names nu2 ON nu2.id = u2.name_id AND (nu2.langs & ' . $lang . ') <> 0' .
		' LEFT OUTER JOIN tournament_regs tu1 ON tu1.user_id = u1.id AND tu1.tournament_id = ?' .
		' LEFT OUTER JOIN tournament_regs tu2 ON tu2.user_id = u2.id AND tu2.tournament_id = ?' .
		' LEFT OUTER JOIN club_regs cu1 ON cu1.user_id = u1.id AND cu1.club_id = ?' .
		' LEFT OUTER JOIN club_regs cu2 ON cu2.user_id = u2.id AND cu2.club_id = ?' .
		' WHERE u1.id IN (' . $players_list . ') AND u2.id IN (' . $players_list . ')' .
		' AND l.id IN (SELECT s.league_id FROM series_tournaments st JOIN series s ON s.id = st.series_id WHERE st.tournament_id = ?)',
		$tournament_id, $tournament_id, $club_id, $club_id, $tournament_id);
	while ($row = $query->next())
	{
		$add_pair($row, 1, $row[11]);
	}

	// Priority 2: club pairs
	$query = new DbQuery(
		'SELECT u1.id, nu1.name, u1.icon, tu1.icon, cu1.icon,' .
		' u2.id, nu2.name, u2.icon, tu2.icon, cu2.icon, p.policy, nc.name' .
		' FROM club_pairs p' .
		' JOIN clubs c ON c.id = p.club_id' .
		' JOIN names nc ON nc.id = c.name_id AND (nc.langs & ' . $lang . ') <> 0' .
		' JOIN users u1 ON u1.id = p.user1_id' .
		' JOIN users u2 ON u2.id = p.user2_id' .
		' JOIN names nu1 ON nu1.id = u1.name_id AND (nu1.langs & ' . $lang . ') <> 0' .
		' JOIN names nu2 ON nu2.id = u2.name_id AND (nu2.langs & ' . $lang . ') <> 0' .
		' LEFT OUTER JOIN tournament_regs tu1 ON tu1.user_id = u1.id AND tu1.tournament_id = ?' .
		' LEFT OUTER JOIN tournament_regs tu2 ON tu2.user_id = u2.id AND tu2.tournament_id = ?' .
		' LEFT OUTER JOIN club_regs cu1 ON cu1.user_id = u1.id AND cu1.club_id = ?' .
		' LEFT OUTER JOIN club_regs cu2 ON cu2.user_id = u2.id AND cu2.club_id = ?' .
		' WHERE u1.id IN (' . $players_list . ') AND u2.id IN (' . $players_list . ')' .
		' AND c.id = ?',
		$tournament_id, $tournament_id, $club_id, $club_id, $club_id);
	while ($row = $query->next())
	{
		$add_pair($row, 2, $row[11]);
	}

	// Priority 3: tournament pairs (highest priority)
	$query = new DbQuery(
		'SELECT u1.id, nu1.name, u1.icon, tu1.icon, cu1.icon,' .
		' u2.id, nu2.name, u2.icon, tu2.icon, cu2.icon, p.policy' .
		' FROM tournament_pairs p' .
		' JOIN users u1 ON u1.id = p.user1_id' .
		' JOIN users u2 ON u2.id = p.user2_id' .
		' JOIN names nu1 ON nu1.id = u1.name_id AND (nu1.langs & ' . $lang . ') <> 0' .
		' JOIN names nu2 ON nu2.id = u2.name_id AND (nu2.langs & ' . $lang . ') <> 0' .
		' LEFT OUTER JOIN tournament_regs tu1 ON tu1.user_id = u1.id AND tu1.tournament_id = p.tournament_id' .
		' LEFT OUTER JOIN tournament_regs tu2 ON tu2.user_id = u2.id AND tu2.tournament_id = p.tournament_id' .
		' LEFT OUTER JOIN club_regs cu1 ON cu1.user_id = u1.id AND cu1.club_id = ?' .
		' LEFT OUTER JOIN club_regs cu2 ON cu2.user_id = u2.id AND cu2.club_id = ?' .
		' WHERE p.tournament_id = ?',
		$club_id, $club_id, $tournament_id);
	while ($row = $query->next())
	{
		$add_pair($row, 3, get_label('In this tournament'));
	}

	$result = array_values(array_filter($pairs_map, function($pair) { return $pair->policy != PAIR_POLICY_NOTHING; }));
	// Order by both user ids. Sorting by user1_id alone left pairs that share user1_id in the
	// fill order of $pairs_map, which comes from four queries (pairs, league_pairs, club_pairs,
	// tournament_pairs) that have no ORDER BY, so it shifted whenever rows were added or edited.
	// SeatingDef::normalizeRestrictions() derives its player renumbering from this order, so an
	// unstable order produced a different seating hash for an unchanged set of rules.
	usort($result, function($a, $b)
	{
		if ($a->user1_id != $b->user1_id)
		{
			return $a->user1_id - $b->user1_id;
		}
		return $a->user2_id - $b->user2_id;
	});
	return $result;
}

// Splits a seating hash into its parts. Returns an object with players, tables, games,
// team_size and restrictions (the leftover segments, ready for format_seating_restrictions).
// Use this rather than slicing explode('_', $hash) by hand: the team size sits between the
// games and the restrictions, and older hashes written before it existed do not have it, so a
// fixed offset is right for one of the two and wrong for the other.
// The quality bar both seating pages show, with the button that optimizes the very measure the
// bar is about - the user is looking at the seat numbers, so the button improves the seat
// numbers. $hash is what gets optimized; pass null for $hash or false for $can_optimize to draw
// the bar alone. $note is shown under it, for saying things the bare percentage does not, like
// that a seating this new has not been optimized at all yet.
// $event_id is the event this seating belongs to, or null on a page looking at a seating on its
// own. It does two jobs: with $has_better_version it offers to pull the improved canonical
// seating into the event, and otherwise it lets an optimization run that finds something better
// put the result into the event straight away.
function show_seating_quality_bar($percent, $task, $hash, $can_optimize, $note = '', $event_id = null, $has_better_version = false)
{
	$pct = round($percent);
	echo '<p><div style="display:flex;align-items:center;gap:8px;">';
	echo '<span style="white-space:nowrap;">' . get_label('Quality') . ':</span>';
	echo '<div style="position:relative;flex:1;height:24px;line-height:24px;overflow:hidden;border-radius:8px;">';
	echo '<img id="opt-fill-' . $task . '" src="images/red_dot.png" style="position:absolute;left:0;top:0;width:' . $pct . '%;height:24px;opacity:0.6;">';
	echo '<img id="opt-rest-' . $task . '" src="images/black_dot.png" style="position:absolute;left:' . $pct . '%;top:0;width:' . (100 - $pct) . '%;height:24px;opacity:0.6;">';
	echo '<b id="opt-pct-' . $task . '" style="position:absolute;left:0;top:0;width:100%;text-align:center;color:white;">' . $pct . '%</b>';
	echo '</div>';
	if ($can_optimize && $has_better_version && !is_null($event_id))
	{
		// An improved seating is already waiting, so taking it is the thing to do here -
		// optimizing again would only redo work that is done.
		$confirm = addslashes(get_label('Apply the improved seating? Players will be seated anew.'));
		echo '<button onclick="mr.updateEventSeating(' . (int)$event_id . ', \'' . $confirm . '\')">' . get_label('Update seating') . '</button>';
	}
	else if ($can_optimize && !is_null($hash) && $pct < 100)
	{
		// The event id goes along so that a run which finds something better can put it into the
		// event straight away. Optimizing improves the canonical seating, which the event only
		// holds a copy of, so without this the tournament would go on using the old one until
		// somebody noticed and pressed a button.
		$apply_to = is_null($event_id) ? 'null' : (int)$event_id;
		echo '<button id="opt-btn-' . $task . '" onclick="mr.optimizeSeating(\'' . addslashes($task) . '\', \'' . addslashes($hash) . '\', ' . $apply_to . ')">' . get_label('Optimize') . '</button>';
	}
	echo '</div>';
	echo '<div id="opt-msg-' . $task . '" style="color:#666;font-size:90%;">' . $note . '</div>';
	echo '</p>';
}

// The texts mr.optimizeSeating() puts on the page while it works. It runs in the browser and has
// no way to reach get_label(), so the page hands them over.
function show_seating_optimizer_labels()
{
	echo '<script>mr.seatingOptLabels = {';
	// The generic title is the fallback, and it is not decoration: the warning about a similar
	// seating calls mr.optimizeSeating(null, ...), with no task to name.
	echo 'title: ' . json_encode(get_label('Optimizing seating')) . ',';
	echo 'titles: {'.
		'players: ' . json_encode(get_label('Optimizing players')) . ',' .
		'numbers: ' . json_encode(get_label('Optimizing numbers')) . ',' .
		'tables: ' . json_encode(get_label('Optimizing tables')) . ',' .
		'mixing: ' . json_encode(get_label('Optimizing neighbours')) .
	'},';
	// What the offer to optimize says. These carry what the "a new seating was made" message used
	// to say before it was folded in here - there is no sense telling the user the same thing in
	// two dialogs in a row, and what they want to know at that moment is whether to wait for the
	// background optimizer or spend ten minutes now.
	echo 'offer: ' . json_encode(get_label('This seating has not been optimized yet. Optimize it now? It takes about ten minutes, and this page has to stay open.')) . ',';
	echo 'offers: {'.
		'new: ' . json_encode(get_label('We do not have a seating arrangement for this configuration, so we have generated a very basic one.<p>The background optimizer will improve it over the next few hours. Or we can optimize it right now: that takes about ten minutes, and this page has to stay open.</p><p>Optimize it now?</p>')) . ',' .
		'similar: ' . json_encode(get_label('We have found a similar but not exactly the same seating arrangement. It is pretty good, but we can do better.<p>The background optimizer will improve it over the next few hours. Or we can optimize it right now: that takes about ten minutes, and this page has to stay open.</p><p>Optimize it now?</p>')) .
	'},';
	echo 'done: ' . json_encode(get_label('Nothing left to improve')) . ',';
	echo 'failed: ' . json_encode(get_label('Could not optimize: the seating was not found')) . ',';
	echo 'enough: ' . json_encode(get_label('Finished')) . ',';
	echo 'stopped: ' . json_encode(get_label('Stopped at pass [0] of [1].')) . ',';
	echo 'found: ' . json_encode(get_label('Better seatings found: [0]')) . ',';
	echo 'stopping: ' . json_encode(get_label('Stopping after this pass...')) . ',';
	echo 'stop: ' . json_encode(get_label('Stop')) . ',';
	echo 'close: ' . json_encode(get_label('Close')) . ',';
	echo 'applying: ' . json_encode(get_label('Applying the new seating to the tournament...')) . ',';
	echo 'applied: ' . json_encode(get_label('Done. The new seating is now used by the tournament.')) . ',';
	echo 'applyFailed: ' . json_encode(get_label('The seating was improved, but applying it to the tournament failed.'));
	echo '};</script>';
}

// Quality of a stored seating as the percentages the pages show: how far each score is from the
// worst one still considered acceptable, as a number from 0 (no better than the worst) to 100
// (nothing left to improve). players and tables come back null where the measure says nothing -
// a ten player seating has only one way to seat everyone, and tables mean nothing below three.
// Kept in one place so seating.php, tournament_seating.php and the api all agree.
function seating_quality($hash, $players_score, $numbers_score, $tables_score)
{
	$parts = seating_hash_parts($hash);
	$percent = function($score, $worst)
	{
		if ($worst <= 0)
		{
			return 100.0;
		}
		return (1 - min(max($score / $worst, 0), 1)) * 100;
	};

	$result = new stdClass();
	$result->players = ($parts->players > 10)
		? $percent($players_score, SeatingDef::worst_acceptable_players_score($parts->players, $parts->tables, $parts->games))
		: null;
	$result->numbers = $percent($numbers_score, SeatingDef::worst_acceptable_numbers_score($parts->players, $parts->tables, $parts->games));
	$result->tables = ($parts->tables >= 2)
		? $percent($tables_score, SeatingDef::worst_acceptable_tables_score($parts->players, $parts->tables, $parts->games))
		: null;
	return $result;
}

function seating_hash_parts($hash)
{
	$parts = explode('_', $hash);
	$result = new stdClass();
	$result->players      = isset($parts[0]) ? (int)$parts[0] : 0;
	$result->tables       = isset($parts[1]) ? (int)$parts[1] : 0;
	$result->games        = isset($parts[2]) ? (int)$parts[2] : 0;
	$result->team_size    = 1;
	$first = 3;
	if (count($parts) > 3 && ctype_digit($parts[3]))
	{
		$result->team_size = max(1, (int)$parts[3]);
		$first = 4;
	}
	$result->restrictions = array_slice($parts, $first);
	return $result;
}

function format_seating_restrictions($parts)
{
	if (empty($parts))
	{
		return '';
	}
	$groups = array();
	foreach ($parts as $part)
	{
		$players = array();
		$tokens = explode(':', $part);
		foreach ($tokens as $token)
		{
			if (strpos($token, '-') !== false)
			{
				list($from, $to) = explode('-', $token, 2);
				for ($i = (int)$from; $i <= (int)$to; $i++)
				{
					$players[] = $i;
				}
			}
			else
			{
				$players[] = (int)$token;
			}
		}
		$groups[] = '(' . implode(', ', $players) . ')';
	}
	return implode(' &nbsp; ', $groups);
}

function _generate_next_restriction_group_level($players, $groups = null)
{
	$next = array();
	if ($groups == null)
	{
		$k = array_keys($players);
		sort($k);
		foreach ($k as $n1)
		{
			foreach ($players[$n1] as $n2)
			{
				if ($n2 > $n1)
				{
					$next[] = array($n1, $n2);
				}
			}
		}
	}
	else if (count($groups) > 0)
	{
		$last = count($groups[0]) - 1;
		foreach ($groups as $g)
		{
			$n1 = $g[$last];
			foreach ($players[$n1] as $n2)
			{
				if ($n2 > $n1)
				{
					$belongs = true;
					foreach ($g as $n3)
					{
						if (array_search($n2, $players[$n3], true) === false)
						{
							$belongs = false;
						}
					}
					if ($belongs)
					{
						$new_g = $g;
						$new_g[] = $n2;
						$next[] = $new_g;
					}
				}
			}
		}
	}
	if (count($next) == 0)
	{
		$next = null;
	}
	return $next;
}

// Assigns every player a "color" describing the shape of the restriction graph around them,
// by color refinement (1-dimensional Weisfeiler-Leman): start from the number of players each
// one must be kept apart from, then repeatedly replace a color by the pair (own color, sorted
// colors of the neighbours) until the partition stops getting finer. The result depends only
// on the graph, never on the player indices, so SeatingDef::normalizeRestrictions() can use it
// to break ties in a way that survives a change of registration order.
// $restrictions_by_player maps a player index to the list of players they must not meet.
function _refine_player_colors($restrictions_by_player)
{
	$colors = array();
	foreach ($restrictions_by_player as $player => $neighbours)
	{
		$colors[$player] = count($neighbours);
	}

	$distinct_count = count(array_unique($colors));
	$rounds = count($colors);
	for ($round = 0; $round < $rounds; ++$round)
	{
		$signatures = array();
		foreach ($restrictions_by_player as $player => $neighbours)
		{
			$neighbour_colors = array();
			foreach ($neighbours as $neighbour)
			{
				$neighbour_colors[] = $colors[$neighbour];
			}
			sort($neighbour_colors, SORT_NUMERIC);
			$signatures[$player] = $colors[$player] . '|' . implode(',', $neighbour_colors);
		}

		// Renumber the signatures to small integers, ordered so that the numbering itself
		// stays reproducible from one run to the next.
		$distinct = array_unique(array_values($signatures));
		sort($distinct, SORT_STRING);
		$rank = array_flip($distinct);

		$new_colors = array();
		foreach ($signatures as $player => $signature)
		{
			$new_colors[$player] = $rank[$signature];
		}
		$colors = $new_colors;

		$new_distinct_count = count($distinct);
		if ($new_distinct_count == $distinct_count)
		{
			break;
		}
		$distinct_count = $new_distinct_count;
	}
	return $colors;
}

function _find_longest_groups($players)
{
	$groups = _generate_next_restriction_group_level($players);
	if ($groups != null)
	{
		while (($next = _generate_next_restriction_group_level($players, $groups)) != null)
		{
			$groups = $next;
		}
	}
	// _generate_next_restriction_group_level() signals "nothing left" with null. Normalize that
	// to an empty array: the caller counts the result, and while PHP 7 silently treated
	// count(null) as 0, PHP 8 throws a TypeError, which killed the whole request.
	return is_array($groups) ? $groups : array();
}

class SeatingDef
{
	public $hash;
	public $players;
	public $tables;
	public $games;
	// Number of players per team. 1 means an individual tournament. When it is greater, the
	// players are divided into teams by position - with a team size of 3, players 0,1,2 are one
	// team, 3,4,5 the next, and so on - and teammates must never share a table. Those pairs are
	// added to $restrictions in teamRestrictions(), so everything downstream (the optimizers,
	// satisfiesRestrictions, the scores) treats them as ordinary restrictions and needs no
	// changes. The hash records the team size instead of listing the pairs, which keeps it
	// short: a 30 player team-of-3 tournament has 30 teammate pairs that would otherwise be
	// spelled out and would overflow the 255 character limit.
	public $teamSize;
	// Who is on a team with whom, in the numbering this object currently uses. Read from a hash
	// the teams are the positional blocks the hash means. Built from a caller's numbers they are
	// whatever the caller passes, because a tournament's teammates sit at whatever registration
	// positions they happen to have. normalizeRestrictions() is what moves each team onto a
	// block of its own, and that is what lets the hash record just the size.
	public $teams;
	public $restrictions;

	function __construct($hash, $tables = 0, $games = 0, $restrictions = null, $team_size = 1, $teams = null)
	{
		$this->teamSize = max(1, (int)$team_size);
		$this->teams = array();
		if (is_object($hash))
		{
			// Copy constructor: accepts a SeatingDef object and clones its values.
			$this->hash         = $hash->hash;
			$this->players      = $hash->players;
			$this->tables       = $hash->tables;
			$this->games        = $hash->games;
			$this->teamSize     = $hash->teamSize;
			$this->teams        = $hash->teams;
			$this->restrictions = $hash->restrictions;
		}
		else if (is_array($hash))
		{
			// Build from a 3D seating array [round][table][seat] with player numbers 0..(players-1).
			// Counts tables, games per player and players, and keeps whichever of the caller's
			// restrictions this seating bears out.
			$seating = $hash;

			$this->tables = 0;
			$total_seats  = 0;
			$max_player   = -1;
			foreach ($seating as $round)
			{
				if (is_null($round) || empty($round)) continue;
				if ($this->tables == 0)
				{
					$this->tables = count($round);
				}
				foreach ($round as $table)
				{
					if (is_null($table)) continue;
					$total_seats += count($table);
					foreach ($table as $p)
					{
						if ((int)$p > $max_player)
						{
							$max_player = (int)$p;
						}
					}
				}
			}
			$this->players = $max_player + 1;
			// games = games-per-player = total seats / players.
			// 0 indicates an invalid seating (unequal play, or tables × 10 > players which is
			// physically impossible since a player can occupy only one table per round).
			$this->games = (
				$this->players > 0 &&
				$total_seats % $this->players === 0 &&
				$this->tables * 10 <= $this->players
			)
				? (int)($total_seats / $this->players)
				: 0;

			// Which restrictions this seating bears out.
			//
			// A seating cannot say why two players never met - a rule kept them apart, or the
			// draw simply never put them together - so it used to be read the other way round,
			// with every pair that never met turned into a restriction. That invented rules
			// wholesale: in a 10-player single-table seating every pair meets, but at 80 players
			// over 6 tables most pairs never meet, and the hash ended up asserting thousands of
			// separations nobody ever asked for.
			//
			// The rules are now supplied by the caller, which knows them: they are the separate
			// pairs of the tournament this seating came from, plus the global, league and club
			// ones. The seating is only asked to confirm each one. A pair that did share a table
			// is dropped rather than recorded - a rule added after the tournament was played
			// cannot be a rule the seating was built under.
			$met = array();
			foreach ($seating as $round)
			{
				if (is_null($round)) continue;
				foreach ($round as $table)
				{
					if (is_null($table)) continue;
					$g = array_values((array)$table);
					$n = count($g);
					for ($a = 0; $a < $n; ++$a)
					{
						for ($b = $a + 1; $b < $n; ++$b)
						{
							$lo = min((int)$g[$a], (int)$g[$b]);
							$hi = max((int)$g[$a], (int)$g[$b]);
							$met[$lo . '_' . $hi] = true;
						}
					}
				}
			}

			$this->restrictions = array();
			if (is_array($restrictions) && $this->players >= 12)
			{
				foreach ($restrictions as $pair)
				{
					$pair = array_values((array)$pair);
					if (count($pair) != 2)
					{
						continue;
					}
					$lo = min((int)$pair[0], (int)$pair[1]);
					$hi = max((int)$pair[0], (int)$pair[1]);
					if ($lo < 0 || $hi >= $this->players || $lo == $hi)
					{
						continue;
					}
					if (!isset($met[$lo . '_' . $hi]))
					{
						$this->restrictions[] = array($lo, $hi);
					}
				}
			}

			// A seating on its own cannot say which of the pairs that never met are teammates
			// and which merely happened not to meet, so the caller passes the teams in when it
			// knows them - extraction does, because it reads them from the tournament. With them
			// the hash records the team size instead of listing every teammate pair.
			if ($this->teamSize > 1 && is_array($teams))
			{
				$usable = array();
				foreach ($teams as $members)
				{
					if (count($members) == $this->teamSize)
					{
						$usable[] = array_values($members);
					}
				}
				if (count($usable) * $this->teamSize == $this->players)
				{
					$this->teams = $usable;
					$this->addTeamRestrictions();
				}
				else
				{
					$this->teamSize = 1;
					$this->teams = array();
				}
			}
			else
			{
				$this->teamSize = 1;
				$this->teams = array();
			}

			$this->generateHash();
		}
		else if (is_numeric($hash))
		{
			$this->players = (int)$hash;
			$this->tables = (int)$tables;
			$this->games = (int)$games;
			if ($restrictions == null || $this->players < 12)
			{
				$this->restrictions = array();
			}
			else
			{
				$this->restrictions = $restrictions;
			}
			// Only whole teams of exactly teamSize can be placed on the hash's equal blocks, and
			// only if they fill the field exactly. Anything else is not describable that way, so
			// drop back to an individual seating and let the caller spell the pairs out.
			if ($this->teamSize > 1)
			{
				$usable = array();
				if (is_array($teams))
				{
					foreach ($teams as $members)
					{
						if (count($members) == $this->teamSize)
						{
							$usable[] = array_values($members);
						}
					}
				}
				if (empty($usable))
				{
					$this->teams = $this->positionalTeams();
				}
				else if (count($usable) * $this->teamSize == $this->players)
				{
					$this->teams = $usable;
				}
				else
				{
					$this->teamSize = 1;
					$this->teams = array();
				}
			}
			$this->addTeamRestrictions();
			$this->generateHash();
		}
		else
		{
			$this->hash = $hash;
			$this->restrictions = array();
			$parts = explode('_', $hash);
			if (count($parts) < 3)
			{
				$this->players = 0;
				$this->tables = 0;
				$this->games = 0;
			}
			else
			{
				$this->players      = (int)$parts[0];
				$this->tables       = (int)$parts[1];
				$this->games        = (int)$parts[2];
				// The fourth field is the team size. Hashes written before team sizes existed
				// have no such field, and they are still readable: a restriction segment always
				// holds at least two players and so always contains ':' or '-', while the team
				// size is a bare number, which tells the two apart with no ambiguity. A hash
				// without it describes an individual tournament, which is a team size of 1.
				$first_restriction = 3;
				if (count($parts) > 3 && ctype_digit($parts[3]))
				{
					$this->teamSize = max(1, (int)$parts[3]);
					$first_restriction = 4;
				}
				else
				{
					$this->teamSize = 1;
				}
				if ($this->players >= 12)
				{
					for ($i = $first_restriction; $i < count($parts); ++$i)
					{
						$group = array();
						// Each segment is separated by ':'; a segment may be "a" or "a-b" (inclusive range).
						$segments = explode(':', $parts[$i]);
						foreach ($segments as $seg)
						{
							if (strpos($seg, '-') !== false)
							{
								list($from, $to) = explode('-', $seg, 2);
								for ($n = (int)$from; $n <= (int)$to; ++$n)
								{
									$group[] = $n;
								}
							}
							else
							{
								$group[] = (int)$seg;
							}
						}
						if (count($group) > 0)
						{
							$this->restrictions[] = $group;
						}
					}
					// The hash leaves out the pairs the team size already implies, so put them
					// back: from here on the teams are ordinary restrictions like any other.
					$this->addTeamRestrictions();
				}
			}
		}
	}
	
	// The teams as the hash means them: consecutive blocks of teamSize, so with a size of 3
	// players 0,1,2 are one team, 3,4,5 the next. Any players past the last whole team are on
	// no team at all.
	public function positionalTeams()
	{
		$teams = array();
		if ($this->teamSize <= 1)
		{
			return $teams;
		}
		$count = (int)floor($this->players / $this->teamSize);
		for ($team = 0; $team < $count; ++$team)
		{
			$members = array();
			for ($i = $team * $this->teamSize; $i < ($team + 1) * $this->teamSize; ++$i)
			{
				$members[] = $i;
			}
			$teams[] = $members;
		}
		return $teams;
	}

	// Team of the player seated in this position, or -1 when there are no teams.
	public function teamOf($player)
	{
		if ($this->teamSize <= 1)
		{
			return -1;
		}
		return (int)floor($player / $this->teamSize);
	}

	// True when every player of the group is on one team, so the team size in the hash already
	// says they must be kept apart and spelling the group out would only repeat it.
	private function isCoveredByTeams($group)
	{
		if ($this->teamSize <= 1 || count($group) < 2)
		{
			return false;
		}
		$team = $this->teamOf($group[0]);
		foreach ($group as $player)
		{
			if ($this->teamOf($player) !== $team)
			{
				return false;
			}
		}
		return true;
	}

	// Adds the pairs the team size implies - every two players of one team - to the
	// restrictions, unless they are already there. The optimizers, satisfiesRestrictions() and
	// the scores then handle teams without knowing anything about them.
	public function addTeamRestrictions()
	{
		if ($this->teamSize <= 1 || $this->players <= 0)
		{
			$this->teams = array();
			return;
		}

		if (empty($this->teams))
		{
			$this->teams = $this->positionalTeams();
		}

		$known = array();
		foreach ($this->restrictions as $group)
		{
			$n = count($group);
			for ($i = 0; $i < $n; ++$i)
			{
				for ($j = $i + 1; $j < $n; ++$j)
				{
					$lo = min($group[$i], $group[$j]);
					$hi = max($group[$i], $group[$j]);
					$known[$lo][$hi] = true;
				}
			}
		}

		foreach ($this->teams as $members)
		{
			// One group per team rather than a pair at a time: normalizeRestrictions() keeps
			// groups whose members are all mutually restricted together, which is what a team is.
			$n = count($members);
			$missing = false;
			for ($i = 0; $i < $n && !$missing; ++$i)
			{
				for ($j = $i + 1; $j < $n; ++$j)
				{
					if (!isset($known[$members[$i]][$members[$j]]))
					{
						$missing = true;
						break;
					}
				}
			}
			if ($missing && $n > 1)
			{
				$this->restrictions[] = $members;
			}
		}
	}

	public function getNoRestrictionsHash()
	{
		return $this->players . '_' . $this->tables . '_' . $this->games . '_' . $this->teamSize;
	}
	
	private function generateHash()
	{
		$this->hash = $this->getNoRestrictionsHash();
		foreach ($this->restrictions as $idx => $r)
		{
			// Skip what the team size in the hash already says. The group stays in
			// $this->restrictions, so the optimizers still honour it; it just is not spelled
			// out again in the hash.
			if ($this->isCoveredByTeams($r))
			{
				continue;
			}
			$i = 0;
			$rCount = count($r);
			$h = '';
			while ($i < $rCount)
			{
				$start = $i;

				// Look ahead to find the end of a consecutive sequence
				while ($i + 1 < $rCount && $r[$i + 1] === $r[$i] + 1)
				{
					++$i;
				}

				// Note: use strict '' comparison, not empty(), because empty("0") is true
				// in PHP — a segment whose accumulated value is exactly "0" would otherwise
				// skip the separator and produce a malformed hash like "02" instead of "0:2".
				if ($h !== '')
				{
					$h .= ':';
				}
				$h .= $r[$start];
				if ($i > $start)
				{
					$h .= '-' . $r[$i];
				}
				++$i;
			}
			// seatings.hash is VARCHAR(255). Skip this restriction (and all that follow)
			// if appending would overflow. normalizeRestrictions sorts groups most-to-least
			// significant, so we keep the most meaningful ones.
			if (strlen($this->hash) + 1 + strlen($h) > 255)
			{
				// Drop the restrictions that did not fit, but keep every group the team size
				// covers: those cost the hash nothing, and dropping them would quietly let
				// teammates be seated together.
				$kept = array_slice($this->restrictions, 0, $idx);
				for ($rest = $idx; $rest < count($this->restrictions); ++$rest)
				{
					if ($this->isCoveredByTeams($this->restrictions[$rest]))
					{
						$kept[] = $this->restrictions[$rest];
					}
				}
				$this->restrictions = $kept;
				break;
			}
			$this->hash .= '_' . $h;
		}
	}
	
	// Assigns $players_list (exactly $tables * 10 entries) to $tables tables
	// while satisfying cannot_meet constraints. Members of each restriction group are
	// placed at DISTINCT tables (guaranteed when group_size <= $tables), preventing
	// the violations that the old greedy approach could produce.
	// Returns an array [$table => [player, ...]].
	private function _gisAssignPlayersToTables($players_list, $tables, $conflict_map)
	{
		// Returns table indices sorted by ascending load (full tables last), random tie-break.
		$sorted_tables = function() use (&$table_load, $tables)
		{
			$order = range(0, $tables - 1);
			shuffle($order);
			usort($order, function($a, $b) use ($table_load)
			{
				$fa = ($table_load[$a] >= 10) ? 1 : 0;
				$fb = ($table_load[$b] >= 10) ? 1 : 0;
				if ($fa !== $fb) return $fa - $fb;
				return $table_load[$a] - $table_load[$b];
			});
			return $order;
		};

		$players_set = array_flip($players_list);
		$table_load  = array_fill(0, $tables, 0);
		$tables_arr  = array_fill(0, $tables, array());
		$assigned    = array();

		// Pass 1: assign each restriction group's active members to DISTINCT tables.
		// Taking $order[0..(n-1)] guarantees all n members go to different table indices.
		foreach ($this->restrictions as $group)
		{
			$members = array();
			foreach ($group as $p)
				if (isset($players_set[$p]) && !isset($assigned[$p]))
					$members[] = $p;
			if (empty($members)) continue;

			shuffle($members);
			$order = $sorted_tables();
			$n = min(count($members), $tables);

			for ($i = 0; $i < $n; $i++)
			{
				$t = $order[$i];
				$tables_arr[$t][] = $members[$i];
				$table_load[$t]++;
				$assigned[$members[$i]] = true;
			}

			// If group is larger than table count (cannot fully separate), place overflow with minimal conflicts.
			for ($i = $n; $i < count($members); $i++)
			{
				$p = $members[$i];
				$best_t = -1;
				$best_conflicts = PHP_INT_MAX;
				foreach ($sorted_tables() as $t)
				{
					if ($table_load[$t] >= 10) continue;
					$conflicts = 0;
					foreach ($tables_arr[$t] as $seated)
						if (isset($conflict_map[$p][$seated])) $conflicts++;
					if ($conflicts < $best_conflicts)
					{
						$best_conflicts = $conflicts;
						$best_t = $t;
						if ($conflicts === 0) break;
					}
				}
				if ($best_t >= 0)
				{
					$tables_arr[$best_t][] = $p;
					$table_load[$best_t]++;
				}
				$assigned[$p] = true;
			}
		}

		// Pass 2: fill remaining slots with free (unrestricted) players, balanced by load.
		$free_players = array();
		foreach ($players_list as $p)
			if (!isset($assigned[$p]))
				$free_players[] = $p;
		shuffle($free_players);

		foreach ($free_players as $p)
		{
			foreach ($sorted_tables() as $t)
			{
				if ($table_load[$t] < 10)
				{
					$tables_arr[$t][] = $p;
					$table_load[$t]++;
					break;
				}
			}
		}

		return $tables_arr;
	}

	// Returns an array [$round => [player, ...]] where each player appears in exactly
	// $this->games games total. $round_table_counts[$r] gives the number of active tables
	// in round $r, so each round uses $round_table_counts[$r] * 10 player slots.
	// Uses a greedy algorithm: each round picks the needed players who have the most
	// remaining games to play, with randomisation to break ties.
	private function _gisGenerateRoundPlayerLists($round_table_counts)
	{
		$remaining = array_fill(0, $this->players, $this->games);
		$round_lists = array();

		foreach ($round_table_counts as $r => $table_count)
		{
			$seats_this_round = $table_count * 10;

			$candidates = range(0, $this->players - 1);
			shuffle($candidates); // randomise to break ties randomly

			// Sort descending by remaining games needed so the most "hungry" players go first.
			usort($candidates, function($a, $b) use ($remaining)
			{
				return $remaining[$b] - $remaining[$a];
			});

			$active = array_slice($candidates, 0, $seats_this_round);
			$round_lists[$r] = $active;

			foreach ($active as $p)
			{
				$remaining[$p]--;
			}
		}

		return $round_lists;
	}
	
	// Generates an initial seating arrangement for a tournament.
	//
	// Returns a 3-dimensional array: [round][table][seat] = player_number
	// Each round has at most $this->tables tables (the last round may have fewer).
	// Throws Exception if a valid equal schedule is mathematically impossible.
	function generateInitialSeating()
	{
		if ($this->players < 10)
		{
			throw new Exception(get_label('Not enough players ([0]). At least 10 are needed.', $this->players));
		}

		$total_slots = $this->players * $this->games;
		if ($total_slots % 10 !== 0)
		{
			throw new Exception(get_label(
				'These numbers do not work out: [0] players playing [1] games each is [2] seats, which is not a whole number of tables of ten. Everybody cannot play the same number of games.',
				$this->players, $this->games, $total_slots));
		}

		$total_games = $total_slots / 10;

		// Build per-round table counts: most rounds have $this->tables tables,
		// the last round may have fewer if total_games is not divisible by $this->tables.
		$full_rounds      = (int)($total_games / $this->tables);
		$remainder_tables = $total_games % $this->tables;
		$round_table_counts = array();
		for ($r = 0; $r < $full_rounds; $r++)
		{
			$round_table_counts[] = $this->tables;
		}
		if ($remainder_tables > 0)
		{
			$round_table_counts[] = $remainder_tables;
		}
		$rounds = count($round_table_counts);

		// Build conflict lookup: $conflict_map[$a][$b] = true means a and b should not share a table.
		$conflict_map = array();
		foreach ($this->restrictions as $group)
		{
			$n = count($group);
			for ($i = 0; $i < $n; $i++)
			{
				for ($j = $i + 1; $j < $n; $j++)
				{
					$a = $group[$i];
					$b = $group[$j];
					$conflict_map[$a][$b] = true;
					$conflict_map[$b][$a] = true;
				}
			}
		}

		// Retry a few times: the round-player selection and table assignment are both
		// randomised, so a fresh attempt is cheap and covers any residual edge cases.
		$best_result = null;
		$best_score  = 0;
		for ($attempt = 0; $attempt < 5; $attempt++)
		{
			$round_player_lists = $this->_gisGenerateRoundPlayerLists($round_table_counts);
			$result = array();
			for ($r = 0; $r < $rounds; $r++)
				$result[$r] = $this->_gisAssignPlayersToTables(
					$round_player_lists[$r], $round_table_counts[$r], $conflict_map);
			if (empty($this->restrictions) || $this->satisfiesRestrictions($result))
				return $result;
			$result_score = $this->calculatePlayersScore($result);
			if ($best_result === null || $result_score < $best_score)
			{
				$best_result = $result;
				$best_score  = $result_score;
			}
		}

		// No attempt satisfied the restrictions. With a single table that can be impossible in
		// principle (see forcedMeetings()), so at least drive the restricted players down to the
		// fewest shared games, which happens exactly when their idle rounds do not coincide.
		return $this->minimizeSingleTableViolations($best_result);
	}

	// Hill climbs using the single-table participation move: take a player who plays in one round
	// but not in another, and a player in the opposite situation, and exchange their rounds. Both
	// keep exactly the same number of games, so the schedule stays valid.
	//
	// Used when the restrictions can not be honoured, to at least minimise how often the
	// restricted players share a table. The work is bounded by wall time rather than by a number
	// of moves, because the cost of one move grows with the number of rounds (each one rescores
	// the whole seating): the small configurations where restrictions are impossible converge in
	// a few milliseconds, while a long single-table schedule would otherwise take seconds inside
	// a web request. Whatever is left is picked up by the background optimizer afterwards.
	function minimizeSingleTableViolations($seating, $max_seconds = 0.3)
	{
		if ($this->tables > 1 || empty($this->restrictions) || !is_array($seating))
		{
			return $seating;
		}

		$deadline = microtime(true) + $max_seconds;
		$rounds   = count($seating);
		$score    = $this->calculatePlayersScore($seating);
		$improved = true;

		while ($improved)
		{
			$improved = false;
			for ($r1 = 0; $r1 < $rounds - 1; ++$r1)
			{
				for ($r2 = $r1 + 1; $r2 < $rounds; ++$r2)
				{
					for ($i = 0; $i < 10; ++$i)
					{
						for ($j = 0; $j < 10; ++$j)
						{
							if (microtime(true) >= $deadline)
							{
								return $seating;
							}

							$a = $seating[$r1][0][$i];
							$b = $seating[$r2][0][$j];
							// A moves into round 2 and B into round 1, so neither may be there yet.
							if ($a == $b ||
								in_array($a, $seating[$r2][0]) ||
								in_array($b, $seating[$r1][0]))
							{
								continue;
							}

							$seating[$r1][0][$i] = $b;
							$seating[$r2][0][$j] = $a;
							$new_score = $this->calculatePlayersScore($seating);
							if ($new_score < $score)
							{
								$score    = $new_score;
								$improved = true;
							}
							else
							{
								$seating[$r1][0][$i] = $a;
								$seating[$r2][0][$j] = $b;
							}
						}
					}
				}
			}
		}
		return $seating;
	}

	// Among the given array of hash strings, finds and returns the one whose stored seating
	// can be used for this SeatingDef (i.e., satisfies all its restrictions).
	//
	// Compatibility: every restriction group of this def must fit inside some restriction group
	// of the candidate hash. "Fit" means the candidate group is large enough to hold all the
	// players from one or more of our groups assigned to it (pure size-based bin packing,
	// since restriction-group players are abstract slots that can be freely renamed).
	//
	// Among compatible hashes the one with the lowest score wins, where:
	//   score = (total size of candidate's restriction groups) - (total size of our restrictions)
	// A score of 0 means a perfect structural match; higher scores mean more wasted constraints.
	//
	// Returns null if no hash in the array is compatible.
	function findTheMostCompatibleSeating($hashes)
	{
		$a_sizes = array();
		$a_total = 0;
		foreach ($this->restrictions as $g)
		{
			$sz = count($g);
			$a_sizes[] = $sz;
			$a_total  += $sz;
		}
		rsort($a_sizes); // largest first — helps backtracking prune early

		$best_hash  = null;
		$best_score = PHP_INT_MAX;

		foreach ($hashes as $hash)
		{
			$b = new SeatingDef($hash);
			if ($b->players !== $this->players ||
			    $b->tables  !== $this->tables  ||
			    $b->games   !== $this->games)
			{
				continue;
			}

			if (empty($this->restrictions))
			{
				// No restrictions on our side: any B is compatible.
				// Prefer the B that enforces the fewest extra constraints.
				$b_total = 0;
				foreach ($b->restrictions as $g) $b_total += count($g);
				if ($b_total < $best_score)
				{
					$best_score = $b_total;
					$best_hash  = $hash;
				}
				continue;
			}

			if (empty($b->restrictions))
			{
				continue; // B has no restrictions but we need some — incompatible.
			}

			$b_sizes = array();
			$b_total = 0;
			foreach ($b->restrictions as $g)
			{
				$sz = count($g);
				$b_sizes[] = $sz;
				$b_total  += $sz;
			}

			if ($b_total < $a_total)
			{
				continue; // B cannot absorb all our restriction players — incompatible.
			}

			rsort($b_sizes); // largest first

			if (!$this->_canPackGroups($a_sizes, $b_sizes, 0))
			{
				continue;
			}

			$score = $b_total - $a_total;
			if ($score < $best_score)
			{
				$best_score = $score;
				$best_hash  = $hash;
			}
		}

		return $best_hash;
	}

	// Backtracking feasibility check: can the A group sizes (sorted descending) be assigned
	// one per B bin (also sorted descending) without any bin being overfilled?
	// Multiple A groups can share a bin; the bin's remaining capacity shrinks each time.
	private function _canPackGroups($a_sizes, $b_caps, $a_idx)
	{
		if ($a_idx >= count($a_sizes)) return true;

		$needed = $a_sizes[$a_idx];
		$tried  = array();

		for ($j = 0; $j < count($b_caps); $j++)
		{
			$cap = $b_caps[$j];
			if ($cap < $needed) break; // b_caps is descending; no larger cap follows
			if (isset($tried[$cap])) continue; // skip symmetrically equivalent bins
			$tried[$cap] = true;

			$new_caps     = $b_caps;
			$new_caps[$j] -= $needed;
			rsort($new_caps);

			if ($this->_canPackGroups($a_sizes, $new_caps, $a_idx + 1)) return true;
		}

		return false;
	}

	// Converts the player numbers in $b_seating (which was generated for $b_hash) so that
	// they match the numbering scheme of this SeatingDef.
	//
	// How it works:
	//  1. Assigns each of this def's restriction groups to a restriction group in B
	//     (same bin-packing as findTheMostCompatibleSeating).
	//  2. Maps the B players chosen for each A restriction group to the A group's
	//     actual player indices.
	//  3. Maps all remaining (unrestricted) B players to the remaining A players.
	//
	// Returns the adapted seating array, or null if the hash is not compatible.
	function adoptSeating($b_hash, $b_seating)
	{
		$b = new SeatingDef($b_hash);

		$mapping    = array();
		$b_assigned = array();

		if (!empty($this->restrictions))
		{
			if (empty($b->restrictions)) return null;

			$assignment = $this->_findPackingAssignment($this->restrictions, $b->restrictions);
			if ($assignment === null) return null;

			foreach ($this->restrictions as $a_idx => $a_group)
			{
				$b_idx   = $assignment[$a_idx];
				$b_group = $b->restrictions[$b_idx];
				$count   = 0;
				foreach ($b_group as $b_player)
				{
					if (!isset($b_assigned[$b_player]))
					{
						$mapping[$b_player]    = $a_group[$count++];
						$b_assigned[$b_player] = true;
						if ($count >= count($a_group)) break;
					}
				}
			}
		}

		// Map remaining (unrestricted) B players to the remaining A players.
		$a_used = array();
		foreach ($mapping as $a_player) $a_used[$a_player] = true;

		$a_free = array();
		for ($p = 0; $p < $this->players; $p++)
			if (!isset($a_used[$p])) $a_free[] = $p;

		$free_idx = 0;
		for ($p = 0; $p < $b->players; $p++)
			if (!isset($mapping[$p]))
				$mapping[$p] = $a_free[$free_idx++];

		return SeatingDef::applyMapping($b_seating, $mapping);
	}

	// Returns an assignment array indexed by A group index giving the chosen B group index,
	// or null if no valid bin-packing assignment exists.
	private function _findPackingAssignment($a_groups, $b_groups)
	{
		$n_a = count($a_groups);

		$a_order = range(0, $n_a - 1);
		usort($a_order, function($i, $j) use ($a_groups)
		{
			return count($a_groups[$j]) - count($a_groups[$i]);
		});

		$b_remaining = array();
		foreach ($b_groups as $j => $g) $b_remaining[$j] = count($g);

		$assignment = array_fill(0, $n_a, -1);
		if ($this->_packBacktrack($a_groups, $a_order, 0, $b_remaining, $assignment))
			return $assignment;
		return null;
	}

	private function _packBacktrack($a_groups, $a_order, $k, &$b_remaining, &$assignment)
	{
		if ($k >= count($a_order)) return true;

		$a_idx  = $a_order[$k];
		$needed = count($a_groups[$a_idx]);
		$tried  = array();

		foreach ($b_remaining as $b_idx => $cap)
		{
			if ($cap < $needed) continue;
			if (isset($tried[$cap])) continue;
			$tried[$cap] = true;

			$b_remaining[$b_idx] -= $needed;
			$assignment[$a_idx]   = $b_idx;

			if ($this->_packBacktrack($a_groups, $a_order, $k + 1, $b_remaining, $assignment))
				return true;

			$b_remaining[$b_idx] += $needed;
			$assignment[$a_idx]   = -1;
		}

		return false;
	}

	// Moves all restriction to the lowest possibe munbers. And unites restrictions if possible.
	//
	// It also builds a unique hash for a seating configuration.
	// Format: "{players}_{tables}_{games}[_{restriction_group}...]"
	// Each restriction group is a compact range/list of mapped player indices,
	// e.g. "0-2" (players 0,1,2 must not share a table) or "0:2:5".
	// 
	// Returns a mapping between old players list and the new players list. The format is for example {"3": 0, "2": 1, "1": 2, ...} 
	// where 3 is the index in the existing players array and 0 is the index in the new normalized players array.
	//
	// Example: 
	// $seating = new SeatingDef(20, 2, 10, [[1, 2], [2, 3], [1, 3], [1, 4], [4, 5], [1, 5], [2, 9]]);
	// $seating->normalizeRestrictions();
	// returns { "3": 0, "2": 1, "1": 2, "5": 3, "4": 4, "9": 5 }
	// the hash is "20_2_10_0-2_2-4_1:5" after that
	// restrictions: [[0, 1, 2], [2, 3, 4], [1, 5]]
	// Puts the restrictions into the canonical form the hash is built from, and returns the
	// mapping from the player numbers that came in to the ones the hash uses.
	//
	// One pass is not always enough. _normalizeRestrictionsOnce() splits the rules into groups
	// before it renumbers the players, so the split it makes depends on the numbering it was
	// given, while the numbering it produces depends on the split - feed its own output back in
	// and it can settle on a different answer. That mattered: reading a stored hash back and
	// normalizing it again could give a different hash, so a row saved under one of them could
	// never be found under the other. Repeating until the hash stops changing removes the
	// difference; measured over every hash in the database it takes two passes at most, and the
	// loop gives up after a few in case some graph refuses to settle.
	function normalizeRestrictions()
	{
		$mapping = $this->_normalizeRestrictionsOnce();
		for ($pass = 0; $pass < 4; ++$pass)
		{
			$previous_hash = $this->hash;
			// Carry on from what the hash actually says rather than from the groups still in
			// memory. The two are not the same thing: the hash leaves the teammate pairs out and
			// a reader regenerates them as one clean group per team, where the pass before may
			// have had them merged into larger groups. Comparing the in-memory forms would call
			// it settled while a reader of that hash normalizes it to something else - and then
			// nothing would ever look the stored row up again.
			$reparsed = new SeatingDef($previous_hash);
			$this->restrictions = $reparsed->restrictions;
			$this->teamSize     = $reparsed->teamSize;
			$this->teams        = $reparsed->teams;
			$next = $this->_normalizeRestrictionsOnce();
			if ($this->hash === $previous_hash)
			{
				break;
			}
			foreach ($mapping as $original => $current)
			{
				if (isset($next[$current]))
				{
					$mapping[$original] = $next[$current];
				}
			}
		}
		return $mapping;
	}

	private function _normalizeRestrictionsOnce()
	{
		$restrictions_by_player = array();
		for ($i = 0; $i < count($this->restrictions); ++$i)
		{
			for ($j = 0; $j < count($this->restrictions[$i]); ++$j)
			{
				for ($k = $j + 1; $k < count($this->restrictions[$i]); ++$k)
				{
					if ($j != $k)
					{
						$n1 = $this->restrictions[$i][$j];
						$n2 = $this->restrictions[$i][$k];
						$add = true;
						if (array_key_exists($n1, $restrictions_by_player))
						{
							foreach ($restrictions_by_player[$n1] as $n)
							{
								if ($n == $n2)
								{
									$add = false;
								}
							}
						}
						if ($add)
						{
							$restrictions_by_player[$n1][] = $n2;
							$restrictions_by_player[$n2][] = $n1;
						}
					}
				}
			}
		}
		
		// _find_longest_groups() below walks this structure greedily, so the order the players
		// and their neighbours sit in decides which groups it carves out. Built as it is above,
		// that order is the order the pairs came in, which means the same set of rules could be
		// split into different groups - and a hash records the groups, so reading a hash back
		// and normalizing it again could produce a different hash. Ordering players and their
		// neighbour lists by index makes the split depend only on the rules themselves.
		ksort($restrictions_by_player);
		foreach ($restrictions_by_player as $player => $neighbours)
		{
			sort($neighbours, SORT_NUMERIC);
			$restrictions_by_player[$player] = $neighbours;
		}

		// Structural colors of the players, used from here on to order everything without
		// reference to the player numbers themselves. See _refine_player_colors().
		$player_colors = _refine_player_colors($restrictions_by_player);
		$compare_lists = function($a, $b)
		{
			$countA = count($a);
			$countB = count($b);
			$n = min($countA, $countB);
			for ($i = 0; $i < $n; ++$i)
			{
				if ($a[$i] !== $b[$i])
				{
					return $a[$i] < $b[$i] ? -1 : 1;
				}
			}
			return $countA - $countB;
		};
		$color_key = function($group) use ($player_colors)
		{
			$key = array();
			foreach ($group as $i)
			{
				$key[] = $player_colors[$i];
			}
			sort($key, SORT_NUMERIC);
			return $key;
		};

		$restrictions = array();
		$restrictions_by_player_copy = $restrictions_by_player;
		while(count($groups = _find_longest_groups($restrictions_by_player_copy)) > 0)
		{
			foreach ($groups as $group)
			{
				$restrictions[] = $group;
				for ($i = 0; $i < count($group); ++$i)
				{
					$n1 = $group[$i];
					// An earlier group of this same batch can have taken the last of this
					// player's pairs, and then the line below unset them. PHP 7 quietly treated
					// the missing entry as an empty list; PHP 8 raises a TypeError out of
					// array_search() and the whole request dies.
					if (!isset($restrictions_by_player_copy[$n1]))
					{
						continue;
					}
					for ($j = 0; $j < count($group); ++$j)
					{
						if ($i != $j)
						{
							$n2 = $group[$j];
							$key = array_search($n2, $restrictions_by_player_copy[$n1]);
							if ($key !== false)
							{
								array_splice($restrictions_by_player_copy[$n1], $key, 1);
							}
						}
					}
					if (count($restrictions_by_player_copy[$n1]) == 0)
					{
						unset($restrictions_by_player_copy[$n1]);
					}
				}
			}
		}
		// The player renumbering below follows the order of these two sorts, so any comparison
		// they leave tied would let the incoming order of the pairs decide the hash: the same
		// set of rules then produced a different hash (and a fresh seatings row, optimized from
		// scratch) every time the pairs happened to arrive in a different order. Both sorts
		// therefore end in a total order. The tie-breaks compare structural colors first, so
		// they also survive a change of registration order, which shifts every player index;
		// the index comparison is only a last resort for fully symmetric cases.
		usort($restrictions, function($a, $b) use ($restrictions_by_player, $color_key, $compare_lists)
		{
			$countA = count($a);
			$countB = count($b);
			if ($countA !== $countB)
			{
				return $countB - $countA;
			}

			$aSum = 0;
			$aMax = 0;
			foreach ($a as $i)
			{
				$count = count($restrictions_by_player[$i]);
				$aSum += $count;
				$aMax = max($aMax, $count);
			}

			$bSum = 0;
			$bMax = 0;
			foreach ($b as $i)
			{
				$count = count($restrictions_by_player[$i]);
				$bSum += $count;
				$bMax = max($bMax, $count);
			}

			if ($aSum !== $bSum)
			{
				return $bSum - $aSum;
			}
			if ($aMax !== $bMax)
			{
				return $bMax - $aMax;
			}

			$cmp = $compare_lists($color_key($a), $color_key($b));
			if ($cmp !== 0)
			{
				return $cmp;
			}
			$aIdx = $a;
			$bIdx = $b;
			sort($aIdx, SORT_NUMERIC);
			sort($bIdx, SORT_NUMERIC);
			return $compare_lists($aIdx, $bIdx);
		});

		for ($i = 0; $i < count($restrictions); ++$i)
		{
			usort($restrictions[$i], function($a, $b) use ($restrictions_by_player, $player_colors)
			{
				$countA = count($restrictions_by_player[$a]);
				$countB = count($restrictions_by_player[$b]);
				if ($countA !== $countB)
				{
					return $countA - $countB;
				}
				if ($player_colors[$a] !== $player_colors[$b])
				{
					return $player_colors[$a] - $player_colors[$b];
				}
				return $a - $b;
			});
		}
		if ($this->teamSize > 1)
		{
			$mapping = $this->_teamAwareMapping($player_colors);
		}
		else
		{
			$mapping = array();
			$playerIndex = 0;
			foreach ($restrictions as $r)
			{
				foreach ($r as $idx)
				{
					if (!array_key_exists($idx, $mapping))
					{
						$mapping[$idx] = $playerIndex++;
					}
				}
			}
		}

		$this->restrictions = array();
		foreach ($restrictions as $r)
		{
			$a = array();
			foreach ($r as $idx)
			{
				$a[] = isset($mapping[$idx]) ? $mapping[$idx] : $idx;
			}
			sort($a);
			$this->restrictions[] = $a;
		}
		$this->generateHash();
		return $mapping;
	}

	// Renumbers the players of a team tournament, keeping every team on a block of consecutive
	// numbers - the one thing the hash relies on, since it records only the team size and lets
	// the positions say who is on a team with whom. The ordinary renumbering cannot be used
	// here: it numbers players in the order the restriction groups happen to come in, which
	// would scatter a team across the field and make the team size in the hash a lie.
	//
	// Teams are ordered by the structural colors of their members, and the members within a
	// team the same way, so that the same tournament always comes out numbered the same way
	// whatever order the teams were read in. Players outside any team (when the player count is
	// not a whole number of teams) keep to the end.
	private function _teamAwareMapping($player_colors)
	{
		$key_of = function($player) use ($player_colors)
		{
			return isset($player_colors[$player]) ? $player_colors[$player] : -1;
		};
		$compare_members = function($a, $b) use ($key_of)
		{
			$ka = $key_of($a);
			$kb = $key_of($b);
			if ($ka !== $kb)
			{
				return $ka - $kb;
			}
			return $a - $b;
		};

		// Members of each team, each team's members put in a reproducible order.
		$teams = array();
		$on_a_team = array();
		foreach ($this->teams as $members)
		{
			$members = array_values($members);
			usort($members, $compare_members);
			foreach ($members as $player)
			{
				$on_a_team[$player] = true;
			}
			$teams[] = $members;
		}

		// Then the teams themselves, by the colors of their members and the lowest number in
		// the team as the final tie-break.
		usort($teams, function($a, $b) use ($key_of)
		{
			$n = min(count($a), count($b));
			for ($i = 0; $i < $n; ++$i)
			{
				$ka = $key_of($a[$i]);
				$kb = $key_of($b[$i]);
				if ($ka !== $kb)
				{
					return $ka - $kb;
				}
			}
			return min($a) - min($b);
		});

		$mapping = array();
		$next = 0;
		foreach ($teams as $members)
		{
			foreach ($members as $player)
			{
				$mapping[$player] = $next++;
			}
		}

		// Whoever is left over - players on no team at all.
		$leftover = array();
		for ($i = 0; $i < $this->players; ++$i)
		{
			if (!isset($on_a_team[$i]))
			{
				$leftover[] = $i;
			}
		}
		usort($leftover, $compare_members);
		foreach ($leftover as $player)
		{
			$mapping[$player] = $next++;
		}

		// From here on the teams are the blocks the hash describes.
		$this->teams = $this->positionalTeams();
		return $mapping;
	}

	// Extends a partial mapping (as returned by normalizeRestrictions, which only covers the
	// players named in a restriction) to every player index, giving the players it does not
	// mention the remaining numbers in ascending order. applyMapping() can complete a mapping
	// too, but it does so from the order the players appear in the seating it is given, so two
	// seatings of the same definition would come out numbered differently. Completing the
	// mapping up front keeps one definition's seatings on one numbering.
	static function completeMapping($mapping, $players)
	{
		$taken = array_flip($mapping);
		$free = array();
		for ($i = 0; $i < $players; ++$i)
		{
			if (!isset($taken[$i]))
			{
				$free[] = $i;
			}
		}
		$next = 0;
		for ($i = 0; $i < $players; ++$i)
		{
			if (!isset($mapping[$i]))
			{
				$mapping[$i] = $free[$next++];
			}
		}
		return $mapping;
	}

	// Applies a player-index mapping to a [round][table][seat] seating array.
	// If $mapping is partial (from normalizeRestrictions), unmapped indices are assigned
	// new slots sequentially; $mapping is extended in-place to a full mapping.
	static function applyMapping($seating, &$mapping)
	{
		$next_free = count($mapping);
		$result = array();
		foreach ($seating as $r => $round)
		{
			$result[$r] = array();
			foreach ($round as $t => $table)
			{
				$result[$r][$t] = array();
				foreach ($table as $seat)
				{
					$idx = (int)$seat;
					if (!isset($mapping[$idx]))
					{
						$mapping[$idx] = $next_free++;
					}
					$result[$r][$t][] = $mapping[$idx];
				}
			}
		}
		return $result;
	}

	private function _createPlayersExpectations($seating)
	{
		if (isset($this->playersExpectations))
		{
			return;
		}
		
		$this->playersExpectations = array();
		foreach ($this->restrictions as $group)
		{
			$n = count($group);
			for ($a = 0; $a < $n; $a++)
			{
				for ($b = $a + 1; $b < $n; $b++)
				{
					$pi = $group[$a];
					$pj = $group[$b];
					if (!array_key_exists($pi, $this->playersExpectations))
					{
						$expectation = new stdClass();
						$expectation->players = array();
						$this->playersExpectations[$pi] = $expectation;
					}
					else
					{
						$expectation = $this->playersExpectations[$pi];
					}
					$expectation->players[$pj] = 0;
					
					if (!array_key_exists($pj, $this->playersExpectations))
					{
						$expectation = new stdClass();
						$expectation->players = array();
						$this->playersExpectations[$pj] = $expectation;
					}
					else
					{
						$expectation = $this->playersExpectations[$pj];
					}
					$expectation->players[$pi] = 0;
				}
			}
		}
		
		foreach ($this->playersExpectations as $p => $expectation)
		{
			$p = $this->players - 1 - count($expectation->players);
			if ($p > 0)
			{
				$expectation->def = $this->games * 9 / $p;
			}
			else
			{
				unset($this->playersExpectations[$p]);
			}
		}
	}
	
	// returning 0 means we have found a perfect seating. There is no need to optimize it any more
	// How often every pair is meant to meet and how much a miss is worth, as two tables
	// indexed by both players: exactly what calculatePlayersScore() measures against, laid out
	// so that a search can say what one exchange changes without scoring the whole seating
	// again. A pair under a restriction is meant never to meet, and a miss there weighs a
	// hundred times an ordinary one - the "times ten" of the score, squared with the rest.
	function pairTargets()
	{
		$def_expectation = $this->games * 9 / ($this->players - 1);
		$this->_createPlayersExpectations(null);
		$E = array_fill(0, $this->players, array_fill(0, $this->players, $def_expectation));
		$W = array_fill(0, $this->players, array_fill(0, $this->players, 1));
		for ($p1 = 0; $p1 < $this->players; ++$p1)
		{
			if (!array_key_exists($p1, $this->playersExpectations))
			{
				continue;
			}
			$expectation = $this->playersExpectations[$p1];
			for ($p2 = $p1 + 1; $p2 < $this->players; ++$p2)
			{
				if (array_key_exists($p2, $expectation->players))
				{
					$e = $expectation->players[$p2];
					$w = 100;
				}
				else
				{
					$e = isset($expectation->def) ? $expectation->def : $def_expectation;
					$w = 1;
				}
				$E[$p1][$p2] = $e;
				$E[$p2][$p1] = $e;
				$W[$p1][$p2] = $w;
				$W[$p2][$p1] = $w;
			}
		}
		return array($E, $W);
	}

	function calculatePlayersScore($seating)
	{
		$def_expectation = $this->games * 9 / ($this->players - 1);
		$this->_createPlayersExpectations($seating);
		
		// Count actual co-table meetings for each pair
		$meetings = array_fill(0, $this->players * $this->players, 0);
		foreach ($seating as $round)
		{
			foreach ($round as $table)
			{
				for ($a = 0; $a < 10; $a++)
				{
					for ($b = $a + 1; $b < 10; $b++)
					{
						$pi = $table[$a];
						$pj = $table[$b];
						$meetings[$pi * $this->players + $pj]++;
						$meetings[$pj * $this->players + $pi]++;
					}
				}
			}
		}

		// Now calculate the score
		$is_perfect = true;
		$score = 0;
		for ($p1 = 0; $p1 < $this->players; ++$p1)
		{
			if (array_key_exists($p1, $this->playersExpectations))
			{
				$expectation = $this->playersExpectations[$p1];
			}
			else
			{
				$expectation = null;
			}
			
			for ($p2 = $p1 + 1; $p2 < $this->players; ++$p2)
			{
				$diff = $meetings[$p1 * $this->players + $p2];
				if (is_null($expectation))
				{
					$diff -= $def_expectation;
				}
				else if (array_key_exists($p2, $expectation->players))
				{
					$diff -= $expectation->players[$p2];
					$diff *= 10; // seating restriction should have a much stronger influence
				}
				else
				{
					$diff -= $expectation->def;
				}
				$diff *= $diff;
				if ($diff >= 1)
				{
					$is_perfect = false;
				}
				$score += $diff;
			}
		}
		if ($is_perfect)
		{
			$score = 0;
		}
		return $score;
	}
	
	// returning 0 means we have found a perfect numbers. There is no need to optimize it any more
	public function calculateNumbersScore($seating)
	{
		$numbers = array_fill(0, $this->players * 10, 0);
		foreach ($seating as $round)
		{
			foreach ($round as $table)
			{
				for ($a = 0; $a < 10; ++$a)
				{
					++$numbers[$table[$a] * 10 + $a];
				}
			}
		}
		
		$perfect = true;
		$score = 0;
		// calculate score for single numbers
		$expected = $this->games / 10;
		$offset = 0;
		for ($i = 0; $i < $this->players; ++$i)
		{
			for ($j = 0; $j < 10; ++$j)
			{
				$diff = $expected - $numbers[$offset++];
				$diff *= $diff;
				if ($diff >= 1)
				{
					// echo 'Player: ' . $i . '; number: ' . ($j + 1) . ': diff: ' . $diff . '<br>';
					$perfect = false;
				}
				switch ($j)
				{
				case 0:
					$diff *= 4;
					break;
				case 1:
					$diff *= 3;
					break;
				case 9:
					$diff *= 2;
					break;
				}
				$score += $diff * 4; // 4 is the importance multiplier
			}
		}
		
		// calculate score for pairs of numbers
		$expected = $this->games / 5;
		$offset = 0;
		for ($i = 0; $i < $this->players; ++$i)
		{
			for ($j = 0; $j < 10; $j += 2)
			{
				$diff = $expected;
				for ($k = 0; $k < 2; ++$k)
				{
					$diff -= $numbers[$offset++];
				}
				$diff *= $diff;
				if ($diff >= 1)
				{
					// echo 'Player: ' . $i . '; number: ' . ($j + 1) . '-' . ($j + 2) . ': diff: ' . $diff . '<br>';
					$perfect = false;
				}
				$score += $diff * 2; // 2 is the importance multiplier
			}
		}
		
		// calculate score for halfs
		$expected = $this->games / 2;
		$offset = 0;
		for ($i = 0; $i < $this->players; ++$i)
		{
			for ($j = 0; $j < 10; $j += 5)
			{
				$diff = $expected;
				for ($k = 0; $k < 5; ++$k)
				{
					$diff -= $numbers[$offset++];
				}
				$diff *= $diff;
				if ($diff >= 1)
				{
					// echo 'Player: ' . $i . '; number: ' . ($j == 0 ? '1-half' : '2-half') . ': diff: ' . $diff . '<br>';
					$perfect = false;
				}
				$score += $diff;
			}
		}
		
		if ($perfect)
		{
			$score = 0;
		}
		return $score;
	}
	
	// returning 0 means we have found a perfect tables. There is no need to optimize it any more
	public function calculateTablesScore($seating)
	{
		// One table balances nothing: every player sits at the only one there is, so the
		// formula below returns 0 of its own accord - this only saves the work. Two tables do
		// have something to balance, and used to be excluded here by mistake.
		if ($this->tables < 2)
		{
			return 0;
		}
		
		$tables = array_fill(0, $this->players * $this->tables, 0);
		foreach ($seating as $round)
		{
			foreach ($round as $t => $table)
			{
				for ($a = 0; $a < 10; ++$a)
				{
					++$tables[$table[$a] * $this->tables + $t];
				}
			}
		}
		
		$score = 0;
		$expected = $this->games / $this->tables;
		$offset = 0;
		for ($i = 0; $i < $this->players; ++$i)
		{
			for ($j = 0; $j < $this->tables; ++$j)
			{
				$diff = $expected - $tables[$offset++];
				$score += $diff * $diff;
			}
		}
		
		// What is scored is what the seating has over the least any seating of its shape can
		// have - tables_perfect_score(). As even as the arithmetic allows is not always a sum
		// of nothing: ten games over three tables are 3, 3 and 4 at best, and that costs a
		// player two thirds of a point whatever is done.
		//
		// That least used to be taken off only when the seating reached it: a perfect seating
		// scored nothing, and the next best one scored all of its sum, the part nobody can
		// remove included. One game at a wrong table took a seating of 33 players from 100% to
		// under 97% at once, and perfect tables were worth that much more in
		// seating_joint_score() than the search working towards it (SeatingAnnealer) knows
		// them to be.
		$score -= SeatingDef::tables_perfect_score($this->players, $this->tables, $this->games);
		if ($score < 0.0001)
		{
			$score = 0;
		}
		return $score;
	}
	
	// The smallest tables score any seating of this shape can have. Spread g games over t
	// tables and the best a player can do is (g mod t) tables holding one game more than the
	// rest, which costs (g mod t)(t - g mod t)/t whatever the arrangement. Zero whenever the
	// games divide evenly among the tables.
	static function tables_perfect_score($players, $tables, $games)
	{
		if ($tables < 2)
		{
			return 0;
		}
		$r = $games % $tables;
		return $players * $r * ($tables - $r) / $tables;
	}
	
	static function worst_players_score($players, $tables, $games)
	{
		$tens = floor($players / 10);
		$expectation = $games * 9 / ($players - 1);
		return 
			$expectation * $expectation * 50 * $tens * ($tens - 1) +
			($expectation - $games) * ($expectation - $games) * $tens * 45;
	}
	
	static function worst_tables_score($players, $tables, $games)
	{
		$expectation = $games / $tables;
		return $players * ($expectation * $expectation * ($tables - 1) + ($expectation - $games) * ($expectation - $games));
	}
	
	static function worst_acceptable_players_score($players, $tables, $games)
	{
		return SeatingDef::worst_players_score($players, $tables, $games) * 4 / ($games + 2);
	}
	
	// Only used to render the optimization percentage, never by the optimizer itself.
	// calculateNumbersScore() returns 0 when every deviation is below 1 and the full sum
	// otherwise, and that full sum can not go below roughly 12.6 per player. The previous
	// threshold of 12 per player sat under that floor, so every seating that missed the
	// "perfect" band was clamped to 0% no matter how well it was actually optimized.
	// 60 per player keeps optimized seatings in the 64-98% range (median 79%, in line with
	// the players and tables percentages) while a freshly generated one, which scores around
	// 90-114 per player, still shows 0%.
	static function worst_acceptable_numbers_score($players, $tables, $games)
	{
		return $players * 60;
	}

	// Scaled by the number of games, the same shape worst_acceptable_players_score() uses. A
	// flat fifth of the worst case was far out of reach when there are only a few games: with
	// two games over two tables a player either splits them or does not, so half the field
	// repeating a table already scores two and a half times that threshold and the bar read 0%
	// however well the seating was arranged. Dividing by (games + 2) / 4 instead widens the
	// band exactly where the measure is coarse and leaves it as it was where games are many.
	//
	// Counted from the least a seating of this shape can have, as calculateTablesScore() is: the
	// scale runs from nothing left to improve to the worst there is, and neither end includes
	// the part no seating can remove.
	static function worst_acceptable_tables_score($players, $tables, $games)
	{
		return (SeatingDef::worst_tables_score($players, $tables, $games) - SeatingDef::tables_perfect_score($players, $tables, $games)) * 4 / ($games + 2);
	}

	// With a single table everybody seated in a round meets everybody else, so two players who
	// each play $games of the $rounds rounds must share at least (2 * games - rounds) of them.
	// When that is positive, no seating can keep any two players apart, so a "separate these
	// players" rule is impossible for this configuration and the players score carries a penalty
	// no optimization can ever remove - which is why such a seating shows a permanent 0%.
	// Returns 0 when restrictions can be honoured, and always 0 for more than one table, where
	// restricted players can simply be split across tables.
	//
	// The result depends only on the configuration, not on which players are restricted, so when
	// it is positive every pair is equally impossible and no subset of the rules can survive.
	static function forced_meetings($players, $tables, $games)
	{
		if ($tables != 1 || $players <= 0 || $games <= 0)
		{
			return 0;
		}
		$rounds = $players * $games / 10;
		$forced = 2 * $games - $rounds;
		return $forced > 0 ? (int)ceil($forced) : 0;
	}

	public function forcedMeetings()
	{
		if (empty($this->restrictions))
		{
			return 0;
		}
		return SeatingDef::forced_meetings($this->players, $this->tables, $this->games);
	}

	// Returns the distribution mapping: restricted players keep their index; free players
	// are reassigned so that the one with the best meeting distribution (lowest SSQ) gets
	// the lowest free index. Returns a full mapping [old_idx => new_idx] for all players.
	function buildDistributionMapping($seating)
	{
		$restricted = array();
		foreach ($this->restrictions as $group)
		{
			foreach ($group as $p)
			{
				$restricted[$p] = true;
			}
		}

		$free_indices = array();
		for ($p = 0; $p < $this->players; ++$p)
		{
			if (!isset($restricted[$p]))
			{
				$free_indices[] = $p;
			}
		}

		$mapping = array();
		for ($p = 0; $p < $this->players; ++$p)
		{
			$mapping[$p] = $p;
		}

		if (count($free_indices) <= 1)
		{
			return $mapping;
		}

		$meetings = array_fill(0, $this->players * $this->players, 0);
		foreach ($seating as $round)
		{
			foreach ($round as $table)
			{
				for ($a = 0; $a < 10; ++$a)
				{
					for ($b = $a + 1; $b < 10; ++$b)
					{
						$pi = $table[$a];
						$pj = $table[$b];
						$meetings[$pi * $this->players + $pj]++;
						$meetings[$pj * $this->players + $pi]++;
					}
				}
			}
		}

		$expected = $this->games * 9 / ($this->players - 1);
		$ssq = array();
		foreach ($free_indices as $p)
		{
			$sum = 0;
			for ($q = 0; $q < $this->players; ++$q)
			{
				if ($q !== $p)
				{
					$diff = $meetings[$p * $this->players + $q] - $expected;
					$sum += $diff * $diff;
				}
			}
			$ssq[$p] = $sum;
		}

		$free_players = $free_indices;
		usort($free_players, function($a, $b) use ($ssq)
		{
			$diff = $ssq[$a] - $ssq[$b];
			return abs($diff) < 1e-9 ? 0 : (int)($diff < 0 ? -1 : 1);
		});

		for ($i = 0; $i < count($free_players); ++$i)
		{
			$mapping[$free_players[$i]] = $free_indices[$i];
		}

		return $mapping;
	}

	// Returns true if the seating satisfies all restrictions (no two players from the same
	// restriction group share a table), false otherwise.
	function satisfiesRestrictions($seating)
	{
		if (empty($this->restrictions))
		{
			return true;
		}

		$restrict_pairs = array();
		foreach ($this->restrictions as $group)
		{
			$n = count($group);
			for ($i = 0; $i < $n; $i++)
			{
				for ($j = $i + 1; $j < $n; $j++)
				{
					$a = $group[$i];
					$b = $group[$j];
					$restrict_pairs[$a][$b] = true;
					$restrict_pairs[$b][$a] = true;
				}
			}
		}

		foreach ($seating as $round)
		{
			foreach ($round as $table)
			{
				$seats = array_values((array)$table);
				$n = count($seats);
				for ($a = 0; $a < $n; $a++)
				{
					for ($b = $a + 1; $b < $n; $b++)
					{
						if (isset($restrict_pairs[$seats[$a]][$seats[$b]]))
						{
							return false;
						}
					}
				}
			}
		}

		return true;
	}

	// Adjusts event-specific seating to satisfy per-table restrictions such as judge/player
	// conflicts. Does NOT affect the canonical seatings table — call after the seatings table
	// insert and before assign_seating_to_event.
	//
	// $table_restrictions: array indexed by table number; each element is either null (no
	//   restriction) or an array of player slot indices forbidden at that table.
	//   Example: [[4], null, [2, 3]] means slot 4 cannot sit at table 0, slots 2 and 3
	//   cannot sit at table 2, table 1 has no restriction.
	//
	// Two things are done, in this order:
	//   1. The tables of every game are put in the order that keeps everybody off the tables
	//      forbidden to them and, of the orders that do, spreads the players over the tables
	//      the most evenly - see _orderTables(). Whole tables move, so nobody meets anybody
	//      else for it and no seat number changes.
	//   2. Where no order of a game does it - two players at one table who between them are
	//      forbidden every table there is - the player is swapped with the player at the same
	//      seat of another table, checking both $table_restrictions and $this->restrictions
	//      (pair restrictions).
	// If neither works the violation is left as-is; seating_table_violations() counts what is
	// left.
	//
	// The first step used to exchange the table with the first other table that would take it,
	// in each game by itself. That honoured the rule and undid the balance of the tables for
	// everybody else: the games of the player all went to one table, and twenty people changed
	// tables with every one of them.
	//
	// The same seating with the same restrictions always comes back the same.
	//
	// Returns the (possibly adjusted) seating.
	function applyTableRestrictions($seating, $table_restrictions)
	{
		if ($this->tables < 2 || empty($table_restrictions)) { return $seating; }

		// Normalise restrictions to $forbidden[$t][$slot] = true for O(1) checks.
		$forbidden = array();
		foreach ($table_restrictions as $t => $slots)
		{
			if (!empty($slots))
			{
				foreach ($slots as $slot)
				{
					$forbidden[$t][$slot] = true;
				}
			}
		}

		if (empty($forbidden)) { return $seating; }

		// --- 1. The best order of the tables of every game ---
		$seating = $this->_orderTables($seating, $forbidden);

		// Build O(1) lookup for pair restrictions (players that must never share a table).
		$restrict_pairs = array();
		foreach ($this->restrictions as $group)
		{
			$n = count($group);
			for ($i = 0; $i < $n; $i++)
			{
				for ($j = $i + 1; $j < $n; $j++)
				{
					$a = $group[$i];
					$b = $group[$j];
					$restrict_pairs[$a][$b] = true;
					$restrict_pairs[$b][$a] = true;
				}
			}
		}

		foreach ($seating as $r => $round)
		{
			$tc = count($round);
			if ($tc < 2) { continue; }

			for ($t = 0; $t < $tc; $t++)
			{
				if (empty($forbidden[$t])) { continue; }

				foreach ($forbidden[$t] as $forbidden_slot => $_)
				{
					// Find this slot in the (possibly already-modified) table $t.
					$player_seat = array_search($forbidden_slot, $seating[$r][$t]);
					if ($player_seat === false) { continue; }

					// --- 2. Try swapping the violating player at the same seat position ---
					for ($t2 = 0; $t2 < $tc; $t2++)
					{
						if ($t2 == $t) { continue; }

						$other_slot = $seating[$r][$t2][$player_seat];
						$ok = true;

						// Table restriction checks for both new positions.
						if (!empty($forbidden[$t]) && isset($forbidden[$t][$other_slot]))
						{
							$ok = false;
						}
						if ($ok && !empty($forbidden[$t2]) && isset($forbidden[$t2][$forbidden_slot]))
						{
							$ok = false;
						}

						// Pair restriction: $forbidden_slot moving into table $t2.
						if ($ok && isset($restrict_pairs[$forbidden_slot]))
						{
							foreach ($seating[$r][$t2] as $seat => $slot)
							{
								if ($seat != $player_seat && isset($restrict_pairs[$forbidden_slot][$slot]))
								{
									$ok = false;
									break;
								}
							}
						}

						// Pair restriction: $other_slot moving into table $t.
						if ($ok && isset($restrict_pairs[$other_slot]))
						{
							foreach ($seating[$r][$t] as $seat => $slot)
							{
								if ($seat != $player_seat && isset($restrict_pairs[$other_slot][$slot]))
								{
									$ok = false;
									break;
								}
							}
						}

						if ($ok)
						{
							$seating[$r][$t][$player_seat]  = $other_slot;
							$seating[$r][$t2][$player_seat] = $forbidden_slot;
							break;
						}
					}
					// If no fix was found, leave this violation as-is and continue.
				}
			}
		}

		return $seating;
	}

	// The order of the tables of every game, chosen for the tables: who sits with whom stays
	// exactly as it was. $forbidden[$t][$slot] = true says who is not to sit where.
	//
	// What is made as small as it goes is what calculateTablesScore() counts - the squares of
	// how often each player sits at each table - with a game at a forbidden table costing more
	// than all of that together. For one game against the others this is giving its tables
	// their places, and that is solved outright (_bestTableOrder). The games are gone through
	// in turn, each put back in its best order against the rest, until none of them moves. That
	// stops where no single game can better it, which need not be the best there is, so it is
	// done SEATING_TABLE_ORDER_ATTEMPTS times from different beginnings, and the best of them
	// is kept.
	//
	// The first attempt begins with the tables where they stand: the seating was made with them
	// there, and most are best left there. The others begin with nothing and place the games one
	// after another, each where it suits those placed before it, in a sequence shuffled by a
	// generator seeded from the seating itself - so the answer depends on nothing but what was
	// handed in. The generator is given back to chance afterwards.
	private function _orderTables($seating, $forbidden)
	{
		// by player rather than by table
		$closed = array();
		foreach ($forbidden as $t => $slots)
		{
			foreach ($slots as $slot => $_)
			{
				$closed[$slot][$t] = true;
			}
		}

		$rounds = array();
		foreach ($seating as $r => $round)
		{
			if (count($round) >= 2)
			{
				$rounds[] = $r;
			}
		}
		if (empty($rounds))
		{
			return $seating;
		}

		mt_srand(crc32(json_encode(array($seating, $forbidden))));
		$best = null;
		$best_cost = null;
		for ($attempt = 0; $attempt < SEATING_TABLE_ORDER_ATTEMPTS; ++$attempt)
		{
			$sequence = $rounds;
			if ($attempt > 0)
			{
				shuffle($sequence);
			}

			// $counts[$player][$place] - how often he sits there in the games placed so far;
			// $order[$r][$place] - which table of the game, as it came, stands there
			$counts = array();
			$order = array();
			foreach ($sequence as $r)
			{
				$order[$r] = ($attempt == 0)
					? array_keys($seating[$r])
					: $this->_bestTableOrder($seating[$r], $counts, $closed);
				$this->_countTables($counts, $seating[$r], $order[$r], 1);
			}
			do
			{
				$moved = false;
				foreach ($sequence as $r)
				{
					$this->_countTables($counts, $seating[$r], $order[$r], -1);
					$new = $this->_bestTableOrder($seating[$r], $counts, $closed);
					if ($this->_tableOrderCost($seating[$r], $new, $counts, $closed) < $this->_tableOrderCost($seating[$r], $order[$r], $counts, $closed))
					{
						$order[$r] = $new;
						$moved = true;
					}
					$this->_countTables($counts, $seating[$r], $order[$r], 1);
				}
			}
			while ($moved);

			$cost = 0;
			foreach ($counts as $p => $places)
			{
				foreach ($places as $t => $c)
				{
					$cost += $c * $c;
					if (isset($closed[$p][$t]))
					{
						$cost += SEATING_TABLE_ORDER_VIOLATION * $c;
					}
				}
			}
			if (is_null($best_cost) || $cost < $best_cost)
			{
				$best_cost = $cost;
				$best = $order;
			}
		}
		mt_srand();

		foreach ($best as $r => $places)
		{
			$round = array();
			foreach ($places as $place => $table)
			{
				$round[$place] = $seating[$r][$table];
			}
			$seating[$r] = $round;
		}
		return $seating;
	}

	// Adds a game to $counts ($step = 1) or takes it out (-1), its tables standing in $order.
	private function _countTables(&$counts, $round, $order, $step)
	{
		foreach ($order as $place => $table)
		{
			foreach ($round[$table] as $p)
			{
				if (!isset($counts[$p][$place]))
				{
					$counts[$p][$place] = 0;
				}
				$counts[$p][$place] += $step;
			}
		}
	}

	// What it costs to have the table $players sit at $place, the other games being as $counts
	// says: by how much the sum of the squares grows, and the price of everybody who is not to
	// sit there.
	private function _tablePlaceCost($players, $place, $counts, $closed)
	{
		$cost = 0;
		foreach ($players as $p)
		{
			$cost += 2 * (isset($counts[$p][$place]) ? $counts[$p][$place] : 0) + 1;
			if (isset($closed[$p][$place]))
			{
				$cost += SEATING_TABLE_ORDER_VIOLATION;
			}
		}
		return $cost;
	}

	private function _tableOrderCost($round, $order, $counts, $closed)
	{
		$cost = 0;
		foreach ($order as $place => $table)
		{
			$cost += $this->_tablePlaceCost($round[$table], $place, $counts, $closed);
		}
		return $cost;
	}

	// The cheapest order for the tables of one game, the other games being as $counts says.
	// Returns $order[$place] = the table, as numbered in $round, that goes there.
	private function _bestTableOrder($round, $counts, $closed)
	{
		$n = count($round);
		$cost = array();
		for ($table = 0; $table < $n; ++$table)
		{
			for ($place = 0; $place < $n; ++$place)
			{
				$cost[$table][$place] = $this->_tablePlaceCost($round[$table], $place, $counts, $closed);
			}
		}

		$order = array();
		if ($n <= 8)
		{
			// The tables are given their places one after another. $least[$mask] is the least
			// the first of them can cost on the set of places $mask, and $last[$mask] the place
			// the latest of them took to cost that. Every set is looked at once, so this is
			// exact - and with eight tables there are 256 of them.
			$full = (1 << $n) - 1;
			$least = array(0 => 0);
			$last = array();
			$held = array(0 => 0);   // how many places a set holds
			for ($mask = 1; $mask <= $full; ++$mask)
			{
				$held[$mask] = $held[$mask >> 1] + ($mask & 1);
				$table = $held[$mask] - 1;
				$found = null;
				for ($place = 0; $place < $n; ++$place)
				{
					if (($mask & (1 << $place)) == 0)
					{
						continue;
					}
					$c = $least[$mask ^ (1 << $place)] + $cost[$table][$place];
					if (is_null($found) || $c < $found)
					{
						$found = $c;
						$last[$mask] = $place;
					}
				}
				$least[$mask] = $found;
			}
			for ($mask = $full; $mask != 0; $mask ^= (1 << $place))
			{
				$place = $last[$mask];
				$order[$place] = $held[$mask] - 1;
			}
			ksort($order);
		}
		else
		{
			// Too many tables to look at every set of places. They start where they stand, and
			// two of them change places for as long as that makes it cheaper.
			for ($place = 0; $place < $n; ++$place)
			{
				$order[$place] = $place;
			}
			do
			{
				$moved = false;
				for ($a = 0; $a < $n; ++$a)
				{
					for ($b = $a + 1; $b < $n; ++$b)
					{
						if ($cost[$order[$a]][$b] + $cost[$order[$b]][$a] < $cost[$order[$a]][$a] + $cost[$order[$b]][$b])
						{
							$table = $order[$a];
							$order[$a] = $order[$b];
							$order[$b] = $table;
							$moved = true;
						}
					}
				}
			}
			while ($moved);
		}
		return $order;
	}

	// Renumbers free players (those not in any restriction group) in the seating
	// so that players with better meeting distribution (lower SSQ) get lower numbers.
	// Restricted players keep their current indices unchanged.
	// Returns a new seating with renumbered players.
	function renumberByDistribution($seating)
	{
		$mapping = $this->buildDistributionMapping($seating);
		return self::applyMapping($seating, $mapping);
	}
	
	function findSeating($create = true)
	{
		$result = new stdClass();
		$row = (new DbQuery('SELECT seating, players_runs, players_void_runs, tables_runs, tables_void_runs, numbers_runs, numbers_void_runs FROM seatings WHERE hash = ?', $this->hash))->next();
		if ($row)
		{
			$result->seating = reindex_seating(json_decode($row[0], true));
			$result->status = 'ok';
			list(, $pr, $pvr, $tr, $tvr, $nr, $nvr) = $row;
			$result->seating_version = seating_version_string($pr, $pvr, $nr, $nvr);
		}
		else
		{
			$hashes = array();
			$query = new DbQuery('SELECT hash FROM seatings WHERE hash LIKE ?', $this->getNoRestrictionsHash() . '%');
			while ($row = $query->next())
			{
				$hashes[] = $row[0];
			}
			$compatible_hash = $this->findTheMostCompatibleSeating($hashes);
			if ($compatible_hash)
			{
				list ($seating_json, $ps, $ns, $ts) = Db::record(get_label('seating'), 'SELECT seating, players_score, numbers_score, tables_score FROM seatings WHERE hash = ?', $compatible_hash);
				$result->seating = $this->adoptSeating($compatible_hash, reindex_seating(json_decode($seating_json, true)));
				$result->status = 'similar';
				$result->seating_version = '0.0';
				$result->warning = get_label('We have found a similar but not exactly the same seating arrangement. It is pretty good but we can do better.<p>You can wait a few hours for an improved version. Or you can <a href="#" onclick="mr.optimizeSeating(null, \'[0]\');">click here</a> and optimize it right now.</p>', $this->hash);
				// Adopting moves players about, so the numbers of the seating it came from are not
				// the numbers of this one: put right and scored again.
				$result->seating = seating_seats_put_right($this, $result->seating);
				$ns = $this->calculateNumbersScore($result->seating);
			}
			else
			{
				$result->seating = $this->generateInitialSeating();
				$result->seating = $this->renumberByDistribution($result->seating);
				$result->status = 'new';
				$result->seating_version = '0.0';
				$result->warning = get_label('We do not have a seating arrangement for this configuration. We have generated a very basic initial seating for you. Now we are improving and optimizing it.<p>You can wait a few hours for an improved version. Or you can <a href="#" onclick="mr.optimizeSeating(null, \'[0]\');">click here</a> and optimize it right now.</p>', $this->hash);
				// The seat numbers are put right before the seating is scored, stored or handed to
				// anybody - see SeatingNumbersBalancer.
				$result->seating = seating_seats_put_right($this, $result->seating);
				if ($create)
				{
					$ps = $this->calculatePlayersScore($result->seating);
					$ns = $this->calculateNumbersScore($result->seating);
					$ts = $this->calculateTablesScore($result->seating);
				}
			}
			if ($create)
			{
				Db::exec(get_label('seating'),
					'INSERT INTO seatings (hash, seating, players_score, numbers_score, tables_score,' .
					' players_state, numbers_state, tables_state) VALUES (?, ?, ?, ?, ?, "", "", "")',
					$this->hash, json_encode($result->seating), $ps, $ns, $ts);
			}
		}
		return $result;
	}
}


// Reindexes a [round][table][seat] seating so every level is a dense, ascending,
// 0-based array. Seatings extracted from game records are keyed by (game_num - 1) /
// (table_num - 1), so a tournament whose numbering does not start at 1 yields
// non-contiguous keys; json_encode then serializes those as a JSON object
// ({"11":...}) instead of an array. Reloaded without assoc mode such objects become
// stdClass, and the optimizers' count()/index access then fail under PHP 8. Running
// every seating through this on creation and on load keeps the stored form a proper
// array. Accepts arrays or stdClass at any level; rounds/tables are ordered by key.
function reindex_seating($seating)
{
	$seating = (array)$seating;
	ksort($seating, SORT_NUMERIC);
	$rounds = array();
	foreach ($seating as $round)
	{
		$round = (array)$round;
		ksort($round, SORT_NUMERIC);
		$tables = array();
		foreach ($round as $table)
		{
			$tables[] = array_values((array)$table);
		}
		$rounds[] = $tables;
	}
	return $rounds;
}

// Ensures a canonical seating row exists in the seatings table for the given $seating array.
// Derives SeatingDef from the seating, normalizes restrictions to get the canonical hash,
// and inserts a new row only if that hash is absent. Returns the hash on insert, null otherwise.
// Remaps whatever values are in a [round][table][seat] seating array to a dense 0-based
// integer range. Use this before ensure_seating_existance when the seating may contain
// raw user/player IDs rather than already-compact slot indices.
// Checks a seating that is still written in user IDs, before normalize_seating_to_indices()
// turns its values into player numbers. That function numbers every distinct value it finds,
// so anything that is not a real user ID becomes a player of its own. An event was stored
// with an unfilled round written as ten zeros; the zero was numbered like everybody else,
// which invented a fourteenth player who sat alone in that round - and since he never shared
// a table with any of the real thirteen, SeatingDef inferred a "keep apart" rule between him
// and every one of them. None of it was real. A user ID is always positive, and one person
// cannot take two seats in the same round, so both of those are rejected here.
function seating_has_valid_player_ids($seating)
{
	if (!is_array($seating) || count($seating) == 0)
	{
		return false;
	}

	foreach ($seating as $round)
	{
		if (!is_array($round) || count($round) == 0)
		{
			return false;
		}

		$seated_this_round = array();
		foreach ($round as $table)
		{
			if (!is_array($table) || count($table) != 10)
			{
				return false;
			}
			foreach ($table as $seat)
			{
				$user_id = (int)$seat;
				if ($user_id <= 0 || isset($seated_this_round[$user_id]))
				{
					return false;
				}
				$seated_this_round[$user_id] = true;
			}
		}
	}
	return true;
}

// $value_to_index comes back filled with the translation this made - original value (usually a
// user id) to the 0-based player number it became - so a caller that knows something about
// those users, such as which of them are on a team, can say the same thing in player numbers.
function normalize_seating_to_indices($seating, &$value_to_index = null)
{
	$seating = reindex_seating($seating);
	$all_values = array();
	foreach ($seating as $round)
		foreach ($round as $table)
			foreach ($table as $v)
				$all_values[(int)$v] = true;
	ksort($all_values);
	$remap = array_flip(array_keys($all_values));
	$value_to_index = $remap;
	$result = array();
	foreach ($seating as $round)
	{
		$new_round = array();
		foreach ($round as $table)
		{
			$new_table = array();
			foreach ($table as $v)
				$new_table[] = $remap[(int)$v];
			$new_round[] = $new_table;
		}
		$result[] = $new_round;
	}
	return $result;
}

// Returns an object with:
//   ->hash    — canonical hash of the seating
//   ->created — true if a new row was inserted into seatings, false otherwise
// Checks that a seating really is an instance of the definition it claims to be: every table
// seats ten players, nobody sits down twice in the same round, and every player plays exactly
// $games games. The games count is part of the seating's identity - it is written into the
// hash - so a seating where players play different numbers of games is not that seating at
// all, and storing it under that hash makes the row describe something it is not.
//
// Extraction from historical game records produces such rows: real events have players who
// missed rounds, and one extracted seating had a whole round filled by a single player
// repeated ten times, which kept his total at the expected ten games while nine other players
// were simply absent from that round - so a plain per-player total is not enough to catch it.
function seating_is_well_formed($seating, $players, $tables, $games)
{
	if (!is_array($seating) || count($seating) == 0 || $players <= 0 || $tables <= 0 || $games <= 0)
	{
		return false;
	}

	$played = array_fill(0, $players, 0);
	foreach ($seating as $round)
	{
		if (!is_array($round) || count($round) < 1 || count($round) > $tables)
		{
			return false;
		}

		$seated_this_round = array();
		foreach ($round as $table)
		{
			if (!is_array($table) || count($table) != 10)
			{
				return false;
			}
			foreach ($table as $seat)
			{
				$player = (int)$seat;
				if ($player < 0 || $player >= $players || isset($seated_this_round[$player]))
				{
					return false;
				}
				$seated_this_round[$player] = true;
				++$played[$player];
			}
		}
	}

	foreach ($played as $games_played)
	{
		if ($games_played != $games)
		{
			return false;
		}
	}
	return true;
}

// Team size of a tournament and the user ids on each team. Returns a size of 1 and no teams for
// an individual tournament. A seating cannot say which of its players are teammates - a
// teammate pair and two players who merely never met look alike in it - so whoever builds one
// has to read that from the tournament.
function tournament_teams($tournament_id)
{
	list($team_size) = Db::record(get_label('tournament'), 'SELECT team_size FROM tournaments WHERE id = ?', $tournament_id);
	$team_size = (int)$team_size;
	if ($team_size <= 1)
	{
		return array(1, array());
	}

	$by_team = array();
	$query = new DbQuery(
		'SELECT user_id, team_id FROM tournament_regs'.
		' WHERE tournament_id = ? AND team_id IS NOT NULL AND (flags & ?) <> 0 AND (flags & ?) = 0'.
		' ORDER BY team_id, reg_order, user_id',
		$tournament_id, USER_PERM_PLAYER, USER_TOURNAMENT_FLAG_NOT_ACCEPTED);
	while ($row = $query->next())
	{
		$by_team[(int)$row[1]][] = (int)$row[0];
	}
	ksort($by_team);
	return array($team_size, array_values($by_team));
}

// Says the separate pairs in the player numbers of one particular seating. A pair with a player
// who did not sit in it is dropped - the rule is about two people, and with one of them absent
// the seating says nothing about it either way.
function restrictions_in_indexes($pairs_by_user, $user_to_index)
{
	$result = array();
	foreach ($pairs_by_user as $pair)
	{
		$u1 = (int)$pair[0];
		$u2 = (int)$pair[1];
		if (isset($user_to_index[$u1]) && isset($user_to_index[$u2]))
		{
			$result[] = array((int)$user_to_index[$u1], (int)$user_to_index[$u2]);
		}
	}
	return $result;
}


// Which slot each user holds in a seating's mapping. A mapping names a player either by id or by
// an object carrying one, and both forms occur in misc.
function seating_slots_by_user($mapping)
{
	$by_user = array();
	foreach ((array)$mapping as $slot => $entry)
	{
		$uid = is_object($entry) ? (isset($entry->id) ? (int)$entry->id : 0) : (int)$entry;
		if ($uid > 0)
		{
			$by_user[$uid] = (int)$slot;
		}
	}
	return $by_user;
}

// The seating of a game day as who sits where: [game][table] => the ids of the users by seat, 0 for a seat
// nobody is given, and the referee of the table after them when the seating names one. The game N at the
// table T is the one the seating has at [N - 1][T - 1] - see the test game in api/ops/game.php. NULL when the
// game day has no seating.
function event_seating_by_users($misc)
{
	if (is_string($misc))
	{
		$misc = json_decode($misc);
	}
	if (!is_object($misc) || !isset($misc->seating) || !isset($misc->seating->rounds))
	{
		return NULL;
	}
	$mapping = isset($misc->seating->mapping) ? (array)$misc->seating->mapping : NULL;
	$rounds = reindex_seating(json_decode(json_encode($misc->seating->rounds), true));
	foreach ($rounds as $r => $round)
	{
		foreach ($round as $t => $table)
		{
			$users = array();
			foreach ($table as $seat)
			{
				$user_id = (int)$seat;
				if (!is_null($mapping))
				{
					$entry = isset($mapping[$user_id]) ? $mapping[$user_id] : 0;
					$user_id = is_object($entry) ? (isset($entry->id) ? (int)$entry->id : 0) : (int)$entry;
				}
				$users[] = max($user_id, 0);
			}
			$rounds[$r][$t] = $users;
		}
	}
	return $rounds;
}

// Where the seating of a game day puts the players of a game - $seats are their user ids by seat, from the
// first one: array(table, game) counting from 1, or NULL when it puts them nowhere. A substitute may have
// played for somebody, so it is the table of the tour where most of them sit, seven at least. In a final the
// same players sit at every tour, and the seats tell the tour then.
function seating_place($seating, $seats)
{
	$ids = array();
	foreach ($seats as $user_id)
	{
		if ($user_id > 0)
		{
			$ids[$user_id] = true;
		}
	}
	$best = 0;
	$place = NULL;
	foreach ($seating as $r => $round)
	{
		foreach ($round as $t => $table)
		{
			$score = 0;
			foreach ($table as $k => $user_id)
			{
				if (isset($ids[$user_id]))
				{
					$score += 100;
				}
				if ($k < 10 && $user_id > 0 && isset($seats[$k]) && $seats[$k] == $user_id)
				{
					++$score;
				}
			}
			if ($score > $best)
			{
				$best = $score;
				$place = array($t + 1, $r + 1);
			}
			else if ($score == $best)
			{
				$place = NULL;
			}
		}
	}
	return $best >= 700 ? $place : NULL;
}

// Whether the games of a game day are numbered by its seating - $games are array(table, game, seats) - so
// that it can tell the numbers of a game added there. Not every game day is: the games of some were played
// in another order, or came from another site that seated the players its own way.
function seating_numbers_games($seating, $games)
{
	foreach ($games as $game)
	{
		list ($table_num, $game_num, $seats) = $game;
		$place = seating_place($seating, $seats);
		if (is_null($place) || $place[0] != $table_num || $place[1] != $game_num)
		{
			return false;
		}
	}
	return true;
}

// Names of the given users, keyed by id, for the language asked for. Used where a dialog has to
// name the players a plan would move about.
function seating_user_names($user_ids, $lang)
{
	$names = array();
	$ids = array();
	foreach ($user_ids as $id)
	{
		$id = (int)$id;
		if ($id > 0)
		{
			$ids[$id] = true;
		}
	}
	if (empty($ids))
	{
		return $names;
	}
	$query = new DbQuery(
		'SELECT u.id, n.name FROM users u'.
		' JOIN names n ON n.id = u.name_id AND (n.langs & ?) <> 0'.
		' WHERE u.id IN (' . implode(',', array_keys($ids)) . ')', $lang);
	while ($row = $query->next())
	{
		$names[(int)$row[0]] = $row[1];
	}
	return $names;
}
// Where everybody sits in every game: pos[game][slot] = array(table, seat), games from 1.
function seating_seat_positions($rounds)
{
	$pos = array();
	if (!is_array($rounds))
	{
		return $pos;
	}
	foreach ($rounds as $r => $round)
	{
		if (!is_array($round))
		{
			continue;
		}
		$g = $r + 1;
		$pos[$g] = array();
		foreach ($round as $t => $table)
		{
			if (!is_array($table))
			{
				continue;
			}
			foreach ($table as $s => $slot)
			{
				$pos[$g][(int)$slot] = array('table' => (int)$t, 'seat' => (int)$s);
			}
		}
	}
	return $pos;
}

// Ways to undo what swapping two players in one game does to the statistics.
//
// Both cases turn out to be the same search. Write "X owes" for a player whose counts the primary
// swap moved and who needs them moved back; then a further swap between X and Y, picked so that it
// gives X exactly what X owes, always hands the same debt on to Y. So a compensation is a chain
// from the first player to the second, each link settling one and passing the debt along, and the
// last link paying it to the second player - who was left owing the exact opposite by the primary
// swap. Finding one is finding a path.
//
// What a link is depends on what was damaged:
//
//   seat numbers - the swap moved slot1 from seat i to seat j and slot2 the other way. A link
//                  X -> Y is a game where X sits on j and Y on i: swapping them there returns X
//                  to i and leaves Y owing i for j. No seat other than i or j can appear, because
//                  any count a swap adds has to be a count the primary swap took away.
//
//   a whole game - one of them sits the game out, so it is a substitution: one loses a game and
//                  the seat, the other gains both. A link X -> Y is a game Y plays on that same
//                  seat and X does not play at all, which hands X the game and takes Y's.
//
// Paths up to $max_depth links are looked for, using each game and each player at most once.
//
// Returns a list of options, each a list of array('game', 'slot1', 'slot2') to apply after the
// swap that was asked for. An empty list means nothing was found.
function find_seating_swap_compensations($rounds, $game, $slot1, $slot2, $limit = 4, $max_depth = 3)
{
	$pos = seating_seat_positions($rounds);
	if (!isset($pos[$game]))
	{
		return array();
	}

	$here1 = isset($pos[$game][$slot1]) ? $pos[$game][$slot1]['seat'] : null;
	$here2 = isset($pos[$game][$slot2]) ? $pos[$game][$slot2]['seat'] : null;
	if (is_null($here1) && is_null($here2))
	{
		return array();
	}

	// Same seat number at different tables: the statistic counts seat numbers, not tables.
	if (!is_null($here1) && !is_null($here2) && $here1 === $here2)
	{
		return array();
	}

	// edges[from][] = array('to' => slot, 'game' => g)
	$edges = array();
	if (is_null($here1) || is_null($here2))
	{
		$start = is_null($here2) ? $slot1 : $slot2;   // loses the game
		$end   = is_null($here2) ? $slot2 : $slot1;   // gains it
		$seat  = is_null($here2) ? $here1 : $here2;
		foreach ($pos as $g => $byslot)
		{
			if ($g == $game)
			{
				continue;
			}
			foreach ($byslot as $y => $at)
			{
				if ($at['seat'] !== $seat)
				{
					continue;
				}
				// Anybody sitting this game out can step into that seat and take the game.
				foreach ($pos[$game] as $x => $ignored)
				{
					if (!isset($byslot[$x]))
					{
						$edges[$x][] = array('to' => $y, 'game' => $g);
					}
				}
				// And so can the one who is about to lose a game, who is in this game by
				// definition but may well be absent from $g.
				if (!isset($byslot[$start]) && !isset($pos[$game][$start]))
				{
					$edges[$start][] = array('to' => $y, 'game' => $g);
				}
			}
		}
	}
	else
	{
		$start = $slot1;
		$end = $slot2;
		$i = $here1;
		$j = $here2;
		foreach ($pos as $g => $byslot)
		{
			if ($g == $game)
			{
				continue;
			}
			$on_j = array();
			$on_i = array();
			foreach ($byslot as $slot => $at)
			{
				if ($at['seat'] === $j) { $on_j[] = $slot; }
				else if ($at['seat'] === $i) { $on_i[] = $slot; }
			}
			foreach ($on_j as $x)
			{
				foreach ($on_i as $y)
				{
					$edges[$x][] = array('to' => $y, 'game' => $g);
				}
			}
		}
	}

	// Depth-first, shortest first, so the simplest compensations are offered before the long ones.
	$options = array();
	for ($depth = 1; $depth <= $max_depth && count($options) < $limit; ++$depth)
	{
		_find_compensation_paths($edges, $start, $end, $depth, array($start => true), array(), $options, $limit);
	}
	return $options;
}

// Walks the links looking for a path of exactly $depth of them. $seen holds the players already on
// the path and $path the links taken, each link remembering the game so no game is used twice.
function _find_compensation_paths($edges, $from, $to, $depth, $seen, $path, &$options, $limit)
{
	if (count($options) >= $limit)
	{
		return;
	}
	if (!isset($edges[$from]))
	{
		return;
	}
	foreach ($edges[$from] as $edge)
	{
		if (count($options) >= $limit)
		{
			return;
		}
		$next = $edge['to'];
		foreach ($path as $taken)
		{
			if ($taken['game'] == $edge['game'])
			{
				continue 2;
			}
		}
		$step = array('game' => $edge['game'], 'slot1' => $from, 'slot2' => $next);
		if ($depth == 1)
		{
			if ($next === $to)
			{
				$options[] = array_merge($path, array($step));
			}
			continue;
		}
		// A player in the middle of the chain has to be somebody new: the one who settles at the
		// end is the player the primary swap left owing the opposite, and nobody may be visited
		// twice or the debts stop cancelling.
		if ($next === $to || isset($seen[$next]))
		{
			continue;
		}
		$seen[$next] = true;
		_find_compensation_paths($edges, $next, $to, $depth - 1, $seen, array_merge($path, array($step)), $options, $limit);
		unset($seen[$next]);
	}
}

// Says the teams in the player numbers of one particular seating. A team whose players are not
// all in this seating is dropped: only whole teams can sit on the equal blocks the hash
// describes, and SeatingDef falls back to an individual seating when they do not add up.
function teams_in_indexes($teams_by_user, $team_size, $user_to_index)
{
	if ($team_size <= 1 || empty($teams_by_user))
	{
		return array();
	}

	$teams = array();
	foreach ($teams_by_user as $members)
	{
		$seated = array();
		foreach ($members as $user_id)
		{
			if (isset($user_to_index[(int)$user_id]))
			{
				$seated[] = (int)$user_to_index[(int)$user_id];
			}
		}
		if (count($seated) == $team_size)
		{
			$teams[] = $seated;
		}
	}
	return $teams;
}

// Drops an event's stored seating when the scheme it was built for no longer holds.
//
// A seating is made for a particular number of players at a particular number of tables over a
// particular number of games - that is what its hash says and what its rows are. Change any of
// them and what is stored describes a different round: a seating for fifteen leaves the sixteenth
// player with nowhere to sit, and nothing downstream notices, because every page reads misc and
// takes it at its word.
//
// Dropping it loses nothing that matters. It is a plan, not a record - the games hold the record -
// and seating_optimization.php rebuilds misc.seating from the game records for a round that has
// already been played. What it does lose is the arrangement the organizer may have been looking
// at, which is why this only fires when the scheme really changed rather than on every save.
//
// Returns true when a seating was dropped, so the caller can say so.
function clear_event_seating_on_scheme_change($event_id, $old_scheme, $new_scheme)
{
	// A null anywhere means "not set"; compare them as numbers so null and 0 do not look like a
	// change from one to the other.
	$normalize = function($scheme)
	{
		return array((int)$scheme[0], (int)$scheme[1], (int)$scheme[2]);
	};
	if ($normalize($old_scheme) === $normalize($new_scheme))
	{
		return false;
	}
	return clear_event_seating($event_id);
}

// Removes misc.seating from an event, leaving the rest of misc alone. Returns true when there
// was one to remove.
function clear_event_seating($event_id)
{
	list($misc_str) = Db::record(get_label('event'), 'SELECT misc FROM events WHERE id = ?', $event_id);
	if (is_null($misc_str))
	{
		return false;
	}
	$misc = json_decode($misc_str);
	if (is_null($misc) || !isset($misc->seating))
	{
		return false;
	}
	unset($misc->seating);
	Db::exec(get_label('event'), 'UPDATE events SET misc = ? WHERE id = ?', json_encode($misc), (int)$event_id);
	return true;
}

// $team_size and $teams describe a team tournament: how many players are on a team, and which
// of this seating's player numbers make up each one. Pass them whenever they are known - the
// seating itself cannot tell a teammate pair from two players who merely never met.
//
// $restrictions are the pairs that were meant to be kept apart, in this seating's player numbers
// - see teams_in_indexes() and restrictions_in_indexes() for turning user ids into those. They
// are candidates, not facts: SeatingDef keeps only the ones the seating actually bears out.
function ensure_seating_existance($seating, $team_size = 1, $teams = null, $restrictions = null, $take_if_better = false)
{
	// Guarantee a dense 0-based structure so the stored JSON is an array, never an object.
	$seating = reindex_seating($seating);
	$seatingDef = new SeatingDef($seating, 0, 0, $restrictions, $team_size, $teams);

	$result = new stdClass();
	$result->hash     = null;
	$result->created  = false;
	$result->replaced = false;

	// Reject impossible configurations:
	// - players * games_per_player must be a positive multiple of 10 (10 seats per game).
	// - tables * 10 must not exceed players (a player can occupy only one table per round).
	// games == 0 from the array constructor already signals invalid input.
	$total_slots = $seatingDef->players * $seatingDef->games;
	if ($total_slots <= 0 || $total_slots % 10 !== 0 || $seatingDef->tables * 10 > $seatingDef->players)
	{
		return $result;
	}

	// The parameters promise that every player plays $games games; a seating that does not keep
	// that promise is rejected rather than stored under a hash that misdescribes it. Extracted
	// historical seatings are the ones that fail this - see seating_is_well_formed().
	if (!seating_is_well_formed($seating, $seatingDef->players, $seatingDef->tables, $seatingDef->games))
	{
		return $result;
	}

	$mapping = $seatingDef->normalizeRestrictions();
	$result->hash = $seatingDef->hash;

	$row = (new DbQuery('SELECT hash FROM seatings WHERE hash = ?', $seatingDef->hash))->next();
	if ($row)
	{
		// A seating that was really played is compared with the one we keep for its shape, and
		// takes its place if it is better - see seating_take_if_better().
		if ($take_if_better)
		{
			$result->replaced = seating_take_if_better($seatingDef->hash, SeatingDef::applyMapping($seating, $mapping));
		}
		return $result;
	}

	$normalized_seating = SeatingDef::applyMapping($seating, $mapping);
	// The row in the table gets its seat numbers put right; the caller's own seating is not
	// touched, so an event that was given a sheet keeps every seat the sheet said.
	$normalized_seating = seating_seats_put_right($seatingDef, $normalized_seating);
	$ps = $seatingDef->calculatePlayersScore($normalized_seating);
	$ns = $seatingDef->calculateNumbersScore($normalized_seating);
	$ts = $seatingDef->calculateTablesScore($normalized_seating);
	Db::exec(get_label('seating'),
		'INSERT INTO seatings (hash, seating, players_score, numbers_score, tables_score,' .
		' players_state, numbers_state, tables_state) VALUES (?, ?, ?, ?, ?, "", "", "")',
		$seatingDef->hash, json_encode($normalized_seating), $ps, $ns, $ts);

	$result->created = true;
	return $result;
}

//-------------------------------------------------------------------------------------------------------
// The seating of a round as a sheet of nicknames: what the Export button on the preparation page
// hands out, and what the upload beside it understands again.
//
// One block to a game, ten lines to a block - one line for each number at the table - and a
// column for each table, so a line is "whoever plays under this number", read across the tables.
// A blank line stands between the blocks. The games are the games of the round and the columns
// are its tables, which is the order the page shows them in.
//
// The columns are separated by tabs, or by commas where a CSV is asked for. It is the same
// sheet either way, and the upload tells which it has been handed by looking at it.
//
// Players are written by name because that is what the file is for. It is opened in a
// spreadsheet, read by a person, and sometimes rearranged there by hand before being handed
// back, and a column of user ids is none of those things.
//
// A seat whose place in the seating nobody is registered for is written the way the page shows
// it, as #<number>. The number is not decoration: two empty seats may be one absent player
// taking both his games or two different players taking one each, and those are two different
// arrangements, so the file has to keep them apart.
//-------------------------------------------------------------------------------------------------------
define('SEATING_TEXT_SEATS', 10);

// $slot_names says what to write for each place in the seating. seating_slot_names() builds it
// from a seating's mapping.
//
// $delimiter is what stands between the columns: a tab, which is what a spreadsheet takes
// without asking anything, or a comma for the CSV that some of them would rather open. Nothing
// else about the file changes, and the upload tells the two apart on its own.
function seating_to_text($rounds, $slot_names, $delimiter = "\t")
{
	$blocks = array();
	foreach ((array)$rounds as $round)
	{
		$lines = array();
		for ($seat = 0; $seat < SEATING_TEXT_SEATS; ++$seat)
		{
			$cells = array();
			foreach ((array)$round as $table)
			{
				$table = array_values((array)$table);
				$slot = isset($table[$seat]) ? (int)$table[$seat] : -1;
				$name = isset($slot_names[$slot]) ? $slot_names[$slot] : ('#' . ($slot + 1));
				$cells[] = seating_text_cell($name, $delimiter);
			}
			$lines[] = implode($delimiter, $cells);
		}
		$blocks[] = implode("\r\n", $lines);
	}

	// CRLF and a byte order mark, because the file is made to be opened on the machine it is
	// downloaded to: Excel on Windows reads a separated file without a mark as if it were in
	// the local code page, which turns every Cyrillic nickname into rubbish.
	// seating_from_text() takes the mark off again.
	return "\xEF\xBB\xBF" . implode("\r\n\r\n", $blocks) . "\r\n";
}

// A nickname on its way into a cell. A comma is an ordinary thing to have in a nickname and the
// separator of a CSV at the same time, so a cell holding one is wrapped in quotes with the
// quotes inside it doubled - the rule every spreadsheet already follows. A cell that needs none
// of that is left exactly as it is, which is nearly all of them.
function seating_text_cell($value, $delimiter)
{
	// A cell is one line with single spaces in it, whatever the nickname holds. A tab inside a
	// nickname would otherwise end up inside a CSV and make it look like a tab separated sheet,
	// and a newline would break the line in two - both of which turn the file into something
	// else entirely. The upload compares nicknames the same way, so a name that loses a tab
	// here is still the name it was when the sheet comes back - see seating_name_key().
	$collapsed = preg_replace('/\s+/u', ' ', $value);
	$value = trim(is_null($collapsed) ? $value : $collapsed);

	if (strpos($value, $delimiter) === false && strpos($value, '"') === false)
	{
		return $value;
	}
	return '"' . str_replace('"', '""', $value) . '"';
}

// A nickname as it is compared. Neither the case of it nor the spacing in it decides who
// somebody is, and both sides of the sheet ask this same question - the names written into it
// and the cells read back out - so that a nickname with odd spacing in it still finds its owner.
function seating_name_key($name)
{
	$name = (string)$name;
	$collapsed = preg_replace('/\s+/u', ' ', $name);
	return mb_strtolower(trim(is_null($collapsed) ? $name : $collapsed), 'UTF-8');
}

// One line back into cells, undoing seating_text_cell(). A quote opens a quoted cell only at the
// beginning of one: a nickname with a quote in the middle of it is left as written, which is
// what it means in a file made by hand.
function seating_split_line($line, $delimiter)
{
	$cells = array();
	$cell = '';
	$quoted = false;
	$len = strlen($line);
	for ($i = 0; $i < $len; ++$i)
	{
		$ch = $line[$i];
		if ($quoted)
		{
			if ($ch != '"')
			{
				$cell .= $ch;
			}
			else if ($i + 1 < $len && $line[$i + 1] == '"')
			{
				$cell .= '"';
				++$i;
			}
			else
			{
				$quoted = false;
			}
		}
		else if ($ch == '"' && trim($cell) == '')
		{
			$quoted = true;
			$cell = '';
		}
		else if ($ch == $delimiter)
		{
			$cells[] = $cell;
			$cell = '';
		}
		else
		{
			$cell .= $ch;
		}
	}
	$cells[] = $cell;
	return $cells;
}

// The same seating as a DimTom file: the json that https://dimtom.github.io/web_schedule reads
// and writes, so that a seating made here can be taken back to the tool that arranges them.
//
// DimTom knows players as numbers - a game is ten of them - and keeps the names it has for them
// in a list of its own beside the schedule. A place in our mapping is exactly that number, so
// the places become the numbers and the nicknames go into that list.
//
// Those nicknames are what makes the file worth bringing back. The upload reads the list, and
// where it names players of the round it seats them exactly where the file puts them, the same
// as our own sheet - see dimtom_named_rows() in api/ops/event.php. A schedule made in DimTom
// itself calls its players Player_01 and up, who are nobody here; such a file says only how the
// games are arranged, and the site fits the registered players into it.
function seating_to_dimtom($rounds, $slot_names)
{
	$rounds = array_values((array)$rounds);

	// The places that are really played, renumbered to 0..n-1 in order: DimTom counts its
	// players from zero with no gaps, and a mapping with holes in it would otherwise claim more
	// players than the seating seats.
	$places = array();
	foreach ($rounds as $round)
	{
		foreach ((array)$round as $table)
		{
			foreach ((array)$table as $seat)
			{
				$places[(int)$seat] = true;
			}
		}
	}
	$places = array_keys($places);
	sort($places, SORT_NUMERIC);

	$number = array();
	$people = array();
	foreach ($places as $place)
	{
		$number[$place] = count($people);
		$people[] = array(
			'id' => $number[$place],
			'name' => isset($slot_names[$place]) ? $slot_names[$place] : ('#' . ($place + 1)));
	}

	$games = array();
	$dimtom_rounds = array();
	$tables = 0;
	foreach ($rounds as $r => $round)
	{
		$game_ids = array();
		foreach ((array)$round as $table)
		{
			$players = array();
			foreach ((array)$table as $seat)
			{
				$players[] = $number[(int)$seat];
			}
			$game_ids[] = count($games);
			$games[] = array('id' => count($games), 'players' => $players);
		}
		$tables = max($tables, count($game_ids));
		$dimtom_rounds[] = array('id' => (int)$r, 'gameIds' => $game_ids);
	}

	// numAttempts is DimTom's name for the number of games a player gets. It works it out of a
	// schedule the same way when it reads one - by counting how often a player turns up.
	$players_count = count($people);
	$attempts = $players_count > 0 ? (int)floor(count($games) * SEATING_TEXT_SEATS / $players_count) : 0;

	$schedule = array(
		'configuration' => array(
			'numPlayers'  => $players_count,
			'numTables'   => $tables,
			'numRounds'   => count($dimtom_rounds),
			'numGames'    => count($games),
			'numAttempts' => $attempts,
			'numTeams'    => 0),
		'players' => array('people' => $people),
		'rounds'  => $dimtom_rounds,
		'games'   => $games);

	// Written out as it reads: the file is handed to a person as often as to a program, and
	// nicknames escaped into Вася help nobody.
	return json_encode($schedule, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
}

// What to write for each place in a seating: the player's nickname where somebody holds it, and
// #<number> where nobody does. $names is user id => nickname, as seating_user_names() gives it.
//
// Where two players answer to the same nickname - which happens, and not rarely - the nickname
// alone could not say which seat belonged to which of them, and the sheet would come back
// meaning something other than what it said. Both of them are written as "nickname (id)"
// instead, and only they: everybody whose nickname is his own keeps it plain. The upload reads
// that form back; see seating_player_by_cell().
//
// Pass $by_name from seating_round_players() so that the two sides agree on which nicknames
// those are. The seating alone is not enough to tell: a nickname can be shared with somebody
// who is playing this round but is not seated in this arrangement, and he is still there when
// the sheet comes back.
function seating_slot_names($mapping, $names, $by_name = array())
{
	$holders = array();
	foreach ((array)$mapping as $entry)
	{
		$uid = is_object($entry) ? (isset($entry->id) ? (int)$entry->id : 0) : (int)$entry;
		if ($uid > 0 && isset($names[$uid]))
		{
			$holders[$uid] = $names[$uid];
		}
	}

	$shared = array();
	$seen = array();
	foreach ($holders as $uid => $name)
	{
		$key = seating_name_key($name);
		if (isset($seen[$key]))
		{
			$shared[$key] = true;   // two of the seated players answer to it
		}
		$seen[$key] = true;
		if (isset($by_name[$key]) && $by_name[$key] == 0)
		{
			$shared[$key] = true;   // and so does somebody else playing this round
		}
	}

	$slot_names = array();
	foreach ((array)$mapping as $slot => $entry)
	{
		$slot = (int)$slot;
		$uid = is_object($entry) ? (isset($entry->id) ? (int)$entry->id : 0) : (int)$entry;
		if ($uid <= 0 || !isset($holders[$uid]))
		{
			$slot_names[$slot] = '#' . ($slot + 1);
			continue;
		}
		$name = $holders[$uid];
		$slot_names[$slot] = isset($shared[seating_name_key($name)]) ? ($name . ' (' . $uid . ')') : $name;
	}
	return $slot_names;
}

// A sheet in that format back into rows[game][table][seat], holding whatever each cell said.
// Nothing here knows about players: a cell is a piece of text, and who it stands for is the
// caller's business. This insists only on the shape of it - ten numbers to a game, every line
// of a game as wide as its first, and no cell left blank - and says which line is at fault
// where it is wrong.
//
// Blank lines separate the games, and any number of them does, so a file saved with a spare
// newline at the end still reads.
function seating_from_text($text)
{
	if (substr($text, 0, 3) == "\xEF\xBB\xBF")
	{
		$text = substr($text, 3);
	}
	$text = str_replace(array("\r\n", "\r"), "\n", $text);

	// Tabs or commas, told apart by the file itself rather than by its name. A tab cannot be
	// part of a nickname, so one anywhere in the file settles it; a comma can be, which is why
	// the comma only gets its turn when there is no tab to be had. seating_text_cell() puts a
	// cell that holds a comma in quotes and seating_split_line() reads those back, so a sheet
	// written here survives the journey either way.
	$delimiter = strpos($text, "\t") !== false ? "\t" : ',';

	$rounds = array();
	$block = array();      // the lines of the game being read, already split into cells
	$block_at = 0;         // the line the game started on, to say where a bad one is

	$close = function() use (&$rounds, &$block, &$block_at)
	{
		if (empty($block))
		{
			return;
		}
		if (count($block) != SEATING_TEXT_SEATS)
		{
			throw new Exc(get_label('Line [0]: the game starting here has [1] lines instead of [2] - one for each number at the table.',
				$block_at, count($block), SEATING_TEXT_SEATS));
		}
		$round = array();
		for ($t = 0; $t < count($block[0]); ++$t)
		{
			$table = array();
			for ($seat = 0; $seat < SEATING_TEXT_SEATS; ++$seat)
			{
				$table[] = $block[$seat][$t];
			}
			$round[] = $table;
		}
		$rounds[] = $round;
		$block = array();
	};

	$lines = explode("\n", $text);
	for ($i = 0; $i < count($lines); ++$i)
	{
		$line_no = $i + 1;
		if (trim($lines[$i]) == '')
		{
			$close();
			continue;
		}

		$cells = seating_split_line($lines[$i], $delimiter);
		foreach ($cells as $c => $cell)
		{
			$cells[$c] = trim($cell);
			if ($cells[$c] == '')
			{
				throw new Exc(get_label('Line [0], column [1] is empty. Every seat has to say who takes it.', $line_no, $c + 1));
			}
		}
		if (empty($block))
		{
			$block_at = $line_no;
		}
		else if (count($cells) != count($block[0]))
		{
			throw new Exc(get_label('Line [0] has [1] columns instead of [2] - every line of a game needs one column for each table.',
				$line_no, count($cells), count($block[0])));
		}
		$block[] = $cells;
	}
	$close();

	if (empty($rounds))
	{
		throw new Exc(get_label('There is no seating in this file.'));
	}
	return $rounds;
}

// Who the nicknames in a sheet may belong to, as array($by_name, $ids): the lower cased nickname
// of everybody playing this round, to the player it belongs to and 0 where more than one of them
// answers to it, and the set of their ids for the "nickname (id)" form.
//
// Only the people playing this round are listed. A nickname is not unique across the site, and a
// stranger of the same name from another city would otherwise be seated at a table he has never
// heard of.
//
// The players of the seating the round already carries count among them, which is what makes a
// sheet that was exported, moved about in a spreadsheet and handed straight back read: whatever
// the registrations happen to say, those people are demonstrably the ones playing. Pass the
// round's misc for that; without it only the registrations are read.
function seating_round_players($event_id, $tournament_id, $misc_str = NULL, $lang = NULL)
{
	global $_lang;

	if (is_null($lang))
	{
		$lang = $_lang;
	}

	$ids = array();
	$add = function($user_id) use (&$ids)
	{
		if ((int)$user_id > 0)
		{
			$ids[(int)$user_id] = true;
		}
	};

	$query = new DbQuery('SELECT user_id FROM event_regs WHERE event_id = ?', $event_id);
	while ($row = $query->next())
	{
		$add($row[0]);
	}

	if (!is_null($tournament_id) && (int)$tournament_id > 0)
	{
		// The same players the seating would have been generated for - see
		// load_reg_users_and_pairs() in api/ops/event.php, which reads this very list.
		$query = new DbQuery(
			'SELECT user_id FROM tournament_regs'.
			' WHERE tournament_id = ? AND (flags & ?) <> 0 AND (flags & ?) = 0',
			$tournament_id, USER_PERM_PLAYER, USER_TOURNAMENT_FLAG_NOT_ACCEPTED);
		while ($row = $query->next())
		{
			$add($row[0]);
		}
	}

	if (!is_null($misc_str))
	{
		$misc = is_string($misc_str) ? json_decode($misc_str) : $misc_str;
		if (!is_null($misc) && isset($misc->seating->mapping))
		{
			foreach ((array)$misc->seating->mapping as $entry)
			{
				$add(is_object($entry) ? (isset($entry->id) ? $entry->id : 0) : $entry);
			}
		}
	}

	if (empty($ids))
	{
		return array(array(), $ids);
	}

	// A name in the language the sheet was written in decides first. A player whose nickname in
	// English happens to be another player's nickname in Russian is no real doubt about who is
	// meant - the sheet was written out in one language, and in that language the two of them
	// are different words. Only where the language in hand cannot tell two players apart is
	// every other language consulted, which is what lets a sheet be handed back while the site
	// is in a different one.
	$note = function(&$map, $key, $user_id)
	{
		$map[$key] = (isset($map[$key]) && $map[$key] != $user_id) ? 0 : (int)$user_id;
	};
	$in_lang = array();
	$other_langs = array();

	$query = new DbQuery(
		'SELECT u.id, n.name, n.langs FROM users u'.
		' JOIN names n ON n.id = u.name_id'.
		' WHERE u.id IN (' . implode(',', array_keys($ids)) . ')');
	while ($row = $query->next())
	{
		$key = seating_name_key($row[1]);
		if ($key == '')
		{
			continue;
		}
		if (((int)$row[2] & $lang) != 0)
		{
			$note($in_lang, $key, $row[0]);
		}
		else
		{
			$note($other_langs, $key, $row[0]);
		}
	}

	// A 0 left in here means more than one player of this round answers to the nickname, and
	// the sheet writes both of those as "nickname (id)" rather than leaving it to be guessed at.
	$by_name = $in_lang;
	foreach ($other_langs as $key => $user_id)
	{
		if (!isset($by_name[$key]))
		{
			$by_name[$key] = $user_id;
		}
	}
	return array($by_name, $ids);
}

// The cells of a sheet turned into a seating the site can keep: rounds written in places, and a
// mapping saying who holds each place - the same two things every other seating is stored as.
// Every distinct cell becomes a place, in the order the cells are read.
//
// $by_name and $ids are what seating_round_players() gives.
//
// Comes back as array($rounds, $mapping, $unknown, $doubtful). The last two are the cells no
// player could be found for and the cells more than one player answers to, so that the caller
// can name all of them at once instead of stopping at the first.
function seating_places_from_names($rows, $by_name, $ids)
{
	$place_of = array();
	$mapping  = array();
	$unknown  = array();
	$doubtful = array();
	$rounds   = array();

	foreach ($rows as $game => $tables)
	{
		$round  = array();
		$seated = array();
		foreach ($tables as $table)
		{
			$seats = array();
			foreach ($table as $cell)
			{
				if (!isset($place_of[$cell]))
				{
					$place = count($mapping);
					$place_of[$cell] = $place;
					$mapping[$place] = seating_player_by_cell($cell, $by_name, $ids, $unknown, $doubtful);
				}
				$place = $place_of[$cell];
				if (isset($seated[$place]))
				{
					throw new Exc(get_label('[0] sits twice in game [1].', $cell, $game + 1));
				}
				$seated[$place] = true;
				$seats[] = $place;
			}
			$round[] = $seats;
		}
		$rounds[] = $round;
	}

	return array($rounds, $mapping, array_keys($unknown), array_keys($doubtful));
}

// One cell of a sheet: the player it names, or 0 for a place nobody holds. It is read as a
// nickname first, then as the #<number> of a place nobody is registered for, then as the
// "nickname (id)" the export falls back on where two players share a nickname - in that order,
// so that a player whose nickname genuinely looks like one of the other two still answers to it.
//
// A cell that names nobody is noted in $unknown or $doubtful and comes back as 0 as well, so
// that the caller can gather all of them before saying anything.
function seating_player_by_cell($cell, $by_name, $ids, &$unknown, &$doubtful)
{
	$key = seating_name_key($cell);
	if (isset($by_name[$key]) && $by_name[$key] > 0)
	{
		return (int)$by_name[$key];
	}

	if (preg_match('/^#[0-9]+$/', $cell))
	{
		return 0;
	}

	// The id has to be one of this round's players: a number in brackets copied from somewhere
	// else names nobody here, whatever it may name elsewhere on the site.
	if (preg_match('/^(.*) \(([0-9]+)\)$/u', $cell, $m) && isset($ids[(int)$m[2]]))
	{
		return (int)$m[2];
	}

	if (isset($by_name[$key]))
	{
		$doubtful[$cell] = true;   // more than one player of this round answers to it
	}
	else
	{
		$unknown[$cell] = true;
	}
	return 0;
}

//-------------------------------------------------------------------------------------------------------
// Who sits with whom, and how often: what seating_matrix.php draws and what the players score of
// a seating is made of. Kept here beside the rest of what a seating is, because both pages that
// show it - the round's seating and a stored one - ask the same question of two different things.
//-------------------------------------------------------------------------------------------------------

// counts[a][b] = counts[b][a] = the number of games a and b play at the same table. The seats hold
// whatever stands for a player - a user id in a round's seating, a place number in a stored one -
// and anything not greater than zero is a place nobody holds and meets nobody. A pair that never
// meets is simply absent, so read with isset().
//
// A player named twice at the same table counts once: that is a damaged seating, and it must not
// turn into a player meeting himself.
function seating_meeting_counts($rounds)
{
	$counts = array();
	foreach ((array)$rounds as $round)
	{
		foreach ((array)$round as $table)
		{
			$at_table = array();
			foreach ((array)$table as $id)
			{
				$id = (int)$id;
				if ($id > 0)
				{
					$at_table[$id] = true;
				}
			}
			$at_table = array_keys($at_table);
			for ($i = 0; $i < count($at_table); ++$i)
			{
				for ($j = $i + 1; $j < count($at_table); ++$j)
				{
					$a = $at_table[$i];
					$b = $at_table[$j];
					$counts[$a][$b] = (isset($counts[$a][$b]) ? $counts[$a][$b] : 0) + 1;
					$counts[$b][$a] = (isset($counts[$b][$a]) ? $counts[$b][$a] : 0) + 1;
				}
			}
		}
	}
	return $counts;
}

// How often two players meet in a seating like this one, on average: the mean over every pair of
// them. Where everybody plays the same number of games it is the arithmetic anybody would do by
// hand - nine opponents a game, times the games, shared out among the other players - and where
// they do not, it is still the average of the very numbers the matrix shows.
//
// This is what the colours are measured against: a pair that meets about this often is nothing to
// look at, and a pair far from it is the whole reason for looking.
function seating_meeting_average($counts, $ids)
{
	$n = count($ids);
	if ($n < 2)
	{
		return 0;
	}
	$sum = 0;
	foreach ($ids as $a)
	{
		foreach ($ids as $b)
		{
			if ($a != $b && isset($counts[$a][$b]))
			{
				$sum += $counts[$a][$b];
			}
		}
	}
	// Every pair has been counted from both ends, and there are n(n-1)/2 of them.
	return $sum / ($n * ($n - 1));
}

//-------------------------------------------------------------------------------------------------------
// The seat numbers of a seating, put right by construction rather than by trial.
//
// Who plays at which table in which game is settled before this is asked; what is left is the
// order of the ten players round each table. The numbers optimizer used to look for it by
// swapping two seats at a table and keeping the swap when the score went down, and it stops
// where no single swap helps - which is nearly always short of the best, because putting one
// player right breaks another, and mending him takes a swap at a different table that is no
// better taken by itself. Thousands of runs left seatings a few players away from perfect.
//
// But this is a question with an answer. The players and the tables of every game are the two
// sides of a graph, a seat is an edge between them, and its number is a colour; every table has
// each colour once. That such a colouring can be evened out for the players too is an old
// theorem (Konig's, and de Werra's for games that are not a multiple of ten), and the proof is
// the method: where a player has number a once too often and number b once too seldom, he swaps
// seats with whoever holds b at one of his a-tables; if that leaves the other with a to spare,
// he passes it on the same way at another table, and so on. The chain cannot go round for ever
// and ends at somebody it does no harm to, so every chain makes the seating strictly better and
// the end of them is a seating where no player has any number twice more than another.
//
// With the games a multiple of ten that is everything: each number comes out exactly as often as
// it should. Otherwise every player has a few numbers he gets once more than the rest, and the
// score also wants those spread - not two in one pair of numbers, the same on both halves of the
// table. The same chains move such an extra from one number to another without disturbing the
// balance, so they are walked about until nobody breaks a rule.
//-------------------------------------------------------------------------------------------------------
class SeatingNumbersBalancer
{
	private $seating;
	private $count = array();   // count[player][number] - how often he sits there
	private $where = array();   // where[player][number][key] = array(round, table)
	private $games = array();   // games[player]
	private $log = array();     // the swaps of the chain being tried, so that it can be undone

	// $seating[round][table][number] = player. Use isUsable() first: this takes it on trust that
	// every table is ten different players.
	function __construct($seating)
	{
		$this->seating = $seating;
		foreach ($seating as $r => $round)
		{
			foreach ($round as $t => $table)
			{
				foreach ($table as $k => $p)
				{
					if (!isset($this->count[$p]))
					{
						$this->count[$p] = array_fill(0, 10, 0);
						$this->where[$p] = array_fill(0, 10, array());
						$this->games[$p] = 0;
					}
					++$this->count[$p][$k];
					++$this->games[$p];
					$this->where[$p][$k][$r . '_' . $t] = array($r, $t);
				}
			}
		}
	}

	// Ten players to a table and nobody at it twice - anything else is a damaged seating, and
	// there the chains have nothing to stand on.
	static function isUsable($seating)
	{
		if (!is_array($seating) || count($seating) == 0)
		{
			return false;
		}
		foreach ($seating as $round)
		{
			if (!is_array($round))
			{
				return false;
			}
			foreach ($round as $table)
			{
				if (!is_array($table) || count($table) != 10 || array_keys($table) !== range(0, 9) ||
					count(array_unique($table)) != 10)
				{
					return false;
				}
			}
		}
		return true;
	}

	function getSeating()
	{
		return $this->seating;
	}

	// The two players at numbers $a and $b of one table change places. Doing it twice undoes it.
	private function swap($r, $t, $a, $b)
	{
		$key = $r . '_' . $t;
		$x = $this->seating[$r][$t][$a];
		$y = $this->seating[$r][$t][$b];
		$this->seating[$r][$t][$a] = $y;
		$this->seating[$r][$t][$b] = $x;

		unset($this->where[$x][$a][$key]);
		$this->where[$x][$b][$key] = array($r, $t);
		unset($this->where[$y][$b][$key]);
		$this->where[$y][$a][$key] = array($r, $t);
		--$this->count[$x][$a];
		++$this->count[$x][$b];
		--$this->count[$y][$b];
		++$this->count[$y][$a];
	}

	// One sitting of $p goes from number $a to number $b, and whoever that leaves with two more
	// of $a than of $b passes one on at another table, to the end of the chain. No table is used
	// twice. Returns the player the chain ended at, or null where it could not be carried through
	// - which the counts say cannot happen, and which leaves the swaps made so far in the log.
	private function chain($p, $a, $b, $random)
	{
		$used = array();
		$cur = $p;
		while (true)
		{
			$keys = array();
			foreach ($this->where[$cur][$a] as $key => $rt)
			{
				if (!isset($used[$key]))
				{
					$keys[] = $key;
				}
			}
			if (empty($keys))
			{
				return null;
			}
			$key = $random ? $keys[mt_rand(0, count($keys) - 1)] : $keys[0];
			$used[$key] = true;
			list($r, $t) = $this->where[$cur][$a][$key];
			$other = $this->seating[$r][$t][$b];

			$this->swap($r, $t, $a, $b);
			$this->log[] = array($r, $t, $a, $b);

			if ($this->count[$other][$a] - $this->count[$other][$b] >= 2)
			{
				$cur = $other;
				continue;
			}
			return $other;
		}
	}

	private function undo()
	{
		for ($i = count($this->log) - 1; $i >= 0; --$i)
		{
			$this->swap($this->log[$i][0], $this->log[$i][1], $this->log[$i][2], $this->log[$i][3]);
		}
		$this->log = array();
	}

	// Until no player has any number twice more often than another. Every chain lowers the sum
	// of the squares of the counts, so this ends; false only if a chain could not be made, and
	// then the seating is still a seating - merely not a better one.
	function balanceSingles()
	{
		do
		{
			$changed = false;
			foreach (array_keys($this->count) as $p)
			{
				while (true)
				{
					$a = 0;
					$b = 0;
					for ($k = 1; $k < 10; ++$k)
					{
						if ($this->count[$p][$k] > $this->count[$p][$a])
						{
							$a = $k;
						}
						if ($this->count[$p][$k] < $this->count[$p][$b])
						{
							$b = $k;
						}
					}
					if ($this->count[$p][$a] - $this->count[$p][$b] < 2)
					{
						break;
					}
					$this->log = array();
					if (is_null($this->chain($p, $a, $b, false)))
					{
						$this->undo();
						return false;
					}
					$changed = true;
				}
			}
		}
		while ($changed);
		$this->log = array();
		return true;
	}

	// How many of the pair and half rules one player breaks - by the very test
	// SeatingDef::calculateNumbersScore() calls a seating imperfect by.
	private function violations($p)
	{
		$c = $this->count[$p];
		$g = $this->games[$p];
		$v = 0;
		for ($j = 0; $j < 10; $j += 2)
		{
			$d = $g / 5 - $c[$j] - $c[$j + 1];
			if ($d * $d >= 1)
			{
				++$v;
			}
		}
		for ($j = 0; $j < 10; $j += 5)
		{
			$d = $g / 2 - $c[$j] - $c[$j + 1] - $c[$j + 2] - $c[$j + 3] - $c[$j + 4];
			if ($d * $d >= 1)
			{
				++$v;
			}
		}
		return $v;
	}

	// For games that are not a multiple of ten, after balanceSingles(): the numbers each player
	// gets once more than the rest are moved about until nobody breaks a pair or a half rule.
	// A step takes one player who breaks one and tries every move of one of his extras to a
	// number he has less of; the best of them is taken when it does not make things worse - and
	// once in a while when it does, to get off a ledge. Returns the number of rules still
	// broken; it gives up after $steps or $seconds, whichever comes first.
	function spreadExtras($steps = 3000, $seconds = 3)
	{
		$players = array_keys($this->count);
		$total = 0;
		foreach ($players as $p)
		{
			$total += $this->violations($p);
		}

		$started = microtime(true);
		for ($step = 0; $total > 0 && $step < $steps; ++$step)
		{
			if (($step & 15) == 15 && microtime(true) - $started > $seconds)
			{
				break;
			}

			$bad = array();
			foreach ($players as $p)
			{
				if ($this->violations($p) > 0)
				{
					$bad[] = $p;
				}
			}
			$p = $bad[mt_rand(0, count($bad) - 1)];

			$best_log = null;
			$best_delta = PHP_INT_MAX;
			for ($a = 0; $a < 10; ++$a)
			{
				for ($b = 0; $b < 10; ++$b)
				{
					if ($this->count[$p][$a] - $this->count[$p][$b] != 1)
					{
						continue;
					}
					$this->log = array();
					$z = $this->chain($p, $a, $b, true);
					if (is_null($z))
					{
						$this->undo();
						continue;
					}
					// Only the two ends of a chain come out of it changed: everybody between
					// them gave away what he was given.
					$after = $this->violations($p) + ($z != $p ? $this->violations($z) : 0);
					$log = $this->log;
					$this->undo();
					$before = $this->violations($p) + ($z != $p ? $this->violations($z) : 0);
					$delta = $after - $before;
					// Among equals the later one sometimes, so that the same move is not
					// taken and taken back for ever.
					if ($delta < $best_delta || ($delta == $best_delta && mt_rand(0, 1) == 0))
					{
						$best_delta = $delta;
						$best_log = $log;
					}
				}
			}

			if (!is_null($best_log) && ($best_delta <= 0 || mt_rand(0, 9) == 0))
			{
				foreach ($best_log as $s)
				{
					$this->swap($s[0], $s[1], $s[2], $s[3]);
				}
				$total += $best_delta;
			}
		}
		$this->log = array();
		return $total;
	}
}

// The seat numbers of a seating put right: the same players at the same tables in the same games,
// in a better order round each of them. A seating this cannot work on - one that is damaged -
// comes back as it was. The caller scores what comes back and keeps it only if it is better;
// with the games a multiple of ten it always is the best there can be.
function seating_balance_numbers($seating, $seconds = 3)
{
	if (!SeatingNumbersBalancer::isUsable($seating))
	{
		return $seating;
	}
	$balancer = new SeatingNumbersBalancer($seating);
	if ($balancer->balanceSingles())
	{
		$balancer->spreadExtras(3000, $seconds);
	}
	return $balancer->getSeating();
}

// A seating on its way into the seatings table, with its seat numbers put right first - so that
// no seating is ever stored with numbers worse than they need be, and optimizing them is no
// longer a stage a seating has to wait its turn for. What comes back is the balanced seating
// where that scores better and the one handed in where it does not; nothing here can fail a
// write, so whatever goes wrong the seating comes back as it was. $seconds is as long as the
// spreading of the extras may take - a page is waiting for this, and it only matters where the
// games are not a multiple of ten.
function seating_numbers_put_right($seatingDef, $seating, $seconds = 1)
{
	try
	{
		$before = $seatingDef->calculateNumbersScore($seating);
		if ($before <= 0)
		{
			return $seating;
		}
		$balanced = seating_balance_numbers($seating, $seconds);
		if ($seatingDef->calculateNumbersScore($balanced) < $before)
		{
			return $balanced;
		}
	}
	catch (\Throwable $e)
	{
		Exc::log($e);
	}
	return $seating;
}

//-------------------------------------------------------------------------------------------------------
// Who sits next to whom.
//
// The numbers score looks at a player by himself - how often he sits at each number - and is
// satisfied by a seating in which everybody moves one seat on after every game: each of them
// visits every number, and each of them has the same two neighbours all tournament long. Nothing
// in it says who sits beside whom, so what the seatings had there was chance, and chance leaves
// pairs side by side in most of the games they share - eight of twelve at one table, four of four
// in a final.
//
// The mixing score is about pairs. Two players who share a table are, by chance, in any given
// place relative to each other one time in nine: the second right after the first (seat 1 comes
// after seat 10 - the table is a ring), two seats on, and so on round. What is counted is how
// often the second sits right after the first, for every ordered pair, against a ninth of their
// meetings - which says both that two players are neighbours too often and that one of them is
// always on the same side of the other - and, at a lower weight, how often a pair sits two,
// three, four and five seats apart, so that the neighbours are not mixed by leaving the same two
// players opposite each other all tournament.
//
// It is measured between two marks: what chance gives, and the least there could be if every
// pair had its share to the nearest whole number. A seating at the first is at 0%, at the second
// at 100%. That least is a mark and not a promise - with the numbers kept perfect about half of
// the way to it is what there is, three quarters at one table - and a seating can be worse than
// chance, as the ones the numbers were balanced in without a thought for this often are.
//
// Mixing never costs anything else. It rearranges the seats within a table and nothing more, so
// who plays with whom and at which table is not touched; and it moves players only in ways that
// leave every count of the numbers score where it was - see SeatingMixer.
//-------------------------------------------------------------------------------------------------------

// What the other distances weigh against the neighbours.
define('SEATING_MIX_FAR_WEIGHT', 0.2);
// How many chains are tried when a seating is mixed in passing, as it is stored: a twentieth of a
// second, which takes it most of the way the search goes at all.
define('SEATING_MIX_QUICK_MOVES', 10000);

// The least a sum of squared distances from $values can be when whole numbers adding up to
// $total are put in their place: each rounded down, and the ones that lose the most by it
// rounded up instead until the total is met.
function seating_mixing_least($values, $total)
{
	$fractions = array();
	$sum = 0;
	foreach ($values as $v)
	{
		$f = floor($v);
		$sum += $f;
		$fractions[] = $v - $f;
	}
	rsort($fractions);
	$up = (int)round($total - $sum);
	$least = 0;
	foreach ($fractions as $i => $f)
	{
		$least += ($i < $up) ? (1 - $f) * (1 - $f) : $f * $f;
	}
	return $least;
}

// The mixing of a seating: ->score, ->chance and ->least as described above, and ->percent - null
// where there is nothing to say: a table that is not ten players, or nothing to mix, as when
// nobody meets anybody twice. $seating[game][table][seat] holds player numbers from 0, as a stored
// seating does and as normalize_seating_to_indices() makes of a round's; a seat nobody holds is
// anything below that.
function seating_mixing($seating, $far_weight = SEATING_MIX_FAR_WEIGHT)
{
	$result = new stdClass();
	$result->score = 0;
	$result->chance = 0;
	$result->least = 0;
	$result->percent = null;

	$M = array();    // meetings, by "a_b" with a < b
	$D = array();    // by "a_b", any order: how often b sits right after a
	$K = array();    // by distance 2..5, then "a_b" with a < b
	$tables = 0;
	foreach ((array)$seating as $round)
	{
		foreach ((array)$round as $table)
		{
			$table = array_values((array)$table);
			if (count($table) != 10)
			{
				return $result;
			}
			++$tables;
			for ($i = 0; $i < 10; ++$i)
			{
				$a = (int)$table[$i];
				if ($a < 0)
				{
					return $result;
				}
				$b = (int)$table[($i + 1) % 10];
				$key = $a . '_' . $b;
				$D[$key] = (isset($D[$key]) ? $D[$key] : 0) + 1;
				for ($j = $i + 1; $j < 10; ++$j)
				{
					$b = (int)$table[$j];
					$key = $a < $b ? $a . '_' . $b : $b . '_' . $a;
					$M[$key] = (isset($M[$key]) ? $M[$key] : 0) + 1;
					$d = min($j - $i, 10 - ($j - $i));
					if ($d >= 2)
					{
						$K[$d][$key] = (isset($K[$d][$key]) ? $K[$d][$key] : 0) + 1;
					}
				}
			}
		}
	}
	if (empty($M))
	{
		return $result;
	}

	$order = 0;
	$far = 0;
	$meetings = 0;
	$ninths = array();
	$twice = array();
	foreach ($M as $key => $m)
	{
		$meetings += $m;
		$e = $m / 9;
		$ninths[] = $e;
		$twice[] = 2 * $e;
		list($a, $b) = explode('_', $key);
		$x = (isset($D[$key]) ? $D[$key] : 0) - $e;
		$order += $x * $x;
		$back = $b . '_' . $a;
		$x = (isset($D[$back]) ? $D[$back] : 0) - $e;
		$order += $x * $x;
		for ($d = 2; $d <= 5; ++$d)
		{
			// two ways round the table to be two, three or four seats apart, one to be opposite
			$x = (isset($K[$d][$key]) ? $K[$d][$key] : 0) - $e * ($d == 5 ? 1 : 2);
			$far += $x * $x;
		}
	}
	$result->score = $order + $far_weight * $far;
	// By chance a pair is in a given place a ninth of the time - two ninths where there are two
	// ways round - and each game by itself, so the squares come to p(1 - p) a meeting: 8/81 for
	// each of the two orders, 14/81 for each of three distances and 8/81 for the fourth.
	$result->chance = $meetings * (16 + $far_weight * 50) / 81;
	// A table of ten has ten pairs one right after the other, ten at each of the distances two
	// to four and five opposite: that is what the whole numbers have to add up to.
	$result->least = seating_mixing_least(array_merge($ninths, $ninths), 10 * $tables) +
		$far_weight * (3 * seating_mixing_least($twice, 10 * $tables) + seating_mixing_least($ninths, 5 * $tables));

	if ($result->chance - $result->least > 0.0001)
	{
		$result->percent = 100 * min(max(($result->chance - $result->score) / ($result->chance - $result->least), 0), 1);
	}
	return $result;
}

// counts[a][b] = counts[b][a] = the number of games a and b sit side by side, seats 10 and 1
// being side by side as any others. The seats hold what seating_meeting_counts() takes, and a
// place nobody holds - anything not above zero - is beside nobody. A pair that never sits so is
// absent, so read with isset().
function seating_neighbour_counts($rounds)
{
	$counts = array();
	foreach ((array)$rounds as $round)
	{
		foreach ((array)$round as $table)
		{
			$table = array_values((array)$table);
			$n = count($table);
			if ($n < 3)
			{
				continue;
			}
			for ($i = 0; $i < $n; ++$i)
			{
				$a = (int)$table[$i];
				$b = (int)$table[($i + 1) % $n];
				if ($a > 0 && $b > 0 && $a != $b)
				{
					$counts[$a][$b] = (isset($counts[$a][$b]) ? $counts[$a][$b] : 0) + 1;
					$counts[$b][$a] = (isset($counts[$b][$a]) ? $counts[$b][$a] : 0) + 1;
				}
			}
		}
	}
	return $counts;
}

// The search for a seating better mixed: the seats within every table of every game rearranged,
// who plays with whom and at which table left exactly as it is, and every count the numbers
// score is made of - a player at a number, at a pair of numbers, in a half of the table - kept
// within the bounds it is perfect in.
//
// The move is a chain. Two numbers are taken, i and j, and a table: the player at i there goes
// to j and the player at j to i. That leaves the second with i once too often, so another table
// is found where he sits at i and the same is done there; and so on until the chain comes back
// to the player it began with. Everybody in it has given a number up and been given the same
// one back, so no count has changed at all. Where the games are not a multiple of ten the
// counts have room in them - a player sits at a number once or twice - and a chain may also
// stop early, at a player who can take one more game at i and one less at j.
//
// A chain is followed first and weighed only if it can be made, and nothing is moved until it is
// taken. It is annealed over as SeatingAnnealer does: a chain that makes the mixing worse is
// still taken now and then, often at first and less and less as it cools, and the best seating
// met on the way is the one kept.
//
// Chains are short on purpose. A long one moves players at many tables at once and is next to
// never worth taking, and the search with chains of four reaches what it reaches with sixteen
// in a quarter of the time. What it reaches is a ceiling of its own: letting the numbers go out
// of bounds at a price and squeezing them back gets no further, so it is the numbers, kept
// perfect, that set it - and they are not to be given up for this.
class SeatingMixer
{
	const T_START = 1.0;
	const T_END = 0.05;
	const CHAIN_LIMIT = 4;

	public $usable = false;      // tables of ten, players that are numbers, counts within bounds

	private $players;
	private $far_weight;
	private $seating;
	private $slots = array();    // slot => array(round, table)
	private $at = array();       // at[player][seat][slot] = true
	private $cnt = array();      // cnt[player][seat]
	private $pc = array();       // pc[player][seat >> 1]
	private $hc = array();       // hc[player][seat < 5 ? 0 : 1]
	private $lo;                 // the bounds of a seat, of a pair of seats, of a half of the table
	private $hi;
	private $open;               // whether a chain may stop before it closes
	private $E = array();        // E[a * players + b] - a ninth of their meetings
	private $D = array();        // D[a * players + b] - how often b sits right after a
	private $K = array();        // K[((d - 2) * players + a) * players + b], a < b - d seats apart
	private $cost = 0;
	private $best;
	private $best_cost = 0;
	private static $edges = null;   // edges[i][j] - the seats whose right-hand neighbour changes
	private static $others = null;  // others[i][j] - array(seat, distance to i, distance to j)

	// $seating[game][table][seat] holds player numbers from 0, every table ten of them, and
	// $games is how many each of them plays. Anything else leaves ->usable false, and so does a
	// seating whose numbers are not perfect: the chains keep the counts where they are, which
	// is only worth doing where they are right.
	function __construct($seating, $players, $games, $far_weight = SEATING_MIX_FAR_WEIGHT)
	{
		$this->players = $players;
		$this->far_weight = $far_weight;
		$this->seating = $seating;
		$this->best = $seating;
		$this->lo = array((int)floor($games / 10), (int)floor($games / 5), (int)floor($games / 2));
		$this->hi = array((int)ceil($games / 10), (int)ceil($games / 5), (int)ceil($games / 2));
		$this->open = ($games % 10) != 0;
		if ($players < 10 || $games < 1 || !is_array($seating))
		{
			return;
		}
		self::geometry();

		$this->cnt = array_fill(0, $players, array_fill(0, 10, 0));
		$this->pc = array_fill(0, $players, array_fill(0, 5, 0));
		$this->hc = array_fill(0, $players, array_fill(0, 2, 0));
		$this->at = array_fill(0, $players, array_fill(0, 10, array()));
		$this->D = array_fill(0, $players * $players, 0);
		$this->E = array_fill(0, $players * $players, 0);
		$this->K = array_fill(0, 4 * $players * $players, 0);
		foreach ($seating as $r => $round)
		{
			if (!is_array($round))
			{
				return;
			}
			foreach ($round as $t => $table)
			{
				if (!is_array($table) || count($table) != 10)
				{
					return;
				}
				$slot = count($this->slots);
				$this->slots[] = array($r, $t);
				$here = array();
				for ($i = 0; $i < 10; ++$i)
				{
					if (!isset($table[$i]) || !is_int($table[$i]) || $table[$i] < 0 || $table[$i] >= $players || isset($here[$table[$i]]))
					{
						return;
					}
					$here[$table[$i]] = true;
				}
				for ($i = 0; $i < 10; ++$i)
				{
					$a = $table[$i];
					++$this->cnt[$a][$i];
					++$this->pc[$a][$i >> 1];
					++$this->hc[$a][$i < 5 ? 0 : 1];
					$this->at[$a][$i][$slot] = true;
					++$this->D[$a * $players + $table[($i + 1) % 10]];
					for ($j = $i + 1; $j < 10; ++$j)
					{
						$b = $table[$j];
						$this->E[$a * $players + $b] += 1 / 9;
						$this->E[$b * $players + $a] += 1 / 9;
						$d = min($j - $i, 10 - ($j - $i));
						if ($d >= 2)
						{
							++$this->K[(($d - 2) * $players + min($a, $b)) * $players + max($a, $b)];
						}
					}
				}
			}
		}
		if (count($this->slots) < 2)
		{
			return;
		}
		for ($a = 0; $a < $players; ++$a)
		{
			for ($k = 0; $k < 10; ++$k)
			{
				if ($this->cnt[$a][$k] < $this->lo[0] || $this->cnt[$a][$k] > $this->hi[0])
				{
					return;
				}
			}
			for ($k = 0; $k < 5; ++$k)
			{
				if ($this->pc[$a][$k] < $this->lo[1] || $this->pc[$a][$k] > $this->hi[1])
				{
					return;
				}
			}
			for ($k = 0; $k < 2; ++$k)
			{
				if ($this->hc[$a][$k] < $this->lo[2] || $this->hc[$a][$k] > $this->hi[2])
				{
					return;
				}
			}
		}

		// The score, as seating_mixing() counts it - so that what is searched is what is shown.
		for ($a = 0; $a < $players; ++$a)
		{
			for ($b = 0; $b < $players; ++$b)
			{
				$e = $this->E[$a * $players + $b];
				if ($a == $b || $e <= 0)
				{
					continue;
				}
				$x = $this->D[$a * $players + $b] - $e;
				$this->cost += $x * $x;
				if ($a < $b && $far_weight > 0)
				{
					for ($d = 2; $d <= 5; ++$d)
					{
						$x = $this->K[(($d - 2) * $players + $a) * $players + $b] - $e * ($d == 5 ? 1 : 2);
						$this->cost += $far_weight * $x * $x;
					}
				}
			}
		}
		$this->best_cost = $this->cost;
		$this->usable = true;
	}

	// What changing the seats i and j of a table touches, whatever the table: worked out once.
	private static function geometry()
	{
		if (!is_null(self::$edges))
		{
			return;
		}
		self::$edges = array();
		self::$others = array();
		for ($i = 0; $i < 10; ++$i)
		{
			for ($j = 0; $j < 10; ++$j)
			{
				if ($i == $j)
				{
					continue;
				}
				$e = array(($i + 9) % 10 => true, $i => true, ($j + 9) % 10 => true, $j => true);
				self::$edges[$i][$j] = array_keys($e);
				$o = array();
				for ($k = 0; $k < 10; ++$k)
				{
					if ($k == $i || $k == $j)
					{
						continue;
					}
					$di = min(abs($k - $i), 10 - abs($k - $i));
					$dj = min(abs($k - $j), 10 - abs($k - $j));
					if ($di != $dj)
					{
						$o[] = array($k, $di, $dj);
					}
				}
				self::$others[$i][$j] = $o;
			}
		}
	}

	function getBest()
	{
		return $this->best;
	}

	function getBestCost()
	{
		return $this->best_cost;
	}

	function getSeating()
	{
		return $this->seating;
	}

	// Whether $p can sit one game more at $to and one less at $from with every count of his
	// still within its bounds.
	private function hasRoom($p, $from, $to)
	{
		if ($this->cnt[$p][$from] <= $this->lo[0] || $this->cnt[$p][$to] >= $this->hi[0])
		{
			return false;
		}
		$a = $from >> 1;
		$b = $to >> 1;
		if ($a != $b && ($this->pc[$p][$a] <= $this->lo[1] || $this->pc[$p][$b] >= $this->hi[1]))
		{
			return false;
		}
		$a = $from < 5 ? 0 : 1;
		$b = $to < 5 ? 0 : 1;
		if ($a != $b && ($this->hc[$p][$a] <= $this->lo[2] || $this->hc[$p][$b] >= $this->hi[2]))
		{
			return false;
		}
		return true;
	}

	private function moveCount($p, $from, $to)
	{
		--$this->cnt[$p][$from];
		++$this->cnt[$p][$to];
		--$this->pc[$p][$from >> 1];
		++$this->pc[$p][$to >> 1];
		--$this->hc[$p][$from < 5 ? 0 : 1];
		++$this->hc[$p][$to < 5 ? 0 : 1];
	}

	// $moves chains tried at one temperature. Returns how many of them were taken.
	function run($moves, $temp)
	{
		if (!$this->usable)
		{
			return 0;
		}
		$P = $this->players;
		$PP = $P * $P;
		$n = count($this->slots);
		$far = $this->far_weight > 0;
		$w = $this->far_weight;
		$taken = 0;
		for ($m = 0; $m < $moves; ++$m)
		{
			$i = mt_rand(0, 9);
			$j = mt_rand(0, 8);
			if ($j >= $i)
			{
				++$j;
			}
			$slot = mt_rand(0, $n - 1);

			// The chain is followed first, and nothing is counted until it is known to be one
			// that can be made: most of them cannot, and following costs next to nothing.
			list($r, $t) = $this->slots[$slot];
			$first = $this->seating[$r][$t][$i];
			$may_stop = $this->open && $this->hasRoom($first, $i, $j);
			$chain = array($slot);
			$used = array($slot => true);
			$last = -1;       // where an unclosed chain stopped: the player left with one more i
			while (true)
			{
				list($r, $t) = $this->slots[$slot];
				$y = $this->seating[$r][$t][$j];
				if ($y == $first)
				{
					break;
				}
				$room = $may_stop && $this->hasRoom($y, $j, $i);
				if ($room && mt_rand(0, 1) == 0)
				{
					$last = $y;
					break;
				}
				// another table where he sits at i
				$next = -1;
				if (count($chain) < self::CHAIN_LIMIT)
				{
					$seen = 0;
					foreach ($this->at[$y][$i] as $c => $_)
					{
						if (!isset($used[$c]) && mt_rand(0, $seen++) == 0)
						{
							$next = $c;
						}
					}
				}
				if ($next < 0)
				{
					if ($room)
					{
						$last = $y;
						break;
					}
					continue 2;
				}
				$slot = $next;
				$chain[] = $slot;
				$used[$slot] = true;
			}

			$edges = self::$edges[$i][$j];
			$others = self::$others[$i][$j];
			$dd = array();    // what the chain adds to D, by its index
			$dk = array();    // and to K
			foreach ($chain as $slot)
			{
				list($r, $t) = $this->slots[$slot];
				$table = $this->seating[$r][$t];
				$x = $table[$i];
				$y = $table[$j];
				foreach ($edges as $k)
				{
					$a = $table[$k];
					$b = $table[($k + 1) % 10];
					$key = $a * $P + $b;
					$dd[$key] = (isset($dd[$key]) ? $dd[$key] : 0) - 1;
					if ($a == $x)
					{
						$a = $y;
					}
					else if ($a == $y)
					{
						$a = $x;
					}
					if ($b == $x)
					{
						$b = $y;
					}
					else if ($b == $y)
					{
						$b = $x;
					}
					$key = $a * $P + $b;
					$dd[$key] = (isset($dd[$key]) ? $dd[$key] : 0) + 1;
				}
				if ($far)
				{
					foreach ($others as $o)
					{
						// $z was $o[1] seats from $x and $o[2] from $y; now it is the other way round
						$z = $table[$o[0]];
						if ($o[1] >= 2)
						{
							$base = ($o[1] - 2) * $P;
							$key = $z < $x ? ($base + $z) * $P + $x : ($base + $x) * $P + $z;
							$dk[$key] = (isset($dk[$key]) ? $dk[$key] : 0) - 1;
							$key = $z < $y ? ($base + $z) * $P + $y : ($base + $y) * $P + $z;
							$dk[$key] = (isset($dk[$key]) ? $dk[$key] : 0) + 1;
						}
						if ($o[2] >= 2)
						{
							$base = ($o[2] - 2) * $P;
							$key = $z < $y ? ($base + $z) * $P + $y : ($base + $y) * $P + $z;
							$dk[$key] = (isset($dk[$key]) ? $dk[$key] : 0) - 1;
							$key = $z < $x ? ($base + $z) * $P + $x : ($base + $x) * $P + $z;
							$dk[$key] = (isset($dk[$key]) ? $dk[$key] : 0) + 1;
						}
					}
				}
			}

			$delta = 0;
			foreach ($dd as $key => $c)
			{
				if ($c != 0)
				{
					$delta += $c * (2 * ($this->D[$key] - $this->E[$key]) + $c);
				}
			}
			if ($far)
			{
				foreach ($dk as $key => $c)
				{
					if ($c != 0)
					{
						// the share of the pair at this distance: two ninths of their meetings,
						// one ninth opposite
						$e = $this->E[$key % $PP] * ($key >= 3 * $PP ? 1 : 2);
						$delta += $w * $c * (2 * ($this->K[$key] - $e) + $c);
					}
				}
			}
			if ($delta > 0 && mt_rand() / mt_getrandmax() >= exp(-$delta / $temp))
			{
				continue;
			}

			foreach ($dd as $key => $c)
			{
				$this->D[$key] += $c;
			}
			foreach ($dk as $key => $c)
			{
				$this->K[$key] += $c;
			}
			foreach ($chain as $slot)
			{
				list($r, $t) = $this->slots[$slot];
				$x = $this->seating[$r][$t][$i];
				$y = $this->seating[$r][$t][$j];
				$this->seating[$r][$t][$i] = $y;
				$this->seating[$r][$t][$j] = $x;
				unset($this->at[$x][$i][$slot]);
				$this->at[$x][$j][$slot] = true;
				unset($this->at[$y][$j][$slot]);
				$this->at[$y][$i][$slot] = true;
			}
			if ($last >= 0)
			{
				$this->moveCount($first, $i, $j);
				$this->moveCount($last, $j, $i);
			}
			$this->cost += $delta;
			++$taken;
			if ($this->cost < $this->best_cost - 0.000001)
			{
				$this->best_cost = $this->cost;
				$this->best = $this->seating;
			}
		}
		return $taken;
	}

	// The temperature at a point of the run, 0 at its start to 1 at its end.
	static function temperature($progress)
	{
		$progress = min(max($progress, 0), 1);
		return self::T_START * pow(self::T_END / self::T_START, $progress);
	}
}

// A seating mixed in passing: cold from the start, so that nothing that makes it worse is ever
// taken, and for a moment only. What comes back is never worse mixed than what went in, its
// numbers are where they were, and whatever goes wrong the seating comes back as it was.
function seating_mix($seatingDef, $seating, $moves = SEATING_MIX_QUICK_MOVES)
{
	try
	{
		$mixer = new SeatingMixer($seating, $seatingDef->players, $seatingDef->games);
		if ($mixer->usable)
		{
			for ($m = 0; $m < $moves; $m += 1000)
			{
				$mixer->run(1000, SeatingMixer::T_END);
			}
			return $mixer->getBest();
		}
	}
	catch (\Throwable $e)
	{
		Exc::log($e);
	}
	return $seating;
}

// A seating on its way into the seatings table, or into a round: its seat numbers put right -
// see seating_numbers_put_right() - and then its neighbours mixed for a moment, which leaves the
// numbers where they were put. Whoever takes it from there has both; the search that mixes
// properly (the numbers task of seating_optimization.php) comes to it in its turn.
function seating_seats_put_right($seatingDef, $seating, $seconds = 1)
{
	return seating_mix($seatingDef, seating_numbers_put_right($seatingDef, $seating, $seconds));
}

//-------------------------------------------------------------------------------------------------------
// The version of a stored seating.
//
// Two numbers. The first counts the times the search for who plays with whom and at which table
// has bettered the seating; the second, the times the seats within its tables have been bettered
// since the last of those - the neighbours mixed, or the numbers mended. A round notes the
// version of the seating it takes, and is offered the seating again when the version has moved on.
//
// There used to be three: players, tables, numbers. The tables have no search of their own any
// more - they are looked for together with the players - and the numbers are worked out, not
// searched for, so the middle one stood at nought and the last one hardly moved. A round that
// noted a version in threes is compared in threes, from the same counters, so that it is not
// taken for out of date on the day the notation changed.
//-------------------------------------------------------------------------------------------------------
function seating_version_string($players_runs, $players_void_runs, $numbers_runs, $numbers_void_runs)
{
	return ((int)$players_runs - (int)$players_void_runs) . '.' . ((int)$numbers_runs - (int)$numbers_void_runs);
}

// What is known of the version of the seating $hash names, or null where there is none: ->version
// as it is written now, ->old as it was written in threes, and ->runs - how many times anything
// has been at it at all, which is nought for a seating fresh from the generator.
function seating_version($hash)
{
	$row = (new DbQuery(
		'SELECT players_runs, players_void_runs, tables_runs, tables_void_runs, numbers_runs, numbers_void_runs FROM seatings WHERE hash = ?',
		$hash))->next();
	if (!$row)
	{
		return null;
	}
	list($pr, $pvr, $tr, $tvr, $nr, $nvr) = $row;
	$version = new stdClass();
	$version->version = seating_version_string($pr, $pvr, $nr, $nvr);
	$version->old = ((int)$pr - (int)$pvr) . '.' . ((int)$tr - (int)$tvr) . '.' . ((int)$nr - (int)$nvr);
	$version->runs = (int)$pr + (int)$tr + (int)$nr;
	return $version;
}

// Whether a round that noted $stored when it took the seating holds the seating as it stands.
function seating_version_is_current($stored, $version)
{
	return $stored === $version->version || $stored === $version->old;
}

//-------------------------------------------------------------------------------------------------------
// Who plays with whom and at which table, looked for together.
//
// These used to be two searches. One exchanged two players of a game and kept the exchange when
// the PvP score fell; the other, afterwards, moved whole tables about within a game to even out
// how often each player sits at each. The second had next to nothing to work with, and not by
// accident: a seating in which every pair meets equally often is one whose games split the
// players independently of each other, and for such a seating the imbalance at the tables comes
// out the same whichever way the tables are arranged. With two tables it is exactly the same -
// every one of the arrangements of 20_2_10 scores 100. The better the PvP, the more firmly the
// tables are stuck at what chance would give.
//
// So the only way to better tables is to pay for them in PvP, and that has to be one search with
// one score: PvP plus the tables score times a weight. A little PvP buys a great deal - at a
// weight of 1 a seating gives up a point or two of the hundred and its tables go from about 80
// to about 95, which is the difference between a player sitting at one table six times and at
// another never, and every player sitting at every table two to four times.
//
// It is annealed rather than climbed. A climb keeps only exchanges that help and stops where no
// single one does, well short of the best - the old PvP search left seatings that this one
// betters in seconds. Annealing also takes exchanges that hurt, often at first and less and less
// as it cools, so it gets off the ledges a climb stops on. The best seating met on the way is
// the one kept, so a run never ends with something worse than it began with.
//
// Three moves: two players of one game change tables; two tables of one game change places;
// and, where there are more players than seats in a game, a player of one game changes with a
// player of another - each sitting the other's game out - which is the only move that changes
// who plays when.
//-------------------------------------------------------------------------------------------------------

// What the tables are worth against the PvP. 1 is what was chosen after looking at what each
// weight costs; see the comment above.
define('SEATING_TABLES_WEIGHT', 1);

// The weight for one shape of seating. Twenty players at two tables are left to their PvP: there
// the trade is not gradual - nothing at all until the tables are perfect, and then six points of
// PvP at once - and it was decided not to make it. One table has nothing to balance.
function seating_tables_weight($players, $tables)
{
	if ($tables < 2)
	{
		return 0;
	}
	if ($tables == 2 && $players == 20)
	{
		return 0;
	}
	return SEATING_TABLES_WEIGHT;
}

class SeatingAnnealer
{
	const T_START = 1.5;
	const T_END = 0.02;
	// What a game at a closed table weighs - see the constructor. A referee is somebody the
	// player is not to meet, and is priced the way two players kept apart are: a hundred times
	// the square of how often it happens.
	const CLOSED_WEIGHT = 100;

	private $players;
	private $tables;
	private $weight;
	private $E;                  // E[a][b] - how often the pair is meant to meet
	private $W;                  // W[a][b] - how much a miss is worth; restricted pairs weigh more
	private $seating;
	private $M = array();        // M[a][b] - how often they meet now
	private $C = array();        // C[player][table] - how often he sits there
	private $plays = array();    // plays[round][player] = true
	private $short = array();    // the rounds that some players sit out - where the third move applies
	private $closed = array();   // closed[player][table] = true - where he is not to sit
	private $cost = 0;           // of the seating as it stands, by this class's own count
	private $best;
	private $best_cost;

	// $targets is SeatingDef::pairTargets() - the same expectations calculatePlayersScore()
	// measures against, so that what is searched for is what is scored.
	//
	// $closed is for the seating of one round of one tournament, never for a seating of the
	// seatings table: $closed[player][table] = true where the player is not to sit, because a
	// referee he is kept apart from works at that table. A game there is priced rather than
	// forbidden - so that a seating that starts with such a game is led out of it, and so that
	// a rule nothing can keep does not leave the search with nowhere to go.
	function __construct($seating, $players, $tables, $targets, $weight, $closed = null)
	{
		$this->players = $players;
		$this->tables = $tables;
		$this->weight = $weight;
		list($this->E, $this->W) = $targets;
		$this->seating = $seating;
		if (!empty($closed))
		{
			foreach ($closed as $p => $places)
			{
				foreach ($places as $t => $is_closed)
				{
					if ($is_closed && $p >= 0 && $p < $players && $t >= 0 && $t < $tables)
					{
						$this->closed[$p][$t] = true;
					}
				}
			}
		}

		$this->M = array_fill(0, $players, array_fill(0, $players, 0));
		$this->C = array_fill(0, $players, array_fill(0, max($tables, 1), 0));
		foreach ($seating as $r => $round)
		{
			$this->plays[$r] = array();
			foreach ($round as $t => $table)
			{
				foreach ($table as $a)
				{
					$this->plays[$r][$a] = true;
					++$this->C[$a][$t];
					foreach ($table as $b)
					{
						if ($a != $b)
						{
							++$this->M[$a][$b];
						}
					}
				}
			}
			if (count($this->plays[$r]) < $players)
			{
				$this->short[] = $r;
			}
		}

		$this->cost = $this->fullCost();
		$this->best = $seating;
		$this->best_cost = $this->cost;
	}

	// The whole score from scratch: what the moves keep count of in steps. The constant part of
	// the tables score is left out - it does not depend on the seating.
	private function fullCost()
	{
		$cost = 0;
		for ($a = 0; $a < $this->players; ++$a)
		{
			for ($b = $a + 1; $b < $this->players; ++$b)
			{
				$d = $this->M[$a][$b] - $this->E[$a][$b];
				$cost += $this->W[$a][$b] * $d * $d;
			}
			if ($this->weight > 0)
			{
				foreach ($this->C[$a] as $c)
				{
					$cost += $this->weight * $c * $c;
				}
			}
		}
		foreach ($this->closed as $p => $places)
		{
			foreach ($places as $t => $is_closed)
			{
				$cost += self::CLOSED_WEIGHT * $this->C[$p][$t] * $this->C[$p][$t];
			}
		}
		return $cost;
	}

	function getBest()
	{
		return $this->best;
	}

	function getBestCost()
	{
		return $this->best_cost;
	}

	function getSeating()
	{
		return $this->seating;
	}

	// What it changes to have $a meet $u once more ($step = 1) or once less (-1).
	private function meet($a, $u, $step)
	{
		$d = $this->M[$a][$u] - $this->E[$a][$u];
		return $this->W[$a][$u] * (2 * $step * $d + 1);
	}

	// What it changes in the price of the closed tables to have $p sit one game more at $to
	// and one less at $from.
	private function closedStep($p, $from, $to)
	{
		$delta = 0;
		if (isset($this->closed[$p][$from]))
		{
			$delta += self::CLOSED_WEIGHT * (1 - 2 * $this->C[$p][$from]);
		}
		if (isset($this->closed[$p][$to]))
		{
			$delta += self::CLOSED_WEIGHT * (2 * $this->C[$p][$to] + 1);
		}
		return $delta;
	}

	// $moves moves at one temperature. Returns how many of them were taken.
	function run($moves, $temp)
	{
		$rounds = count($this->seating);
		$taken = 0;
		$has_short = !empty($this->short);
		for ($i = 0; $i < $moves; ++$i)
		{
			$kind = mt_rand(0, 19);
			if ($has_short && $kind < 4)
			{
				$taken += $this->moveBetweenRounds($temp) ? 1 : 0;
			}
			else if ($kind == 19 && ($this->weight > 0 || $this->closed))
			{
				$taken += $this->moveTables($rounds, $temp) ? 1 : 0;
			}
			else
			{
				$taken += $this->movePlayers($rounds, $temp) ? 1 : 0;
			}
			if ($this->cost < $this->best_cost - 0.000001)
			{
				$this->best_cost = $this->cost;
				$this->best = $this->seating;
			}
		}
		return $taken;
	}

	private function accept($delta, $temp)
	{
		return $delta <= 0 || mt_rand() / mt_getrandmax() < exp(-$delta / $temp);
	}

	// Two players of one game change tables.
	private function movePlayers($rounds, $temp)
	{
		$r = mt_rand(0, $rounds - 1);
		$n = count($this->seating[$r]);
		if ($n < 2)
		{
			return false;
		}
		$x = mt_rand(0, $n - 1);
		$y = mt_rand(0, $n - 2);
		if ($y >= $x)
		{
			++$y;
		}
		$i = mt_rand(0, 9);
		$j = mt_rand(0, 9);
		$tx = $this->seating[$r][$x];
		$ty = $this->seating[$r][$y];
		$a = $tx[$i];
		$b = $ty[$j];

		$delta = 0;
		foreach ($tx as $u)
		{
			if ($u != $a)
			{
				$delta += $this->meet($a, $u, -1) + $this->meet($b, $u, 1);
			}
		}
		foreach ($ty as $u)
		{
			if ($u != $b)
			{
				$delta += $this->meet($b, $u, -1) + $this->meet($a, $u, 1);
			}
		}
		if ($this->weight > 0)
		{
			$delta += $this->weight * 2 * (2 - $this->C[$a][$x] + $this->C[$a][$y] - $this->C[$b][$y] + $this->C[$b][$x]);
		}
		if ($this->closed)
		{
			$delta += $this->closedStep($a, $x, $y) + $this->closedStep($b, $y, $x);
		}
		if (!$this->accept($delta, $temp))
		{
			return false;
		}

		foreach ($tx as $u)
		{
			if ($u != $a)
			{
				--$this->M[$a][$u]; --$this->M[$u][$a];
				++$this->M[$b][$u]; ++$this->M[$u][$b];
			}
		}
		foreach ($ty as $u)
		{
			if ($u != $b)
			{
				--$this->M[$b][$u]; --$this->M[$u][$b];
				++$this->M[$a][$u]; ++$this->M[$u][$a];
			}
		}
		--$this->C[$a][$x]; ++$this->C[$a][$y];
		--$this->C[$b][$y]; ++$this->C[$b][$x];
		$this->seating[$r][$x][$i] = $b;
		$this->seating[$r][$y][$j] = $a;
		$this->cost += $delta;
		return true;
	}

	// Two tables of one game change places. Nobody meets anybody else for it; only where they
	// sit changes.
	private function moveTables($rounds, $temp)
	{
		$r = mt_rand(0, $rounds - 1);
		$n = count($this->seating[$r]);
		if ($n < 2)
		{
			return false;
		}
		$x = mt_rand(0, $n - 1);
		$y = mt_rand(0, $n - 2);
		if ($y >= $x)
		{
			++$y;
		}
		$tx = $this->seating[$r][$x];
		$ty = $this->seating[$r][$y];

		$delta = 0;
		foreach ($tx as $p)
		{
			$delta += 2 * ($this->C[$p][$y] - $this->C[$p][$x] + 1);
		}
		foreach ($ty as $p)
		{
			$delta += 2 * ($this->C[$p][$x] - $this->C[$p][$y] + 1);
		}
		$delta *= $this->weight;
		if ($this->closed)
		{
			foreach ($tx as $p)
			{
				$delta += $this->closedStep($p, $x, $y);
			}
			foreach ($ty as $p)
			{
				$delta += $this->closedStep($p, $y, $x);
			}
		}
		if (!$this->accept($delta, $temp))
		{
			return false;
		}

		foreach ($tx as $p)
		{
			--$this->C[$p][$x]; ++$this->C[$p][$y];
		}
		foreach ($ty as $p)
		{
			--$this->C[$p][$y]; ++$this->C[$p][$x];
		}
		$this->seating[$r][$x] = $ty;
		$this->seating[$r][$y] = $tx;
		$this->cost += $delta;
		return true;
	}

	// A player of one game changes with a player of another, each of them sitting the other's
	// game out. Both still play as many games as before. Only between games that somebody sits
	// out, and only for two players who are not in each other's game already.
	private function moveBetweenRounds($temp)
	{
		$n = count($this->short);
		if ($n < 1 || count($this->seating) < 2)
		{
			return false;
		}
		$r1 = $this->short[mt_rand(0, $n - 1)];
		$r2 = mt_rand(0, count($this->seating) - 1);
		if ($r1 == $r2)
		{
			return false;
		}
		$n1 = count($this->seating[$r1]);
		$n2 = count($this->seating[$r2]);
		if ($n1 < 1 || $n2 < 1)
		{
			return false;
		}
		$x = mt_rand(0, $n1 - 1);
		$y = mt_rand(0, $n2 - 1);
		$i = mt_rand(0, 9);
		$j = mt_rand(0, 9);
		$tx = $this->seating[$r1][$x];
		$ty = $this->seating[$r2][$y];
		$a = $tx[$i];
		$b = $ty[$j];
		if ($a == $b || isset($this->plays[$r2][$a]) || isset($this->plays[$r1][$b]))
		{
			return false;
		}

		// Somebody who sits at both tables - they are tables of different games - loses one
		// meeting with each of the two and gains it back, so he is left out of the count
		// altogether. Counted from each table by itself he would be charged for a change
		// that does not happen.
		$in_x = array_flip($tx);
		$in_y = array_flip($ty);

		$delta = 0;
		foreach ($tx as $u)
		{
			if ($u != $a && !isset($in_y[$u]))
			{
				$delta += $this->meet($a, $u, -1) + $this->meet($b, $u, 1);
			}
		}
		foreach ($ty as $u)
		{
			if ($u != $b && !isset($in_x[$u]))
			{
				$delta += $this->meet($b, $u, -1) + $this->meet($a, $u, 1);
			}
		}
		if ($this->weight > 0 && $x != $y)
		{
			$delta += $this->weight * 2 * (2 - $this->C[$a][$x] + $this->C[$a][$y] - $this->C[$b][$y] + $this->C[$b][$x]);
		}
		if ($this->closed && $x != $y)
		{
			$delta += $this->closedStep($a, $x, $y) + $this->closedStep($b, $y, $x);
		}
		if (!$this->accept($delta, $temp))
		{
			return false;
		}

		foreach ($tx as $u)
		{
			if ($u != $a && !isset($in_y[$u]))
			{
				--$this->M[$a][$u]; --$this->M[$u][$a];
				++$this->M[$b][$u]; ++$this->M[$u][$b];
			}
		}
		foreach ($ty as $u)
		{
			if ($u != $b && !isset($in_x[$u]))
			{
				--$this->M[$b][$u]; --$this->M[$u][$b];
				++$this->M[$a][$u]; ++$this->M[$u][$a];
			}
		}
		if ($x != $y)
		{
			--$this->C[$a][$x]; ++$this->C[$a][$y];
			--$this->C[$b][$y]; ++$this->C[$b][$x];
		}
		unset($this->plays[$r1][$a]);
		$this->plays[$r1][$b] = true;
		unset($this->plays[$r2][$b]);
		$this->plays[$r2][$a] = true;
		$this->seating[$r1][$x][$i] = $b;
		$this->seating[$r2][$y][$j] = $a;
		$this->cost += $delta;
		return true;
	}

	// The temperature at a point of the run, 0 at its start to 1 at its end: hot enough at first
	// to take most exchanges that cost a point or two, cold enough at last to take none.
	static function temperature($progress)
	{
		$progress = min(max($progress, 0), 1);
		return self::T_START * pow(self::T_END / self::T_START, $progress);
	}
}

// What a seating scores with both measures in one number, by the real scoring - the one the
// pages show. This is what decides whether a seating the annealer found is kept.
function seating_joint_score($seatingDef, $seating)
{
	$weight = seating_tables_weight($seatingDef->players, $seatingDef->tables);
	$score = $seatingDef->calculatePlayersScore($seating);
	if ($weight > 0)
	{
		$score += $weight * $seatingDef->calculateTablesScore($seating);
	}
	return $score;
}

// How many games somebody plays at a table he is not to sit at. $table_restrictions is what
// SeatingDef::applyTableRestrictions() takes: for each table the players kept from it, or null.
function seating_table_violations($seating, $table_restrictions)
{
	if (empty($table_restrictions))
	{
		return 0;
	}
	$violations = 0;
	foreach ($seating as $round)
	{
		foreach ($round as $t => $table)
		{
			if (empty($table_restrictions[$t]))
			{
				continue;
			}
			foreach ($table_restrictions[$t] as $slot)
			{
				if (in_array($slot, $table))
				{
					++$violations;
				}
			}
		}
	}
	return $violations;
}

// Who sits with whom in each game, whatever the tables are called and whatever the seats: two
// seatings that differ only in where their tables stand come out the same.
function seating_companies($seating)
{
	$games = array();
	foreach ($seating as $r => $round)
	{
		$tables = array();
		foreach ($round as $table)
		{
			sort($table);
			$tables[] = implode(',', $table);
		}
		sort($tables);
		$games[$r] = $tables;
	}
	return $games;
}

// Whether two seatings have the same players at the same tables in the same games - differ, that
// is, in nothing but who sits at which seat of a table.
function seating_same_tables($a, $b)
{
	if (!is_array($a) || !is_array($b) || count($a) != count($b))
	{
		return false;
	}
	foreach ($a as $r => $round)
	{
		if (!isset($b[$r]) || count($b[$r]) != count($round))
		{
			return false;
		}
		foreach ($round as $t => $table)
		{
			if (!isset($b[$r][$t]))
			{
				return false;
			}
			$x = $table;
			$y = $b[$r][$t];
			sort($x);
			sort($y);
			if ($x != $y)
			{
				return false;
			}
		}
	}
	return true;
}

// The seating of one round with some of its players kept from some of its tables - a referee
// works there whom they are kept apart from. $seating is the seating the round is about to be
// given, in the numbering of $seatingDef; $table_restrictions is what applyTableRestrictions()
// takes. Comes back as an object: seating, and violations - how many games somebody still plays
// at a table he is not to sit at, which is none unless the rules cannot all be kept.
//
// First the tables of every game are put in the order that keeps the rule
// (SeatingDef::applyTableRestrictions). That alone leaves everybody else with tables far less
// even than the seating had: a table changes places with all ten of its players, nine of whom
// had no reason to. So the search that makes the seatings (SeatingAnnealer) is then run on this
// one, the forbidden places closed to it, and puts that right a player at a time - it is the
// search that keeps the player from the table, not a correction made once it is over. A seating
// of 30 at three tables comes out with its tables at about 90% where the order of the tables
// alone leaves 86% and the seating had 94% with nobody restricted; the player himself, who can
// no longer sit evenly, accounts for three of those points.
//
// The search is cold from the start - nothing that makes the seating worse is taken - and
// short: SEATING_KEEP_FROM_TABLES_MOVES moves, a fifth of a second, because an organiser is
// waiting for it. Most of what there is to gain comes in the first third of them; ten times as
// many add between a fifth of a point and two.
//
// What comes back is a seating of the round's own: as good as the one it was made from, but
// not that one with its tables moved about - about half the pairs meet a different number of
// times. The seatings table is not touched. The generator is seeded from the seating and the
// restrictions, so doing it again gives the same seating, and it is given back to chance
// afterwards.
//
// Where the tables are not weighed (twenty players at two tables) and the order of the tables
// has kept every rule by itself there is nothing for the search to gain, and it is not run: the
// player sits at the other table in every game and the rest follows from that. It is run there
// too when players had to be swapped to keep the rules - that is done without a look at whom
// they then meet, and the search mends it.
function seating_keep_from_tables($seatingDef, $seating, $table_restrictions)
{
	$result = new stdClass();
	$result->seating = $seatingDef->applyTableRestrictions($seating, $table_restrictions);
	$result->violations = seating_table_violations($result->seating, $table_restrictions);
	$swapped = seating_companies($result->seating) !== seating_companies($seating);

	$closed = array();
	if (!empty($table_restrictions))
	{
		foreach ($table_restrictions as $t => $slots)
		{
			if (!empty($slots))
			{
				foreach ($slots as $slot)
				{
					$closed[(int)$slot][(int)$t] = true;
				}
			}
		}
	}
	$weight = seating_tables_weight($seatingDef->players, $seatingDef->tables);
	if ($seatingDef->tables < 2 || empty($closed) || ($weight <= 0 && $result->violations == 0 && !$swapped))
	{
		return $result;
	}

	try
	{
		mt_srand(crc32(json_encode(array($result->seating, $closed))));
		$annealer = new SeatingAnnealer($result->seating, $seatingDef->players, $seatingDef->tables, $seatingDef->pairTargets(), $weight, $closed);
		$deadline = microtime(true) + SEATING_KEEP_FROM_TABLES_SECONDS;
		for ($moves = 0; $moves < SEATING_KEEP_FROM_TABLES_MOVES && microtime(true) < $deadline; $moves += 3000)
		{
			$annealer->run(3000, SeatingAnnealer::T_END);
		}
		$found = $annealer->getBest();
		if (seating_is_well_formed($found, $seatingDef->players, $seatingDef->tables, $seatingDef->games))
		{
			// Players have changed tables, and their seat numbers went with them.
			$result->seating = seating_seats_put_right($seatingDef, $found);
			$result->violations = seating_table_violations($result->seating, $table_restrictions);
		}
	}
	catch (\Throwable $e)
	{
		Exc::log($e);
	}
	mt_srand();
	return $result;
}

// A seating somebody really played, offered to the seatings table for a shape it already holds.
// It takes the place of the one there when it is better by the joint score - PvP and the tables
// together, the measure the optimizer works to (see SeatingAnnealer) - and it is stored the way
// the optimizer stores what it finds: its free players renumbered, its seat numbers put right,
// and the run counters moved on, so that the version changes and the tournaments that took the
// old one are offered the new one. A tournament organised elsewhere may well have been seated
// better than we would have seated it, and that is worth keeping.
//
// $seating is in the numbering of $hash already: SeatingDef::applyMapping() of what
// normalizeRestrictions() gave, as ensure_seating_existance() does. Returns whether it was taken.
function seating_take_if_better($hash, $seating)
{
	$def = new SeatingDef($hash);
	$seating = reindex_seating($seating);
	if (!seating_is_well_formed($seating, $def->players, $def->tables, $def->games))
	{
		return false;
	}
	$row = (new DbQuery('SELECT seating FROM seatings WHERE hash = ?', $hash))->next();
	if (!$row)
	{
		return false;
	}
	$stored = reindex_seating(json_decode($row[0], true));

	$seating = $def->renumberByDistribution($seating);
	$seating = seating_seats_put_right($def, $seating);
	// The same margin the optimizer keeps to, so that rounding is not taken for a gain.
	if (seating_joint_score($def, $seating) > seating_joint_score($def, $stored) - 0.001)
	{
		return false;
	}

	Db::exec(get_label('seating'),
		'UPDATE seatings SET players_state = "", seating = ?, players_runs = players_runs + 1, players_score = ?, players_skip_runs = 0'.
		', numbers_runs = 0, numbers_full_runs = 0, numbers_void_runs = 0, numbers_state = "", numbers_score = ?'.
		', tables_runs = 0, tables_full_runs = 0, tables_void_runs = 0, tables_state = "", tables_score = ?'.
		' WHERE hash = ?',
		json_encode($seating),
		$def->calculatePlayersScore($seating),
		$def->calculateNumbersScore($seating),
		$def->calculateTablesScore($seating),
		$hash);
	return true;
}

?>
