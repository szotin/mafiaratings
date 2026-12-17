<?php

// The votings the stats of the voting are counted from. A game keeps the votes of each player as
// "voting": an array with an element for each round - null where the player did not vote, the number
// of the one they voted against, or an array of such numbers when the table was split and they voted
// again, with true or false at its end for the voting for killing all (see Game::api_help()).
//
// Not every voting counts:
//  - the voting of round 0 is left out: it is mostly a splitting of the table;
//  - a round where the votes were split is left out whole - where somebody voted more than once in it,
//    or voted for killing all, or where two or more had the most votes. A vote in it says little of what
//    the player thought: the table was being split, not voted.
// What is left is a round with one voting and one player with the most votes, who was voted out: the
// votes against them are the deciding ones.
//
// A round is critical when the town loses the game by voting out a civilian in it, or nobody: at the
// start of its voting there are no more than two reds over the blacks (three against one, four against
// two, three against two). Who was alive then is who voted - everybody alive votes - so the game needs
// nothing but its votes for it; the deaths may not be entered at all.
//
// The stats of a game written down to the players table (include/game_players_stats.php) and the votes
// of two players for each other (player_compare.php) are both counted from here.

// Returns the votings of the game that count, in the order of the rounds. $players are the players of
// the game as it is written in its json. Each is an object:
//   round    - the round, from 1;
//   votes    - array(the number of the one who voted => the number of the one they voted against);
//   out      - the number of the one voted out;
//   critical - whether the round was critical.
function stats_votings($players)
{
	$rounds = 0;
	foreach ($players as $player)
	{
		if (isset($player->voting) && is_array($player->voting))
		{
			$rounds = max($rounds, count($player->voting));
		}
	}

	$votings = array();
	for ($round = 1; $round < $rounds; ++$round)
	{
		$votes = array();
		$split = false;
		foreach ($players as $i => $player)
		{
			if (!isset($player->voting) || !is_array($player->voting) || !isset($player->voting[$round]))
			{
				continue; // did not vote in this round: dead, or there was no voting
			}
			$vote = $player->voting[$round];
			if (is_array($vote))
			{
				if (count($vote) != 1)
				{
					$split = true; // voted again, or for killing all
					break;
				}
				$vote = $vote[0];
			}
			if (!is_numeric($vote) || $vote < 1 || $vote > count($players))
			{
				$split = true; // the voting for killing all alone, or something nobody can read: not a voting to count
				break;
			}
			$votes[$i + 1] = (int)$vote;
		}
		if ($split || count($votes) == 0)
		{
			continue;
		}

		$tally = array_count_values($votes);
		$most = max($tally);
		$leaders = array_keys($tally, $most);
		if (count($leaders) != 1)
		{
			continue; // the votes split evenly
		}

		$reds = $blacks = 0;
		foreach ($votes as $num => $vote)
		{
			$role = isset($players[$num - 1]->role) ? $players[$num - 1]->role : 'civ';
			if ($role == 'maf' || $role == 'don')
			{
				++$blacks;
			}
			else
			{
				++$reds;
			}
		}

		$voting = new stdClass();
		$voting->round = $round;
		$voting->votes = $votes;
		$voting->out = $leaders[0];
		$voting->critical = ($reds <= $blacks + 2);
		$votings[] = $voting;
	}
	return $votings;
}

// The vote of a player for killing all in a round - the voting a split ends with, true for killing all, false
// against, at the end of the array of the round: true, false, or NULL when there was no such voting in the
// round or the player was not there for it.
function kill_all_vote($player, $round)
{
	if (!isset($player->voting) || !is_array($player->voting) || !isset($player->voting[$round]))
	{
		return NULL;
	}
	$vote = $player->voting[$round];
	if (!is_array($vote) || count($vote) == 0 || !is_bool($vote[count($vote) - 1]))
	{
		return NULL;
	}
	return $vote[count($vote) - 1];
}

// How each player voted for killing all: in round 0, in the other rounds, and when four were left - the
// three apart, a voting in one of them only. The table splits in round 0 to see who stands where, kills in
// the others, and with four left the game turns on it. Four were left when four voted in it: everybody
// alive votes. $players are the players of the game as it is written in its json. Returns array(the index
// of a player => array(the votings for killing all of round 0 they voted in, the yes ones of them, the same
// in the other rounds but the ones with four left, the same with four left)). Every split is counted here,
// round 0 too - the opposite of stats_votings().
function kill_all_votes($players)
{
	$result = array();
	$rounds = 0;
	foreach ($players as $i => $player)
	{
		$result[$i] = array(0, 0, 0, 0, 0, 0);
		if (isset($player->voting) && is_array($player->voting))
		{
			$rounds = max($rounds, count($player->voting));
		}
	}
	for ($round = 0; $round < $rounds; ++$round)
	{
		$votes = array();
		foreach ($players as $i => $player)
		{
			$vote = kill_all_vote($player, $round);
			if (!is_null($vote))
			{
				$votes[$i] = $vote;
			}
		}
		foreach ($votes as $i => $vote)
		{
			$k = $round == 0 ? 0 : (count($votes) == 4 ? 4 : 2);
			++$result[$i][$k];
			if ($vote)
			{
				++$result[$i][$k + 1];
			}
		}
	}
	return $result;
}

?>